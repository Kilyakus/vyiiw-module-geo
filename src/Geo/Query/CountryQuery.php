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
            // перевод на любой язык: русское название живёт в geo_alias,
            // а не в системной колонке `name`
            $this->translatedNameCondition($term, Aliases::ENTITY_COUNTRY),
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

    /**
     * Сортировка «точное совпадение → с начала → внутри названия».
     *
     * Без этого запрос `DE` отдавал «Бангладеш» первым: `LIKE '%de%'`
     * находит и его, и Германию, а порядок решала вставка в таблицу —
     * Бангладеш вставляется раньше. Пользователь ищет страну по коду и
     * получает не ту страну.
     *
     * Ранг считается выражением в ORDER BY (как в [[\vyiiw\geo\Query\AliasQuery::matching()]]):
     * 0 — код совпал или название целиком, 1 — название с этого места,
     * 2 — совпадение внутри названия.
     *
     * @param string $term
     *
     * @return $this
     */
    public function relevanceOrder($term)
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $this;
        }

        // `yii\db\Query` не знает getDb(): соединение берём у модели уровня
        $db = \vyiiw\geo\Model\Country::getDb();
        $exact = $db->quoteValue(mb_strtolower($term, 'UTF-8'));
        $prefix = $db->quoteValue(mb_strtolower($term, 'UTF-8') . '%');
        $code = $db->quoteValue(strtoupper($term));

        return $this->orderBy(new \yii\db\Expression(
            'CASE WHEN [[code]] = ' . $code
            . ' OR LOWER([[name]]) = ' . $exact
            . ' THEN 0'
            . ' WHEN LOWER([[name]]) LIKE ' . $prefix
            . ' THEN 1 ELSE 2 END, [[name]]'
        ));
    }
}
