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
     * Код => английское название.
     *
     * Континенты статичные: отдельной таблицы нет, править можно только
     * переводы. Английское название — то, что показывается, когда
     * перевода для языка интерфейса нет (ровно как колонка `name` у
     * стран).
     *
     * @return array<string, string>
     */
    public static function names()
    {
        return [
            'EU' => 'Europe',
            'AS' => 'Asia',
            'AF' => 'Africa',
            'NA' => 'North America',
            'SA' => 'South America',
            'OC' => 'Oceania',
            'AN' => 'Antarctica',
        ];
    }

    /**
     * Приблизительные границы материка для кадра карты.
     *
     * `[южная широта, западная долгота, северная широта, восточная долгота]`.
     * Нужны, когда у материка нет ни одной страны с координатами:
     * карта показывает весь материк, а не точку в океане.
     *
     * @param string $code
     *
     * @return array{0: float, 1: float, 2: float, 3: float}|null
     */
    public static function bounds($code)
    {
        /*
         * Рамка — материк, а не все страны каталога. Шпицберген (78°
         * с.ш.) и Алеуты (−170° з.д.) тоже «европейские» и
         * «американские» записи, но если тянуть кадр до них, Европа
         * сжимается в пятно на зуме 2. Такие выбросы отсекает
         * [[\vyiiw\geo\Controller\admin\ContinentController::expandBounds()]]:
         * кадр расширяется только под те точки, что рядом с материком.
         */
        $bounds = [
            // юг, запад, север, восток
            'EU' => [34.5, -25.0, 72.0, 45.0],
            'AS' => [-11.0, 25.0, 78.0, 180.0],
            'AF' => [-35.0, -25.0, 37.5, 52.0],
            'NA' => [7.0, -170.0, 72.0, -52.0],
            'SA' => [-56.0, -82.0, 13.0, -34.0],
            'OC' => [-48.0, 110.0, 0.0, 180.0],
            /*
             * Южный полюс — предел Меркатора (−85.05°, см. geomap.js).
             * Раньше стояло −90: в проекции Меркатора это бесконечность,
             * кадр ломался, зум получался NaN, и карта не рисовалась
             * вовсе. Антарктида целиком лежит южнее −60°, так что
             * обрезанные 5° у полюса ничего не показывают, зато карта
             * работает.
             */
            'AN' => [-84.0, -180.0, -60.0, 180.0],
        ];

        return $bounds[strtoupper(trim((string) $code))] ?? null;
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
