# VYiiW Module Geo

География для Yii 2: страны → регионы → города (с районами) → улицы → дома.
Гибридный поиск: сначала своя база, при промахе — OpenStreetMap с сохранением
результата у себя. Фронтенд внешних сервисов не видит.

```
composer require kilyakus/vyiiw-module-geo
```

Требования: PHP 7.4+ (проверено на 8.4), Yii 2.0.45+ (проверено на 2.0.55),
MariaDB 10.4+ / MySQL 5.7+ (проверено на MariaDB 11.8), PostgreSQL, SQLite,
SQL Server. Сторонних пакетов нет — только `yiisoft/yii2`.

Установка, миграции, все параметры модуля, эндпоинты, виджет, геокодер и
типовые проблемы — в [INSTRUCTION.md](INSTRUCTION.md).

---

## Что внутри

| Раздел | Содержимое |
|---|---|
| `src/Geo/Model` | 9 моделей: `Country`, `Region`, `City`, `Street`, `House`, `Place`, `Alias`, `CityAssign` + база `GeoModel` |
| `src/Geo/Query` | выборки: `nearby()` (гаверсинус), `withinBounds()`, `matching()` по синонимам, `forOwner()`, `Counts` (счётчики по уровням одним запросом) |
| `src/Geo/Service` | `AddressImporter` (адрес → строки БД), `LocalityResolver` (гибрид БД/OSM), `GeoLookup` (запись по id **или** названию), `NominatimGeocoder` |
| `src/Geo/Helper` | `Transliterator` (латиница в обе стороны), `Inflector` (падежи для SEO-шаблонов) |
| `src/Geo/Widget` | `GeoAddressInput` — поле адреса: строка, каскад и карта на одной форме |
| `src/Geo/Controller` | публичное автодополнение + админка: CRUD, импорт, проверка адресов |
| `src/Geo/Migration` | 8 таблиц + 1 добавление колонки, InnoDB/utf8mb4, внешние ключи; **249 стран ISO 3166-1** и английские названия из коробки |
| `src/Geo/Data` | `Countries` (249 стран: код, континент, телефон, валюта, координаты), `Continents` (7 кодов) |
| `src/Geo/resources/flags` | **249 SVG-флагов**, имя файла = ISO-код в нижнем регистре |
| `src/Geo/Behavior` | своё поведение nested sets (контракт `creocoder`), `LatinAliasBehavior` |
| `src/Geo/Widget` | `GeoAddressInput` (поле адреса), `AliasInput` (синонимы в карточке) |
| `src/Geo/resources` | шаблоны, 1 CSS + 1 JS виджета, переводы `ru` |

## Что это заменяет

Старый `MapsController` (561 строка) и таблицы `maps_*` решали ту же задачу
шестью способами одновременно и с ошибками, которые видны только в проде:

| Было | Стало |
|---|---|
| `['default' => 'value' => time()]` в правилах валидации — у записей, сохранённых с `save(false)`, даты оставались `0` | поведение `TimestampBehavior` |
| `substr($latitude, 0, 4)` в `getLocate()` — «56.83» превращалось в «56.8», а «-56.83» в «-56.» | честный гаверсинус, сравнение чисел |
| `['like', 'map_id', $id]` — город `1` собирал объекты городов `12`, `21`, `100` | пара `owner_type` + `owner_id` с индексом |
| поле `relations` с JSON и `LIKE '%…%'` по нему | таблица `geo_alias`: одна строка — один синоним, уникальный индекс |
| каждое изменение выпадающего списка — AJAX на `/maps/country-list`, который звал Nominatim из браузера посетителя | один эндпоинт модуля, локальная БД, внешний сервис — только по разрешению и только с сервера |
| `$_COOKIE['geocodingCall']` как ограничитель частоты | общий счётчик в кэше и `User-Agent` по политике Nominatim |
| Leaflet + Select2 с CDN (~400 КБ, падение без интернета) | свои 2 файла, карта тайлами без библиотек |
| `foreach` + `return` в цикле, `$city->primaryKey` до инициализации, `MapsCountry::find($id)` | обычные действия Yii, `findOne()`, 55 классов с рабочим автозагрузчиком |

## Что перенесено из старого модуля

Подробный разбор — в `../CHANGES-old-to-new.md` рядом с архивом модуля.
Коротко:

| Что | Где |
|---|---|
| Счётчики объектов по уровням (было: запрос на каждый пункт меню) | `Query/Counts`, `GET /geo/suggest/counts` |
| Поиск по латинице без заполнения отдельного поля | `Helper/Transliterator`, `whereTerm()` в четырёх Query |
| Автоматические латинские синонимы при сохранении | `Behavior/LatinAliasBehavior` |
| Цепочка «адрес → страна, регион, город, улица, дом» | `Place::fromAddress()`, `LocalityResolver::resolve()` |
| Привязка объекта к городам (было: `LIKE` по числовому id) | `CityAssign::assign()`, `cityOf()` |
| Обратный адрес без записи в справочник | `LocalityResolver::locate()`, `GET /geo/suggest/locate` |
| Ответ подсказки с `ancestors` **и** `parents` | `LocalityResolver::formatOne()` |
| Запись по id **или** названию (`Geo::country($idOrName)`) | `Service/GeoLookup` |
| Переводы названий из OSM (`name:en` → перевод названия) | `namedetails=1`, `GeocodeResult::$translations`, `AddressImporter::fillEnglishName()` |
| Название с переводами: вкладки языков вместо колонки `name_en` | `Widget/TranslationInput`, `Alias::replaceNameTranslations()`; основной язык — `Module::$dataLanguage` |
| Склонения для SEO-шаблонов (было: `morphos\Russian`) | `Helper/Inflector` |
| Синонимы названий: сбор `alt_name`/`old_name`/`int_name`/`name:*` из OSM | `Helper/AliasParser`, `AddressImporter::fillAliases()` |
| Поле «Синонимы» в админке с разделением ручных, OSM и автоматических | `Widget/AliasInput`, `Alias::replace()` |
| Приём синонимов от посетителей (`POST /geo/suggest/alias`) | `SuggestController::actionAlias()` |

## Виджет

Одна форма, три синхронизированных способа ввода:

- **строка быстрого ввода** — печатаете «Екат», приходит список с сервера;
  выбор подсказки заполняет каскад и координаты;
- **каскад** — страна → регион → город → улица → дом, каждый следующий список
  зависит от предыдущего;
- **карта** — тайлы OpenStreetMap, клик ставит маркер и пишет координаты.

```php
<?= \vyiiw\geo\Widget\GeoAddressInput::widget([
    'model' => $model,
    'namePrefix' => 'Item',
    'attribute' => 'address',
    'showMap' => true,
]) ?>
```

Демонстрация: [examples/widget-demo.html](examples/widget-demo.html).

## Гибридный поиск

```
запрос → своя БД → нашли? → отдаём
                 → нет → autofill разрешён и геокодер включён?
                         → да: спрашиваем геокодер → раскладываем по таблицам
                                → сохраняем ввод синонимом (geo_alias) → отдаём из БД
                         → нет: пустой список, без ошибки
```

Повторный запрос не ходит наружу: импортированные записи и синонимы остаются
в БД. Сетевой сбой не роняет форму — геокодер возвращает пустой список и
пишет предупреждение в лог.

## Админка

`/admin/geo` — справочники, импорт (строка, CSV, OSM) и проверка адресов
(адрес → что уже есть; координаты → ближайшие города). Шаблоны не зависят от
темы админки: свой layout и свои стили.

## Модели

```php
use vyiiw\geo\Model\{Country, City, Street, Place, CityAssign};

Country::listData();                                       // [id => название]
City::find()->roots()->nearby(56.84, 60.61, 50)->all();    // с полем distance
Street::find()->whereCity($id)->ordered()->all();

$place = new Place([...]);
$place->save();
echo $place->getAddress();   // Россия, Свердловская область, Екатеринбург, улица Ленина, 1
```

`City` — дерево на nested sets со своим поведением, сторонних пакетов не
требует: `makeRoot()`, `appendTo()`, `descendants()`, `parents()`. Контракт
совместим с `creocoder\nestedsets\NestedSetsBehavior`.

## Совместимость с каталогом

При `legacyMapRoutes => true` модуль обслуживает старые адреса
`/maps/country-list`, `/maps/region-list`, `/maps/city-list`, которые зовёт
`yii2-module-directory-shell`. Это позволяет заменить `MapsController`
модулем, не переписывая формы каталога.

## Состояние

Справочник не пустой после установки: `migrate` заводит 249 стран и
249 английских названий, в шаблонах списка стран работают флаги. Страна
ищется по русскому названию, английскому и ISO-коду.

Проверено на живом приложении: 10 миграций против MariaDB 11.8, 30 маршрутов
(17 админских + 8 публичных API + 5 старых `/maps/*`) отдают 200 и не
содержат исключений в разметке, 25 интеграционных проверок сервисов без
провалов, виджет в браузере без ошибок консоли. 55 классов загружаются,
0 ошибок синтаксиса. Проверка выполнялась по архиву, а не по рабочему
каталогу: распаковка → установка → запросы.

**RBAC не входит в модуль.** Доступ в админку определяется
`Module::$administrators`, правом модуля `vyiiw/yii2-user` или любым
авторизованным пользователем, если ничего не задано.

**Геокодер выключен по умолчанию.** Импорт и проверка в админке показывают
«геокодер отключён», пока не заданы `geocoderEnabled => true` и
`geocoderEmail`.

## Сторонние данные

Сторонних библиотек в поставке нет. Внешние данные — только по явному
включению:

| Источник | Когда | Условия |
|---|---|---|
| OpenStreetMap Nominatim | `geocoderEnabled => true` | данные ODbL 1.0, [политика использования](https://operations.osmfoundation.org/policies/nominatim/) |
| Тайлы OpenStreetMap | `Widget::$showMap => true` | © участники OpenStreetMap, данные ODbL 1.0 |

Перед включением убедитесь, что нагрузка соответствует политике OSM
Foundation, или поднимите собственный сервер Nominatim.

## Лицензия

**PolyForm Noncommercial License 1.0.0** (`PolyForm-Noncommercial-1.0.0`).

Свободно для любых некоммерческих целей: личные проекты, учёба, исследования,
хобби, а также использование благотворительными организациями, учебными
заведениями и госучреждениями — независимо от финансирования. Коммерческое
использование требует отдельной лицензии. Полный текст — в
[LICENSE.md](LICENSE.md), для коммерческой лицензии свяжитесь с
правообладателем.
