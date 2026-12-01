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
 * Мелочи, которые нужны всем миграциям модуля.
 */
class MigrationHelper
{
    /**
     * Опции таблицы под конкретный драйвер — SQL-фрагментом после `)`.
     *
     * `Migration::createTable()` принимает третьим аргументом строку,
     * а не массив: массив превращается в «Array» через приведение типа
     * и запрос падает с `Array to string conversion`.
     *
     * @param string $driverName значение `$this->db->driverName`
     *
     * @return string|null
     */
    public static function resolveTableOptions($driverName)
    {
        if (static::isMySql($driverName)) {
            return 'ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';
        }

        return null;
    }

    /**
     * Имя индекса или внешнего ключа с той же приставкой, что и у таблиц.
     *
     * `{{%...}}` для этого не подходит: Yii подставит приставку соединения,
     * а если приставку задал модуль — в имени окажутся две.
     *
     * @param string $name имя без приставки
     *
     * @return string
     */
    public static function constraintName($name)
    {
        return TableNameHelper::prefix() . $name;
    }

    /**
     * @param string $driverName
     *
     * @return bool
     */
    public static function isMySql($driverName)
    {
        return strpos($driverName, 'mysql') !== false || strpos($driverName, 'maria') !== false;
    }

    /**
     * @param string $driverName
     *
     * @return bool
     */
    public static function isMicrosoftSQLServer($driverName)
    {
        return strpos($driverName, 'sqlsrv') !== false || strpos($driverName, 'dblib') !== false;
    }

    /**
     * Правило ON DELETE, которое понимает конкретная СУБД.
     *
     * @param string $driverName
     *
     * @return string
     */
    public static function restrictRule($driverName)
    {
        return static::isMicrosoftSQLServer($driverName) ? 'NO ACTION' : 'RESTRICT';
    }
}
