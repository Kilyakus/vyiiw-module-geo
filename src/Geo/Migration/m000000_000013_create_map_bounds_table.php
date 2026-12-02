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

use vyiiw\geo\Helper\TableNameHelper;
use yii\db\Migration;

/**
 * Кэш границ объектов для карты в форме.
 *
 * ---------------------------------------------------------------------------
 * Зачем
 * ---------------------------------------------------------------------------
 * Форма страны должна показать страну целиком, а не точку в её центре.
 * Границы берутся из OpenStreetMap (`boundingbox`), но спрашивать сервис
 * при каждом открытии формы нельзя: у Nominatim жёсткий лимит запросов,
 * а администратор открывает одну и ту же страну много раз.
 *
 * Границы стран и континентов не меняются годами, поэтому ответ кладётся
 * в эту таблицу и живёт, пока запись не изменилась. Срок годности —
 * `expires_at`: через полгода строка считается устаревшей и запрашивается
 * заново (границы всё-таки иногда правят в OSM).
 *
 * ---------------------------------------------------------------------------
 * Почему отдельная таблица, а не колонки у страны
 * ---------------------------------------------------------------------------
 * Границы нужны всем уровням: стране, региону, городу, улице, дому и
 * континенту. Колонки пришлось бы добавлять в каждую таблицу, а у
 * континента таблицы нет вовсе. Одна `geo_map_bounds` обслуживает все.
 *
 * Ключ — `(level, ref)`, где `ref` — id записи или код для континента.
 * Тип `ref` строковый, чтобы не заводить вторую колонку ради кодов.
 */
class m000000_000013_create_map_bounds_table extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $table = TableNameHelper::quoted(TableNameHelper::MAP_BOUNDS);

        $this->createTable($table, [
            'id' => $this->primaryKey(),
            'level' => $this->string(16)->notNull(),
            'ref' => $this->string(32)->notNull(),
            'south' => $this->double()->notNull(),
            'west' => $this->double()->notNull(),
            'north' => $this->double()->notNull(),
            'east' => $this->double()->notNull(),
            'source' => $this->string(16)->notNull()->defaultValue('osm'),
            'created_at' => $this->integer()->notNull(),
            'expires_at' => $this->integer()->notNull(),
        ]);

        /*
         * Имя индекса — без приставки: `createIndex()` ждёт простое имя
         * и сам не разворачивает `{{%…}}` внутри имени.
         */
        $this->createIndex('geo_map_bounds_unique_idx', $table, ['level', 'ref'], true);

        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $this->dropTable(TableNameHelper::quoted(TableNameHelper::MAP_BOUNDS));

        return true;
    }
}
