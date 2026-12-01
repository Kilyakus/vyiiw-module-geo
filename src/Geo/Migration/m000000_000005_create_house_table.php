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
 * Дома.
 *
 * У дома есть координаты — он же и «точка на карте». Отдельная таблица
 * `maps_street_number` в оригинале хранила то же самое, но без единого
 * формата: где-то номер в name_ru, где-то координаты в assign-таблице.
 *
 * Здесь всё в одном месте: номер, корпус, координаты, почтовый индекс.
 */
class m000000_000005_create_house_table extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $this->createTable(
            TableNameHelper::quoted(TableNameHelper::HOUSE),
            [
                'id' => $this->primaryKey(),
                'street_id' => $this->integer()->notNull(),
                // «12», «12А», «12/1»
                'number' => $this->string(32)->notNull(),
                // корпус/строение — отдельно от номера
                'building' => $this->string(32),
                'postal_code' => $this->string(16),
                'latitude' => $this->decimal(10, 7),
                'longitude' => $this->decimal(10, 7),
                'is_active' => $this->boolean()->notNull()->defaultValue(true),
                'created_at' => $this->integer()->notNull(),
                'updated_at' => $this->integer()->notNull(),
            ],
            MigrationHelper::resolveTableOptions($this->db->driverName)
        );

        $table = TableNameHelper::quoted(TableNameHelper::HOUSE);
        $street = TableNameHelper::quoted(TableNameHelper::STREET);

        $this->createIndex(
            MigrationHelper::constraintName('geo_house_street_idx'),
            $table,
            ['street_id', 'number']
        );
        $this->createIndex(
            MigrationHelper::constraintName('geo_house_number_idx'),
            $table,
            'number'
        );

        $this->addForeignKey(
            MigrationHelper::constraintName('fk_geo_house_street'),
            $table,
            'street_id',
            $street,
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
        $this->dropTable(TableNameHelper::quoted(TableNameHelper::HOUSE));
    }
}
