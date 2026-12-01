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
 * Регионы (области, края, республики, штаты).
 *
 * level — необязательная вложенность: у региона может быть родительским
 * другой регион (округ → область). Подавляющее большинство регионов
 * плоские (`parent_id` = NULL), но структура позволяет и большее.
 */
class m000000_000002_create_region_table extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $this->createTable(
            TableNameHelper::quoted(TableNameHelper::REGION),
            [
                'id' => $this->primaryKey(),
                'country_id' => $this->integer()->notNull(),
                'parent_id' => $this->integer(),
                // ISO 3166-2: RU-SVE, RU-MOW
                'code' => $this->string(16),
                'name' => $this->string(255)->notNull(),
                'name_en' => $this->string(255),
                // administrative | district | municipality | other
                'type' => $this->string(32)->notNull()->defaultValue('administrative'),
                'latitude' => $this->decimal(10, 7),
                'longitude' => $this->decimal(10, 7),
                'timezone' => $this->string(64),
                'is_active' => $this->boolean()->notNull()->defaultValue(true),
                'sort_order' => $this->integer()->notNull()->defaultValue(0),
                'created_at' => $this->integer()->notNull(),
                'updated_at' => $this->integer()->notNull(),
            ],
            MigrationHelper::resolveTableOptions($this->db->driverName)
        );

        $table = TableNameHelper::quoted(TableNameHelper::REGION);
        $country = TableNameHelper::quoted(TableNameHelper::COUNTRY);

        $this->createIndex(
            MigrationHelper::constraintName('geo_region_country_idx'),
            $table,
            ['country_id', 'name']
        );
        $this->createIndex(
            MigrationHelper::constraintName('geo_region_parent_idx'),
            $table,
            'parent_id'
        );
        $this->createIndex(
            MigrationHelper::constraintName('geo_region_name_idx'),
            $table,
            'name'
        );
        // один и тот же код ISO региона в стране должен быть один
        $this->createIndex(
            MigrationHelper::constraintName('geo_region_code_idx'),
            $table,
            ['country_id', 'code'],
            true
        );

        $this->addForeignKey(
            MigrationHelper::constraintName('fk_geo_region_country'),
            $table,
            'country_id',
            $country,
            'id',
            'CASCADE',
            MigrationHelper::restrictRule($this->db->driverName)
        );
        $this->addForeignKey(
            MigrationHelper::constraintName('fk_geo_region_parent'),
            $table,
            'parent_id',
            $table,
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
        $this->dropTable(TableNameHelper::quoted(TableNameHelper::REGION));
    }
}
