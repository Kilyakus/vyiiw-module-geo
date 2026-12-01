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
 * Обновить каталог стран до текущей версии пакета.
 *
 * ---------------------------------------------------------------------------
 * Зачем отдельная миграция
 * ---------------------------------------------------------------------------
 * [[m000000_000010_seed_countries]] сознательно не трогает страны, которые
 * уже есть: администратор мог исправить название, и миграция не должна
 * затирать правку. Но когда в пакет приезжает новый каталог (исправленное
 * название, новый телефонный код), обновить существующие записи нечем.
 *
 * Эта миграция **перезаписывает** названия и справочные поля каталогом из
 * [[Countries::all()]] — поэтому она идёт отдельным шагом: её запускают
 * осознанно, понимая, что правки названий будут потеряны.
 *
 * ---------------------------------------------------------------------------
 * Что не трогается
 * ---------------------------------------------------------------------------
 * - Страны, которых нет в каталоге (заведены руками), остаются как есть.
 * - `is_active` и `sort_order` не меняются: это решения администратора, а не
 *   данные каталога.
 * - Синонимы (`source` ≠ `'name'`) не трогаются. Английское название с
 *   `source = 'name'` обновляется.
 *
 * ---------------------------------------------------------------------------
 * Откат
 * ---------------------------------------------------------------------------
 * `down()` пустой: вернуть прежние названия неоткуда — миграция не хранит
 * снимок. Откат вернул бы базу в состояние, которого уже нет ни в одном
 * источнике, поэтому честнее ничего не делать.
 */
class m000000_000011_refresh_countries extends Migration
{
    /** @var int размер порции обновления */
    private const CHUNK = 100;

    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $table = TableNameHelper::quoted(TableNameHelper::COUNTRY);
        $aliasTable = TableNameHelper::quoted(TableNameHelper::ALIAS);

        $rows = (new \yii\db\Query())
            ->select(['id', 'code', 'name'])
            ->from($table)
            ->all($this->db);

        $byCode = [];
        $oldNames = [];

        foreach ($rows as $row) {
            $code = strtoupper((string) $row['code']);
            $byCode[$code] = (int) $row['id'];
            $oldNames[(int) $row['id']] = (string) $row['name'];
        }

        $updated = 0;
        $aliases = 0;
        $now = time();

        foreach (Countries::all() as $code => $country) {
            if (!isset($byCode[$code])) {
                // новой страны нет в базе — её заводит 000010, здесь не
                // создаём: обновление не должно добавлять записи
                continue;
            }

            list($name, $nameEn, $continent, $phone, $currency, $latitude, $longitude) = $country;

            $id = $byCode[$code];

            if ($oldNames[$id] !== $name) {
                $this->db->createCommand()->update($table, [
                    'name' => $name,
                    'continent' => $continent,
                    'phone_code' => $phone,
                    'currency' => $currency,
                    'latitude' => $latitude,
                    'longitude' => $longitude,
                    'updated_at' => $now,
                ], ['id' => $id])->execute();

                $updated++;
            }

            // английское название: обновляем, если оно разошлось с каталогом
            $exists = (new \yii\db\Query())
                ->from($aliasTable)
                ->where(['entity' => 'country', 'entity_id' => $id, 'source' => 'name'])
                ->exists($this->db);

            if ($exists) {
                $this->db->createCommand()->update($aliasTable, [
                    'name' => $nameEn,
                    'name_normalized' => $this->normalize($nameEn),
                ], ['entity' => 'country', 'entity_id' => $id, 'source' => 'name'])->execute();
            } else {
                $this->db->createCommand()->insert($aliasTable, [
                    'entity' => 'country',
                    'entity_id' => $id,
                    'name' => $nameEn,
                    'name_normalized' => $this->normalize($nameEn),
                    'language' => 'en',
                    'source' => 'name',
                    'created_at' => $now,
                ])->execute();
            }

            $aliases++;
        }

        if (PHP_SAPI === 'cli') {
            echo sprintf("  обновлено стран: %d, английских названий: %d\n", $updated, $aliases);
        }

        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        // см. комментарий к классу: снимка прежних названий нет
        return true;
    }

    /**
     * Нормализация имени — та же, что в `Alias::normalizeName()`.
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
