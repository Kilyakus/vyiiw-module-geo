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

use Yii;
use yii\helpers\Url;

/**
 * Url::to() для шаблонов модуля.
 *
 * Правила адресов модуля ([[\vyiiw\geo\Config\UrlRules::adminGroup()]]) ждут
 * АБСОЛЮТНЫЙ маршрут вида `/geo/admin/region/index`. Если передать в
 * Url::to() относительный `admin/region/index`, Yii склеит его с текущим
 * контроллером — именно так получалась битая ссылка
 * `/geo/admin/view?id=1` вместо `/admin/geo/regions/1`.
 *
 * Во вторых, id админских контроллеров модуля — `admin/region`, `admin/city`
 * (они лежат в папке Controller/admin), поэтому короткое `['update', 'id'=>3]`
 * тоже надо разворачивать в полный маршрут.
 *
 * Всё это прячет помощник:
 *
 *     use vyiiw\geo\Helper\GeoUrl;
 *
 *     GeoUrl::to(['region/index'])              // -> /admin/geo/regions
 *     GeoUrl::to(['region/update', 'id' => 3])  // -> /admin/geo/regions/3/update
 *     GeoUrl::to(['update', 'id' => 3])         // -> то же (контроллер — активный)
 */
class GeoUrl
{
    /** @var string корень маршрутов модуля */
    const MODULE = 'geo';

    /** @var string префикс админских контроллеров */
    const ADMIN = 'admin';

    /**
     * @param string|array $route  ['region/index'], ['update', 'id' => 3]
     * @param bool|string  $scheme см. Url::to()
     *
     * @return string
     */
    public static function to($route, $scheme = false)
    {
        return Url::to(self::route($route), $scheme);
    }

    /**
     * Привести маршрут к абсолютному виду внутри модуля.
     *
     * @param string|array $route
     *
     * @return string|array
     */
    public static function route($route)
    {
        if (is_string($route)) {
            return self::full($route);
        }

        if (!is_array($route) || $route === []) {
            return $route;
        }

        $route[0] = self::full((string) reset($route), true);

        return $route;
    }

    /**
     * Полный маршрут: `/geo/admin/<контроллер>/<действие>`.
     *
     * @param string $route      'region/index', 'update', 'admin/region/view'
     * @param bool   $shorten    true — допустим короткий вид без контроллера
     *
     * @return string
     */
    private static function full($route, $shorten = false)
    {
        $route = trim((string) $route);

        // пустой, внешний или уже абсолютный
        if ($route === '' || strpos($route, '://') !== false) {
            return $route;
        }
        if ($route[0] === '/') {
            // уже '/geo/admin/...' — как есть
            return $route;
        }

        $adminPrefix = self::ADMIN . '/';

        // 'admin/region/index' — регистр уже админский
        if (strncmp($route, $adminPrefix, strlen($adminPrefix)) === 0) {
            return '/' . self::MODULE . '/' . $route;
        }

        // 'geo/admin/...'
        if (strncmp($route, self::MODULE . '/', strlen(self::MODULE) + 1) === 0) {
            return '/' . $route;
        }

        $hasController = strpos($route, '/') !== false;

        if (!$hasController) {
            // 'update', 'view' — действие активного контроллера
            $controllerId = self::currentControllerId();

            if ($controllerId !== '') {
                return '/' . self::MODULE . '/' . $controllerId . '/' . $route;
            }

            return self::MODULE . '/' . self::ADMIN . '/' . $route;
        }

        // 'region/index' — контроллер в админской папке
        return '/' . self::MODULE . '/' . $adminPrefix . $route;
    }

    /**
     * id активного контроллера модуля (`admin/region`), без префикса модуля.
     *
     * @return string
     */
    private static function currentControllerId()
    {
        if (!class_exists('Yii', false) || Yii::$app === null) {
            return '';
        }

        $controller = Yii::$app->controller;

        if ($controller === null || $controller->module === null) {
            return '';
        }

        if ($controller->module->id !== self::MODULE) {
            return '';
        }

        return (string) $controller->id;
    }
}
