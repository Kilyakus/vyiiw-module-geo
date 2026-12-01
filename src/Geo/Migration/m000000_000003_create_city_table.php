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
 * Населённые пункты и их части.
 *
 * Дерево через nested sets (поля tree/lft/rgt/depth) — как в оригинале:
 * город может содержать районы, район — микрорайоны. Улицы и дома
 * привязаны к городу/району отдельными таблицами.
 *
 * Вложенность нужна не всегда: если у города нет частей, lft=1, rgt=2,
 * depth=0 — это лист дерева.
 */
class m000000_000003_create_city_table extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $this->createTable(
            TableNameHelper::quoted(TableNameHelper::CITY),
            [
                'id' => $this->primaryKey(),
                'country_id' => $this->integer()->notNull(),
                // у города регион может отсутствовать (небольшие страны, города-государства)
                'region_id' => $this->integer(),
                // nested sets
                'tree' => $this->integer()->notNull()->defaultValue(1),
                'lft' => $this->integer()->notNull(),
                'rgt' => $this->integer()->notNull(),
                'depth' => $this->integer()->notNull()->defaultValue(0),
                'name' => $this->string(255)->notNull(),
                'name_en' => $this->string(255),
                // city | town | village | hamlet | district | locality | other
                'type' => $this->string(32)->notNull()->defaultValue('city'),
                'postal_code' => $this->string(16),
                // ВНИМАНИЕ: decimal, а не string — по ним идёт поиск «рядом»
                // и сравнение с допуском, строковое сравнение тут бесполезно
                'latitude' => $this->decimal(10, 7),
                'longitude' => $this->decimal(10, 7),
                'timezone' => $this->string(64),
                // население — для сортировки подсказок: крупные города выше
                'population' => $this->integer(),
                'is_active' => $this->boolean()->notNull()->defaultValue(true),
                'sort_order' => $this->integer()->notNull()->defaultValue(0),
                'created_at' => $this->integer()->notNull(),
                'updated_at' => $this->integer()->notNull(),
            ],
            MigrationHelper::resolveTableOptions($this->db->driverName)
        );

        $table = TableNameHelper::quoted(TableNameHelper::CITY);
        $country = TableNameHelper::quoted(TableNameHelper::COUNTRY);
        $region = TableNameHelper::quoted(TableNameHelper::REGION);

        $this->createIndex(
            MigrationHelper::constraintName('geo_city_country_idx'),
            $table,
            ['country_id', 'name']
        );
        $this->createIndex(
            MigrationHelper::constraintName('geo_city_region_idx'),
            $table,
            ['region_id', 'name']
        );
        $this->createIndex(
            MigrationHelper::constraintName('geo_city_name_idx'),
            $table,
            'name'
        );
        $this->createIndex(
            MigrationHelper::constraintName('geo_city_tree_idx'),
            $table,
            ['tree', 'lft', 'rgt']
        );
        $this->createIndex(
            MigrationHelper::constraintName('geo_city_active_idx'),
            $table,
            'is_active'
        );

        $this->addForeignKey(
            MigrationHelper::constraintName('fk_geo_city_country'),
            $table,
            'country_id',
            $country,
            'id',
            'CASCADE',
            MigrationHelper::restrictRule($this->db->driverName)
        );
        $this->addForeignKey(
            MigrationHelper::constraintName('fk_geo_city_region'),
            $table,
            'region_id',
            $region,
            'id',
            'SET NULL',
            MigrationHelper::restrictRule($this->db->driverName)
        );
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $this->dropTable(TableNameHelper::quoted(TableNameHelper::CITY));
    }
}
