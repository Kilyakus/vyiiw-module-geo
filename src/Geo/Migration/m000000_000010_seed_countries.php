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
 * Наполнение справочника стран.
 *
 * ---------------------------------------------------------------------------
 * Что делает
 * ---------------------------------------------------------------------------
 * Вставляет 249 стран ISO 3166-1 в `geo_country` и их русские названия
 * в `geo_alias` с `source = 'name'` — там же, где живут переводы из вкладок
 * админки. Колонка `geo_country.name` системная и заполняется английским
 * названием: её видят внешние интеграции и по ней идёт поиск латиницей.
 * После миграции страна сразу ищется и по-русски, и по-английски:
 *
 * ```
 * /geo/suggest/countries?q=Россия     → Россия
 * /geo/suggest/countries?q=Russia     → Россия
 * /geo/suggest/countries?q=DE         → Германия
 * ```
 *
 * ---------------------------------------------------------------------------
 * Повторный запуск
 * ---------------------------------------------------------------------------
 * Миграция идемпотентна: существующие коды не дублируются, а `up()` можно
 * звать на базе, где страны уже заведены руками. Совпавшие по коду записи
 * **не перезаписываются** — администратор мог поправить название, и
 * миграция не должна затирать правку. Обновить каталог целиком — это
 * [[m000000_000011_refresh_countries]] (отдельно, потому что разрушает
 * пользовательские правки).
 *
 * ---------------------------------------------------------------------------
 * Почему не SQL-файл
 * ---------------------------------------------------------------------------
 * Данные лежат в [[Countries::all()]]: тот же массив используется миграцией
 * и тестами, а `INSERT` строится построителем запросов Yii и не зависит от
 * диалекта (MySQL, PostgreSQL, SQLite).
 *
 * ---------------------------------------------------------------------------
 * Откат
 * ---------------------------------------------------------------------------
 * `down()` удаляет только страны каталога и их переводы. Страны, заведённые
 * руками (код вне каталога), остаются: их не касались.
 */
class m000000_000010_seed_countries extends Migration
{
    /** @var int размер порции вставки: 249 строк одним запросом — многовато */
    private const CHUNK = 100;

    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $table = TableNameHelper::quoted(TableNameHelper::COUNTRY);
        $aliasTable = TableNameHelper::quoted(TableNameHelper::ALIAS);

        $existing = $this->existingCodes($table);
        $now = time();

        $rows = [];
        $aliases = [];

        foreach (Countries::all() as $code => $country) {
            list($name, $nameEn, $continent, $phone, $currency, $latitude, $longitude) = $country;

            // страна уже есть — не трогаем: имя могло быть исправлено руками
            if (isset($existing[$code])) {
                continue;
            }

            $rows[] = [
                'code' => $code,
                // `name` — системная колонка, всегда английская
                'name' => $nameEn,
                'continent' => $continent,
                'phone_code' => $phone,
                'currency' => $currency,
                'latitude' => $latitude,
                'longitude' => $longitude,
                'is_active' => 1,
                // порядок в списках: по названию, а не по вставке
                'sort_order' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            // русское название — переводом: в `name` английское
            $aliases[$code] = $name;
        }

        if ($rows === []) {
            // Миграция не имеет stdout(): он есть у консольного контроллера,
            // а `Migration` — обычный компонент. Пишем напрямую.
            if (PHP_SAPI === 'cli') {
                echo "  страны уже заведены: новых нет\n";
            }

            return true;
        }

        foreach (array_chunk($rows, self::CHUNK) as $chunk) {
            $this->db->createCommand()->batchInsert($table, array_keys($chunk[0]), $chunk)->execute();
        }

        // русские названия — переводами (`source = 'name'`); колонка
        // `name` уже занята английским, отдельной name_ru в модуле нет
        $aliasRows = [];

        foreach ($this->idsByCode($table) as $code => $id) {
            if (!isset($aliases[$code])) {
                continue;
            }

            $aliasRows[] = [
                'entity' => 'country',
                'entity_id' => (int) $id,
                'name' => $aliases[$code],
                'name_normalized' => $this->normalize($aliases[$code]),
                'language' => 'ru',
                'source' => 'name',
                'created_at' => $now,
            ];
        }

        foreach (array_chunk($aliasRows, self::CHUNK) as $chunk) {
            $this->db->createCommand()->batchInsert(
                $aliasTable,
                ['entity', 'entity_id', 'name', 'name_normalized', 'language', 'source', 'created_at'],
                $chunk
            )->execute();
        }

        if (PHP_SAPI === 'cli') {
            echo sprintf("  добавлено стран: %d, переводов: %d\n", count($rows), count($aliasRows));
        }

        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $table = TableNameHelper::quoted(TableNameHelper::COUNTRY);
        $aliasTable = TableNameHelper::quoted(TableNameHelper::ALIAS);

        $codes = array_keys(Countries::all());
        $ids = $this->idsByCode($table, $codes);

        if ($ids === []) {
            return true;
        }

        // сначала переводы: geo_alias не связана внешним ключом (таблица
        // полиморфная), каскад на неё не сработает
        $this->db->createCommand()->delete($aliasTable, [
            'entity' => 'country',
            'entity_id' => array_values($ids),
        ])->execute();

        $this->db->createCommand()->delete($table, ['id' => array_values($ids)])->execute();

        return true;
    }

    /**
     * Какие коды уже есть в справочнике.
     *
     * @param string $table
     *
     * @return array<string, true>
     */
    protected function existingCodes($table)
    {
        $result = [];

        foreach ($this->db->createCommand('SELECT [[code]] FROM ' . $table)->queryColumn() as $code) {
            $result[strtoupper((string) $code)] = true;
        }

        return $result;
    }

    /**
     * id стран по коду.
     *
     * Тип `?array` обязателен: `array $codes = null` — неявно nullable
     * параметр, а с PHP 8.4 это deprecated-предупреждение, которое Yii
     * превращает в ErrorException. Миграция падала на нём, уже создав
     * девять таблиц: база оставалась в промежуточном состоянии.
     *
     * @param string        $table
     * @param string[]|null $codes без списка — все страны
     *
     * @return array<string, int>
     */
    protected function idsByCode($table, ?array $codes = null)
    {
        $rows = (new \yii\db\Query())
            ->select(['id', 'code'])
            ->from($table)
            ->all($this->db);
        $result = [];

        foreach ($rows as $row) {
            $code = strtoupper((string) $row['code']);

            if ($codes === null || in_array($code, $codes, true)) {
                $result[$code] = (int) $row['id'];
            }
        }

        return $result;
    }

    /**
     * Нормализация имени — та же, что в `Alias::normalizeName()`.
     *
     * Дублирование намеренное: миграция не должна зависеть от модели, которая
     * может поменять правила нормализации, а история миграций — нет.
     *
     * @param string $name
     *
     * @return string
     */
    protected function normalize($name)
    {
        $name = mb_strtolower(trim((string) $name), 'UTF-8');
        $name = str_replace('ё', 'е', $name);
        $name = preg_replace('/\s+/u', ' ', $name);

        return (string) $name;
    }
}
