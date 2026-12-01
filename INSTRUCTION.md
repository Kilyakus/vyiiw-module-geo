# VYiiW Module Geo — установка и настройка

Модуль географии экосистемы VYiiW для Yii 2. Composer-пакет: **`kilyakus/vyiiw-module-geo`**.

Справочники: страны → регионы → города (с районами) → улицы → дома.
Поиск гибридный: сначала своя база, при промахе — OpenStreetMap с сохранением
результата у себя.

## 1. Подключение пакета

Пакет не публикуется на Packagist, поэтому в `composer.json` приложения
добавляется репозиторий:

```json
{
    "repositories": [
        {
            "type": "vcs",
            "url": "https://github.com/Kilyakus/vyiiw-module-geo"
        }
    ],
    "require": {
        "kilyakus/vyiiw-module-geo": "dev-main"
    }
}
```

Для локальной разработки вместо `vcs` можно указать путь:

```json
{
    "repositories": [
        {
            "type": "path",
            "url": "../vyiiw-module-geo",
            "options": {
                "symlink": true
            }
        }
    ]
}
```

```sh
composer require kilyakus/vyiiw-module-geo:dev-main
```

Пакет регистрирует:

- PSR-4: `vyiiw\geo\` → `vendor/kilyakus/vyiiw-module-geo/src/Geo`;
- alias `@vyiiw/geo` → `.../src/Geo` — выставляется в `Module::init()`, задавать вручную не нужно;
- bootstrap-класс `vyiiw\geo\Bootstrap` — правила адресов и привязки в DI-контейнере.

Сторонних зависимостей нет: только `yiisoft/yii2`. Ни Leaflet, ни Select2,
ни `creocoder/nestedsets` — дерево городов реализовано внутри модуля.

## 2. Конфигурация модуля

```php
// config/web.php
return [
    'bootstrap' => ['log', 'authManager', 'geo'],
    'modules' => [
        'geo' => [
            'class' => \vyiiw\geo\Module::class,
        ],
    ],
];
```

`'geo'` в `bootstrap` обязателен: модуль регистрирует свои правила адресов
раньше общих правил приложения. Без него `/geo/suggest/cities` разберётся
общим правилом вида `'<controller>/<action>'` и вернёт 404.

Вместо идентификатора модуля можно указать класс — работает так же:

```php
'bootstrap' => [
    'log',
    'authManager',
    \vyiiw\geo\Bootstrap::class,
],
```

### Параметры модуля

| Свойство | По умолчанию | Что делает |
|---|---|---|
| `$prefix` | `'geo'` | адреса публичной части: `/geo/suggest/...` |
| `$adminPrefix` | `null` | префикс админки; `null` → `admin/{prefix}` |
| `$tablePrefix` | `null` | приставка таблиц: `null` — от компонента `db`, `''` — без приставки, `'x_'` — своя |
| `$db` | `'db'` | имя компонента соединения |
| `$suggestLimit` | `20` | сколько подсказок отдавать за раз |
| `$minQueryLength` | `2` | минимальная длина запроса автодополнения |
| `$pageSize` | `50` | строк на страницу в админских списках |
| `$nearbyRadius` | `50` | радиус поиска «рядом», км |
| `$geocoderEnabled` | `false` | разрешить обращения к OpenStreetMap |
| `$geocoderBaseUrl` | `'https://nominatim.openstreetmap.org'` | адрес сервиса |
| `$geocoderEmail` | `null` | контакт для `User-Agent` — требует политика Nominatim |
| `$geocoderLanguage` | `'ru'` | язык ответов |
| `$geocoderTimeout` | `8` | таймаут запроса, секунды |
| `$geocoderCacheDuration` | `86400` | сколько кэшировать ответы, секунды |
| `$autofill` | `true` | создавать недостающие записи при поиске |
| `$nestedSetsClass` | `\vyiiw\geo\Behavior\NestedSetsBehavior::class` | поведение дерева городов |
| `$ownerTypes` | `[]` | карта `тип → класс` для полиморфной привязки `geo_place` |
| `$administrators` | `[]` | кто управляет модулем: ID, логины или роли |
| `$corsOrigins` | `[]` | домены для CORS; пусто — CORS выключен |
| `$legacyMapRoutes` | `true` | обслуживать старые адреса `/maps/*` |
| `$enableApi` | `true` | публичный REST автодополнения |

Полный пример:

```php
'geo' => [
    'class' => \vyiiw\geo\Module::class,
    'prefix' => 'geo',
    'adminPrefix' => 'admin/geo',
    'suggestLimit' => 20,
    'minQueryLength' => 2,
    'pageSize' => 50,

    // Гибрид: локальная БД + дозаполнение из OSM
    'geocoderEnabled' => true,
    'geocoderEmail' => 'admin@example.com',
    'geocoderLanguage' => 'ru',
    'autofill' => true,

    // Кто может управлять справочниками
    'administrators' => [1, 'admin', 'manager'],

    // Привязка объектов других модулей к точкам на карте
    'ownerTypes' => [
        'catalog_item' => \app\modules\catalog\models\Item::class,
    ],

    // Старые адреса /maps/country-list — пока не переехали формы каталога
    'legacyMapRoutes' => true,
],
```

## 3. Миграции

```sh
php yii migrate --migrationPath=@vendor/kilyakus/vyiiw-module-geo/src/Geo/Migration
```

Или через пространство имён:

```php
// config/console.php
'controllerMap' => [
    'migrate' => [
        'class' => \yii\console\controllers\MigrateController::class,
        'migrationNamespaces' => ['vyiiw\geo\Migration'],
    ],
],
```

```sh
php yii migrate
```

### Имена таблиц

| Таблица | Назначение |
|---|---|
| `geo_country` | страны: ISO-2, континент, телефонный код, валюта, координаты, часовой пояс |
| `geo_region` | регионы: страна, родитель (`parent_id`), тип, код |
| `geo_city` | населённые пункты и районы, дерево `tree/lft/rgt/depth` |
| `geo_street` | улицы: город, тип (улица/проспект/бульвар/переулок/площадь/шоссе) |
| `geo_house` | дома: улица, номер, корпус, координаты |
| `geo_place` | точки на карте: адрес по уровням + `owner_type`/`owner_id` |
| `geo_alias` | синонимы названий: «Екб», «Питер» |
| `geo_city_assign` | привязка объектов к городам |

### Своя приставка

`Module::$tablePrefix` приоритетнее `db->tablePrefix`:

```php
'components' => [
    'db' => [
        'class' => \yii\db\Connection::class,
        'dsn' => 'mysql:host=127.0.0.1;dbname=app',
        'tablePrefix' => 'app_',      // остальное приложение
    ],
],
'modules' => [
    'geo' => [
        'class' => \vyiiw\geo\Module::class,
        'tablePrefix' => 'geo_',      // только этот модуль
    ],
],
```

Тогда таблицы будут `geo_country`, `geo_region` и т. д., а остальное
приложение продолжит работать с `app_*`.

## 4. Доступ в админку

Порядок проверки в `BaseController::canManage()`:

1. `Module::$administrators` — ID, логин или роль; хватает любого совпадения;
2. право `administratorPermissionName` модуля `vyiiw/yii2-user`, если он подключён;
3. если ни то, ни другое не задано — любой авторизованный пользователь.

```php
'geo' => [
    'class' => \vyiiw\geo\Module::class,
    'administrators' => [1, 'admin'],
],
```

Неавторизованные не попадают в админку ни при какой конфигурации: правило
`AccessControl` требует роль `@`.

## 5. Две зоны: `/geo` и `/admin/geo`

| Префикс | Маршруты |
|---|---|
| `/{prefix}` | `/geo/suggest/countries`, `/cities`, `/streets`, `/houses`, `/nearby`, `/nearest`, `/resolve` |
| `/{adminPrefix}` | `/admin/geo/countries`, `/regions`, `/cities`, `/streets`, `/houses`, `/import`, `/lookup` |

Если префикс совпадает с занятыми адресами приложения, меняйте настройкой:

```php
'prefix' => 'geography',            // /geography/suggest/…
'adminPrefix' => 'admin/geography', // /admin/geography/…
```

Правила адресов берут идентификатор модуля из `Module::getUniqueId()`, поэтому
даже при подключении под другим ключом всё работает:

```php
'modules' => [
    'geography' => ['class' => \vyiiw\geo\Module::class],
],
'bootstrap' => ['geography'],
```

### Старые адреса каталога

При `legacyMapRoutes => true` обслуживаются:

```
/maps/country-list   /maps/region-list   /maps/city-list
/maps/street-list    /maps/house-list    /maps/get-locate
```

`get-locate` принимает координаты как под старыми именами
(`?latitude=56.83&longitude=60.6`), так и под новыми (`?lat=…&lng=…`) —
менять вызовы в существующих шаблонах не нужно. Отличие от прежнего
`MapsController`: расстояние считается по формуле гаверсинуса, а не
сравнением `substr($latitude, 0, 4)`, поэтому «56.83» не превращается в
«56.8». В ответе есть `distance` в километрах.

Это адреса, которые зовёт `yii2-module-directory-shell`
(`views/items/_form.php:184`, `_AdvancedSearch.php:89/111/133`). Пока формы
каталога не переписаны, они работают через модуль. Когда переедете на
`/geo/suggest/...` — поставьте `legacyMapRoutes => false`.

## 6. Подключение виджета

```php
<?= \vyiiw\geo\Widget\GeoAddressInput::widget([
    'model' => $model,
    'namePrefix' => 'Item',
    'attribute' => 'address',
    'showMap' => true,
]) ?>
```

Поля, которые виджет кладёт в форму:

| Имя | Что это |
|---|---|
| `Item[country_id]`, `[region_id]`, `[city_id]`, `[street_id]`, `[house_id]` | выпадающие списки, работают без JS |
| `Item[latitude]`, `Item[longitude]` | скрытые поля координат |
| `Item[address]` | строка адреса, скомпонованная из выбранного |

Параметры:

| Свойство | По умолчанию | Что делает |
|---|---|---|
| `$model` | `null` | модель формы: значения берутся из её атрибутов |
| `$namePrefix` | имя формы модели | префикс имён полей |
| `$attribute` | `'address'` | атрибут для строки адреса |
| `$showMap` | `true` | рисовать карту |
| `$levels` | все пять | какие уровни показывать |
| `$labels` | `[]` | свои подписи уровней |
| `$values` | `[]` | начальные значения, если модели нет |
| `$preloadOptions` | `true` | заполнять списки при отрисовке |
| `$map` | `['zoom' => 12, …]` | настройки карты, `false` — выключить |
| `$defaultCenter` | `[56.8389, 60.6057]` | центр карты без координат |

Без модели, только значениями:

```php
<?= \vyiiw\geo\Widget\GeoAddressInput::widget([
    'namePrefix' => 'Order',
    'values' => [
        'city_id' => 5,
        'latitude' => 56.8389,
        'longitude' => 60.6057,
    ],
    'showMap' => true,
]) ?>
```

### Свои формы, без виджета

Все уровни отдают одинаковую структуру:

```
GET /geo/suggest/cities?q=Екат&region=5
→ {"results":[{"id":5,"text":"Екатеринбург","hint":"Свердловская область",
               "latitude":56.8389,"longitude":60.6057,
               "ancestors":[{"level":"country","id":7,"text":"Россия"}, …]}]}
```

| Адрес | Параметры | Что отдаёт |
|---|---|---|
| `GET /geo/suggest/countries` | `q`, `limit` | страны |
| `GET /geo/suggest/regions` | `country`, `q`, `limit` | регионы страны |
| `GET /geo/suggest/cities` | `country`, `region`, `q`, `limit` | города |
| `GET /geo/suggest/streets` | `city`, `q`, `limit` | улицы города |
| `GET /geo/suggest/houses` | `street`, `q`, `limit` | дома улицы |
| `GET /geo/suggest/nearby` | `lat`, `lng`, `radius` | город по координатам |
| `GET /geo/suggest/nearest` | `lat`, `lng`, `radius`, `limit` | города в радиусе, с `distance` |
| `GET /geo/suggest/resolve` | `address` | разбор адреса строкой |

Пустой `q` при заданном родителе возвращает верх списка — это то, что нужно
каскаду при первой загрузке.

## 7. Геокодер

По умолчанию выключен. Включение:

```php
'geocoderEnabled' => true,
'geocoderEmail' => 'admin@example.com',
```

Что делает модуль сам:

- **User-Agent с контактом** — политика Nominatim требует идентификации клиента;
- **не чаще одного запроса в секунду** — счётчик общий, в кэше приложения, а не в cookie браузера;
- **кэш ответов** — `Yii::$app->cache`, ключ — MD5 от полного URL, `geocoderCacheDuration` секунд;
- **один запрос на операцию** — без цепочки «страна → регион → город» отдельными запросами;
- **таймаут и обработка ошибок** — при сбое возвращается пустой список и пишется предупреждение в лог.

Публичные маршруты не проксируют Nominatim: параметры `autofill`/`geocode`
действуют только для авторизованных и только при `geocoderEnabled`. Иначе
эндпоинт стал бы бесплатным прокси для любого желающего.

### Свой геокодер

Подставьте реализацию `GeocoderInterface` в контейнер до бутстрапа модуля:

```php
// config/web.php
Yii::$container->set(\vyiiw\geo\Contract\GeocoderInterface::class, [
    'class' => \app\geo\YandexGeocoder::class,
    'apiKey' => getenv('YANDEX_GEO_KEY'),
]);
```

Интерфейс — два метода:

```php
interface GeocoderInterface
{
    public function isEnabled();
    public function geocode($query, array $options = []);      // → GeocodeResult[]
    public function reverse($latitude, $longitude, array $options = []);
}
```

## 8. Консоль

Массовое заполнение из файла (без веб-интерфейса):

```php
// команда в любом месте вашего консольного приложения
use vyiiw\geo\Contract\GeocoderInterface;
use vyiiw\geo\Service\AddressImporter;

$geocoder = Yii::createObject(GeocoderInterface::class);
$importer = Yii::createObject(AddressImporter::class);

foreach (file('addresses.csv') as $line) {
    foreach ($geocoder->geocode(trim($line), ['limit' => 1]) as $result) {
        $importer->import($result);
    }
}
```

Или через веб-интерфейс: `/admin/geo/import` — один адрес, CSV-файл, OSM.

## 9. Шаблоны

Шаблоны модуля не зависят от темы админки приложения: свой layout, свои
стили. Переопределяются стандартным способом Yii — через `theme`:

```php
'view' => [
    'theme' => [
        'pathMap' => [
            '@vyiiw/geo/resources/views' => '@app/views/geo',
        ],
    ],
],
```

Тогда `@app/views/geo/admin/country/index.php` заменит встроенный шаблон.

Виджет подключает один CSS и один JS (`GeoAsset`). jQuery, Leaflet и Select2
не требуются.

## 10. Переводы

Категория — `geo`, файлы — `resources/i18n/{lang}/geo.php`, есть `ru`.
Переопределение в приложении:

```php
'components' => [
    'i18n' => [
        'translations' => [
            'geo' => [
                'class' => \yii\i18n\PhpMessageSource::class,
                'basePath' => '@app/messages',
            ],
        ],
    ],
],
```

Файл `@app/messages/ru/geo.php` переопределит встроенные строки.

## 11. Расширение справочника

`Module::$ownerTypes` связывает `geo_place.owner_type` с классом объекта:

```php
'ownerTypes' => [
    'catalog_item' => \app\modules\catalog\models\Item::class,
    'office' => \app\models\Office::class,
],
```

Тогда:

```php
$place = new \vyiiw\geo\Model\Place([
    'title' => 'Офис на Ленина',
    'country_id' => 7,
    'region_id' => 5,
    'city_id' => 5,
    'street_id' => 4,
    'house_id' => 2,
    'latitude' => 56.8389,
    'longitude' => 60.6057,
    'owner_type' => 'office',
    'owner_id' => 42,
]);
$place->save();

$place->owner;      // app\models\Office
$place->getAddress(); // Россия, Свердловская область, Екатеринбург, улица Ленина, 1
```

## 12. Возможные проблемы

**404 на `/geo/...`.** Модуль не в `bootstrap`. Добавьте `'geo'` в
`bootstrap` приложения.

**404 на `/admin/geo/...`, в ответе JSON-ошибка.** Скорее всего порядок правил:
проверьте, что `UrlManager::$enablePrettyUrl = true` и что правило вида
`'<controller>/<action>'` не стоит раньше правил модуля. Модуль добавляет свои
правила в начало списка через `addRules(..., false)`.

**`Unknown column 'sort_order'`.** Таблицы созданы старой версией миграций.
Пересоздайте: `php yii migrate/down --migrationPath=... && php yii migrate --migrationPath=...`.

**Автодополнение возвращает пусто.** Геокодер выключен, записи в БД нет.
Включите `geocoderEnabled` или заведите запись вручную в админке.

**Nominatim отвечает 403.** Не задан `geocoderEmail`: политика сервиса требует
идентификации клиента.

**Кириллица сохраняется как `?????`.** Проверка через mysql-клиент без
`--default-character-set=utf8mb4` показывает `?`, хотя в базе данные верные.
Проверяйте через приложение, а не через консольный клиент.

## 13. Лицензия и сторонние данные

Модуль распространяется по **PolyForm Noncommercial License 1.0.0**
(SPDX: `PolyForm-Noncommercial-1.0.0`): некоммерческое использование
разрешено, коммерческое — только по отдельной лицензии. Полный текст в
[LICENSE.md](LICENSE.md).

Лицензия писалась под программное обеспечение, поэтому, в отличие от
Creative Commons, в ней есть явные определения лицензиара, «You», «Your
company», патентная лицензия и оговорка о патентной защите. Обязательство
при распространении копий одно: передать получателю текст лицензии (или URL)
и строку `Required Notice:` из конца этого файла.

Сторонних библиотек нет. Внешние данные подключаются только явно:

- **Nominatim** (`geocoderEnabled => true`) — данные ODbL 1.0, требуется
  свой `User-Agent` с контактом (`geocoderEmail`) и не более одного запроса
  в секунду. Модуль соблюдает оба требования, но ответственность за
  соответствие [политике](https://operations.osmfoundation.org/policies/nominatim/)
  лежит на операторе сайта.
- **Тайлы OpenStreetMap** (`showMap => true`) — © участники OpenStreetMap,
  ODbL 1.0. Для высокой нагрузки нужен свой тайл-сервер: `Widget::$map['tileUrl']`.
