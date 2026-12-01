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

use vyiiw\geo\Model\GeoModel;
use yii\db\Expression;

/**
 * Выборка синонимов.
 */
class AliasQuery extends GeoQuery
{
    /**
     * Синонимы объекта.
     *
     * @param string $entity
     * @param int    $entityId
     *
     * @return $this
     */
    public function forEntity($entity, $entityId)
    {
        return $this->andWhere(['entity' => $entity, 'entity_id' => (int) $entityId]);
    }

    /**
     * Синонимы, подходящие под введённое значение.
     *
     * Сравнение идёт по нормализованной колонке, поэтому «Королёв»,
     * «королев» и «КОРОЛЕВ» находят одно и то же, а регистронезависимость
     * не зависит от настроек сопоставления базы.
     *
     * @param string $name
     * @param string|null $entity
     *
     * @return $this
     */
    public function matching($name, $entity = null)
    {
        $normalized = GeoModel::normalize($name);

        if ($normalized === '') {
            return $this->andWhere('1=0');
        }

        if ($entity !== null) {
            $this->andWhere(['entity' => $entity]);
        }

        // Точное совпадение, префикс и подстрока — разные по качеству
        // ответы. Раньше все три приходили одним `LIKE` вперемешку, и
        // запрос «Мир» мог вернуть «Новый Мир», «Мирный» и «Мир» в
        // порядке вставки в таблицу. Здесь — сначала точное, и это
        // задаётся выражением ранга, а не порядком строк в IN.
        $this->andWhere([
            'or',
            ['name_normalized' => $normalized],
            ['like', 'name_normalized', $normalized . '%', false],
            ['like', 'name_normalized', $normalized],
        ]);

        return $this->orderBy($this->rankExpression($normalized));
    }

    /**
     * Сортировка «точное → с начала → внутри».
     *
     * Выражение живёт **внутри ORDER BY**, а не отдельной колонкой
     * `alias_rank`: вызывающий код часто переписывает `select()`
     * (` ->select('entity_id')` в `aliasesFor()`), и добавленная в
     * SELECT колонка исчезала вместе с ним — запрос падал на
     * «Unknown column 'alias_rank' in 'ORDER BY'».
     *
     * @param string $normalized уже нормализованная строка
     *
     * @return array
     */
    protected function rankExpression($normalized)
    {
        // значения экранируются драйвером: в ORDER BY именованные
        // параметры Yii не связывает, а подставлять строку в SQL сырой
        // нельзя — это дыра
        $db = $this->modelClass::getDb();

        return new Expression(
            'CASE WHEN [[name_normalized]] = :alias_exact THEN 0 '
            . 'WHEN [[name_normalized]] LIKE :alias_prefix THEN 1 ELSE 2 END, [[id]] ASC',
            [
                ':alias_exact' => $normalized,
                ':alias_prefix' => $normalized . '%',
            ]
        );
    }

    /**
     * Синонимы, начинающиеся с введённого — для автодополнения.
     *
     * @param string      $name
     * @param string|null $entity
     *
     * @return $this
     */
    public function startingWith($name, $entity = null)
    {
        $normalized = GeoModel::normalize($name);

        if ($normalized === '') {
            return $this->andWhere('1=0');
        }

        if ($entity !== null) {
            $this->andWhere(['entity' => $entity]);
        }

        return $this->andWhere(['like', 'name_normalized', $normalized . '%', false]);
    }

    /**
     * Группированный список «entity => [entity_id, ...]» по строке.
     *
     * Нужен автодополнению: одним запросом узнать, к каким объектам
     * относится введённое слово, вместо цикла `foreach` по всем уровням.
     *
     * @param string $name
     *
     * @return array<string, int[]>
     */
    public function matchMap($name)
    {
        $rows = $this->matching($name)->select(['entity', 'entity_id'])->asArray()->all();
        $map = [];

        foreach ($rows as $row) {
            $map[$row['entity']][] = (int) $row['entity_id'];
        }

        return $map;
    }
}
