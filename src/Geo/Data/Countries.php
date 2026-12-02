<?php

/*
 * This file is part of the kilyakus/vyiiw-module-geo project.
 *
 * (c) Kilyakus <https://github.com/Kilyakus>
 *
 * For the full copyright and license information, please view
 * the LICENSE.md file that was distributed with this source code.
 */

namespace vyiiw\geo\Data;

/**
 * Предустановленные страны для миграции наполнения.
 *
 * ---------------------------------------------------------------------------
 * Зачем список в коде, а не в SQL-файле
 * ---------------------------------------------------------------------------
 * Миграция должна быть переносимой: тот же набор нужен и на MySQL, и на
 * PostgreSQL, и в тестах на SQLite. `INSERT` с массивом строк выполняется
 * построителем запросов Yii и не зависит от диалекта — SQL-файл пришлось бы
 * держать в двух версиях.
 *
 * ---------------------------------------------------------------------------
 * Что в каждой строке
 * ---------------------------------------------------------------------------
 * | Поле         | Значение                                                    |
 * |--------------|-------------------------------------------------------------|
 * | `code`       | ISO 3166-1 alpha-2 — по нему идёт вся привязка               |
 * | `name`       | английское — системная колонка, её видит импорт и поиск      |
 * | `name_ru`    | русское — пишется переводом (`source = 'name'`, `ru`)        |
 * | `continent`  | код из [[Continents]]                                        |
 * | `phone_code` | международный префикс                                        |
 * | `currency`   | ISO 4217                                                     |
 * | `latitude`   | центр страны, для карты и «рядом»                            |
 * | `longitude`  |                                                              |
 *
 * ---------------------------------------------------------------------------
 * Флаги
 * ---------------------------------------------------------------------------
 * Флаг не хранится в базе: это SVG-файл `resources/flags/{code}.svg`. Код
 * страны и есть имя файла, поэтому отдельная колонка не нужна — см.
 * [[\vyiiw\geo\Helper\Flag]].
 *
 * ---------------------------------------------------------------------------
 * Состав
 * ---------------------------------------------------------------------------
 * Все страны мира (ISO 3166-1) — 249 записей. Английское название идёт в
 * системную колонку `name`, русское — переводом в `geo_alias`. Часть зависимых
 * территорий включена: без них адрес из OSM не находит страну и падает на
 * уровне региона.
 *
 * Если нужен только компактный стартовый набор — `Countries::core()` вернёт
 * страны СНГ и популярные направления, `Countries::all()` — все.
 *
 * @see \vyiiw\geo\Helper\Flag
 * @see \vyiiw\geo\Migration\m000000_000010_seed_countries
 */
final class Countries
{
    /**
     * Строки каталога: `code => [name_ru, name_en, continent, phone, currency, lat, lng]`.
     *
     * Первое значение — русское название (уходит переводом в `geo_alias`),
     * второе — английское (системная колонка `name`).
     *
     * Порядок важен только для читаемости: миграция сортирует по коду.
     * Координаты — центр страны с точностью до двух знаков: точнее для
     * «рядом» не нужно, а таблица компактнее.
     *
     * @return array<string, array{0: string, 1: string, 2: string, 3: string, 4: string, 5: float, 6: float}>
     */
    public static function all()
    {
        return require __DIR__ . '/Countries/data.php';
    }

    /**
     * Компактный набор: СНГ, Европа, популярные направления.
     *
     * Для проектов, которым не нужны все 249 стран: меньше строк — меньше
     * шума в выпадающих списках при ручном заведении адресов.
     *
     * @return array<string, array> тот же формат, что [[all()]]
     */
    public static function core()
    {
        $all = self::all();
        $codes = [
            // СНГ и ближайшие соседи
            'RU', 'BY', 'KZ', 'UA', 'UZ', 'KG', 'TJ', 'TM', 'AZ', 'AM', 'GE', 'MD',
            // Европа
            'DE', 'FR', 'IT', 'ES', 'GB', 'NL', 'BE', 'PL', 'CZ', 'AT', 'CH', 'SE',
            'NO', 'FI', 'DK', 'PT', 'GR', 'IE', 'LT', 'LV', 'EE', 'RS', 'BG', 'RO',
            'HU', 'SK', 'SI', 'HR', 'CY', 'MT', 'LU', 'IS',
            // Азия и Восток
            'TR', 'CN', 'JP', 'KR', 'IN', 'TH', 'VN', 'AE', 'IL', 'SG', 'ID', 'MY',
            // Америка и Океания
            'US', 'CA', 'MX', 'BR', 'AR', 'CL', 'AU', 'NZ',
            // Африка
            'EG', 'ZA', 'MA', 'TN', 'KE',
        ];

        $result = [];

        foreach ($codes as $code) {
            if (isset($all[$code])) {
                $result[$code] = $all[$code];
            }
        }

        return $result;
    }

    /**
     * Сколько стран в полном каталоге.
     *
     * @return int
     */
    public static function count()
    {
        return count(self::all());
    }

    /**
     * Строка каталога по коду ISO.
     *
     * @param string $code
     *
     * @return array|null
     */
    public static function find($code)
    {
        $all = self::all();
        $code = strtoupper(trim((string) $code));

        return $all[$code] ?? null;
    }

    /**
     * Страны одного континента.
     *
     * @param string $continent код из [[Continents]]
     *
     * @return array<string, array>
     */
    public static function byContinent($continent)
    {
        $result = [];

        foreach (self::all() as $code => $row) {
            if ($row[2] === $continent) {
                $result[$code] = $row;
            }
        }

        return $result;
    }
}
