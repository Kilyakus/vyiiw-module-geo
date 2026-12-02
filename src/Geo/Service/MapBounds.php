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
use vyiiw\geo\Data\Continents;
use vyiiw\geo\Helper\TableNameHelper;
use vyiiw\geo\Model\City;
use vyiiw\geo\Model\Country;
use vyiiw\geo\Model\GeoModel;
use vyiiw\geo\Model\Region;
use Yii;
use yii\db\Connection;
use yii\db\Query;

/**
 * Границы объекта для кадра карты.
 *
 * ---------------------------------------------------------------------------
 * Задача
 * ---------------------------------------------------------------------------
 * Когда администратор открывает форму Африки, на карте должна быть вся
 * Африка. То же для страны, региона и города. У формы есть три источника
 * рамки, они пробуются по порядку:
 *
 *  1. **статические границы** — у континента ([[Continents::bounds()]]).
 *     Их не надо ни у кого спрашивать, они в поставке;
 *  2. **OpenStreetMap** — `boundingbox` из ответа Nominatim по названию
 *     и коду. Ответ кладётся в `geo_map_bounds` и живёт полгода: у
 *     Nominatim жёсткий лимит запросов, а границы стран не меняются
 *     годами;
 *  3. **вложенные записи** — если сервис недоступен или выключен,
 *     считаем рамку по координатам того, что уже заведено: страны
 *     континента, регионы страны, города региона. Это грубее, но
 *     работает без сети;
 *  4. **точка записи** — когда нет ничего; карта ставит маркер и
 *     крупный зум.
 *
 * ---------------------------------------------------------------------------
 * Почему не колонки у записи
 * ---------------------------------------------------------------------------
 * Рамка нужна всем уровням, а у континента таблицы нет вовсе. Одна
 * служебная таблица `geo_map_bounds` обслуживает все шесть уровней;
 * ключ — пара «уровень + ссылка», где ссылка — id записи или код.
 *
 * @see \vyiiw\geo\Widget\GeoMap
 * @see \vyiiw\geo\Migration\m000000_000013_create_map_bounds_table
 */
final class MapBounds
{
    /** @var int сколько секунд хранить ответ OSM (полгода) */
    public const TTL = 15552000;

    /**
     * Рамка записи.
     *
     * @param string $level `continent`, `country`, `region`, `city`,
     *                      `street`, `house`
     * @param mixed  $record запись модели или код континента
     *
     * @return array{0: float, 1: float, 2: float, 3: float}|null
     *         `[юг, запад, север, восток]`
     */
    public static function forRecord($level, $record)
    {
        if ($level === 'continent') {
            return self::forContinent(is_string($record) ? $record : null);
        }

        if ($record === null || !$record instanceof GeoModel) {
            return null;
        }

        $ref = (string) $record->getPrimaryKey();

        if ($ref === '') {
            return null;
        }

        // 1. кэш
        $cached = self::cached($level, $ref);

        if ($cached !== null) {
            return $cached;
        }

        // 2. OpenStreetMap
        $bounds = self::fromOsm($level, $record);

        if ($bounds !== null) {
            self::store($level, $ref, $bounds, 'osm');

            return $bounds;
        }

        // 3. вложенные записи
        $bounds = self::fromChildren($level, $record);

        if ($bounds !== null) {
            // кэшируем и это: вложенность меняется редко, а запрос
            // по всей стране на каждое открытие формы — расточительно
            self::store($level, $ref, $bounds, 'children');

            return $bounds;
        }

        return null;
    }

    /**
     * Рамка континента.
     *
     * Своих строк в `geo_map_bounds` у континента нет: границы заданы в
     * справочнике. Если их нет — считаем по странам континента.
     *
     * @param string|null $code
     *
     * @return array{0: float, 1: float, 2: float, 3: float}|null
     */
    public static function forContinent($code)
    {
        if ($code === null || $code === '') {
            return null;
        }

        $code = strtoupper(trim((string) $code));

        $bounds = Continents::bounds($code);

        if ($bounds !== null) {
            return $bounds;
        }

        return self::fromCoordinates(Country::find()->where(['continent' => $code]));
    }

    /**
     * Сохранённая рамка, если она ещё годна.
     *
     * @param string $level
     * @param string $ref
     *
     * @return array{0: float, 1: float, 2: float, 3: float}|null
     */
    protected static function cached($level, $ref)
    {
        try {
            $row = (new Query())
                ->from(self::db()->quoteTableName(TableNameHelper::MAP_BOUNDS))
                ->where(['level' => $level, 'ref' => $ref])
                ->andWhere(['>', 'expires_at', time()])
                ->one(self::db());
        } catch (\Throwable $e) {
            // таблицы может не быть, пока не прогнаны миграции: карта
            // должна открыться и без кэша, а не упасть
            return null;
        }

        if ($row === false || $row === null) {
            return null;
        }

        return [
            (float) $row['south'],
            (float) $row['west'],
            (float) $row['north'],
            (float) $row['east'],
        ];
    }

    /**
     * Записать рамку в кэш.
     *
     * @param string $level
     * @param string $ref
     * @param array  $bounds
     * @param string $source `osm` или `children`
     *
     * @return void
     */
    protected static function store($level, $ref, array $bounds, $source)
    {
        try {
            $db = self::db();
            $table = TableNameHelper::quoted(TableNameHelper::MAP_BOUNDS);

            $exists = (new Query())
                ->from($db->quoteTableName(TableNameHelper::MAP_BOUNDS))
                ->where(['level' => $level, 'ref' => $ref])
                ->exists($db);

            $data = [
                'south' => $bounds[0],
                'west' => $bounds[1],
                'north' => $bounds[2],
                'east' => $bounds[3],
                'source' => $source,
                'created_at' => time(),
                'expires_at' => time() + self::TTL,
            ];

            if ($exists) {
                $db->createCommand()->update($table, $data, [
                    'level' => $level,
                    'ref' => $ref,
                ])->execute();

                return;
            }

            $db->createCommand()->insert($table, $data + [
                'level' => $level,
                'ref' => $ref,
            ])->execute();
        } catch (\Throwable $e) {
            // кэш — оптимизация: не смогли записать — не повод ломать
            // открытие формы
            Yii::warning('Cannot cache map bounds: ' . $e->getMessage(), __METHOD__);
        }
    }

    /**
     * Границы из OpenStreetMap.
     *
     * @param string   $level
     * @param GeoModel $record
     *
     * @return array{0: float, 1: float, 2: float, 3: float}|null
     */
    protected static function fromOsm($level, GeoModel $record)
    {
        $query = self::queryOf($level, $record);

        if ($query === '') {
            return null;
        }

        try {
            $geocoder = Yii::createObject(GeocoderInterface::class);
        } catch (\Throwable $e) {
            return null;
        }

        if (!$geocoder->isEnabled()) {
            return null;
        }

        $options = ['limit' => 1, 'level' => $level];

        $code = $record->hasAttribute('code') ? trim((string) $record->getAttribute('code')) : '';

        if ($level === 'country' && $code !== '' && preg_match('/^[A-Za-z]{2}$/', $code)) {
            $options['country'] = $code;
        }

        $found = $geocoder->geocode($query, $options);

        if ($found === [] || !$found[0] instanceof \vyiiw\geo\Dto\GeocodeResult) {
            return null;
        }

        return $found[0]->boundingBox;
    }

    /**
     * Запрос к геокодеру для уровня.
     *
     * @param string   $level
     * @param GeoModel $record
     *
     * @return string
     */
    protected static function queryOf($level, GeoModel $record)
    {
        $name = trim((string) $record->getAttribute('name'));

        if ($name === '') {
            return '';
        }

        switch ($level) {
            case 'country':
                return $name;
            case 'region':
                $country = $record->getAttribute('country_id') !== null
                    ? Country::findOne($record->getAttribute('country_id'))
                    : null;

                return $country !== null ? $name . ', ' . $country->name : $name;
            case 'city':
                $country = $record->getAttribute('country_id') !== null
                    ? Country::findOne($record->getAttribute('country_id'))
                    : null;

                return $country !== null ? $name . ', ' . $country->name : $name;
            default:
                return $name;
        }
    }

    /**
     * Рамка по координатам вложенных записей.
     *
     * @param string   $level
     * @param GeoModel $record
     *
     * @return array{0: float, 1: float, 2: float, 3: float}|null
     */
    protected static function fromChildren($level, GeoModel $record)
    {
        switch ($level) {
            case 'country':
                $query = Region::find()->where(['country_id' => $record->getPrimaryKey()]);

                return self::fromCoordinates($query);
            case 'region':
                $query = City::find()->where(['region_id' => $record->getPrimaryKey()]);

                return self::fromCoordinates($query);
            case 'city':
                // у городов координиты есть у самих записей, у улиц их нет
                return self::fromPoint($record);
            default:
                return self::fromPoint($record);
        }
    }

    /**
     * Прямоугольник по координатам записей.
     *
     * @param \yii\db\ActiveQuery $query
     *
     * @return array{0: float, 1: float, 2: float, 3: float}|null
     */
    protected static function fromCoordinates($query)
    {
        $table = $query->modelClass::tableName();

        if (!self::hasColumns($table, ['latitude', 'longitude'])) {
            return null;
        }

        /*
         * Условия берём из ActiveQuery как есть: `$query->where` — уже
         * готовый массив, а `andWhere(array)` добавляет его в `WHERE`.
         * Раньше сюда попадал сам объект условия Yii, и SQL получался
         * битым — «Array to string conversion» в недрах QB.
         */
        // `{{%…}}` разворачивается только в методах QueryBuilder, а
        // `Query::from()` подставляет строку как есть — нужно готовое имя
        $realTable = self::db()->quoteTableName($table);

        $bounds = (new Query())
            ->from($realTable)
            ->where(['not', ['latitude' => null]])
            ->andWhere(['not', ['longitude' => null]])
            ->andWhere($query->where === null || $query->where === [] ? [] : $query->where)
            ->select([
                'south' => 'MIN(latitude)',
                'west' => 'MIN(longitude)',
                'north' => 'MAX(latitude)',
                'east' => 'MAX(longitude)',
            ])
            ->one(self::db());

        if ($bounds === false || $bounds === null || $bounds['south'] === null) {
            return null;
        }

        $result = [
            (float) $bounds['south'],
            (float) $bounds['west'],
            (float) $bounds['north'],
            (float) $bounds['east'],
        ];

        // вырожденная рамка (единичная точка) — расширяем, иначе карта
        // не сможет подобрать зум и покажет город как планету
        return self::widen($result, 0.05);
    }

    /**
     * Рамка вокруг точки записи.
     *
     * @param GeoModel $record
     *
     * @return array{0: float, 1: float, 2: float, 3: float}|null
     */
    protected static function fromPoint(GeoModel $record)
    {
        if (!$record->hasAttribute('latitude') || !$record->hasAttribute('longitude')) {
            return null;
        }

        $latitude = $record->getAttribute('latitude');
        $longitude = $record->getAttribute('longitude');

        if ($latitude === null || $longitude === null || !is_numeric($latitude) || !is_numeric($longitude)) {
            return null;
        }

        $latitude = (float) $latitude;
        $longitude = (float) $longitude;

        $delta = 0.02;

        return [$latitude - $delta, $longitude - $delta, $latitude + $delta, $longitude + $delta];
    }

    /**
     * Расширить вырожденную рамку.
     *
     * @param array $bounds
     * @param float $min    минимальный размер стороны в градусах
     *
     * @return array{0: float, 1: float, 2: float, 3: float}
     */
    protected static function widen(array $bounds, $min)
    {
        [$south, $west, $north, $east] = $bounds;

        if ($north - $south < $min) {
            $center = ($north + $south) / 2;
            $south = $center - $min / 2;
            $north = $center + $min / 2;
        }

        if ($east - $west < $min) {
            $center = ($east + $west) / 2;
            $west = $center - $min / 2;
            $east = $center + $min / 2;
        }

        return [max(-90.0, $south), max(-180.0, $west), min(90.0, $north), min(180.0, $east)];
    }

    /**
     * Есть ли у таблицы такие колонки.
     *
     * @param string   $table
     * @param string[] $columns
     *
     * @return bool
     */
    protected static function hasColumns($table, array $columns)
    {
        try {
            $schema = self::db()->getTableSchema($table, true);
        } catch (\Throwable $e) {
            return false;
        }

        if ($schema === null) {
            return false;
        }

        foreach ($columns as $column) {
            if ($schema->getColumn($column) === null) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return Connection
     */
    protected static function db()
    {
        $module = Yii::$app->getModule('geo');

        if ($module !== null && method_exists($module, 'getDb')) {
            return $module->getDb();
        }

        return Yii::$app->getDb();
    }
}
