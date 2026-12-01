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
 * Откуда взялся синоним.
 *
 *   manual — администратор ввёл в админке;
 *   osm    — пришёл из `namedetails` при импорте;
 *   auto   — латинская форма названия, её пишет поведение после save.
 *
 * Нужно ровно для одного: когда администратор правит список в админке,
 * `Alias::replace()` удаляет только те строки, которые он видел. Без
 * этого каждая правка города стирала бы латинские синонимы, которых в
 * поле не было, и поиск «Yekaterinburg» перестал бы работать после
 * первого же «Сохранить».
 */
class m000000_000009_add_source_to_alias_table extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $table = TableNameHelper::quoted(TableNameHelper::ALIAS);

        $this->addColumn($table, 'source', $this->string(8)->notNull()->defaultValue('manual'));

        $this->createIndex(
            MigrationHelper::constraintName('geo_alias_source_idx'),
            $table,
            ['entity', 'entity_id', 'source']
        );
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $table = TableNameHelper::quoted(TableNameHelper::ALIAS);

        $this->dropIndex(MigrationHelper::constraintName('geo_alias_source_idx'), $table);
        $this->dropColumn($table, 'source');
    }
}
