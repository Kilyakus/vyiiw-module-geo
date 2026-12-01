<?php

/*
 * This file is part of the kilyakus/vyiiw-module-geo project.
 *
 * (c) Kilyakus <https://github.com/Kilyakus>
 *
 * For the full copyright and license information, please view
 * the LICENSE.md file that was distributed with this source code.
 */

namespace vyiiw\geo\Service;

use vyiiw\geo\Dto\GeocodeResult;
use vyiiw\geo\Model\Alias;
use vyiiw\geo\Model\City;
use vyiiw\geo\Model\Country;
use vyiiw\geo\Model\GeoModel;
use vyiiw\geo\Model\House;
use vyiiw\geo\Model\Region;
use vyiiw\geo\Model\Street;
use Yii;
use yii\base\Component;
use yii\db\Exception as DbException;

/**
 * Складывает разобранный адрес в справочники.
 *
 * Единственное место в модуле, где создаются страны, регионы, города,
 * улицы и дома из внешних данных. Всё остальное (автодополнение,
 * виджет, импорт из файла) вызывает этот сервис.
 *
 * Правила:
 *  - ничего не перезаписывается молча: если запись уже есть, остаются её
 *    данные, дописываются только отсутствующие координаты;
 *  - всё в одной транзакции — половина адреса в БД не появится;
 *  - повторный вызов для того же адреса не создаёт дублей;
 *  - исходное написание сохраняется синонимом (см. [[saveAlias]]).
 */
class AddressImporter extends Component
{
    /** @var bool писать в лог, что было создано */
    public $verbose = false;

    /**
     * Импортировать разобранный адрес.
     *
     * @param GeocodeResult $result
     * @param array         $options `alias` => bool, `source` => строка для лога
     *
     * @return array{country: Country|null, region: Region|null, city: City|null, street: Street|null, house: House|null, created: string[]}
     */
    public function import(GeocodeResult $result, array $options = [])
    {
        $created = [];

        $transaction = $this->db()->beginTransaction();

        try {
            $country = $this->resolveCountry($result, $created);
            $region = $this->resolveRegion($result, $country, $created);
            $city = $this->resolveCity($result, $country, $region, $created);
            $street = $this->resolveStreet($result, $city, $created);
            $house = $this->resolveHouse($result, $street, $created);

            $transaction->commit();
        } catch (\Throwable $e) {
            $transaction->rollBack();

            Yii::warning('Address import failed: ' . $e->getMessage(), __METHOD__);

            return [
                'country' => null, 'region' => null, 'city' => null,
                'street' => null, 'house' => null, 'created' => [],
            ];
        }

        if ($this->verbose && $created !== []) {
            Yii::info('Geo import created: ' . implode(', ', $created), __METHOD__);
        }

        return [
            'country' => $country,
            'region' => $region,
            'city' => $city,
            'street' => $street,
            'house' => $house,
            'created' => $created,
        ];
    }

    /**
     * @param GeocodeResult $result
     * @param array         $created
     *
     * @return Country|null
     */
    protected function resolveCountry(GeocodeResult $result, array &$created)
    {
        $code = $result->countryCode !== null ? strtoupper($result->countryCode) : null;

        if ($code !== null) {
            $country = Country::find()->whereCode($code)->one();

            if ($country !== null) {
                $this->fillCoordinates($country, $result);

                return $country;
            }
        }

        if ($result->country === null) {
            return null;
        }

        // Страна могла быть заведена вручную без кода
        $country = Country::find()
            ->andWhere(['like', 'name', trim($result->country)])
            ->one();

        if ($country !== null) {
            $this->fillCoordinates($country, $result);

            if ($country->code === null || $country->code === '') {
                // код неизвестен — оставляем как есть, администратор поправит
                return $country;
            }

            return $country;
        }

        $country = new Country();
        // у страны код обязателен — если сервис его не дал, подставляем
        // служебный код, который легко найти в админке
        $country->code = $code !== null ? $code : $this->guessCountryCode($result->country);
        $country->name = $result->country;
        $country->latitude = $result->latitude;
        $country->longitude = $result->longitude;
        $country->is_active = true;

        if (!$this->save($country, 'country «' . $result->country . '»')) {
            return null;
        }

        $created[] = 'country:' . $country->id;

        return $country;
    }

    /**
     * @param GeocodeResult $result
     * @param Country|null  $country
     * @param array         $created
     *
     * @return Region|null
     */
    protected function resolveRegion(GeocodeResult $result, ?Country $country, array &$created)
    {
        if ($result->region === null || $country === null) {
            return null;
        }

        $region = Region::find()
            ->whereCountry($country->id)
            ->andWhere(['like', 'name', trim($result->region)])
            ->one();

        if ($region !== null) {
            $this->fillCoordinates($region, $result);

            return $region;
        }

        $region = new Region();
        $region->country_id = $country->id;
        $region->name = $result->region;
        $region->type = Region::TYPE_ADMINISTRATIVE;
        $region->latitude = $result->latitude;
        $region->longitude = $result->longitude;
        $region->is_active = true;

        if (!$this->save($region, 'region «' . $result->region . '»')) {
            return null;
        }

        $created[] = 'region:' . $region->id;

        return $region;
    }

    /**
     * @param GeocodeResult $result
     * @param Country|null  $country
     * @param Region|null   $region
     * @param array         $created
     *
     * @return City|null
     */
    protected function resolveCity(GeocodeResult $result, ?Country $country, ?Region $region, array &$created)
    {
        if ($result->city === null) {
            return null;
        }

        $city = $this->findCity($result->city, $country, $region);

        if ($city !== null) {
            $this->fillCoordinates($city, $result);

            return $city;
        }

        $city = new City();
        $city->country_id = $country !== null ? $country->id : null;
        $city->region_id = $region !== null ? $region->id : null;
        $city->name = $result->city;
        $city->type = City::TYPE_CITY;
        $city->latitude = $result->latitude;
        $city->longitude = $result->longitude;

        if ($result->postalCode !== null) {
            $city->postal_code = $result->postalCode;
        }

        $city->is_active = true;

        // Город — корень дерева: поведение nested sets проставит lft/rgt/depth
        if (!$this->save($city, 'city «' . $result->city . '»')) {
            return null;
        }

        $created[] = 'city:' . $city->id;

        return $city;
    }

    /**
     * @param GeocodeResult $result
     * @param City|null     $city
     * @param array         $created
     *
     * @return Street|null
     */
    protected function resolveStreet(GeocodeResult $result, ?City $city, array &$created)
    {
        if ($result->street === null || $city === null) {
            return null;
        }

        $street = Street::find()
            ->whereCity($city->id)
            ->andWhere(['like', 'name', trim($result->street)])
            ->one();

        if ($street !== null) {
            return $street;
        }

        $street = new Street();
        $street->city_id = $city->id;
        $street->name = $result->street;
        $street->type = $this->detectStreetType($result->street);
        $street->is_active = true;

        if (!$this->save($street, 'street «' . $result->street . '»')) {
            return null;
        }

        $created[] = 'street:' . $street->id;

        return $street;
    }

    /**
     * @param GeocodeResult $result
     * @param Street|null   $street
     * @param array         $created
     *
     * @return House|null
     */
    protected function resolveHouse(GeocodeResult $result, ?Street $street, array &$created)
    {
        if ($result->house === null || $street === null) {
            return null;
        }

        $house = House::find()
            ->whereStreet($street->id)
            ->whereNumber($result->house)
            ->one();

        if ($house !== null) {
            $this->fillCoordinates($house, $result);

            return $house;
        }

        $house = new House();
        $house->street_id = $street->id;
        $house->number = $result->house;
        $house->postal_code = $result->postalCode;
        $house->latitude = $result->latitude;
        $house->longitude = $result->longitude;
        $house->is_active = true;

        if (!$this->save($house, 'house «' . $result->house . '»')) {
            return null;
        }

        $created[] = 'house:' . $house->id;

        return $house;
    }

    /**
     * Найти город по названию в пределах страны/региона.
     *
     * @param string       $name
     * @param Country|null $country
     * @param Region|null  $region
     *
     * @return City|null
     */
    public function findCity($name, ?Country $country = null, ?Region $region = null)
    {
        $query = City::find()->whereTerm($name)->active();

        if ($region !== null) {
            $query->andWhere(['region_id' => $region->id]);
        } elseif ($country !== null) {
            $query->andWhere(['country_id' => $country->id]);
        }

        $city = $query->one();

        if ($city !== null) {
            return $city;
        }

        // синоним: «Питер» → Санкт-Петербург
        $alias = Alias::find()
            ->matching($name, Alias::ENTITY_CITY)
            ->one();

        if ($alias !== null) {
            return City::findOne($alias->entity_id);
        }

        return null;
    }

    /**
     * Записать синоним исходного написания.
     *
     * Если пользователь написал «екб», а в справочнике город зовётся
     * «Екатеринбург», то в следующий раз этот ввод уже не потребует
     * внешнего сервиса.
     *
     * @param string   $entity
     * @param int      $entityId
     * @param string   $name
     * @param string|null $language
     *
     * @return bool
     */
    public function saveAlias($entity, $entityId, $name, $language = null)
    {
        $normalized = GeoModel::normalize($name);

        if ($normalized === '') {
            return false;
        }

        return Alias::sync($entity, $entityId, [$name], $language) > 0;
    }

    /**
     * Дописать координаты, если их не было.
     *
     * Существующие координаты не перезаписываются: администратор мог
     * поправить метку руками, и импорт не должен её сдвигать.
     *
     * @param GeoModel      $model
     * @param GeocodeResult $result
     */
    protected function fillCoordinates($model, GeocodeResult $result)
    {
        if ($result->latitude === null || $result->longitude === null) {
            return;
        }

        $changed = false;

        if ($model->getAttribute('latitude') === null || $model->getAttribute('latitude') === '') {
            $model->setAttribute('latitude', $result->latitude);
            $changed = true;
        }

        if ($model->getAttribute('longitude') === null || $model->getAttribute('longitude') === '') {
            $model->setAttribute('longitude', $result->longitude);
            $changed = true;
        }

        if ($changed) {
            $model->save(false);
        }
    }

    /**
     * Определить тип улицы по названию.
     *
     * @param string $name
     *
     * @return string
     */
    protected function detectStreetType($name)
    {
        $lower = mb_strtolower(trim((string) $name), 'UTF-8');

        $map = [
            Street::TYPE_AVENUE => ['проспект', 'пр-т', 'просп'],
            Street::TYPE_BOULEVARD => ['бульвар', 'б-р'],
            Street::TYPE_LANE => ['переулок', 'пер.'],
            Street::TYPE_SQUARE => ['площадь', 'пл.'],
            Street::TYPE_HIGHWAY => ['шоссе'],
        ];

        foreach ($map as $type => $prefixes) {
            foreach ($prefixes as $prefix) {
                if (mb_strpos($lower, $prefix, 0, 'UTF-8') === 0) {
                    return $type;
                }
            }
        }

        return Street::TYPE_STREET;
    }

    /**
     * Служебный код страны, если сервис его не сообщил.
     *
     * @param string $name
     *
     * @return string
     */
    protected function guessCountryCode($name)
    {
        $code = strtoupper(substr(GeoModel::normalize($name), 0, 2));

        // код из двух латинских букв; иначе — заглушка XX
        return preg_match('/^[A-Z]{2}$/', $code) ? $code : 'XX';
    }

    /**
     * Сохранить модель и записать имя созданного объекта в лог.
     *
     * @param GeoModel $model
     * @param string   $label
     *
     * @return bool
     */
    protected function save($model, $label)
    {
        if ($model->save()) {
            return true;
        }

        Yii::warning(
            'Cannot save ' . $label . ': ' . implode('; ', $model->getFirstErrors()),
            __METHOD__
        );

        return false;
    }

    /**
     * @return \yii\db\Connection
     */
    protected function db()
    {
        $module = Yii::$app->getModule('geo');

        if ($module !== null && method_exists($module, 'getDb')) {
            return $module->getDb();
        }

        return Yii::$app->getDb();
    }
}
