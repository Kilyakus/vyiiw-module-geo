<?php

/*
 * This file is part of the kilyakus/vyiiw-module-geo project.
 *
 * (c) Kilyakus <https://github.com/Kilyakus>
 *
 * For the full copyright and license information, please view
 * the LICENSE.md file that was distributed with this source code.
 */

namespace vyiiw\geo\Migration;

use vyiiw\geo\Helper\MigrationHelper;
use vyiiw\geo\Helper\TableNameHelper;
use yii\db\Migration;

/**
 * Привязка «объект ↔ город» для сторонних модулей.
 *
 * Замена `maps_city_assign`, но с нормальным ключом: в оригинале было
 * `class` (строка с именем класса), `item_id`, `map_id` — и запросы
 * строились как `['like', 'map_id', $id]`, то есть сравнение числа через LIKE.
 *
 * Здесь: владелец задаётся парой `owner_type` + `owner_id`, город — ссылкой
 * на geo_city с внешним ключом и каскадом.
 */
class m000000_000008_create_city_assign_table extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $this->createTable(
            TableNameHelper::quoted(TableNameHelper::CITY_ASSIGN),
            [
                'id' => $this->primaryKey(),
                'city_id' => $this->integer()->notNull(),
                'owner_type' => $this->string(64)->notNull(),
                'owner_id' => $this->integer()->notNull(),
                'created_at' => $this->integer()->notNull(),
            ],
            MigrationHelper::resolveTableOptions($this->db->driverName)
        );

        $table = TableNameHelper::quoted(TableNameHelper::CITY_ASSIGN);
        $city = TableNameHelper::quoted(TableNameHelper::CITY);

        $this->createIndex(
            MigrationHelper::constraintName('geo_city_assign_owner_idx'),
            $table,
            ['owner_type', 'owner_id']
        );
        $this->createIndex(
            MigrationHelper::constraintName('geo_city_assign_city_idx'),
            $table,
            'city_id'
        );
        $this->createIndex(
            MigrationHelper::constraintName('geo_city_assign_unique_idx'),
            $table,
            ['city_id', 'owner_type', 'owner_id'],
            true
        );

        $this->addForeignKey(
            MigrationHelper::constraintName('fk_geo_city_assign_city'),
            $table,
            'city_id',
            $city,
            'id',
            'CASCADE',
            MigrationHelper::restrictRule($this->db->driverName)
        );
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $this->dropTable(TableNameHelper::quoted(TableNameHelper::CITY_ASSIGN));
    }
}
