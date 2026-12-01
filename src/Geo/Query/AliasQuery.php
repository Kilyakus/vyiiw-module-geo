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

        return $this->andWhere(['like', 'name_normalized', $normalized]);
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
