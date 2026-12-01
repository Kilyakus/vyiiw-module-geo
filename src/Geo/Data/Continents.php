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

use Yii;

/**
 * Континенты: код => название.
 *
 * Список был захардкожен прямо в `resources/views/admin/country/update.php`,
 * из-за чего миграция наполнения не могла им воспользоваться, а второй
 * список (для выпадающего фильтра) пришлось бы дублировать. Теперь это
 * единственный источник: и форма, и миграция, и любые внешние вызовы берут
 * значения отсюда.
 *
 * Коды — двухбуквенные, совместимы с колонкой `geo_country.continent`
 * (`string(2)`). Значение по умолчанию — [[DEFAULT_CODE]].
 *
 * @see \vyiiw\geo\Migration\m000000_000010_seed_countries
 */
final class Continents
{
    /** @var string континент по умолчанию для стран без явного значения */
    public const DEFAULT_CODE = 'EU';

    /**
     * Код => подпись на текущем языке.
     *
     * @return array<string, string>
     */
    public static function list()
    {
        return [
            'EU' => Yii::t('geo', 'Europe'),
            'AS' => Yii::t('geo', 'Asia'),
            'AF' => Yii::t('geo', 'Africa'),
            'NA' => Yii::t('geo', 'North America'),
            'SA' => Yii::t('geo', 'South America'),
            'OC' => Yii::t('geo', 'Oceania'),
            'AN' => Yii::t('geo', 'Antarctica'),
        ];
    }

    /**
     * Коды без названий — для валидатора и проверок.
     *
     * @return string[]
     */
    public static function codes()
    {
        return array_keys(self::list());
    }

    /**
     * Все ли известные коды переведены на текущий язык.
     *
     * Нужно проверке паритета: если добавили континент и забыли строку в
     * `resources/i18n/ru/geo.php`, форма покажет английское название.
     *
     * @return string[]
     */
    public static function missingTranslations()
    {
        $missing = [];

        foreach (self::list() as $code => $label) {
            if ($label === $code) {
                $missing[] = $code;
            }
        }

        return $missing;
    }
}
