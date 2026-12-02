<?php

/*
 * This file is part of the kilyakus/vyiiw-module-geo project.
 *
 * (c) Kilyakus <https://github.com/Kilyakus>
 *
 * For the full copyright and license information, please view
 * the LICENSE.md file that was distributed with this source code.
 */

namespace vyiiw\geo\Helper;

/**
 * Разбор «сырых» списков синонимов.
 *
 * Синонимы приходят из трёх мест, и каждое пишет их по-своему:
 *
 *  - OSM через `namedetails`: `alt_name` = `Москва;Мск;Москва-река`,
 *    `old_name` = `Ленинград`, `name:ru` = `Москва`. Разделители — `;`,
 *    `,`, `/`, а иногда и оба сразу;
 *  - админка: textarea «Синонимы» через запятую;
 *  - консольная команда: `--aliases="Мск, Москва"`.
 *
 * Всё это приводится к одному виду здесь, а не в трёх местах по-разному.
 *
 * Старый модуль хранил синонимы строкой в колонке `relations` и собирал
 * её так: `implode(', ', array_unique($this->data))`, где `$this->data` —
 * JSON переводов. То есть в «синонимы» попадали ключи (`ru`, `en`), а
 * настоящие альтернативные названия (`old_name`, `alt_name`) не попадали
 * вовсе. Разбор строки при поиске шёл через `RLIKE`, где точка и скобки
 * работали как метасимволы регулярки.
 */
class AliasParser
{
    /**
     * Теги OSM, которые считаются синонимами названия.
     *
     * `name` — это основное название, оно уже лежит в `name` записи.
     * `name:*` разбирается отдельно, чтобы не потерять язык.
     *
     * @var string[]
     */
    public const OSM_TAGS = [
        'alt_name',
        'old_name',
        'official_name',
        'short_name',
        'int_name',
        'loc_name',
        'nat_name',
        'reg_name',
        'sorting_name',
    ];

    /**
     * Разбить строку на отдельные синонимы.
     *
     * «Москва; Мск, Moscow/Moskva» → ['Москва', 'Мск', 'Moscow', 'Moskva']
     *
     * @param string|null $value
     *
     * @return string[]
     */
    public static function split($value)
    {
        $value = trim((string) $value);

        if ($value === '') {
            return [];
        }

        $parts = preg_split('/\s*[;,\/|]\s*/u', $value);

        if ($parts === false) {
            return [];
        }

        return self::clean($parts);
    }

    /**
     * Привести набор к пригодному для записи виду.
     *
     * Отбрасываются: пустые строки, повторы (с учётом нормализации),
     * обрывки короче двух символов, строки длиннее 255 символов —
     * столько влезает в `geo_alias.name`.
     *
     * @param array $names
     *
     * @return string[]
     */
    public static function clean(array $names)
    {
        $out = [];
        $seen = [];

        foreach ($names as $name) {
            $name = trim((string) $name);

            // «г.» и «ул.» синонимами не бывают — это обрывки разбора
            if (mb_strlen($name, 'UTF-8') < 2) {
                continue;
            }

            if (mb_strlen($name, 'UTF-8') > 255) {
                $name = mb_substr($name, 0, 255, 'UTF-8');
            }

            $normalized = \vyiiw\geo\Model\GeoModel::normalize($name);

            if ($normalized === '' || isset($seen[$normalized])) {
                continue;
            }

            $seen[$normalized] = true;
            $out[] = $name;
        }

        return $out;
    }

    /**
     * Синонимы из `namedetails` OSM.
     *
     * Возвращает карту `[синоним => язык|null]`:
     *
     *     [
     *         'Москва'      => 'ru',    // name:ru
     *         'Moscow'      => 'en',    // name:en
     *         'Мск'         => null,    // alt_name
     *         'Ленинград'   => null,    // old_name
     *     ]
     *
     * Основное название (`name` и значение, совпадающее с ним) в карту
     * не попадает: искать «Moscow» будет обычный `LIKE` по `name`.
     *
     * Языковые варианты идут первыми: при импорте английский пишется в
     * системную колонку `name`, остальные языки — переводами, а
     * `alt_name`/`old_name` — только в синонимы.
     *
     * @param array       $namedetails теги из ответа Nominatim
     * @param string|null $primary     основное название записи
     *
     * @return array<string, string|null>
     */
    public static function fromNamedetails(array $namedetails, $primary = null)
    {
        $byLanguage = [];
        $generic = [];

        $primaryNormalized = $primary !== null ? \vyiiw\geo\Model\GeoModel::normalize($primary) : null;

        foreach ($namedetails as $tag => $value) {
            $tag = (string) $tag;
            $value = is_scalar($value) ? trim((string) $value) : '';

            if ($value === '') {
                continue;
            }

            if ($tag === 'name') {
                continue;
            }

            if (strncmp($tag, 'name:', 5) === 0) {
                $language = substr($tag, 5);

                foreach (self::split($value) as $name) {
                    $byLanguage[$name] = $language !== '' ? $language : null;
                }

                continue;
            }

            if (in_array($tag, self::OSM_TAGS, true)) {
                foreach (self::split($value) as $name) {
                    if (!isset($generic[$name])) {
                        $generic[$name] = null;
                    }
                }
            }
        }

        // «Москва» из name:ru не синоним, если это и есть название записи
        $out = [];

        foreach ($byLanguage as $name => $language) {
            if ($primaryNormalized !== null
                && \vyiiw\geo\Model\GeoModel::normalize($name) === $primaryNormalized
            ) {
                continue;
            }

            $out[$name] = $language;
        }

        foreach ($generic as $name => $language) {
            if (isset($out[$name])) {
                continue;
            }

            if ($primaryNormalized !== null
                && \vyiiw\geo\Model\GeoModel::normalize($name) === $primaryNormalized
            ) {
                continue;
            }

            $out[$name] = $language;
        }

        return $out;
    }

    /**
     * Разобрать ввод из админки: строка через запятую или массив.
     *
     * @param string|array|null $input
     *
     * @return string[]
     */
    public static function parse($input)
    {
        if (is_array($input)) {
            return self::clean($input);
        }

        return self::split((string) $input);
    }
}
