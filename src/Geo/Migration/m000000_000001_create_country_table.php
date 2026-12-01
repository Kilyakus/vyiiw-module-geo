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
 * Страны.
 *
 * Отдельная таблица вместо строки в профиле: у страны есть код ISO,
 * континент и — главное — на неё ссылаются регионы и города.
 */
class m000000_000001_create_country_table extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $this->createTable(
            TableNameHelper::quoted(TableNameHelper::COUNTRY),
            [
                'id' => $this->primaryKey(),
                // ISO 3166-1 alpha-2: RU, KZ, BY
                'code' => $this->string(2)->notNull(),
                'name' => $this->string(255)->notNull(),
                'name_en' => $this->string(255),
                'continent' => $this->string(2),
                'phone_code' => $this->string(8),
                'currency' => $this->string(3),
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

        $this->createIndex(
            MigrationHelper::constraintName('geo_country_code_idx'),
            TableNameHelper::quoted(TableNameHelper::COUNTRY),
            'code',
            true
        );
        $this->createIndex(
            MigrationHelper::constraintName('geo_country_name_idx'),
            TableNameHelper::quoted(TableNameHelper::COUNTRY),
            'name'
        );
        $this->createIndex(
            MigrationHelper::constraintName('geo_country_active_idx'),
            TableNameHelper::quoted(TableNameHelper::COUNTRY),
            'is_active'
        );
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $this->dropTable(TableNameHelper::quoted(TableNameHelper::COUNTRY));
    }
}
