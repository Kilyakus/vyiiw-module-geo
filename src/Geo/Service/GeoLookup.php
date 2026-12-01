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

use vyiiw\geo\Model\City;
use vyiiw\geo\Model\Country;
use vyiiw\geo\Model\House;
use vyiiw\geo\Model\Region;
use vyiiw\geo\Model\Street;
use Yii;
use yii\caching\TagDependency;

/**
 * Поиск записи справочника по идентификатору **или** названию.
 *
 * В старом модуле это был `api/Geo.php`: `Geo::country($idOrName)`,
 * `Geo::city($idOrName)` и т. д. — единая точка, где можно спросить
 * «дай мне Россию» или «дай мне город с id 11», не зная заранее, что
 * именно пришло из формы или из URL. В `LocalityResolver` был только
 * поиск по названию (`searchLocal`), и вызывающему коду приходилось
 * самому разбирать, число это или нет.
 *
 * Отличия от старого:
 *
 *  - старый `findCity()` искал по `['like', 'name_ru', $id_name]` и на
 *    строку «1» возвращал первый попавшийся город, в названии которого
 *    есть «1»; здесь числовой вход — это **только** первичный ключ;
 *  - поиск по названию идёт через `whereTerm()`, то есть понимает
 *    латиницу, синонимы и регистронезависимость;
 *  - `api_address()` старого модуля падал на `$street_number` (опечатка
 *    в имени переменной: `$number` присвоена, `$street_number`
 *    проверяется) и вообще не работал. Здесь `addressOf()` собран на
 *    существующих `getFullName()`.
 *
 *     $geo = new GeoLookup();
 *     $geo->country('Россия');       // Country|null
 *     $geo->country('RU');           // по коду ISO тоже
 *     $geo->city(11);                // City|null
 *     $geo->city('Екатеринбург');
 *     $geo->addressOf($place);       // «Россия, Свердловская область, …»
 */
class GeoLookup
{
    /**
     * Сколько живёт запись в кэше поиска по названию.
     *
     * @var int
     */
    public $cacheDuration = 600;

    /**
     * Страна по id, ISO-коду или названию.
     *
     * @param int|string|null $idOrName
     *
     * @return Country|null
     */
    public function country($idOrName)
    {
        if ($this->isKey($idOrName)) {
            return Country::find()->active()->andWhere(['id' => (int) $idOrName])->one();
        }

        $name = $this->name($idOrName);

        if ($name === null) {
            return null;
        }

        // код страны — латиница из двух-трёх букв: «RU», «ESP»
        if (preg_match('/^[A-Za-z]{2,3}$/', $name) === 1) {
            $country = Country::find()->active()->whereCode(strtoupper($name))->one();

            if ($country !== null) {
                return $country;
            }
        }

        return $this->cached('country', $name, function () use ($name) {
            return Country::find()->active()->whereTerm($name)->ordered()->one();
        });
    }

    /**
     * Регион по id или названию.
     *
     * @param int|string|null $idOrName
     * @param int|null        $countryId сузить до страны
     *
     * @return Region|null
     */
    public function region($idOrName, $countryId = null)
    {
        if ($this->isKey($idOrName)) {
            return Region::find()->active()->andWhere(['id' => (int) $idOrName])->one();
        }

        $name = $this->name($idOrName);

        if ($name === null) {
            return null;
        }

        return $this->cached('region:' . (int) $countryId, $name, function () use ($name, $countryId) {
            $query = Region::find()->active()->whereTerm($name)->ordered();

            if ($countryId !== null) {
                $query->whereCountry((int) $countryId);
            }

            return $query->one();
        });
    }

    /**
     * Город по id или названию.
     *
     * @param int|string|null $idOrName
     * @param int|null        $regionId  сузить до региона
     * @param int|null        $countryId сузить до страны
     *
     * @return City|null
     */
    public function city($idOrName, $regionId = null, $countryId = null)
    {
        if ($this->isKey($idOrName)) {
            return City::find()->active()->andWhere(['id' => (int) $idOrName])->one();
        }

        $name = $this->name($idOrName);

        if ($name === null) {
            return null;
        }

        $context = (int) $regionId . ':' . (int) $countryId;

        return $this->cached('city:' . $context, $name, function () use ($name, $regionId, $countryId) {
            $query = City::find()->active()->roots()->whereTerm($name)->ordered();

            if ($regionId !== null) {
                $query->whereRegion((int) $regionId);
            } elseif ($countryId !== null) {
                $query->whereCountry((int) $countryId);
            }

            return $query->one();
        });
    }

    /**
     * Улица по id или названию.
     *
     * @param int|string|null $idOrName
     * @param int|null        $cityId    обязателен для поиска по названию
     *
     * @return Street|null
     */
    public function street($idOrName, $cityId = null)
    {
        if ($this->isKey($idOrName)) {
            return Street::find()->active()->andWhere(['id' => (int) $idOrName])->one();
        }

        $name = $this->name($idOrName);

        if ($name === null) {
            return null;
        }

        return $this->cached('street:' . (int) $cityId, $name, function () use ($name, $cityId) {
            $query = Street::find()->active()->whereTerm($name)->ordered();

            if ($cityId !== null) {
                $query->whereCity((int) $cityId);
            }

            return $query->one();
        });
    }

    /**
     * Дом по id или номеру.
     *
     * @param int|string|null $idOrNumber
     * @param int|null        $streetId
     *
     * @return House|null
     */
    public function house($idOrNumber, $streetId = null)
    {
        // у дома «1» — это номер, а не ключ: числовые строки здесь
        // всегда номер, id передаётся целым числом
        if (is_int($idOrNumber) && $idOrNumber > 0) {
            return House::find()->active()->andWhere(['id' => $idOrNumber])->one();
        }

        $number = $this->name($idOrNumber);

        if ($number === null) {
            return null;
        }

        $query = House::find()->active()->whereNumber($number);

        if ($streetId !== null) {
            $query->whereStreet((int) $streetId);
        }

        return $query->one();
    }

    /**
     * Один вызов на уровень: возвращает объект того типа, что нужен.
     *
     * @param string          $level country|region|city|street|house
     * @param int|string|null $idOrName
     * @param array           $context `country`, `region`, `city`, `street`
     *
     * @return Country|Region|City|Street|House|null
     */
    public function byLevel($level, $idOrName, array $context = [])
    {
        switch (strtolower((string) $level)) {
            case 'country':
                return $this->country($idOrName);

            case 'region':
                return $this->region($idOrName, $context['country'] ?? null);

            case 'city':
                return $this->city(
                    $idOrName,
                    $context['region'] ?? null,
                    $context['country'] ?? null
                );

            case 'street':
                return $this->street($idOrName, $context['city'] ?? null);

            case 'house':
                return $this->house($idOrName, $context['street'] ?? null);

            default:
                return null;
        }
    }

    /**
     * Адрес одной строкой по записи `Place`.
     *
     * В старом модуле `api_address()` собирал строку вручную и падал на
     * доме. Здесь берётся `getFullName()` модели города, а остальное
     * добавляется только если уровня нет в нём.
     *
     * @param \vyiiw\geo\Model\Place $place
     *
     * @return string
     */
    public function addressOf($place)
    {
        if ($place === null) {
            return '';
        }

        $parts = [];

        if ($place->country_id !== null && ($country = $this->country($place->country_id)) !== null) {
            $parts[] = $country->getDisplayName();
        }

        if ($place->region_id !== null && ($region = $this->region($place->region_id)) !== null) {
            $parts[] = $region->getDisplayName();
        }

        if ($place->city_id !== null && ($city = $this->city($place->city_id)) !== null) {
            $parts[] = $city->getDisplayName();
        }

        if ($place->street_id !== null && ($street = $this->street($place->street_id)) !== null) {
            $parts[] = $street->getDisplayName();
        }

        if ($place->house_id !== null && ($house = $this->house($place->house_id)) !== null) {
            $parts[] = trim((string) $house->number);
        }

        // если справочник пуст, но у записи есть текст — он и есть адрес
        if ($parts === [] && trim((string) $place->title) !== '') {
            return trim((string) $place->title);
        }

        return implode(', ', $parts);
    }

    /**
     * Число — это ключ, а не название.
     *
     * @param mixed $value
     *
     * @return bool
     */
    protected function isKey($value)
    {
        if (is_int($value)) {
            return $value > 0;
        }

        return is_string($value) && $value !== '' && ctype_digit($value) && (int) $value > 0;
    }

    /**
     * Привести название к строке или вернуть null для пустого входа.
     *
     * @param mixed $value
     *
     * @return string|null
     */
    protected function name($value)
    {
        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /**
     * Поиск по названию — с кэшем и сбросом по тегу справочника.
     *
     * Один и тот же город спрашивают на каждой странице («Екатеринбург»
     * в шапке, в футере, в фильтре), а `LIKE` по трём вариантам
     * транслитерации небесплатен.
     *
     * @param string   $scope
     * @param string   $name
     * @param callable $callback
     *
     * @return mixed
     */
    protected function cached($scope, $name, callable $callback)
    {
        $cache = Yii::$app->getCache();

        if ($cache === null || $this->cacheDuration <= 0) {
            return $callback();
        }

        $key = ['geo-lookup', $scope, mb_strtolower($name, 'UTF-8')];

        $value = $cache->get($key);

        if ($value === false) {
            $value = $callback();

            // «не найдено» не кэшируем: запись могли завести минуту назад
            // импортом, и до истечения срока поиск продолжал бы врать
            if ($value !== null) {
                $cache->set($key, $value, $this->cacheDuration, new TagDependency(['tags' => ['geo']]));
            }
        }

        return $value;
    }
}
