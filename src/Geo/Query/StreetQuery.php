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
 * Запрос по улицам.
 */
class StreetQuery extends GeoQuery
{
    /**
     * @param int $cityId
     *
     * @return $this
     */
    public function whereCity($cityId)
    {
        return $this->andWhere(['city_id' => (int) $cityId]);
    }

    /**
     * @param string $term
     *
     * @return $this
     */
    public function whereTerm($term)
    {
        $term = trim((string) $term);

        return $this->andWhere([
            'or',
            ['like', 'name', $term],
            ['like', 'name_en', $term],
        ]);
    }
}
