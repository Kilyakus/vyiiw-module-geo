<?php

/*
 * This file is part of the kilyakus/vyiiw-module-geo project.
 *
 * (c) Kilyakus <https://github.com/Kilyakus>
 *
 * For the full copyright and license information, please view
 * the LICENSE.md file that was distributed with this source code.
 */

namespace vyiiw\geo;

use vyiiw\geo\Contract\GeocoderInterface;
use vyiiw\geo\Service\Geocoder\NominatimGeocoder;
use vyiiw\geo\Service\LocalityResolver;
use Yii;
use yii\base\Application;
use yii\base\BootstrapInterface;
use yii\web\UrlManager;

/**
 * Бутстрап модуля.
 *
 * Два способа подключения, оба рабочие:
 *
 *  1. `'bootstrap' => ['geo']` — приложение найдёт модуль и вызовет у
 *     него `Module::bootstrap()`, который делегирует сюда;
 *  2. `'bootstrap' => ['vyiiw\\geo\\Bootstrap']` — класс создаётся
 *     напрямую, без опоры на идентификатор модуля.
 *
 * Внутри: регистрация правил адресов и привязок в контейнере. Без правил
 * адресов `/geo/suggest/cities` разберётся общими правилами приложения
 * как `geo/default/index`, то есть 404.
 */
class Bootstrap implements BootstrapInterface
{
    /**
     * {@inheritdoc}
     */
    public function bootstrap($app)
    {
        $module = self::findModule($app);

        if ($module === null) {
            return;
        }

        self::apply($module, $app);
    }

    /**
     * Всё, что нужно сделать при старте приложения для конкретного модуля.
     *
     * @param Module $module
     * @param Application $app
     */
    public static function apply(Module $module, $app)
    {
        self::initContainer($module);

        if ($app instanceof \yii\web\Application) {
            self::registerUrlRules($app, $module);
        }
    }

    /**
     * Найти экземпляр модуля в приложении.
     *
     * Идентификатор модуля может быть изменён в конфиге:
     *
     *     'modules' => ['geography' => ['class' => Module::class]]
     *
     * поэтому ищем по классу, а не по строке `geo`.
     *
     * @param Application $app
     *
     * @return Module|null
     */
    public static function findModule($app)
    {
        // Если приложение уже знает о модуле под стандартным id — это он
        if ($app->hasModule('geo')) {
            $module = $app->getModule('geo');

            if ($module instanceof Module) {
                return $module;
            }
        }

        foreach (array_keys($app->getModules()) as $id) {
            $module = $app->getModule($id);

            if ($module instanceof Module) {
                return $module;
            }
        }

        return null;
    }

    /**
     * Правила адресов добавляются в начало списка и только один раз.
     *
     * Правила модуля должны разбираться раньше общих правил приложения,
     * иначе `/geo/...` перехватит правило вида `'<controller>/<action>'`.
     *
     * @param \yii\web\Application $app
     * @param Module|null $module
     */
    public static function registerUrlRules($app, ?Module $module = null)
    {
        if ($module === null) {
            $module = self::findModule($app);
        }

        if (!$module instanceof Module) {
            return;
        }

        $urlManager = $app->getUrlManager();

        if (!$urlManager instanceof UrlManager) {
            return;
        }

        // Повторная регистрация на каждом запросе — это лишние правила
        // и растущий список: запоминаем менеджеры, которые уже настроены.
        // Статический реестр, потому что у UrlManager нет свободного
        // публичного свойства для таких пометок (`params` — приватный
        // атрибут запроса, а не менеджера адресов).
        static $registered = [];

        $key = spl_object_hash($urlManager);

        if (isset($registered[$key])) {
            return;
        }

        $registered[$key] = true;

        $urlManager->addRules($module->urlRules($module->getUniqueId()), false);
    }

    /**
     * Сервисы в контейнере.
     *
     * Привязки делаются без перебивания: если разработчик уже задал свой
     * геокодер или свой резолвер, он останется.
     *
     * @param Module $module
     */
    protected static function initContainer(Module $module)
    {
        $container = Yii::$container;

        if (!$container->has(GeocoderInterface::class)) {
            $container->set(GeocoderInterface::class, [
                'class' => NominatimGeocoder::class,
                'baseUrl' => $module->geocoderBaseUrl,
                'email' => $module->geocoderEmail,
                // первый язык ответа — язык системной колонки `name`
                'language' => $module->dataLanguage(),
                // второй — язык интерфейса: его название тоже придёт
                'uiLanguage' => $module->geocoderLanguage,
                'enabled' => $module->geocoderEnabled,
                'timeout' => (int) $module->geocoderTimeout,
                'cacheDuration' => (int) $module->geocoderCacheDuration,
            ]);
        }

        if (!$container->has(LocalityResolver::class)) {
            $container->set(LocalityResolver::class, [
                'class' => LocalityResolver::class,
                'autofill' => $module->autofill,
                'module' => $module,
            ]);
        }
    }
}
