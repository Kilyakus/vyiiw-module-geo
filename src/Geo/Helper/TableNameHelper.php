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

use vyiiw\geo\Module;
use Yii;

/**
 * Единая точка, где решается, как называются таблицы модуля.
 *
 * Сделано так же, как в `vyiiw\user\Helper\TableNameHelper`: модуль может
 * задать свою приставку (`Module::$tablePrefix`), и тогда имена строятся с ней,
 * не полагаясь на `db->tablePrefix`.
 *
 *  - `null` (по умолчанию) — приставка компонента `db`, то есть штатный
 *    механизм Yii: `{{%geo_country}}`;
 *  - `''` — без приставки вообще;
 *  - `'geo_'` — приставка модуля приоритетна: `geo_country`.
 *
 * Приставка приписывается слева к полному имени: `geo_` + `country`.
 */
class TableNameHelper
{
    /**
     * Имена без приставки. Полные имена по умолчанию — `geo_country` и т.д.
     */
    public const COUNTRY = 'geo_country';
    public const REGION = 'geo_region';
    public const CITY = 'geo_city';
    public const STREET = 'geo_street';
    public const HOUSE = 'geo_house';
    public const PLACE = 'geo_place';
    public const ALIAS = 'geo_alias';
    public const CITY_ASSIGN = 'geo_city_assign';

    /**
     * Кэш границ объектов для карты в форме.
     *
     * Не сущность справочника: служебная таблица, которую наполняет
     * [[\vyiiw\geo\Service\MapBounds]] ответами OpenStreetMap.
     */
    public const MAP_BOUNDS = 'geo_map_bounds';

    /**
     * Приставка модуля.
     *
     * @return string|null null — взять приставку у компонента `db`
     */
    public static function modulePrefix()
    {
        $module = static::module();

        if ($module === null || $module->tablePrefix === null) {
            return null;
        }

        return (string) $module->tablePrefix;
    }

    /**
     * Приставка, с которой реально строятся имена.
     *
     * @return string
     */
    public static function prefix()
    {
        $prefix = static::modulePrefix();

        if ($prefix === null) {
            $prefix = (string) static::connectionPrefix();
        }

        return $prefix;
    }

    /**
     * Имя таблицы как оно есть в базе: `geo_country`.
     *
     * @param string $name имя без приставки, одна из констант класса
     *
     * @return string
     */
    public static function raw($name)
    {
        return static::prefix() . $name;
    }

    /**
     * Имя таблицы для Yii: `{{%geo_country}}` или `{{geo_country}}`.
     *
     * Второй вид нужен, когда приставка известна модулю, но не соединению:
     * так Yii не подставит свою приставку повторно.
     *
     * @param string $name имя без приставки
     *
     * @return string
     */
    public static function quoted($name)
    {
        if (static::modulePrefix() !== null) {
            return '{{' . static::modulePrefix() . $name . '}}';
        }

        return '{{%' . $name . '}}';
    }

    /**
     * Соответствие «логическое имя => имя без приставки» для всех таблиц.
     *
     * @return array<string, string>
     */
    public static function all()
    {
        return [
            'country' => self::COUNTRY,
            'region' => self::REGION,
            'city' => self::CITY,
            'street' => self::STREET,
            'house' => self::HOUSE,
            'place' => self::PLACE,
            'alias' => self::ALIAS,
            'cityAssign' => self::CITY_ASSIGN,
            'mapBounds' => self::MAP_BOUNDS,
        ];
    }

    /**
     * @return string
     */
    protected static function connectionPrefix()
    {
        $db = Yii::$app->get('db', false);

        if ($db instanceof \yii\db\Connection) {
            return (string) $db->tablePrefix;
        }

        return '';
    }

    /**
     * @return Module|null
     */
    protected static function module()
    {
        $app = Yii::$app;
        if ($app === null || !$app->hasModule('geo')) {
            return null;
        }

        $module = $app->getModule('geo');

        return $module instanceof Module ? $module : null;
    }
}
