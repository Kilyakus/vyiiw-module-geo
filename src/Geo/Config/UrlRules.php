<?php

/*
 * This file is part of the kilyakus/vyiiw-module-geo project.
 *
 * (c) Kilyakus <https://github.com/Kilyakus>
 *
 * For the full copyright and license information, please view
 * the LICENSE.md file that was distributed with this source code.
 */

namespace vyiiw\geo\Config;

use yii\web\GroupUrlRule;

/**
 * Правила адресов модуля.
 *
 * Две группы: публичная (`/geo/...`) и админская (`/admin/geo/...`).
 * Правила добавляются в начало списка UrlManager (`addRules(..., false)`),
 * поэтому они разбираются раньше общих правил приложения — ровно так же,
 * как это сделано в `vyiiw\user\Config\UrlRules`.
 *
 * Порядок внутри группы важен: статические адреса (`autocomplete`, `nearby`)
 * идут раньше `<id>/<slug>`, иначе «nearby» уедет в город с именем «nearby».
 */
final class UrlRules
{
    /** @var string id модуля — общий префикс маршрутов */
    public const DEFAULT_MODULE_ID = 'geo';

    /**
     * Публичная часть: только то, что нужно фронтенду.
     *
     * Полноценные страницы справочника (страна/регион/город) сделаны
     * необязательными: модуль в первую очередь источник данных, а не сайт.
     *
     * @return array<string, string>
     */
    public static function publicPatterns()
    {
        return [
            // автодополнение: /geo/suggest/cities?q=…
            // Порядок важен: точные адреса раньше образца, иначе
            // «nearby» разберётся как уровень `nearby` и уйдёт в index.
            'suggest/countries' => 'suggest/countries',
            'suggest/regions' => 'suggest/regions',
            'suggest/cities' => 'suggest/cities',
            'suggest/streets' => 'suggest/streets',
            'suggest/houses' => 'suggest/houses',
            'suggest/nearby' => 'suggest/nearby',
            'suggest/nearest' => 'suggest/nearest',
            'suggest/resolve' => 'suggest/resolve',
            'suggest/reverse' => 'suggest/reverse',
            'suggest/deep' => 'suggest/deep',
            // сколько объектов в каждом уровне — бейджи для фильтров
            'suggest/alias' => 'suggest/alias',
            'suggest/counts' => 'suggest/counts',
            // обратный адрес без записи в справочник
            'suggest/locate' => 'suggest/locate',
            'suggest/<level:[a-z]+>' => 'suggest/index',
            'suggest' => 'suggest/index',

            // SVG-флаг страны: /geo/flag/ru
            // Отдаётся точечно, без публикации всего каталога в assets/.
            'flag/continent' => 'flag/continent',
            'flag/<code:[A-Za-z]{2}>' => 'flag/render',
            'flag/render' => 'flag/render',

            // отдельные файлы ресурсов по белому списку: /geo/asset/map
            'asset/<name:[a-z]+>' => 'asset/index',
            'asset' => 'asset/index',
        ];
    }

    /**
     * Админская часть: управление справочниками.
     *
     * @return array<string, string>
     */
    public static function adminPatterns()
    {
        $patterns = [
            '' => 'admin/country/index',
        ];

        $map = [
            'continents' => 'admin/continent',
            'countries' => 'admin/country',
            'regions' => 'admin/region',
            'cities' => 'admin/city',
            'streets' => 'admin/street',
            'houses' => 'admin/house',
        ];

        foreach ($map as $segment => $controller) {
            $patterns[$segment] = $controller . '/index';

            /*
             * Континенты адресуются кодом (`AF`), а не id: таблицы у них
             * нет, и числового ключа не существует. Остальные уровни —
             * числом, как и раньше.
             */
            if ($segment === 'continents') {
                $patterns[$segment . '/<code:[A-Za-z]{2}>'] = $controller . '/view';
                $patterns[$segment . '/<code:[A-Za-z]{2}>/update'] = $controller . '/update';

                continue;
            }

            $patterns[$segment . '/create'] = $controller . '/create';
            $patterns[$segment . '/<id:\\d+>'] = $controller . '/view';
            $patterns[$segment . '/<id:\\d+>/update'] = $controller . '/update';
            $patterns[$segment . '/<id:\\d+>/delete'] = $controller . '/delete';
        }

        // вложенные списки
        $patterns['countries/<id:\\d+>/regions'] = 'admin/country/regions';
        $patterns['cities/<id:\\d+>/streets'] = 'admin/city/streets';

        // служебное
        $patterns['import'] = 'admin/import/index';
        $patterns['import/osm'] = 'admin/import/osm';
        $patterns['import/upload'] = 'admin/import/upload';
        $patterns['lookup'] = 'admin/lookup/index';
        $patterns['lookup/search'] = 'admin/lookup/search';
        $patterns['lookup/coords'] = 'admin/lookup/coords';

        return $patterns;
    }

    /**
     * Публичная группа.
     *
     * @param string $path
     * @param string $moduleId
     *
     * @return array
     */
    public static function publicGroup($path = 'geo', $moduleId = self::DEFAULT_MODULE_ID)
    {
        return [
            'class' => GroupUrlRule::class,
            'prefix' => trim($path, '/'),
            'routePrefix' => $moduleId,
            'rules' => self::publicPatterns(),
        ];
    }

    /**
     * Админская группа.
     *
     * @param string $adminPath
     * @param string $moduleId
     * @param string $controllerPrefix путь к классам админских контроллеров
     *
     * @return array
     */
    public static function adminGroup($adminPath = 'admin/geo', $moduleId = self::DEFAULT_MODULE_ID)
    {
        return [
            'class' => GroupUrlRule::class,
            'prefix' => trim($adminPath, '/'),
            // маршрут внутри модуля; папка контроллера (`admin`) добавляется
            // в самих шаблонах, иначе правило «countries» уедет в
            // `geo/admin/admin/country/index`
            'routePrefix' => $moduleId,
            'rules' => self::adminPatterns(),
        ];
    }

    /**
     * Совместимость со старыми адресами `/maps/country-list` и т. п.
     *
     * В `yii2-module-directory-shell` форма и расширенный поиск звали
     * `/maps/country-list`, `/maps/region-list`, `/maps/city-list`
     * (`views/items/_form.php:184`, `_AdvancedSearch.php:89/111/133`).
     * Модуль отдаёт те же данные по новым адресам, но старые правила
     * оставлены: иначе после замены `MapsController` на модуль формы
     * каталога молча перестанут заполнять списки.
     *
     * Отключается настройкой `Module::$legacyMapRoutes = false`.
     *
     * @return array<string, string>
     */
    public static function legacyPatterns()
    {
        return [
            'country-list' => 'suggest/countries',
            'region-list' => 'suggest/regions',
            'city-list' => 'suggest/cities',
            'street-list' => 'suggest/streets',
            'house-list' => 'suggest/houses',
            'get-locate' => 'suggest/nearest',
        ];
    }

    /**
     * Группа старых адресов.
     *
     * @param string $path
     * @param string $moduleId
     *
     * @return array
     */
    public static function legacyGroup($path = 'maps', $moduleId = self::DEFAULT_MODULE_ID)
    {
        return [
            'class' => GroupUrlRule::class,
            'prefix' => trim($path, '/'),
            'routePrefix' => $moduleId,
            'rules' => self::legacyPatterns(),
        ];
    }

    /**
     * Обе группы: админская первой, чтобы её правила разбирались раньше.
     *
     * @param string $path
     * @param string $adminPath
     * @param string $moduleId
     *
     * @return array
     */
    public static function all($path = 'geo', $adminPath = 'admin/geo', $moduleId = self::DEFAULT_MODULE_ID, $legacy = true)
    {
        $rules = [
            self::adminGroup($adminPath, $moduleId),
            self::publicGroup($path, $moduleId),
        ];

        if ($legacy) {
            $rules[] = self::legacyGroup('maps', $moduleId);
        }

        return $rules;
    }
}
