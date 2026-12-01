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
        return $this->andWhere([
            'or',
            ['like', 'name', trim((string) $term)],
            ['like', 'name_en', trim((string) $term)],
            ['code' => strtoupper(trim((string) $term))],
        ]);
    }
}
