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

use vyiiw\geo\Model\Alias as Aliases;
use vyiiw\geo\Helper\Transliterator;
use yii\db\Expression;

/**
 * Запрос по городам.
 */
class CityQuery extends GeoQuery
{
    /**
     * Города страны.
     *
     * @param int $countryId
     *
     * @return $this
     */
    public function whereCountry($countryId)
    {
        return $this->andWhere(['country_id' => (int) $countryId]);
    }

    /**
     * Города региона.
     *
     * @param int $regionId
     *
     * @return $this
     */
    public function whereRegion($regionId)
    {
        return $this->andWhere(['region_id' => (int) $regionId]);
    }

    /**
     * Только корни дерева (сами города, не их районы).
     *
     * @return $this
     */
    public function roots()
    {
        return $this->andWhere(['depth' => 0]);
    }

    /**
     * Поиск по названию/английскому названию.
     *
     * @param string $term
     *
     * @return $this
     */
    public function whereTerm($term)
    {
        $term = trim((string) $term);

        $or = [
            'or',
            ['like', 'name', $term],
            // перевод на любой язык: русское название живёт в geo_alias,
            // а не в системной колонке `name`
            $this->translatedNameCondition($term, Aliases::ENTITY_CITY),
        ];

        // «Nizhnevartovsk» и «Nizhnevartovskiy» находят «Нижневартовск»,
        // даже если name_en пустой: латинская форма получается из русской
        // детерминированно, руками её никто не заводит.
        // «Yekaterinburg», «Alexandr», «Shcholkovo» — другие привычные
        // написания той же русской строки
        if (Transliterator::isLatin($term)) {
            foreach (Transliterator::variants($term) as $variant) {
                $or[] = ['like', 'name', $variant];
            }
        }

        return $this->andWhere($or);
    }

    /**
     * Ближайшие города.
     *
     * Формула гаверсинуса — правильная, в отличие от оригинала, где
     * `substr($latitude, 0, 4)` обрезал координату до 4 символов и поиск
     * шёл по префиксу строки. Здесь расстояние считается честно и
     * сортировка идёт по нему.
     *
     * @param float    $latitude
     * @param float    $longitude
     * @param int      $radiusKm
     * @param int|null $limit
     *
     * @return $this
     */
    public function nearby($latitude, $longitude, $radiusKm = 50, $limit = null)
    {
        $lat = (float) $latitude;
        $lng = (float) $longitude;
        $radiusKm = max(1, (int) $radiusKm);

        // 6371 — средний радиус Земли в километрах
        $distance = new Expression(
            '(6371 * ACOS(LEAST(1.0, COS(RADIANS(:lat)) * COS(RADIANS(latitude)) * COS(RADIANS(longitude) - RADIANS(:lng)) + SIN(RADIANS(:lat)) * SIN(RADIANS(latitude)))))',
            [':lat' => $lat, ':lng' => $lng]
        );

        $this->select(['*', 'distance' => $distance]);
        $this->andWhere(['not', ['latitude' => null]]);
        $this->andWhere(['not', ['longitude' => null]]);
        $this->having(new Expression('distance <= ' . $radiusKm));
        $this->orderBy(['distance' => SORT_ASC]);

        if ($limit !== null) {
            $this->limit((int) $limit);
        }

        return $this;
    }

    /**
     * Поиск ближайшего города к точке (для «определить по координатам»).
     *
     * @param float $latitude
     * @param float $longitude
     * @param int   $radiusKm
     *
     * @return \vyiiw\geo\Model\City|null
     */
    public function nearest($latitude, $longitude, $radiusKm = 100)
    {
        return $this->nearby($latitude, $longitude, $radiusKm, 1)->one();
    }
}
