<?php

/*
 * This file is part of the kilyakus/vyiiw-module-geo project.
 *
 * (c) Kilyakus <https://github.com/Kilyakus>
 *
 * For the full copyright and license information, please view
 * the LICENSE.md file that was distributed with this source code.
 */

namespace vyiiw\geo\Query;

use vyiiw\geo\Model\City;
use vyiiw\geo\Model\Country;
use vyiiw\geo\Model\Place;
use vyiiw\geo\Model\Region;
use yii\db\ActiveQuery;

/**
 * Сколько объектов привязано к каждому гео-уровню.
 *
 * В старом `LocationsHelper::menuList()` на каждый пункт меню шёл
 * отдельный `Item::find()->where(...)->count()` — то есть страна с 80
 * регионами давала 80 запросов только чтобы нарисовать бейджи. Здесь
 * один запрос на уровень: `GROUP BY` по Geo-таблице.
 *
 * Привязка берётся из `Place` — пара `owner_type` + `owner_id` плюс
 * ссылка на уровень. Можно ограничить подсчёт одним типом владельца
 * (`owner_type`) и включить только активные точки.
 *
 * Пример:
 *
 *     $counts = Counts::forLevel('region', ['owner_type' => 'catalog_item']);
 *     // → [1 => 12, 5 => 3, 8 => 41]
 *
 *     $counts = Counts::forLevel('city', [], 'city_id');
 */
final class Counts
{
    /** @var array<string, string> уровень → колонка в geo_place */
    private const COLUMN = [
        'country' => 'country_id',
        'region' => 'region_id',
        'city' => 'city_id',
        'street' => 'street_id',
        'house' => 'house_id',
    ];

    /**
     * Подсчёт объектов по одному уровню.
     *
     * @param string $level       country | region | city | street | house
     * @param array  $conditions  owner_type, is_active, id (ограничить набор)
     *
     * @return array<int, int> id уровня → количество объектов
     */
    public static function forLevel($level, array $conditions = [])
    {
        $level = (string) $level;
        $column = self::COLUMN[$level] ?? null;

        if ($column === null) {
            return [];
        }

        $query = Place::find()
            ->select([$column . ' AS level_id', 'COUNT(*) AS total'])
            ->andWhere(['not', [$column => null]])
            ->groupBy($column);

        $query = self::applyConditions($query, $conditions);

        $out = [];

        foreach ($query->asArray()->all() as $row) {
            $out[(int) $row['level_id']] = (int) $row['total'];
        }

        return $out;
    }

    /**
     * Подсчёт сразу по нескольким уровням — одним запросом на уровень.
     *
     * @param string[] $levels
     * @param array    $conditions
     *
     * @return array<string, array<int, int>>
     */
    public static function forLevels(array $levels, array $conditions = [])
    {
        $out = [];

        foreach ($levels as $level) {
            $out[$level] = self::forLevel($level, $conditions);
        }

        return $out;
    }

    /**
     * Страны с числом объектов внутри — для первого уровня фильтра.
     *
     * @param array $conditions
     *
     * @return array<int, array{id: int, name: string, count: int}>
     */
    public static function countries(array $conditions = [])
    {
        return self::withNames(Country::class, 'country', $conditions);
    }

    /**
     * Регионы страны (или все, если страна не задана).
     *
     * @param int|null $countryId
     * @param array    $conditions
     *
     * @return array<int, array{id: int, name: string, count: int}>
     */
    public static function regions($countryId = null, array $conditions = [])
    {
        $query = Region::find()->orderBy(['name' => SORT_ASC]);

        if ($countryId !== null) {
            $query->andWhere(['country_id' => (int) $countryId]);
        }

        return self::attachCounts($query, 'region', $conditions);
    }

    /**
     * Города региона (или страны).
     *
     * @param int|null $regionId
     * @param int|null $countryId
     * @param array    $conditions
     *
     * @return array<int, array{id: int, name: string, count: int}>
     */
    public static function cities($regionId = null, $countryId = null, array $conditions = [])
    {
        $query = City::find()->orderBy(['name' => SORT_ASC]);

        if ($regionId !== null) {
            $query->andWhere(['region_id' => (int) $regionId]);
        } elseif ($countryId !== null) {
            $query->andWhere(['country_id' => (int) $countryId]);
        }

        return self::attachCounts($query, 'city', $conditions);
    }

    /**
     * Есть ли хоть один объект в каждом уровне: `[regionId => bool]`.
     *
     * Дешевле, чем считать точное число, когда нужно только скрыть
     * пустые пункты.
     *
     * @param string $level
     * @param array  $conditions
     *
     * @return array<int, bool>
     */
    public static function hasAny($level, array $conditions = [])
    {
        $out = [];

        foreach (self::forLevel($level, $conditions) as $id => $total) {
            $out[$id] = $total > 0;
        }

        return $out;
    }

    /**
     * {@inheritdoc}
     */
    private static function applyConditions(ActiveQuery $query, array $conditions)
    {
        if (!empty($conditions['owner_type'])) {
            $query->andWhere(['owner_type' => (string) $conditions['owner_type']]);
        }

        if (isset($conditions['is_active'])) {
            $query->andWhere(['is_active' => (bool) $conditions['is_active']]);
        }

        if (!empty($conditions['ids']) && is_array($conditions['ids'])) {
            $query->andWhere(['id' => array_map('intval', $conditions['ids'])]);
        }

        return $query;
    }

    /**
     * Список записей уровня вместе с числом объектов.
     *
     * @param string $modelClass
     * @param string $level
     * @param array  $conditions
     *
     * @return array<int, array{id: int, name: string, count: int}>
     */
    private static function withNames($modelClass, $level, array $conditions = [])
    {
        /** @var \vyiiw\geo\Model\GeoModel|\yii\db\ActiveQuery $query */
        $query = $modelClass::find()->orderBy(['name' => SORT_ASC]);

        return self::attachCounts($query, $level, $conditions);
    }

    /**
     * Дописать к каждой строке `count` из подсчёта.
     *
     * @param ActiveQuery $query
     * @param string      $level
     * @param array       $conditions
     *
     * @return array<int, array{id: int, name: string, count: int}>
     */
    private static function attachCounts($query, $level, array $conditions)
    {
        $counts = self::forLevel($level, $conditions);
        $out = [];

        foreach ($query->all() as $model) {
            $id = (int) $model->getPrimaryKey();

            $out[$id] = [
                'id' => $id,
                'name' => $model->getDisplayName(),
                'count' => $counts[$id] ?? 0,
            ];
        }

        // по убыванию числа объектов, при равенстве — по названию:
        // пустые пункты уезжают вниз, а не висят сверху
        uasort($out, function ($a, $b) {
            if ($a['count'] === $b['count']) {
                return strcmp($a['name'], $b['name']);
            }

            return $b['count'] <=> $a['count'];
        });

        return array_values($out);
    }
}
