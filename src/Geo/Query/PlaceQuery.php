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

/**
 * Выборка точек на карте.
 */
class PlaceQuery extends GeoQuery
{
    /**
     * Точки конкретного объекта.
     *
     * @param string $ownerType
     * @param int    $ownerId
     *
     * @return $this
     */
    public function forOwner($ownerType, $ownerId)
    {
        return $this->andWhere(['owner_type' => $ownerType, 'owner_id' => (int) $ownerId]);
    }

    /**
     * Точки в городе.
     *
     * @param int $cityId
     *
     * @return $this
     */
    public function inCity($cityId)
    {
        return $this->andWhere(['city_id' => (int) $cityId]);
    }

    /**
     * Точки в прямоугольнике карты.
     *
     * Границы приходят от карты: `[[minLat, maxLat], [minLng, maxLng]]`.
     * Сравнение числовое — координаты хранятся как `decimal`, а не строкой
     * вроде «56.83» из `substr($value, 0, 4)`.
     *
     * @param float $minLat
     * @param float $maxLat
     * @param float $minLng
     * @param float $maxLng
     *
     * @return $this
     */
    public function withinBounds($minLat, $maxLat, $minLng, $maxLng)
    {
        return $this->andWhere(['and',
            ['>=', 'latitude', (float) $minLat],
            ['<=', 'latitude', (float) $maxLat],
            ['>=', 'longitude', (float) $minLng],
            ['<=', 'longitude', (float) $maxLng],
        ]);
    }

    /**
     * С подгруженными уровнями адреса — чтобы `getAddress()` не делал
     * по запросу на каждую строку списка.
     *
     * @return $this
     */
    public function withAddress()
    {
        return $this->with(['country', 'region', 'city', 'street', 'house']);
    }
}
