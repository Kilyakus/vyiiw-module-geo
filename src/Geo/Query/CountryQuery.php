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

use vyiiw\geo\Helper\Transliterator;
/**
 * Запрос по странам.
 */
class CountryQuery extends GeoQuery
{
    /**
     * Поиск по ISO-коду.
     *
     * @param string $code
     *
     * @return $this
     */
    public function whereCode($code)
    {
        return $this->andWhere(['code' => strtoupper(trim((string) $code))]);
    }

    /**
     * Поиск по названию или коду — для поля автодополнения.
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
            ['like', 'name_en', $term],
            ['code' => strtoupper($term)],
        ];

        // латиница: «Russia» должно находить «Россия» без name_en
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
