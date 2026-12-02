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
/**
 * Запрос по регионам.
 */
class RegionQuery extends GeoQuery
{
    /**
     * Только регионы страны.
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
     * Только регионы верхнего уровня (у них нет родителя).
     *
     * @return $this
     */
    public function roots()
    {
        return $this->andWhere(['parent_id' => null]);
    }

    /**
     * Поиск по названию или ISO-коду.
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
            $this->translatedNameCondition($term, Aliases::ENTITY_REGION),
            ['like', 'code', strtoupper($term)],
        ];

        // «Yekaterinburg», «Alexandr», «Shcholkovo» — другие привычные
        // написания той же русской строки
        if (Transliterator::isLatin($term)) {
            foreach (Transliterator::variants($term) as $variant) {
                $or[] = ['like', 'name', $variant];
            }
        }

        return $this->andWhere($or);
    }
}
