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
 * Запрос по домам.
 */
class HouseQuery extends GeoQuery
{
    /**
     * @param int $streetId
     *
     * @return $this
     */
    public function whereStreet($streetId)
    {
        return $this->andWhere(['street_id' => (int) $streetId]);
    }

    /**
     * @param string $number
     *
     * @return $this
     */
    public function whereNumber($number)
    {
        return $this->andWhere(['number' => trim((string) $number)]);
    }

    /**
     * @param string $term
     *
     * @return $this
     */
    public function whereTerm($term)
    {
        return $this->andWhere(['like', 'number', trim((string) $term)]);
    }
}
