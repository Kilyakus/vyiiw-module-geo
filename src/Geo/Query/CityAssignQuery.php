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
 * Выборка привязок объектов к городам.
 */
class CityAssignQuery extends GeoQuery
{
    /**
     * Привязки объекта.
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
     * Привязки всех объектов данного типа в городе.
     *
     * @param int    $cityId
     * @param string $ownerType
     *
     * @return $this
     */
    public function inCity($cityId, $ownerType = null)
    {
        $this->andWhere(['city_id' => (int) $cityId]);

        if ($ownerType !== null) {
            $this->andWhere(['owner_type' => $ownerType]);
        }

        return $this;
    }

    /**
     * Идентификаторы объектов в городе.
     *
     * @param int    $cityId
     * @param string $ownerType
     *
     * @return int[]
     */
    public function ownerIds($cityId, $ownerType)
    {
        return array_map('intval', $this
            ->inCity($cityId, $ownerType)
            ->select('owner_id')
            ->column());
    }
}
