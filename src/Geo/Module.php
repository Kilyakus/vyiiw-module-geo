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

use vyiiw\geo\Config\UrlRules;
use vyiiw\geo\Model\City;
use vyiiw\geo\Model\Country;
use vyiiw\geo\Model\House;
use vyiiw\geo\Model\Region;
use vyiiw\geo\Model\Street;
use vyiiw\geo\Widget\TranslationInput;
use Yii;
use yii\base\Application;
use yii\base\BootstrapInterface;
use yii\base\Module as BaseModule;
use yii\web\Application as WebApplication;

/**
 * Модуль географии: страны, регионы, города (с районами), улицы, дома.
 *
 * Подключается как обычный модуль Yii:
 *
 *     'modules' => [
 *         'geo' => [
 *             'class' => \vyiiw\geo\Module::class,
 *             'prefix' => 'geo',          // адреса: /geo/... и /admin/geo/...
 *         ],
 *     ],
 *
 * Возможности:
 *  - справочники страны → регион → город → улица → дом;
 *  - автодополнение с серверной стороны, без вызовов внешних сервисов
 *    из браузера пользователя;
 *  - дозаполнение из OpenStreetMap (Nominatim) — только по явной команде
 *    администратора или в фоне, см. [[geocoderEnabled]];
 *  - определение города по координатам (гаверсинус, а не обрезка строки);
 *  - управление в админской зоне `/admin/geo`.
 */
class Module extends BaseModule implements BootstrapInterface
{
    /**
     * Префикс адресов публичной части. Админская зона строится как
     * `admin/{prefix}`, если не задан [[adminPrefix]].
     *
     * @var string
     */
    public $prefix = 'geo';

    /**
     * Префикс админской зоны. По умолчанию `admin/{prefix}`.
     *
     * @var string|null
     */
    public $adminPrefix;

    /**
     * Приставка таблиц модуля.
     *
     *  - null — приставка компонента `db` (штатное поведение Yii);
     *  - ''   — без приставки;
     *  - 'x_' — приставка модуля, приоритетнее настройки соединения.
     *
     * @var string|null
     */
    public $tablePrefix;

    /**
     * Сколько записей отдавать в автодополнении за раз.
     *
     * @var int
     */
    public $suggestLimit = 20;

    /**
     * Сколько записей показывать в таблицах админки.
     *
     * @var int
     */
    public $pageSize = 50;

    /**
     * Язык системной колонки `name`.
     *
     * Колонка `name` в таблицах справочника (`geo_country.name`,
     * `geo_city.name`, …) — **системная**: в ней всегда лежит английское
     * название. Форма её не показывает, администратор правит языки во
     * вкладках, а вкладка `en` читает и пишет именно эту колонку.
     *
     * Менять это значение не нужно и не рекомендуется: поиск, импорт из
     * OpenStreetMap и внешние интеграции рассчитывают на английский в
     * `name`. Настройка оставлена единственной точкой на случай, когда
     * справочник поставляется целиком на другом языке (например, только
     * русские названия и никаких переводов) — тогда `name` будет
     * считаться колонкой этого языка, а вкладка `en` встанет на его
     * место.
     *
     * @var string
     */
    public $dataLanguage = 'en';

    /**
     * Языки, которые показываются вкладками в форме названия.
     *
     * Порядок вкладок = порядок в массиве. Пусто — берём
     * `urlManager->languages` или `params['languages']`, а если языков в
     * приложении не объявлено — `['ru', 'en']`.
     *
     * Язык системной колонки ([[dataLanguage]]) вкладкой не становится:
     * он и есть `name`.
     *
     * @var string[]|null
     */
    public $languages;

    /**
     * Включить дозаполнение из OpenStreetMap.
     *
     * Фронтенд всегда работает только с локальной БД. Внешний сервис
     * вызывается лишь тогда, когда включён этот флаг: по кнопке
     * «Найти в OpenStreetMap» в админке или при `autofill = true`
     * в настройках сервиса автодополнения.
     *
     * @var bool
     */
    public $geocoderEnabled = false;

    /**
     * Базовый адрес сервиса геокодирования.
     *
     * @var string
     */
    public $geocoderBaseUrl = 'https://nominatim.openstreetmap.org';

    /**
     * Контакт для заголовка User-Agent — его требует политика Nominatim.
     *
     * @var string|null
     */
    public $geocoderEmail;

    /**
     * Язык ответов геокодера.
     *
     * @var string
     */
    public $geocoderLanguage = 'ru';

    /**
     * Таймаут запроса к геокодеру, секунды.
     *
     * @var int
     */
    public $geocoderTimeout = 8;

    /**
     * Сколько секунд кэшировать ответы геокодера.
     *
     * @var int
     */
    public $geocoderCacheDuration = 86400;

    /**
     * Автоматически создавать недостающие записи в БД при поиске.
     *
     * Если true — пользователь ввёл «Екатеринбург», в БД города нет,
     * модуль спросит Nominatim, сохранит найденное и вернёт.
     * Если false — автодополнение показывает только то, что уже есть в БД,
     * а дозаполнение делается вручную в админке.
     *
     * @var bool
     */
    public $autofill = true;

    /**
     * Разрешить посетителям предлагать синонимы названий.
     *
     * `POST /geo/suggest/alias`. По умолчанию выключено: эндпоинт без
     * ограничений — это способ засорить справочник чужими названиями.
     *
     * @var bool
     */
    public $allowAliasSuggestions = false;

    /**
     * Минимальная длина запроса для автодополнения.
     *
     * @var int
     */
    public $minQueryLength = 2;

    /**
     * Радиус поиска «рядом» по умолчанию, км.
     *
     * @var int
     */
    public $nearbyRadius = 50;

    /**
     * Класс поведения nested sets для дерева городов.
     *
     * По умолчанию — встроенное [[\vyiiw\geo\Behavior\NestedSetsBehavior]],
     * которое не требует сторонних пакетов. Можно подставить
     * `creocoder\nestedsets\NestedSetsBehavior`, если пакет установлен.
     *
     * @var string
     */
    public $nestedSetsClass = \vyiiw\geo\Behavior\NestedSetsBehavior::class;

    /**
     * Имя компонента базы данных.
     *
     * @var string
     */
    public $db = 'db';

    /**
     * Шаблон админской зоны.
     *
     * @var string
     */
    public $adminLayout = '@vyiiw/geo/resources/views/layouts/admin';

    /**
     * Включить REST API для сторонних приложений.
     *
     * @var bool
     */
    public $enableApi = true;

    /**
     * Обслуживать старые адреса `/maps/country-list` и родственные.
     *
     * Нужно, пока в приложении остаются формы, написанные под прежний
     * `MapsController` (например, каталог `yii2-module-directory-shell`).
     * Выключите, когда все вызовы переедут на `/geo/suggest/...`.
     *
     * @var bool
     */
    public $legacyMapRoutes = true;

    /**
     * Домены, которым разрешено обращаться к автодополнению из браузера.
     *
     * Пусто (по умолчанию) — CORS выключен, работает только свой домен.
     * Пример: `['https://shop.example.com']`.
     *
     * @var string[]
     */
    public $corsOrigins = [];

    /**
     * Администраторы модуля: список логинов или имён ролей.
     *
     * Пусто — доступ наследуется от модуля `user` (право
     * `administratorPermissionName`), если он подключён.
     *
     * @var array
     */
    public $administrators = [];

    /**
     * {@inheritdoc}
     */
    public function init()
    {
        // Алиас на корень пакета — шаблоны и ассеты заданы через него
        if (!Yii::getAlias('@vyiiw/geo', false)) {
            Yii::setAlias('@vyiiw/geo', __DIR__);
        }

        // ВАЖНО: до parent::init(). Родитель, увидев null, подставляет
        // `vyiiw\geo\controllers` — каталога с таким именем у нас нет,
        // контроллеры лежат в `Controller/`. После вызова родителя
        // значение уже не null, и проверка «если null» не сработает.
        if ($this->controllerNamespace === null) {
            $this->controllerNamespace = __NAMESPACE__ . '\\Controller';
        }

        parent::init();

        if ($this->adminPrefix === null || $this->adminPrefix === '') {
            $this->adminPrefix = 'admin/' . trim((string) $this->prefix, '/');
        } else {
            $this->adminPrefix = trim((string) $this->adminPrefix, '/');
        }

        $this->prefix = trim((string) $this->prefix, '/');

        // Переводы нужны и в консоли: миграции и команды импорта тоже
        // зовут Yii::t('geo', ...), а без зарегистрированной категории
        // I18N бросает «Unable to locate message source».
        if (Yii::$app !== null) {
            $this->registerTranslations();
        }
    }

    /**
     * {@inheritdoc}
     *
     * Модуль сам является бутстрап-классом: в конфиге достаточно
     *
     *     'bootstrap' => ['geo'],
     *
     * и правила адресов с сервисами появятся до разбора запроса.
     * Отдельный класс [[Bootstrap]] делает то же самое — он нужен, если
     * модуль подключают через `extra.bootstrap` композера, где бутстрап
     * задаётся классом, а не идентификатором модуля.
     */
    public function bootstrap($app)
    {
        Bootstrap::apply($this, $app);
    }

    /**
     * {@inheritdoc}
     */
    public function beforeAction($action)
    {
        if (!parent::beforeAction($action)) {
            return false;
        }

        if (Yii::$app instanceof \yii\web\Application) {
            \vyiiw\geo\Bootstrap::registerUrlRules(Yii::$app);
        }

        return true;
    }

    /**
     * Префикс админской зоны.
     *
     * @return string
     */
    public function adminPrefix()
    {
        return trim((string) $this->adminPrefix, '/');
    }

    /**
     * Язык системной колонки `name` коротким кодом (`en`).
     *
     * @return string
     */
    public function dataLanguage()
    {
        $language = strtolower(trim((string) $this->dataLanguage));

        if ($language === '') {
            return 'en';
        }

        // «en-US» → «en»: в `geo_alias.language` хранятся короткие коды
        $short = preg_split('/[-_]/', $language)[0];

        return $short !== '' ? $short : $language;
    }

    /**
     * Языки вкладок в форме названия.
     *
     * Порядок [[languages]] сохраняется; язык системной колонки из
     * списка не исключается — вкладка для него строится отдельно и
     * пишет в `name`.
     *
     * @return string[]
     */
    public function languages()
    {
        if (is_array($this->languages) && $this->languages !== []) {
            $languages = [];

            foreach ($this->languages as $language) {
                $language = TranslationInput::normalizeLanguage($language);

                if ($language !== '' && !in_array($language, $languages, true)) {
                    $languages[] = $language;
                }
            }

            if ($languages !== []) {
                return $languages;
            }
        }

        return TranslationInput::detectLanguages();
    }

    /**
     * Экземпляр модуля в текущем приложении.
     *
     * Реестр `Module::getInstance()` заполняется только при ленивом
     * создании модуля через `getModule($id)`; при загрузке из
     * `bootstrap` модуль создаётся другим путём и в реестр может не
     * попасть. Поэтому смотрим на загруженные модули, а если нужного
     * среди них нет — на объявления в конфиге и создаём только его,
     * не трогая чужие модули приложения.
     *
     * @return self|null
     */
    public static function instance()
    {
        $app = Yii::$app;

        if ($app === null || !($app instanceof Application)) {
            return null;
        }

        foreach ($app->getModules(true) as $module) {
            if ($module instanceof self) {
                return $module;
            }
        }

        foreach ($app->getModules() as $id => $definition) {
            if (!self::isOwnDefinition($definition)) {
                continue;
            }

            $module = $app->getModule($id);

            if ($module instanceof self) {
                return $module;
            }
        }

        return null;
    }

    /**
     * Относится ли объявление модуля из конфига к этому классу.
     *
     * @param mixed $definition массив конфига, объект или строка класса
     *
     * @return bool
     */
    protected static function isOwnDefinition($definition)
    {
        if ($definition instanceof self) {
            return true;
        }

        if (is_string($definition)) {
            return is_a($definition, static::class, true);
        }

        if (is_array($definition)) {
            $class = $definition['class'] ?? null;

            return is_string($class) && is_a($class, static::class, true);
        }

        return false;
    }

    /**
     * Открыт ли текущий запрос в админской зоне модуля.
     *
     * @return bool
     */
    public function isAdminArea()
    {
        if (!(Yii::$app instanceof \yii\web\Application)) {
            return false;
        }

        try {
            $path = trim((string) Yii::$app->request->getPathInfo(), '/');
        } catch (\Throwable $e) {
            return false;
        }

        $prefix = $this->adminPrefix();

        return $prefix !== '' && ($path === $prefix || strpos($path . '/', $prefix . '/') === 0);
    }

    /**
     * URL админской зоны для маршрута модуля.
     *
     * @param array $route например ['city/index']
     *
     * @return array
     */
    public function adminRoute(array $route)
    {
        return array_merge([$this->id . '/' . ltrim((string) array_shift($route), '/')], $route);
    }

    /**
     * Путь к шаблонам.
     *
     * @return string
     */
    public function getViewPath()
    {
        return __DIR__ . '/resources/views';
    }

    /**
     * Папка шаблонов админских контроллеров.
     *
     * Контроллеры лежат в `Controller\admin`, поэтому Yii по умолчанию
     * искал бы шаблоны в `views/admin/<id>`. Здесь это правило задано
     * явно, чтобы пути не зависели от порядка каталогов.
     *
     * @return string
     */
    public function getAdminViewPath()
    {
        return $this->getViewPath() . '/admin';
    }

    /**
     * Соединение с базой, в которой лежат таблицы модуля.
     *
     * @return \yii\db\Connection
     */
    public function getDb()
    {
        return Yii::$app->get($this->db);
    }

    /**
     * Список классов моделей «уровень => класс».
     *
     * @return array<string, string>
     */
    public function modelMap()
    {
        return [
            'country' => Country::class,
            'region' => Region::class,
            'city' => City::class,
            'street' => Street::class,
            'house' => House::class,
        ];
    }

    /**
     * Типы для полиморфной привязки `owner_type`.
     *
     * Сторонние модули регистрируют свои типы через конфиг:
     *
     *     'ownerTypes' => [
     *         'catalog_item' => \app\modules\catalog\models\Item::class,
     *     ],
     *
     * @var array<string, string>
     */
    public $ownerTypes = [];

    /**
     * Подключить переводы.
     */
    protected function registerTranslations()
    {
        try {
            $i18n = Yii::$app->get('i18n', false);
        } catch (\Throwable $e) {
            return;
        }

        if ($i18n === null) {
            return;
        }

        $translations = $i18n->translations;

        if (isset($translations['geo']) || isset($translations['geo*'])) {
            return;
        }

        $i18n->translations['geo*'] = [
            'class' => 'yii\i18n\PhpMessageSource',
            'sourceLanguage' => 'en-US',
            'basePath' => __DIR__ . '/resources/i18n',
            'fileMap' => [
                'geo' => 'geo.php',
            ],
        ];
    }

    /**
     * Правила адресов модуля (в публичной и админской зонах).
     *
     * @return array
     */
    public function urlRules($moduleId = null)
    {
        return UrlRules::all(
            $this->prefix,
            $this->adminPrefix(),
            $moduleId !== null ? $moduleId : $this->getUniqueId(),
            (bool) $this->legacyMapRoutes
        );
    }
}
