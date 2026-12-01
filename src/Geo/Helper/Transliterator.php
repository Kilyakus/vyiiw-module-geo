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

use vyiiw\geo\Model\GeoModel;

/**
 * Латинское написание русских названий.
 *
 * В старом модуле каждое название хранилось дважды — `name_ru` и
 * `name_en`, — и поиск шёл по обоим полям через `LIKE`. Но `name_en` у
 * большинства российских городов оставался пустым: переводчик есть не
 * всегда, а «Екатеринбург» → «Ekaterinburg» руками никто не вводит.
 * Поэтому человек с английской раскладкой не находил ничего.
 *
 * Здесь латинская форма получается из русской детерминированно, ГОСТ
 * 7.79-2000 (система Б, упрощённая), и годится не для печати на визитке,
 * а ровно для поиска: «Спортивная» → «Sportivnaya», «Екатеринбург» →
 * «Ekaterinburg».
 *
 * Что не решается транслитерацией — это разные названия одного города
 * («Санкт-Петербург» / «Saint Petersburg»). Для них остаются синонимы
 * (`geo_alias`), которые `LocalityResolver` уже пополняет.
 */
final class Transliterator
{
    /**
     * Таблица ГОСТ 7.79-2000, система Б.
     *
     * Порядок важен: сначала многобуквенные сочетания, потом одиночные,
     * иначе «ё» разложится как «е» + «о».
     *
     * @var array<string, string>
     */
    private const MAP = [
        'ё' => 'yo', 'ж' => 'zh', 'ц' => 'cz', 'ч' => 'ch', 'ш' => 'sh',
        'щ' => 'shh', 'ъ' => '``', 'ы' => 'y`', 'ь' => '`', 'э' => 'e`',
        'ю' => 'yu', 'я' => 'ya',
        'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd',
        'е' => 'e', 'з' => 'z', 'и' => 'i', 'й' => 'j', 'к' => 'k',
        'л' => 'l', 'м' => 'm', 'н' => 'n', 'о' => 'o', 'п' => 'p',
        'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u', 'ф' => 'f',
        'х' => 'x', 'ъ' => '``',
    ];

    /**
     * Упрощённая (бытовая) таблица — она и уходит в поиск.
     *
     * ГОСТ с диакритикой («cz», «shh», обратные кавычки) для поиска
     * вреден: пользователь наберёт «Tsvetnoy», а не «Czv`etnoj». Поэтому
     * в БД пишется эта таблица, а строгая остаётся выше для отчётов.
     *
     * @var array<string, string>
     */
    private const SEARCH_MAP = [
        'ё' => 'e', 'ж' => 'zh', 'ц' => 'ts', 'ч' => 'ch', 'ш' => 'sh',
        'щ' => 'sch', 'ъ' => '', 'ы' => 'y', 'ь' => '', 'э' => 'e',
        'ю' => 'yu', 'я' => 'ya', 'й' => 'y', 'х' => 'h',
    ];

    /**
     * Обратная таблица: одна латинская буква → кириллица.
     *
     * Используется только `toCyrillic()`, группы вроде «sh»/«zh»
     * разбираются отдельно — до этой таблицы.
     *
     * @var array<string, string>
     */
    private const LATIN_TO_CYRILLIC = [
        'a' => 'а', 'b' => 'б', 'v' => 'в', 'g' => 'г', 'd' => 'д',
        'e' => 'е', 'z' => 'з', 'i' => 'и', 'k' => 'к', 'l' => 'л',
        'm' => 'м', 'n' => 'н', 'o' => 'о', 'p' => 'п', 'r' => 'р',
        's' => 'с', 't' => 'т', 'u' => 'у', 'f' => 'ф', 'h' => 'х',
        'c' => 'ц', 'q' => 'к', 'w' => 'в', 'x' => 'кс', 'j' => 'й',
    ];

    /**
     * Латинская форма строки для поиска.
     *
     * @param string $value
     *
     * @return string
     */
    public static function toLatin($value)
    {
        $value = trim((string) $value);

        if ($value === '') {
            return '';
        }

        $value = mb_strtolower($value, 'UTF-8');

        $out = '';
        $length = mb_strlen($value, 'UTF-8');

        for ($i = 0; $i < $length; $i++) {
            $char = mb_substr($value, $i, 1, 'UTF-8');

            if (isset(self::SEARCH_MAP[$char])) {
                $out .= self::SEARCH_MAP[$char];
                continue;
            }

            if (isset(self::MAP[$char])) {
                $out .= self::MAP[$char];
                continue;
            }

            $out .= $char;
        }

        // «Москва» → «moskva», но искать будут и «Moskva», и «moskva»
        return strtolower(preg_replace('/\s+/u', ' ', $out));
    }

    /**
     * Все правдоподобные латинские написания строки.
     *
     * Одна таблица не покрывает привычки набора: «Екатеринбург» пишут и
     * «Ekaterinburg», и «Yekaterinburg»; «Щёлково» — «Shchelkovo»,
     * «Schelkovo» и «Shcholkovo». Поэтому в поиск уходит несколько
     * вариантов сразу, по одному `LIKE` на каждый.
     *
     * Варианты не комбинируются между собой (иначе «Щёлково» дало бы
     * восемь строк), а меняется одна группа звуков за раз:
     *
     *  - «е» в начале слова и после гласной/мягкого знака → «ye»;
     *  - «ё» → «yo» (в базовой таблице она уже «e»);
     *  - «й» в конце → «y» и «i»;
     *  - «кс» → «x»;
     *  - «щ» → «sch»/«shch» (базовая — «sch»).
     *
     * @param string $value
     *
     * @return string[] первый вариант — базовый `toLatin()`
     */
    public static function variants($value)
    {
        $base = self::toLatin($value);

        if ($base === '') {
            return [''];
        }

        $variants = [$base];

        // «е» → «ye»: начало слова и позиция после гласной
        $ye = preg_replace('/(^|[aeiouy])e/u', '$1ye', $base);
        if ($ye !== null && $ye !== $base) {
            $variants[] = $ye;
        }

        // «ё» набирают и как «yo»: «Королёв» → «korolyov»
        $source = mb_strtolower(trim((string) $value), 'UTF-8');
        if (mb_strpos($source, 'ё') !== false) {
            $variants[] = str_replace('e', 'yo', $base);
        }

        // «кс» → «x»: «Александр» → «alexandr»
        if (mb_strpos($base, 'ks') !== false) {
            $variants[] = str_replace('ks', 'x', $base);
        }

        // «щ» набирают как «shch»: «Щёлково» → «shcholkovo»
        if (mb_strpos($base, 'sch') !== false) {
            $variants[] = str_replace('sch', 'shch', $base);
        }

        // если на входе латиница — добавляем кириллические прочтения:
        // «Yekaterinburg» должно найти город с русским `name`
        if (self::isLatin($value)) {
            foreach (self::toCyrillic($value) as $cyrillic) {
                $variants[] = $cyrillic;
            }
        }

        // убираем лишние пробелы, повторы и пустые варианты
        $out = [];

        foreach ($variants as $variant) {
            $variant = trim(preg_replace('/\s+/u', ' ', $variant));

            if ($variant !== '' && !in_array($variant, $out, true)) {
                $out[] = $variant;
            }
        }

        return $out === [] ? [$base] : $out;
    }

    /**
     * Кириллические прочтения латинской строки.
     *
     * `whereTerm()` в запросах модуля не умеет искать по выражению:
     * транслитерировать колонку `name` каждого города на каждый запрос
     * слишком дорого. Поэтому идём от ввода: «yekaterinburg» →
     * «екатеринбург», и дальше обычный `LIKE '%екатеринбург%'` находит
     * «Екатеринбург», «Екатеринбурга» и «ЕКАТЕРИНБУРГ» (коллация
     * регистронезависима).
     *
     * Возвращаются только варианты, отличные от исходной строки, — по
     * одному на каждую правдоподобную трактовку группы букв:
     *
     *     yekaterinburg → екатеринбург, ёкатеринбург (через «ye» → «е»)
     *     shcholkovo    → щёлково, шчолково
     *     alexandr      → александр
     *
     * @param string $value
     *
     * @return string[]
     */
    public static function toCyrillic($value)
    {
        $value = mb_strtolower(trim((string) $value), 'UTF-8');

        if ($value === '' || !self::isLatin($value)) {
            return [];
        }

        $groups = [
            'shch' => ['щ'],
            'sch' => ['щ', 'сч', 'шч'],
            'yo' => ['ё', 'е'],
            'ye' => ['е', 'ё'],
            'zh' => ['ж'],
            'kh' => ['х'],
            'ts' => ['ц'],
            'ch' => ['ч'],
            'sh' => ['ш'],
            'yu' => ['ю'],
            'ya' => ['я'],
            // «Rossiya» → «Россия», а не «Российа»: группа длиннее, чем «iy»
            'iya' => ['ия', 'ья'],
            'iy' => ['ий', 'ый'],
            'yy' => ['ый'],
            'y' => ['ы', 'й', 'ь'],
        ];

        // длинные группы — первыми, иначе «ch» съест «shch»
        $tokens = [];
        $length = mb_strlen($value, 'UTF-8');
        $i = 0;

        while ($i < $length) {
            $matched = false;

            foreach ($groups as $latin => $cyrillic) {
                $size = mb_strlen($latin, 'UTF-8');


                if (mb_substr($value, $i, $size, 'UTF-8') !== $latin) {
                    continue;
                }

                $tokens[] = $cyrillic;
                $i += $size;
                $matched = true;
                break;
            }

            if ($matched) {
                continue;
            }

            $char = mb_substr($value, $i, 1, 'UTF-8');
            $single = self::LATIN_TO_CYRILLIC[$char] ?? $char;

            $tokens[] = [$single];
            $i++;
        }

        // декартово произведение, но с потолком: «schschsch» не должен
        // порождать сотни вариантов на один запрос
        $variants = [''];

        foreach ($tokens as $options) {
            $next = [];

            foreach ($variants as $prefix) {
                foreach ($options as $option) {
                    $next[] = $prefix . $option;

                    if (count($next) >= 24) {
                        break 2;
                    }
                }
            }

            $variants = $next;
        }

        $out = [];

        foreach ($variants as $variant) {
            if ($variant !== $value && !in_array($variant, $out, true)) {
                $out[] = $variant;
            }
        }

        return $out;
    }

    /**
     * Нормализованная латиница — та же нормализация, что и у GeoModel.
     *
     * @param string $value
     *
     * @return string
     */
    public static function normalize($value)
    {
        return GeoModel::normalize(self::toLatin($value));
    }

    /**
     * Похоже ли введённое на латиницу.
     *
     * Нужно, чтобы не гонять транслитерацию, когда человек печатает
     * по-русски: тогда хватает обычного поиска.
     *
     * @param string $value
     *
     * @return bool
     */
    public static function isLatin($value)
    {
        return (bool) preg_match('/^[\p{Latin}\d\s\-.,\'()]+$/u', trim((string) $value));
    }
}
