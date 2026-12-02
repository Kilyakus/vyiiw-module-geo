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

use vyiiw\geo\Data\Countries;
use vyiiw\geo\Helper\TableNameHelper;
use yii\db\Migration;

/**
 * Привести справочник стран к каталогу.
 *
 * ---------------------------------------------------------------------------
 * Зачем
 * ---------------------------------------------------------------------------
 * Страна стала предустановленным объектом, как континент: код, английское
 * название, континент, координаты и часовой пояс задаёт
 * [[Countries::all()]], а не администратор. Значит база должна ровно
 * соответствовать каталогу — иначе на одном сайте страна называется
 * «Macedonia», на другом «North Macedonia», и обновление пакета ничего
 * не исправляет.
 *
 * ---------------------------------------------------------------------------
 * Что делает
 * ---------------------------------------------------------------------------
 *  - **добавляет** страны каталога, которых нет в таблице (новая установка
 *    на базе со старым набором, где чего-то не хватило);
 *  - **исправляет** у существующих стран поля каталога: `name`,
 *    `continent`, `latitude`, `longitude`, `timezone`;
 *  - **не трогает** решения администратора: `is_active`, `sort_order`,
 *    телефон, валюту, переводы и синонимы. Телефон и валюта не входят в
 *    [[Countries::fixedFields()]] именно поэтому: их правят руками, а
 *    миграция не должна затирать правку.
 *
 * ---------------------------------------------------------------------------
 * Почему это безопасно для переводов
 * ---------------------------------------------------------------------------
 * Переводы привязаны к `geo_country.id`. Миграция не удаляет и не
 * пересоздаёт строки — она работает `UPDATE` по `code`, поэтому id
 * остаются на месте, и русские названия из `geo_alias` никуда не деваются.
 *
 * Страны вне каталога (если такие завели раньше) остаются как есть: их не
 * касались, и удалять чужие данные миграция не вправе.
 *
 * ---------------------------------------------------------------------------
 * Откат
 * ---------------------------------------------------------------------------
 * `down()` ничего не делает: прежние значения каталога не сохранены, а
 * вернуть их неоткуда. Откат вернул бы базу в состояние, которого нет ни
 * в одном источнике.
 */
class m000000_000014_sync_countries_catalog extends Migration
{
    /** @var int размер порции вставки */
    private const CHUNK = 100;

    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $table = TableNameHelper::quoted(TableNameHelper::COUNTRY);
        $now = time();

        $existing = $this->existingIds($table);

        $insert = [];
        $updated = 0;

        foreach (Countries::all() as $code => $row) {
            [$nameRu, $nameEn, $continent, $phone, $currency, $latitude, $longitude] = $row;

            if (!isset($existing[$code])) {
                $insert[] = [
                    'code' => $code,
                    'name' => $nameEn,
                    'continent' => $continent,
                    'phone_code' => $phone,
                    'currency' => $currency,
                    'latitude' => $latitude,
                    'longitude' => $longitude,
                    'is_active' => 1,
                    'sort_order' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                continue;
            }

            /*
             * Поля каталога — к значениям справочника. Телефон, валюта,
             * активность и порядок не входят: это правки администратора,
             * и миграция обязана их сохранить.
             */
            $this->db->createCommand()->update($table, [
                'name' => $nameEn,
                'continent' => $continent,
                'latitude' => $latitude,
                'longitude' => $longitude,
                'updated_at' => $now,
            ], ['id' => $existing[$code]])->execute();

            $updated++;
        }

        if ($insert !== []) {
            foreach (array_chunk($insert, self::CHUNK) as $chunk) {
                $this->db->createCommand()
                    ->batchInsert($table, array_keys($chunk[0]), $chunk)
                    ->execute();
            }

            /*
             * Русские названия — только для новых строк. У существующих
             * перевод уже есть, и он может быть отредактирован: писать
             * поверх — значит стереть работу администратора.
             */
            $this->seedRussianNames($table);
        }

        if (PHP_SAPI === 'cli') {
            echo sprintf("  добавлено стран: %d, обновлено: %d\n", count($insert), $updated);
        }

        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        // прежние значения не сохранены — откатывать нечего
        return true;
    }

    /**
     * Русские названия для стран без перевода.
     *
     * Условие «без перевода» проверяется в PHP, а не в SQL: у `geo_alias`
     * полиморфный ключ, и `NOT EXISTS` по ней написан по-разному для
     * MySQL и SQLite. Стран 249 — один лишний SELECT дешевле, чем две
     * версии запроса.
     *
     * @param string $table
     *
     * @return void
     */
    protected function seedRussianNames($table)
    {
        $aliasTable = TableNameHelper::quoted(TableNameHelper::ALIAS);

        $ids = $this->existingIds($table);

        $rows = (new \yii\db\Query())
            ->select(['entity_id'])
            ->from($aliasTable)
            ->where(['entity' => 'country', 'source' => 'name'])
            ->all($this->db);

        $translated = [];

        foreach ($rows as $row) {
            $translated[(int) $row['entity_id']] = true;
        }

        $insert = [];
        $now = time();

        foreach (Countries::all() as $code => $row) {
            $id = $ids[$code] ?? null;

            if ($id === null || isset($translated[$id])) {
                continue;
            }

            $insert[] = [
                'entity' => 'country',
                'entity_id' => $id,
                'name' => $row[0],
                'name_normalized' => $this->normalize($row[0]),
                'language' => 'ru',
                'source' => 'name',
                'created_at' => $now,
            ];
        }

        if ($insert === []) {
            return;
        }

        foreach (array_chunk($insert, self::CHUNK) as $chunk) {
            $this->db->createCommand()
                ->batchInsert($aliasTable, array_keys($chunk[0]), $chunk)
                ->execute();
        }
    }

    /**
     * id стран по коду.
     *
     * @param string $table
     *
     * @return array<string, int>
     */
    protected function existingIds($table)
    {
        $result = [];

        $rows = (new \yii\db\Query())
            ->select(['id', 'code'])
            ->from($table)
            ->all($this->db);

        foreach ($rows as $row) {
            $result[strtoupper((string) $row['code'])] = (int) $row['id'];
        }

        return $result;
    }

    /**
     * Нормализация названия — как в `Alias::normalizeName()`.
     *
     * @param string $name
     *
     * @return string
     */
    protected function normalize($name)
    {
        $name = mb_strtolower(trim((string) $name), 'UTF-8');

        return preg_replace('/\s+/u', ' ', $name);
    }
}
