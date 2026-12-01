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
 * Точки на карте: организации, достопримечательности, любые объекты.
 *
 * Это замена `maps_street_assign` из оригинала. Там таблица была свалкой:
 * сразу `class`, `category_id`, `parent_id`, `parent_item`, `country_id`,
 * `region_id`, `city_id`, `street_id`, `street_number_id`, `status` —
 * и всё это ради того, чтобы поставить маркер.
 *
 * Здесь два разных понятия:
 *   - адрес — иерархия geo_country → geo_region → geo_city → geo_street → geo_house;
 *   - место — объект, привязанный к адресу (или прямо к координатам).
 *
 * Полиморфная привязка (`owner_type`, `owner_id`) — для сторонних модулей:
 * каталог, форум, что угодно. Не обязательна.
 */
class m000000_000006_create_place_table extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $this->createTable(
            TableNameHelper::quoted(TableNameHelper::PLACE),
            [
                'id' => $this->primaryKey(),
                // адрес (любой уровень может быть не заполнен)
                'country_id' => $this->integer(),
                'region_id' => $this->integer(),
                'city_id' => $this->integer(),
                'street_id' => $this->integer(),
                'house_id' => $this->integer(),
                'title' => $this->string(255)->notNull(),
                'address_note' => $this->string(255),
                // координаты могут быть своими, если дом не указан
                'latitude' => $this->decimal(10, 7)->notNull(),
                'longitude' => $this->decimal(10, 7)->notNull(),
                // полиморфная привязка к объекту другого модуля
                'owner_type' => $this->string(64),
                'owner_id' => $this->integer(),
                'is_active' => $this->boolean()->notNull()->defaultValue(true),
                'created_at' => $this->integer()->notNull(),
                'updated_at' => $this->integer()->notNull(),
            ],
            MigrationHelper::resolveTableOptions($this->db->driverName)
        );

        $table = TableNameHelper::quoted(TableNameHelper::PLACE);

        foreach (['country' => 'COUNTRY', 'region' => 'REGION', 'city' => 'CITY', 'street' => 'STREET', 'house' => 'HOUSE'] as $column => $const) {
            $this->createIndex(
                MigrationHelper::constraintName('geo_place_' . $column . '_idx'),
                $table,
                $column . '_id'
            );
            $this->addForeignKey(
                MigrationHelper::constraintName('fk_geo_place_' . $column),
                $table,
                $column . '_id',
                TableNameHelper::quoted(constant(TableNameHelper::class . '::' . $const)),
                'id',
                'SET NULL',
                MigrationHelper::restrictRule($this->db->driverName)
            );
        }

        $this->createIndex(
            MigrationHelper::constraintName('geo_place_owner_idx'),
            $table,
            ['owner_type', 'owner_id']
        );
        $this->createIndex(
            MigrationHelper::constraintName('geo_place_coords_idx'),
            $table,
            ['latitude', 'longitude']
        );
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $this->dropTable(TableNameHelper::quoted(TableNameHelper::PLACE));
    }
}
