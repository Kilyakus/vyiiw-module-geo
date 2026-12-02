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

use vyiiw\geo\Contract\GeocoderInterface;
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
                $this->fillEnglishName($country, $result);
                $this->fillAliases($country, $result);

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
            $this->fillEnglishName($country, $result);
            $this->fillAliases($country, $result);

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

        // Координаты — центр страны, а не точка, где кликнули. Иначе
        // страна получает координаты случайного дома: по ним потом
        // двигается карта, и «выбрать Россию» уводит в чужой двор.
        $point = $this->pointOf($result->country, $result, 'country');

        $country->latitude = $point[0];
        $country->longitude = $point[1];
        $country->is_active = true;

        if (!$this->save($country, 'country «' . $result->country . '»')) {
            return null;
        }

        $created[] = 'country:' . $country->id;

        // у новой записи перевод названия тоже сразу заполняем — иначе
        // колонка остаётся пустой до ручной правки в админке
        $this->fillEnglishName($country, $result);
        $this->fillAliases($country, $result);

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
            $this->fillEnglishName($region, $result);
            $this->fillAliases($region, $result);

            return $region;
        }

        $region = new Region();
        $region->country_id = $country->id;
        $region->name = $result->region;
        $region->type = Region::TYPE_ADMINISTRATIVE;

        $point = $this->pointOf(trim($result->region . ', ' . (string) $result->country), $result, 'region');

        $region->latitude = $point[0];
        $region->longitude = $point[1];
        $region->is_active = true;

        if (!$this->save($region, 'region «' . $result->region . '»')) {
            return null;
        }

        $created[] = 'region:' . $region->id;

        // у новой записи перевод названия тоже сразу заполняем — иначе
        // колонка остаётся пустой до ручной правки в админке
        $this->fillEnglishName($region, $result);
        $this->fillAliases($region, $result);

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
            $this->fillEnglishName($city, $result);
            $this->fillAliases($city, $result);

            return $city;
        }

        $city = new City();
        $city->country_id = $country !== null ? $country->id : null;
        $city->region_id = $region !== null ? $region->id : null;
        $city->name = $result->city;
        $city->type = City::TYPE_CITY;

        // Центр города, а не дом, рядом с которым стоял курсор.
        $point = $this->pointOf(trim($result->city . ', ' . (string) $result->region . ', ' . (string) $result->country), $result, 'city');

        $city->latitude = $point[0];
        $city->longitude = $point[1];

        if ($result->postalCode !== null) {
            $city->postal_code = $result->postalCode;
        }

        $city->is_active = true;

        // Город — корень дерева: поведение nested sets проставит lft/rgt/depth
        if (!$this->save($city, 'city «' . $result->city . '»')) {
            return null;
        }

        $created[] = 'city:' . $city->id;

        // у новой записи перевод названия тоже сразу заполняем — иначе
        // колонка остаётся пустой до ручной правки в админке
        $this->fillEnglishName($city, $result);
        $this->fillAliases($city, $result);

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

        $this->fillAliases($street, $result);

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
            $this->fillEnglishName($house, $result);
            $this->fillAliases($house, $result);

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
     * Записать перевод названия из OSM (`name:en`) — как перевод, а не
     * в колонку.
     *
     * Колонки `name_en` в модуле больше нет: перевод живёт в `geo_alias`
     * со `source = 'name'`, ровно там, куда пишет вкладка языка в админке.
     * Так импортированное английское название видно и в форме, и в поиске,
     * а не лежит в отдельном поле, которое никто не заполняет.
     *
     * Уже существующий перевод не перезаписывается: администратор мог
     * поправить название руками, и импорт не должен затирать правку.
     *
     * @param \yii\db\ActiveRecord $model
     * @param GeocodeResult         $result
     *
     * @return void
     */
    protected function fillEnglishName($model, GeocodeResult $result)
    {
        $entity = $this->entityOf($model);

        if ($entity === null || $model->getPrimaryKey() === null) {
            return;
        }

        /*
         * `namedetails` относится к объекту, который нашёл геокодер
         * (чаще всего это улица или город), а метод зовут для всех
         * уровней сразу. «Almaty» — перевод города Алматы, а не страны
         * Казахстан: берём перевод только когда он совпадает с
         * названием самого объекта.
         */
        $source = $result->translations['source'] ?? null;
        $name = trim((string) $model->getAttribute('name'));

        if ($source !== null && $source !== '' && $name !== '' && $source !== $name) {
            return;
        }

        $english = trim((string) ($result->translations['en'] ?? ''));

        /*
         * Английское название — в системную колонку `name`: она и есть
         * «английский по умолчанию». Остальные языки из `namedetails`
         * уходят переводами, чтобы вкладки RU/DE/ES заполнились сами.
         */
        if ($english !== '' && $name !== $english) {
            $model->setAttribute('name', $english);
            $model->save(false);
        }

        $module = \vyiiw\geo\Module::instance();
        $baseLanguage = $module !== null ? $module->dataLanguage() : 'en';

        $translations = [];

        foreach ((array) $result->translations as $language => $value) {
            $language = strtolower(trim((string) $language));
            $value = trim((string) $value);

            if ($language === '' || $language === 'source' || $value === '') {
                continue;
            }

            // «en-US» → «en» и т. п.
            $short = preg_split('/[-_]/', $language)[0] ?: $language;
            $language = (string) $short;

            // язык системной колонки в переводах не дублируется
            if ($language === $baseLanguage) {
                continue;
            }

            $translations[$language] = $value;
        }

        if ($translations !== []) {
            Alias::replaceNameTranslations($entity, (int) $model->getPrimaryKey(), $translations, $baseLanguage);
        }
    }

    /**
     * Сущность `geo_alias` для модели записи.
     *
     * @param \yii\db\ActiveRecord $model
     *
     * @return string|null
     */
    protected function entityOf($model)
    {
        if (!method_exists($model, 'aliasEntity')) {
            return null;
        }

        return $model::aliasEntity();
    }

    /**
     * Записать синонимы названия из OSM.
     *
     * Берутся только те, что относятся к этому уровню: `namedetails`
     * описывает один объект (обычно город или улицу), а метод зовут для
     * страны, региона, города и улицы сразу. Как и с переводом названия,
     * сверяемся с исходным названием: «Almaty» — перевод города Алматы,
     * а не страны Казахстан.
     *
     * Что попадает в синонимы:
     *
     *   alt_name        «Мск», «Питер»           (языка нет)
     *   old_name        «Ленинград», «Алма-Ата»  (языка нет)
     *   official_name   «город федерального значения …»
     *   int_name        «Alma-Ata»
     *   name:en         «Almaty»                 (язык en)
     *   name:xx         прочие языки
     *
     * Основное название в синонимы не попадает: его и так находит
     * обычный `LIKE` по `name`.
     *
     * @param GeoModel      $model
     * @param GeocodeResult $result
     *
     * @return int сколько синонимов добавлено
     */
    protected function fillAliases($model, GeocodeResult $result)
    {
        if ($result->aliases === []) {
            return 0;
        }

        $name = trim((string) $model->getAttribute('name'));

        // синонимы относятся к объекту, чьё название совпадает с тем,
        // что вернул геокодер
        $source = $result->translations['source']
            ?? $result->city
            ?? $result->region
            ?? $result->country;

        if ($name !== '' && $source !== null && $source !== '' && $source !== $name) {
            return 0;
        }

        $entity = $model::aliasEntity();

        if ($entity === null || $model->id === null) {
            return 0;
        }

        return Alias::sync($entity, (int) $model->id, $result->aliases, null, Alias::SOURCE_OSM);
    }

    /**
     * Дописать координаты, если их не было.
     *
     * Существующие координаты не перезаписываются: администратор мог
     * поправить метку руками, и импорт не должен её сдвигать.
     *
     * @param GeoModel      $model
     * @param GeocodeResult $result
     *
     * @return void
     */
    protected function fillCoordinates($model, GeocodeResult $result)
    {
        if ($result->latitude === null || $result->longitude === null) {
            return;
        }

        // Улица и дом — это и есть точка клика, для них координаты верны.
        // Стране, региону и городу так подставлять нельзя: получится, что
        // Москва стоит в том дворе, где администратор щёлкнул мышью.
        $level = null;

        if ($model instanceof Country) $level = 'country';
        elseif ($model instanceof Region) $level = 'region';
        elseif ($model instanceof City) $level = 'city';

        $query = null;

        if ($level !== null && $model->getAttribute('name')) {
            $query = (string) $model->getAttribute('name');
        }

        $point = $query !== null
            ? $this->pointOf($query, $result, $level)
            : [$result->latitude, $result->longitude];

        $changed = false;

        if ($model->getAttribute('latitude') === null || $model->getAttribute('latitude') === '') {
            $model->setAttribute('latitude', $point[0]);
            $changed = true;
        }

        if ($model->getAttribute('longitude') === null || $model->getAttribute('longitude') === '') {
            $model->setAttribute('longitude', $point[1]);
            $changed = true;
        }

        if ($changed) {
            $model->save(false);
        }
    }

    /**
     * Координаты самого объекта, а не точки, где кликнули.
     *
     * Спрашиваем геокодер ещё раз, уже по названию: «Россия» или
     * «Екатеринбург». Если сервис недоступен или ничего не нашёл —
     * отдаём точку клика, чтобы запись не осталась без координат вовсе.
     *
     * @param string        $query
     * @param GeocodeResult $result
     *
     * @return array{0: float|null, 1: float|null}
     */
    protected function pointOf($query, GeocodeResult $result, $level = null)
    {
        $query = trim((string) $query);

        if ($query === '') {
            return [$result->latitude, $result->longitude];
        }

        try {
            $geocoder = $this->getGeocoder();
        } catch (\Throwable $e) {
            return [$result->latitude, $result->longitude];
        }

        if (!$geocoder->isEnabled()) {
            return [$result->latitude, $result->longitude];
        }

        // Просьба указать уровень: без неё «Россия» может найтись как
        // населённый пункт, и страна получит его координаты.
        $options = ['limit' => 1];

        if ($level !== null) {
            $options['level'] = $level;
        }

        $found = $geocoder->geocode($query, $options);

        if ($found === [] || !$found[0] instanceof GeocodeResult) {
            return [$result->latitude, $result->longitude];
        }

        if ($found[0]->latitude === null || $found[0]->longitude === null) {
            return [$result->latitude, $result->longitude];
        }

        return [$found[0]->latitude, $found[0]->longitude];
    }

    /**
     * @return GeocoderInterface
     * @throws InvalidConfigException
     */
    protected function getGeocoder()
    {
        return Yii::createObject(GeocoderInterface::class);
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
