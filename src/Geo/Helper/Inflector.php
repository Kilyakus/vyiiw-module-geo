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

use vyiiw\geo\Model\City;
use vyiiw\geo\Model\Country;
use vyiiw\geo\Model\Region;

/**
 * Падежи географических названий — для заголовков и описаний страниц.
 *
 * В старом коде это делал сторонний пакет `morphos/russian`
 * (`GeographicalNamesInflection::getCase($name, 'родительный')`) в
 * `LocationSeoHelper`. Пакет хороший, но тянет за собой зависимость
 * ради одной функции и рассчитан на любые слова.
 *
 * Здесь — склонение только того, что реально приходит из справочника:
 * стран, регионов и городов, и только в двух падежах, которые нужны
 * текстам: родительный («в городе Екатеринбурге») и предложный
 * («в Екатеринбурге»). Для остального названия возвращаются как есть —
 * лучше без склонения, чем с ошибкой.
 *
 * Правила — упрощённые, по окончанию:
 *
 *   Москва    → Москвы / в Москве
 *   Тюмень    → Тюмени / в Тюмени
 *   Нижневартовск → Нижневартовска / в Нижневартовске
 *   Пермь     → Перми / в Перми
 *
 * Названия с неславянскими окончаниями («Санкт-Петербург» склоняется,
 * «Сочи» — нет) определяются по списку исключений.
 */
final class Inflector
{
    /** @var string родительный падеж: «достопримечательности Екатеринбурга» */
    public const GENITIVE = 'genitive';

    /** @var string предложный: «достопримечательности в Екатеринбурге» */
    public const PREPOSITIONAL = 'prepositional';

    /**
     * Несклоняемые названия.
     *
     * @var string[]
     */
    private const INDECLINABLE = [
        'сочи', 'сухуми', 'батуми', 'тулуза', 'шамбери',
        'бордо', 'конго', 'перу', 'чили', 'мали', 'гаити',
    ];

    /**
     * Склонённое название.
     *
     * @param string $name  как в справочнике
     * @param string $case  genitive | prepositional
     * @param string $level country | region | city — влияет на правила
     *
     * @return string исходное название, если склонение не удалось
     */
    public static function caseOf($name, $case = self::GENITIVE, $level = 'city')
    {
        $name = trim((string) $name);

        if ($name === '') {
            return '';
        }

        $lower = mb_strtolower($name, 'UTF-8');

        if (in_array($lower, self::INDECLINABLE, true)) {
            return $name;
        }

        // несколько слов («Ханты-Мансийский автономный округ», «Ростов-на-Дону»):
        // склоняем только последнее, остальное не трогаем — так меньше
        // шансов испортить официальное название
        if (preg_match('/\s/u', $name)) {
            return self::caseOfCompound($name, $case);
        }

        return self::caseOfWord($name, $case, $level);
    }

    /**
     * Название с предлогом: «в Екатеринбурге», «из Екатеринбурга».
     *
     * @param string $name
     * @param string $preposition в | из | до | на
     *
     * @return string
     */
    public static function withPreposition($name, $preposition = 'в')
    {
        $case = in_array($preposition, ['из', 'до', 'от'], true)
            ? self::GENITIVE
            : self::PREPOSITIONAL;

        return $preposition . ' ' . self::caseOf($name, $case);
    }

    /**
     * Заголовок по шаблону с подстановкой.
     *
     * Шаблон как в старом `LocationSeoHelper`: `{city}` — именительный,
     * `{city:родительный}` — родительный, `{city:предложный}` — предложный.
     *
     *     Inflector::template('Достопримечательности {city:genitive}', [
     *         'city' => 'Екатеринбург',
     *     ]);
     *     // «Достопримечательности Екатеринбурга»
     *
     * @param string $template
     * @param array  $values level => название
     * @param array  $levels level => тип (country/region/city), необязательно
     *
     * @return string
     */
    public static function template($template, array $values, array $levels = [])
    {
        if (!preg_match_all('/\{([a-z_]+)(?::([a-zа-я]+))?}/u', (string) $template, $matches, PREG_SET_ORDER)) {
            return (string) $template;
        }

        $out = (string) $template;

        foreach ($matches as $match) {
            $key = $match[1];
            $case = $match[2] ?? '';

            if (!isset($values[$key]) || $values[$key] === '') {
                // пустая подстановка: убираем вместе с висящей запятой
                $out = str_replace($match[0], '', $out);
                continue;
            }

            $value = (string) $values[$key];

            switch (mb_strtolower($case)) {
                case 'родительный':
                case 'genitive':
                    $value = self::caseOf($value, self::GENITIVE, $levels[$key] ?? 'city');
                    break;

                case 'предложный':
                case 'prepositional':
                    $value = self::caseOf($value, self::PREPOSITIONAL, $levels[$key] ?? 'city');
                    break;

                default:
                    // именительный — как есть
                    break;
            }

            $out = str_replace($match[0], $value, $out);
        }

        return trim(preg_replace('/\s*,\s*,/u', ',', preg_replace('/\s{2,}/u', ' ', $out)), " ,");
    }

    /**
     * Полный адресный путь объекта для заголовка и хлебных крошек.
     *
     * @param \vyiiw\geo\Model\Country|null $country
     * @param \vyiiw\geo\Model\Region|null  $region
     * @param \vyiiw\geo\Model\City|null    $city
     *
     * @return array<int, array{label: string, model: object|null}>
     */
    public static function path($country = null, $region = null, $city = null)
    {
        $out = [];

        foreach ([$country, $region, $city] as $model) {
            if ($model === null) {
                continue;
            }

            $label = method_exists($model, 'getDisplayName')
                ? $model->getDisplayName()
                : (string) $model->name;

            if ($label !== '') {
                $out[] = ['label' => $label, 'model' => $model];
            }
        }

        return $out;
    }

    /**
     * Склонение одного слова.
     *
     * @param string $name
     * @param string $case
     * @param string $level
     *
     * @return string
     */
    private static function caseOfWord($name, $case, $level)
    {
        $lower = mb_strtolower($name, 'UTF-8');
        $last = mb_substr($lower, -1, 1, 'UTF-8');
        $last2 = mb_substr($lower, -2, 2, 'UTF-8');

        // -ово / -ево / -ино / -ыно: Кемерово, Биробиджан не склоняются
        // по общему правилу — оставляем как есть
        if (in_array($last2, ['ов', 'ев', 'ин', 'ын'], true) && mb_substr($lower, -1) === 'о') {
            return $name;
        }

        $stem = mb_substr($name, 0, -1, 'UTF-8');

        // -------- предложный: «в Москве», «в Тюмени» --------
        if ($case === self::PREPOSITIONAL) {
            if ($last === 'а') {
                return $stem . 'е';
            }

            if ($last === 'я') {
                return mb_substr($name, 0, -1, 'UTF-8') . 'е';
            }

            // «Тюмень» → «Тюмени»: отбрасываем «ь» и добавляем «и»
            if ($last === 'ь') {
                return mb_substr($name, 0, -1, 'UTF-8') . 'и';
            }

            if ($last === 'й') {
                return mb_substr($name, 0, -1, 'UTF-8') . 'е';
            }

            if (in_array($last, ['о', 'е', 'ы', 'и', 'у', 'ю', 'э'], true)) {
                return $name;
            }

            // согласная: Нижневартовск → Нижневартовске
            return $name . 'е';
        }

        // -------- родительный: «Москвы», «Тюмени» --------
        if ($last === 'а') {
            return $stem . 'ы';
        }

        if ($last === 'я') {
            return mb_substr($name, 0, -1, 'UTF-8') . 'и';
        }

        // «Пермь» → «Перми», «Рязань» → «Рязани»
        if ($last === 'ь') {
            return mb_substr($name, 0, -1, 'UTF-8') . 'и';
        }

        if ($last === 'й') {
            return mb_substr($name, 0, -1, 'UTF-8') . 'я';
        }

        if (in_array($last, ['о', 'е', 'ы', 'и', 'у', 'ю', 'э'], true)) {
            return $name;
        }

        return $name . 'а';
    }

    /**
     * Склонение составного названия: последнее слово.
     *
     * «Ростов-на-Дону» и «Ханты-Мансийский автономный округ» — не
     * трогаем: официальные названия регионов нужны в документах как
     * есть, а не в падеже, который мы угадали.
     *
     * @param string $name
     * @param string $case
     *
     * @return string
     */
    private static function caseOfCompound($name, $case)
    {
        // официальные названия регионов и «-на-Дону» не склоняем
        if (preg_match('/\b(округ|область|край|республика|автономн)/iu', $name)
            || preg_match('/-на-/iu', $name)) {
            return $name;
        }

        $parts = preg_split('/(\s+)/u', $name, -1, PREG_SPLIT_DELIM_CAPTURE);

        for ($i = count($parts) - 1; $i >= 0; $i--) {
            if (trim($parts[$i]) === '') {
                continue;
            }

            $parts[$i] = self::caseOfWord($parts[$i], $case, 'city');

            break;
        }

        return implode('', $parts);
    }
}
