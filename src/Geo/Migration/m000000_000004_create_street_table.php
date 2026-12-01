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
 * Улицы.
 *
 * Привязаны к городу (или его части — тогда city_id указывает на район),
 * но не к стране/региону: они достаются через город. Дублировать
 * country_id/region_id в улице — это то, от чего мы уходим.
 */
class m000000_000004_create_street_table extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $this->createTable(
            TableNameHelper::quoted(TableNameHelper::STREET),
            [
                'id' => $this->primaryKey(),
                'city_id' => $this->integer()->notNull(),
                'name' => $this->string(255)->notNull(),
                'name_en' => $this->string(255),
                // street | avenue | boulevard | lane | square | highway | other
                'type' => $this->string(32)->notNull()->defaultValue('street'),
                'postal_code' => $this->string(16),
                'is_active' => $this->boolean()->notNull()->defaultValue(true),
                'created_at' => $this->integer()->notNull(),
                'updated_at' => $this->integer()->notNull(),
            ],
            MigrationHelper::resolveTableOptions($this->db->driverName)
        );

        $table = TableNameHelper::quoted(TableNameHelper::STREET);
        $city = TableNameHelper::quoted(TableNameHelper::CITY);

        $this->createIndex(
            MigrationHelper::constraintName('geo_street_city_idx'),
            $table,
            ['city_id', 'name']
        );
        $this->createIndex(
            MigrationHelper::constraintName('geo_street_name_idx'),
            $table,
            'name'
        );

        $this->addForeignKey(
            MigrationHelper::constraintName('fk_geo_street_city'),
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
        $this->dropTable(TableNameHelper::quoted(TableNameHelper::STREET));
    }
}
