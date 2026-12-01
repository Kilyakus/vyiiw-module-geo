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

use yii\db\ActiveQuery;

/**
 * Общие методы выборки для всех гео-сущностей.
 *
 * Обратите внимание: методы работают без квалификатора таблицы — это
 * безопасно, потому что каждый запрос начинается с одной таблицы и
 * условия не пересекаются с присоединёнными. Квалификатор понадобился бы
 * только в JOIN'ах, а там он пишется явно.
 */
class GeoQuery extends ActiveQuery
{
    /**
     * Только активные записи.
     *
     * @param bool $state
     *
     * @return $this
     */
    public function active($state = true)
    {
        return $this->andWhere(['is_active' => (bool) $state]);
    }

    /**
     * Поиск по названию.
     *
     * @param string $name
     *
     * @return $this
     */
    public function whereName($name)
    {
        $name = trim((string) $name);

        if ($name === '') {
            // «пустой поиск» не должен возвращать всю таблицу
            return $this->andWhere('1=0');
        }

        return $this->andWhere(['like', 'name', $name]);
    }

    /**
     * Сортировка «как в списках»: сначала sort_order, потом название.
     *
     * @return $this
     */
    public function ordered()
    {
        // `sort_order` есть у стран, регионов и городов, но не у улиц
        // и домов: сортировка по несуществующей колонке — это SQL-ошибка
        // «Unknown column», а не «просто другой порядок».
        /** @var \yii\db\ActiveRecord $class */
        $class = $this->modelClass;
        $columns = $class::getDb()->getTableSchema($class::tableName(), true)->columnNames;

        if (in_array('sort_order', $columns, true)) {
            return $this->orderBy(['sort_order' => SORT_ASC, 'name' => SORT_ASC]);
        }

        if (in_array('name', $columns, true)) {
            return $this->orderBy(['name' => SORT_ASC]);
        }

        return $this->orderBy(['id' => SORT_ASC]);
    }
}
