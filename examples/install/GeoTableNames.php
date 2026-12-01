<?php

namespace app\install\modules;

/**
 * Имена таблиц VYiiW Geography под текущий конфиг.
 *
 * Мастер не должен знать, как называются таблицы в базе. Имя = базовое имя
 * модуля (`geo_country`) + приставка, которая приходит из одного из двух мест:
 *
 *   • Module::$tablePrefix — опция модуля 'geo' в конфиге приложения;
 *   • db->tablePrefix      — компонент соединения.
 *
 * Три уровня разрешения, от точного к запасному:
 *
 *   1. TableNameHelper пакета (vyiiw\geo\Helper\TableNameHelper) — источник
 *      истины: сам модуль, его модели и миграции считают имена им.
 *   2. Хелпера нет (старая версия пакета), но модуль 'geo' подключён —
 *      приставка берётся из Module::$tablePrefix.
 *   3. Ни хелпера, ни модуля — приставка берётся из db->tablePrefix.
 *
 * Уровни 2–3 дают ровно те же имена, что вернул бы хелпер: формула одна.
 * Это важно для установщика — он работает ДО того, как модуль добавлен
 * в config/web.php, когда Module::$tablePrefix ещё недоступен.
 */
class GeoTableNames
{
    /** Класс-источник истины в пакете kilyakus/vyiiw-module-geo. */
    const HELPER = 'vyiiw\geo\Helper\TableNameHelper';

    /** @var array<string, string> кэш «логическое имя => имя для Yii» на запрос */
    private static $cache = [];

    /**
     * Базовые имена таблиц модуля (без приставки).
     *
     * Дублируется в VYiiWGeoModule::BASE_TABLES намеренно: константа класса
     * модуля не должна зависеть от загрузки этого файла.
     *
     * @return array<string, string>
     */
    public static function baseTables()
    {
        return [
            'country' => 'geo_country',
            'region' => 'geo_region',
            'city' => 'geo_city',
            'street' => 'geo_street',
            'house' => 'geo_house',
            'place' => 'geo_place',
            'alias' => 'geo_alias',
            'cityAssign' => 'geo_city_assign',
        ];
    }

    /**
     * Доступен ли хелпер пакета (версия с TableNameHelper).
     *
     * @return bool
     */
    public static function available()
    {
        return class_exists(self::HELPER);
    }

    /**
     * Реальное имя таблицы в формате Yii по логическому ключу.
     *
     * @param string $logical country, region, city, street, house, place,
     *                        alias, cityAssign
     *
     * @return string например '{{%geo_country}}', '{{v_geo_country}}', '{{geo_country}}'
     */
    public static function resolve($logical)
    {
        $logical = (string) $logical;

        if ($logical === '') {
            return $logical;
        }

        if (isset(self::$cache[$logical])) {
            return self::$cache[$logical];
        }

        $base = self::base($logical);
        if ($base === null) {
            // это не логический ключ (например готовое '{{%geo_country}}')
            return self::$cache[$logical] = $logical;
        }

        // 1. хелпер пакета — самый точный путь
        if (self::available()) {
            $map = @call_user_func([self::HELPER, 'all']);
            if (is_array($map) && isset($map[$logical])) {
                $quoted = @call_user_func([self::HELPER, 'quoted'], (string) $map[$logical]);
                if (is_string($quoted) && $quoted !== '') {
                    return self::$cache[$logical] = $quoted;
                }
            }
        }

        // 2–3. хелпера нет — считаем сами по той же формуле
        return self::$cache[$logical] = self::quote($base, self::prefix());
    }

    /**
     * Имя таблицы как оно физически записано в базе (без {{}}).
     *
     * @param string $logical
     *
     * @return string например 'geo_country'
     */
    public static function raw($logical)
    {
        $logical = (string) $logical;

        if (self::available()) {
            $map = @call_user_func([self::HELPER, 'all']);
            if (is_array($map) && isset($map[$logical])) {
                $raw = @call_user_func([self::HELPER, 'raw'], (string) $map[$logical]);
                if (is_string($raw) && $raw !== '') {
                    return $raw;
                }
            }
        }

        $base = self::base($logical);

        return $base === null ? $logical : self::prefix() . $base;
    }

    /**
     * Какая приставка реально применяется и откуда она взялась.
     *
     * @return string например 'prefix "v_" (module)', 'no table prefix'
     */
    public static function describe()
    {
        $modulePrefix = self::modulePrefix();
        $prefix = self::prefix();

        if ($prefix === '') {
            return 'no table prefix';
        }

        return 'prefix "' . $prefix . '" (' . ($modulePrefix !== null ? 'module' : 'db') . ')';
    }

    /**
     * Сбросить кэш (например после смены конфигурации в том же процессе).
     */
    public static function reset()
    {
        self::$cache = [];
    }

    // =========================================================================
    // Внутреннее
    // =========================================================================

    /**
     * @param string $logical
     *
     * @return string|null базовое имя или null, если ключ неизвестен
     */
    private static function base($logical)
    {
        $map = self::baseTables();

        return isset($map[$logical]) ? $map[$logical] : null;
    }

    /**
     * Приставка из Module::$tablePrefix, если модуль 'geo' подключён в конфиге.
     *
     * @return string|null null = модуля нет или он наследует db-приставку
     */
    private static function modulePrefix()
    {
        if (!class_exists('Yii') || \Yii::$app === null || !\Yii::$app->hasModule('geo')) {
            return null;
        }

        $module = \Yii::$app->getModule('geo');
        if (!isset($module->tablePrefix) || $module->tablePrefix === null) {
            return null;
        }

        return (string) $module->tablePrefix;
    }

    /**
     * Действующая приставка: модуль, иначе соединение, иначе пусто.
     *
     * @return string
     */
    private static function prefix()
    {
        $modulePrefix = self::modulePrefix();
        if ($modulePrefix !== null) {
            return $modulePrefix;
        }

        if (!class_exists('Yii') || \Yii::$app === null || !\Yii::$app->has('db')) {
            return '';
        }

        try {
            $prefix = \Yii::$app->db->tablePrefix;

            return is_string($prefix) ? $prefix : '';
        } catch (\Exception $e) {
            return '';
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * Имя в формате Yii.
     *
     * @param string $base
     * @param string $prefix
     *
     * @return string
     */
    private static function quote($base, $prefix)
    {
        return $prefix === '' ? '{{' . $base . '}}' : '{{' . $prefix . $base . '}}';
    }
}
