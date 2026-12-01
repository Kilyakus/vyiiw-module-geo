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
 * Синонимы названий.
 *
 * В оригинале для этого было поле `relations` (строка через запятую) у
 * каждой таблицы, и поиск шёл `LIKE '%...%'` по всей строке — отсюда
 * ложные срабатывания. Здесь отдельная таблица: одна строка — один
 * синоним, индекс, точное сравнение по нормализованному виду.
 *
 * Пример: город Екатеринбург — синонимы «Екатеринбургъ», «Ekb», «Ёбург».
 */
class m000000_000007_create_alias_table extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $this->createTable(
            TableNameHelper::quoted(TableNameHelper::ALIAS),
            [
                'id' => $this->primaryKey(),
                // country | region | city | street
                'entity' => $this->string(16)->notNull(),
                'entity_id' => $this->integer()->notNull(),
                'name' => $this->string(255)->notNull(),
                // нормализованный вид: нижний регистр, ё→е, без лишних пробелов
                'name_normalized' => $this->string(255)->notNull(),
                'language' => $this->string(8),
                'created_at' => $this->integer()->notNull(),
            ],
            MigrationHelper::resolveTableOptions($this->db->driverName)
        );

        $table = TableNameHelper::quoted(TableNameHelper::ALIAS);

        $this->createIndex(
            MigrationHelper::constraintName('geo_alias_entity_idx'),
            $table,
            ['entity', 'entity_id']
        );
        $this->createIndex(
            MigrationHelper::constraintName('geo_alias_name_idx'),
            $table,
            'name_normalized'
        );
        // один синоним не должен дублироваться у одного объекта
        $this->createIndex(
            MigrationHelper::constraintName('geo_alias_unique_idx'),
            $table,
            ['entity', 'entity_id', 'name_normalized'],
            true
        );
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $this->dropTable(TableNameHelper::quoted(TableNameHelper::ALIAS));
    }
}
