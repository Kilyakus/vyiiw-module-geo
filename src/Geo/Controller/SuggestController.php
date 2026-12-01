<?php

/*
 * This file is part of the kilyakus/vyiiw-module-geo project.
 *
 * (c) Kilyakus <https://github.com/Kilyakus>
 *
 * For the full copyright and license information, please view
 * the LICENSE.md file that was distributed with this source code.
 */

namespace vyiiw\geo\Controller;

use vyiiw\geo\Contract\GeocoderInterface;
use vyiiw\geo\Dto\GeocodeResult;
use vyiiw\geo\Model\City;
use vyiiw\geo\Model\Country;
use vyiiw\geo\Model\House;
use vyiiw\geo\Model\Region;
use vyiiw\geo\Model\Street;
use vyiiw\geo\Service\LocalityResolver;
use Yii;
use yii\base\InvalidConfigException;
use yii\web\Controller;
use yii\web\Response;

/**
 * Автодополнение для формы адреса.
 *
 * Заменяет `/maps/country-list`, `/maps/region-list`, `/maps/city-list`
 * из `MapsController`. Разница принципиальная:
 *
 *  - старая ручка лезла в Nominatim прямо из браузера пользователя:
 *    каждый посетитель формы «стоил» запроса во внешний сервис, ответ
 *    не кэшировался, а при недоступности сервиса список оставался пустым;
 *  - здесь браузер говорит только с этим контроллером, он смотрит в свою
 *    БД и лишь при промахе (и только если это разрешено) пополняет её.
 *
 * Формат ответа — единый для всех уровней:
 *
 *     {
 *       "results": [
 *         {"id": 3, "text": "Екатеринбург", "hint": "Свердловская область"}
 *       ]
 *     }
 *
 * Такой формат понимает и Select2, и наш виджет, и jsTree (через
 * [[actionTree()]]).
 */
class SuggestController extends Controller
{
    /**
     * {@inheritdoc}
     */
    /**
     * Все действия этого контроллера — только чтение по GET, данные не
     * меняются, поэтому CSRF-токен не нужен. Если здесь появится действие,
     * которое пишет в базу, оно должно быть в админском контроллере.
     *
     * @var bool
     */
    public $enableCsrfValidation = false;

    /**
     * {@inheritdoc}
     */
    public function behaviors()
    {
        $behaviors = [
            'verbs' => [
                'class' => \yii\filters\VerbFilter::class,
                'actions' => [
                    '*' => ['GET'],
                    // предложить синоним можно только POST: иначе он
                    // попадёт в историю, в кэш прокси и в префетч браузера
                    'alias' => ['POST'],
                ],
            ],
        ];

        // CORS нужен только если виджет встраивают на чужой домен.
        // По умолчанию выключен: «*» на публичном эндпоинте — это
        // приглашение к парсингу базы.
        $module = Yii::$app->getModule('geo');

        if ($module !== null && $module->corsOrigins !== []) {
            $behaviors['cors'] = [
                'class' => \yii\filters\Cors::class,
                'cors' => [
                    'Origin' => $module->corsOrigins,
                    'Access-Control-Request-Method' => ['GET', 'OPTIONS'],
                    'Access-Control-Request-Headers' => ['*'],
                ],
            ];
        }

        return $behaviors;
    }

    /**
     * Сколько объектов привязано к каждому гео-уровню.
     *
     * Бейджи для фильтров: в старом `LocationsHelper::menuList()` на
     * каждый пункт меню шёл отдельный `count()` — страна с 80 регионами
     * давала 80 запросов. Здесь один запрос на уровень.
     *
     *     GET /geo/suggest/counts?level=region&country=1&owner_type=catalog_item
     *
     * Ответ:
     *
     *     {"results": [{"id": 5, "name": "Свердловская область", "count": 41}, …]}
     *
     * Без `country`/`region` возвращает все записи уровня.
     *
     * @return array
     */
    public function actionCounts()
    {
        $level = strtolower((string) $this->param('level', 'city'));
        $ownerType = $this->param('owner_type');

        $conditions = [];

        if ($ownerType !== null && $ownerType !== '') {
            $conditions['owner_type'] = (string) $ownerType;
        }

        if ($this->boolParam('only_active')) {
            $conditions['is_active'] = true;
        }

        $country = $this->param('country');
        $region = $this->param('region');

        switch ($level) {
            case 'country':
                $rows = \vyiiw\geo\Query\Counts::countries($conditions);
                break;

            case 'region':
                $rows = \vyiiw\geo\Query\Counts::regions($country !== null ? (int) $country : null, $conditions);
                break;

            case 'city':
            case 'street':
            case 'house':
                if ($level === 'city') {
                    $rows = \vyiiw\geo\Query\Counts::cities(
                        $region !== null ? (int) $region : null,
                        $country !== null ? (int) $country : null,
                        $conditions
                    );
                } else {
                    // улицы и дома считаем только в рамках родителя,
                    // иначе ответ на весь справочник бессмысленно велик
                    $rows = [];

                    $counts = \vyiiw\geo\Query\Counts::forLevel($level, $conditions);

                    if ($counts !== []) {
                        $modelClass = $level === 'street'
                            ? \vyiiw\geo\Model\Street::class
                            : \vyiiw\geo\Model\House::class;

                        // id из счётчика → имена одним запросом, а не
                        // по запросу на каждую строку
                        $names = $modelClass::find()
                            ->select(['name', 'id'])
                            ->where(['id' => array_keys($counts)])
                            ->indexBy('id')
                            ->column();

                        foreach ($counts as $id => $total) {
                            $rows[] = [
                                'id' => (int) $id,
                                'name' => (string) ($names[$id] ?? ''),
                                'count' => (int) $total,
                            ];
                        }
                    }
                }
                break;

            default:
                return $this->json(['error' => Yii::t('geo', 'Unknown level.')], 422);
        }

        return $this->json(['results' => $rows]);
    }

    /**
     * Предложить синоним для записи справочника.
     *
     * «Пользователи ищут это место как „Екб“ — запомним». Запрос идёт
     * через тот же путь, что и подсказки: объект обязан существовать и
     * быть активным, иначе в базу попадёт синоним ни к чему.
     *
     *     POST /geo/suggest/alias   level=city&id=11&alias=Екб
     *
     * Модуль может запретить публичную запись (`allowAliasSuggestions`):
     * иначе эндпоинт становится способом засорить справочник.
     *
     * @return array
     */
    public function actionAlias()
    {
        $module = Yii::$app->getModule('geo');

        if ($module !== null && !$module->allowAliasSuggestions) {
            return $this->json(['error' => Yii::t('geo', 'Suggesting aliases is disabled.')], 403);
        }

        $level = strtolower((string) $this->param('level', ''));
        $id = (int) $this->param('id', 0);
        $alias = trim((string) $this->param('alias', ''));

        if ($id <= 0 || mb_strlen($alias, 'UTF-8') < 2) {
            return $this->json(['error' => Yii::t('geo', 'An object and an alias are required.')], 422);
        }

        $map = [
            'country' => [\vyiiw\geo\Model\Country::class, \vyiiw\geo\Model\Alias::ENTITY_COUNTRY],
            'region' => [\vyiiw\geo\Model\Region::class, \vyiiw\geo\Model\Alias::ENTITY_REGION],
            'city' => [\vyiiw\geo\Model\City::class, \vyiiw\geo\Model\Alias::ENTITY_CITY],
            'street' => [\vyiiw\geo\Model\Street::class, \vyiiw\geo\Model\Alias::ENTITY_STREET],
        ];

        if (!isset($map[$level])) {
            return $this->json(['error' => Yii::t('geo', 'Unknown level.')], 422);
        }

        [$class, $entity] = $map[$level];

        $model = $class::find()->active()->andWhere(['id' => $id])->one();

        if ($model === null) {
            return $this->json(['error' => Yii::t('geo', 'Object not found.')], 404);
        }

        $normalized = \vyiiw\geo\Model\GeoModel::normalize($alias);

        // синоним, совпадающий с собственным названием, бессмыслен
        if ($normalized === \vyiiw\geo\Model\GeoModel::normalize((string) $model->getAttribute('name'))) {
            return $this->json(['added' => false, 'reason' => 'same_as_name']);
        }

        $added = \vyiiw\geo\Model\Alias::sync(
            $entity,
            $id,
            [$alias],
            null,
            \vyiiw\geo\Model\Alias::SOURCE_MANUAL
        );

        // сбрасываем кэш поиска: новый синоним должен находиться сразу
        if (class_exists('yii\\caching\\TagDependency')) {
            \yii\caching\TagDependency::invalidate(Yii::$app->getCache(), ['geo']);
        }

        return $this->json(['added' => $added > 0]);
    }

    /**
     * Обратный адрес: координаты → названия уровней.
     *
     * Отличается от `reverse` тем, что не трогает справочник — только
     * отвечает. Нужно страницам, где адрес показывается, но не заводится.
     *
     *     GET /geo/suggest/locate?lat=56.8389&lng=60.6057
     *
     * @return array
     */
    public function actionLocate()
    {
        $lat = $this->param('lat', $this->param('latitude'));
        $lng = $this->param('lng', $this->param('longitude'));

        if (!is_numeric($lat) || !is_numeric($lng)) {
            return $this->json(['error' => Yii::t('geo', 'Coordinates are required.')], 422);
        }

        $resolver = $this->resolver();
        $resolved = $resolver->locate((float) $lat, (float) $lng);

        if ($resolved === null) {
            return $this->json([
                'results' => null,
                'error' => Yii::t('geo', 'Nothing found at these coordinates.'),
            ], 404);
        }

        return $this->json([
            'lat' => (float) $lat,
            'lng' => (float) $lng,
            'results' => [
                'country' => $this->packAny($resolved['country'] ?? null),
                'region' => $this->packAny($resolved['region'] ?? null),
                'city' => $this->packAny($resolved['city'] ?? null),
                'street' => $this->packAny($resolved['street'] ?? null),
                'house' => $this->packAny($resolved['house'] ?? null),
            ],
            'display' => $resolved['display'] ?? null,
        ]);
    }

    /**
     * Страны.
     *
     * @return array
     */
    public function actionCountries()
    {
        return $this->suggest('country');
    }

    /**
     * Регионы страны.
     *
     * @return array
     */
    public function actionRegions()
    {
        return $this->suggest('region', ['country' => $this->param('country')]);
    }

    /**
     * Города региона (или страны).
     *
     * @return array
     */
    public function actionCities()
    {
        return $this->suggest('city', [
            'country' => $this->param('country'),
            'region' => $this->param('region'),
        ]);
    }

    /**
     * Улицы города.
     *
     * @return array
     */
    public function actionStreets()
    {
        return $this->suggest('street', ['city' => $this->param('city')]);
    }

    /**
     * Дома улицы.
     *
     * @return array
     */
    public function actionHouses()
    {
        return $this->suggest('house', ['street' => $this->param('street')]);
    }

    /**
     * Универсальный маршрут: `/geo/suggest/<level>`.
     *
     * Нужен виджету, который не знает заранее, какой уровень спросить
     * (режим одного поля сам решает это по введённому тексту).
     *
     * @param string $level
     *
     * @return array
     */
    public function actionIndex($level = 'city')
    {
        return $this->suggest($level, [
            'country' => $this->param('country'),
            'region' => $this->param('region'),
            'city' => $this->param('city'),
            'street' => $this->param('street'),
            'search_hint' => $this->param('search_hint'),
        ]);
    }

    /**
     * Город по координатам.
     *
     * @return array
     */
    public function actionNearby()
    {
        $lat = $this->param('lat');
        $lng = $this->param('lng');

        if (!is_numeric($lat) || !is_numeric($lng)) {
            return $this->json(['error' => Yii::t('geo', 'Coordinates are required.')], 422);
        }

        $module = Yii::$app->getModule('geo');

        // Внешнее геокодирование — только если модуль его разрешил и
        // только для авторизованных: иначе эндпоинт превращается в
        // бесплатный прокси к Nominatim для любого желающего.
        $geocode = $this->boolParam('geocode')
            && $module !== null
            && $module->geocoderEnabled
            && !Yii::$app->getUser()->getIsGuest();

        $city = $this->resolver()->cityByCoordinates((float) $lat, (float) $lng, [
            'radius' => (int) ($this->param('radius') ?? ($module !== null ? $module->nearbyRadius : 50)),
            'geocode' => $geocode,
        ]);

        if ($city === null) {
            return $this->json(['result' => null]);
        }

        return $this->json([
            'result' => [
                'id' => (int) $city->id,
                'text' => $city->getDisplayName(),
                'country_id' => (int) $city->country_id,
                'region_id' => $city->region_id !== null ? (int) $city->region_id : null,
                // подписи: по ним виджет заполняет каскад после клика по карте
                'country' => $city->country !== null ? $city->country->getDisplayName() : null,
                'region' => $city->region !== null ? $city->region->getDisplayName() : null,
                'latitude' => $city->latitude !== null ? (float) $city->latitude : null,
                'longitude' => $city->longitude !== null ? (float) $city->longitude : null,
            ],
        ]);
    }

    /**
     * Ближайшие города списком — для «покажите города рядом».
     *
     * @return array
     */
    public function actionNearest()
    {
        // `lat`/`lng` — новые имена; `latitude`/`longitude` — совместимость
        // с legacy `/maps/get-locate`, который принимал именно их.
        $lat = $this->param('lat', $this->param('latitude'));
        $lng = $this->param('lng', $this->param('longitude'));

        if (!is_numeric($lat) || !is_numeric($lng)) {
            return $this->json(['error' => Yii::t('geo', 'Coordinates are required.')], 422);
        }

        $cities = \vyiiw\geo\Model\City::find()
            ->active()
            ->roots()
            ->nearby((float) $lat, (float) $lng, (int) ($this->param('radius') ?? 50), (int) ($this->param('limit') ?? 10))
            ->all();

        $results = [];

        foreach ($cities as $city) {
            $results[] = [
                'id' => (int) $city->id,
                'text' => $city->getDisplayName(),
                'distance' => round((float) $city->getComputed('distance', 0), 2),
                'hint' => $city->region !== null ? $city->region->getDisplayName() : null,
            ];
        }

        return $this->json(['results' => $results]);
    }

    /**
     * Глубокий поиск: своя база + OpenStreetMap одним ответом.
     *
     * Обычный ввод текста ищет только в своей базе (быстро, без сети).
     * Кнопка-лупа в виджете зовёт этот экшен: здесь к локальным
     * результатам добавляется то, что нашлось в OSM, — и всё возвращается
     * в одном формате, чтобы странице не приходилось склеивать два ответа.
     *
     * Ответ:
     *
     *     {
     *       "results": [ {id, text, hint, latitude, longitude, source} ],
     *       "local":   [...],
     *       "external":[...],
     *       "externalAvailable": bool,
     *       "query": "..."
     *     }
     *
     * Поле `source` у каждого элемента: `local` или `osm`. Внешние
     * элементы приходят без id (их ещё нет в базе) — по ним виджет
     * показывает адрес и координаты, но не даёт выбрать id.
     *
     * @return array
     */
    public function actionDeep()
    {
        $query = trim((string) $this->param('q', ''));

        if (mb_strlen($query) < 2) {
            return $this->json(['error' => Yii::t('geo', 'Type at least two characters.')], 422);
        }

        $limit = (int) ($this->param('limit') ?? 10);
        $limit = max(1, min($limit, 25));

        $local = [];
        $level = (string) ($this->param('level') ?? 'city');

        // autofill=false: глубокий поиск сам ходит в OSM ниже, не надо
        // чтобы резолвер делал это же дважды
        foreach ($this->resolver()->suggest($level, $query, [], [
            'limit' => $limit,
            'autofill' => false,
        ]) as $item) {
            $item['source'] = 'local';

            // ancestors — только страна и регион. Улице и дому нужен ещё
            // город (иначе их некуда положить), а подсказке нужен весь
            // путь, чтобы выбор заполнил каскад целиком.
            $item['parts'] = $this->chainOf($level, (int) $item['id'], $item);

            $local[] = $item;
        }

        $external = [];
        $available = false;

        $geocoder = Yii::createObject(GeocoderInterface::class);
        $available = $geocoder->isEnabled();

        if ($available) {
            foreach ($geocoder->geocode($query, ['limit' => $limit]) as $result) {
                if (!$result instanceof GeocodeResult) {
                    continue;
                }

                $external[] = [
                    'id' => null,
                    'text' => $result->toDisplayString(),
                    'hint' => trim(implode(', ', array_filter([
                        $result->country ?? null,
                        $result->region ?? null,
                    ])), ', ') ?: null,
                    'latitude' => $result->latitude,
                    'longitude' => $result->longitude,
                    'source' => 'osm',
                    // Из чего состоит адрес: по этим частям виджет
                    // заполняет каскад, когда выбирают подсказку из OSM.
                    // Раньше он ставил только точку на карте, а селекты
                    // оставались пустыми.
                    'parts' => $this->partsOf($result),
                ];
            }
        }

        return $this->json([
            'query' => $query,
            'results' => array_merge($local, $external),
            'local' => $local,
            'external' => $external,
            'externalAvailable' => $available,
        ]);
    }

    /**
     * Что находится по координатам.
     *
     * Нужен виджету: кликнули по карте — точка уже стоит, а поля адреса
     * ещё пустые. Здесь мы отвечаем на «а что это за место»:
     *
     *   1) сначала ищем город в своей БД (быстро, без интернета);
     *   2) если рядом никого и геокодер включён — спрашиваем OSM и
     *      возвращаем распознанный адрес, ничего не записывая.
     *
     * Ответ: { city: {...}|null, address: {...}|null, source: 'local'|'osm'|null }
     *
     * @return array
     */
    public function actionReverse()
    {
        $lat = $this->param('lat');
        $lng = $this->param('lng');

        if (!is_numeric($lat) || !is_numeric($lng)) {
            return $this->json(['error' => Yii::t('geo', 'Coordinates are required.')], 422);
        }

        $lat = (float) $lat;
        $lng = (float) $lng;

        $city = City::find()
            ->active()
            ->roots()
            ->nearby($lat, $lng, (int) ($this->param('radius') ?? 50), 1)
            ->one();

        $geocoder = Yii::createObject(GeocoderInterface::class);
        $found = $geocoder->isEnabled() ? $geocoder->reverse($lat, $lng) : null;

        if (!$found instanceof GeocodeResult) {
            $found = null;
        }

        $response = [
            'latitude' => $lat,
            'longitude' => $lng,
            'country' => $this->nearbyCountry($found, $city),
            'region' => $this->nearbyRegion($found, $city),
            'city' => $this->nearbyCity($found, $city),
            'street' => $this->nearbyStreet($found, $city),
            'house' => $this->nearbyHouse($found, $city),
            'address' => $found !== null ? $found->toArray() : null,
            'source' => $found !== null ? 'osm' : ($city !== null ? 'local' : null),
        ];

        return $this->json($response);
    }

    /**
     * Полная цепочка уровней для записи из справочника.
     *
     * Виджет заполняет каскад сверху вниз, поэтому для улицы ему нужен
     * город, для дома — улица. В ответе suggest есть только страна и
     * регион (ancestors), остальное приходится доставать здесь.
     *
     * @param string $level
     * @param int    $id
     * @param array  $item уже известная часть: id, text, latitude, longitude
     *
     * @return array<int, array{level: string, id: int|null, text: string}>
     */
    protected function chainOf($level, $id, array $item)
    {
        $chain = [];

        $add = function ($levelName, $model, $text) use (&$chain) {
            if ($model === null) {
                return;
            }

            $chain[] = [
                'level' => $levelName,
                'id' => (int) $model->getPrimaryKey(),
                'text' => (string) $text,
                'latitude' => isset($model->latitude) && $model->latitude !== null ? (float) $model->latitude : null,
                'longitude' => isset($model->longitude) && $model->longitude !== null ? (float) $model->longitude : null,
            ];
        };

        $model = null;

        $classes = [
            'country' => Country::class,
            'region' => Region::class,
            'city' => City::class,
            'street' => Street::class,
            'house' => House::class,
        ];

        if (isset($classes[$level])) {
            $model = $classes[$level]::findOne($id);
        }

        if ($model === null) {
            return $this->ancestorsOnly($item);
        }

        // Собираем родителей, начиная с самого объекта.
        if ($model instanceof House) {
            $add('house', $model, $this->houseLabel($model));

            $street = $model->street;

            if ($street !== null) {
                $add('street', $street, $street->getDisplayName());

                if ($street->city !== null) {
                    $this->prependCity($chain, $street->city);
                }
            }

            return $chain;
        }

        if ($model instanceof Street) {
            $add('street', $model, $model->getDisplayName());

            if ($model->city !== null) {
                $this->prependCity($chain, $model->city);
            }

            return $chain;
        }

        if ($model instanceof City) {
            $add('city', $model, $model->getDisplayName());

            if ($model->region !== null) {
                $add('region', $model->region, $model->region->getDisplayName());
            }
            if ($model->country !== null) {
                $add('country', $model->country, $model->country->getDisplayName());
            }

            return $chain;
        }

        if ($model instanceof Region) {
            $add('region', $model, $model->getDisplayName());

            if ($model->country !== null) {
                $add('country', $model->country, $model->country->getDisplayName());
            }

            return $chain;
        }

        $add('country', $model, $model->getDisplayName());

        return $chain;
    }

    /**
     * Добавить город, регион и страну перед уже собранной цепочкой.
     *
     * @param array $chain
     * @param City  $city
     */
    protected function prependCity(array &$chain, $city)
    {
        $head = [[
            'level' => 'city',
            'id' => (int) $city->id,
            'text' => $city->getDisplayName(),
            'latitude' => $city->latitude !== null ? (float) $city->latitude : null,
            'longitude' => $city->longitude !== null ? (float) $city->longitude : null,
        ]];

        if ($city->region !== null) {
            $head[] = [
                'level' => 'region',
                'id' => (int) $city->region->id,
                'text' => $city->region->getDisplayName(),
                'latitude' => $city->region->latitude !== null ? (float) $city->region->latitude : null,
                'longitude' => $city->region->longitude !== null ? (float) $city->region->longitude : null,
            ];
        }

        if ($city->country !== null) {
            $head[] = [
                'level' => 'country',
                'id' => (int) $city->country->id,
                'text' => $city->country->getDisplayName(),
                'latitude' => $city->country->latitude !== null ? (float) $city->country->latitude : null,
                'longitude' => $city->country->longitude !== null ? (float) $city->country->longitude : null,
            ];
        }

        $chain = array_merge($head, $chain);
    }

    /**
     * То, что уже пришло в ответе suggest (страна и регион).
     *
     * @param array $item
     *
     * @return array
     */
    protected function ancestorsOnly(array $item)
    {
        $out = [];

        foreach (($item['ancestors'] ?? []) as $ancestor) {
            $out[] = [
                'level' => $ancestor['level'],
                'id' => $ancestor['id'],
                'text' => $ancestor['text'],
                'latitude' => null,
                'longitude' => null,
            ];
        }

        return $out;
    }

    /**
     * Части адреса из ответа геокодера — для заполнения каскада.
     *
     * Каждая часть ищется в справочнике (тогда есть id) или отдаётся
     * как есть с `id: null`. Координаты у частей — свои: страна получает
     * центр страны, а не точку, куда кликнули.
     *
     * @param GeocodeResult $result
     *
     * @return array<int, array{level: string, id: int|null, text: string}>
     */
    protected function partsOf(GeocodeResult $result)
    {
        $parts = [];
        $countryId = null;

        if ($result->country !== null) {
            $country = null;

            if ($result->countryCode !== null) {
                $country = Country::find()->active()->whereCode(strtoupper($result->countryCode))->one();
            }

            if ($country === null) {
                $country = Country::find()->active()->andWhere(['like', 'name', trim($result->country)])->one();
            }

            $countryId = $country !== null ? (int) $country->id : null;
            $parts['country'] = [
                'id' => $countryId,
                'text' => $country !== null ? $country->getDisplayName() : $result->country,
            ];
        }

        if ($result->region !== null) {
            $region = null;

            if ($countryId !== null) {
                $region = Region::find()
                    ->active()
                    ->whereCountry($countryId)
                    ->andWhere(['like', 'name', trim($result->region)])
                    ->one();
            }

            $parts['region'] = [
                'id' => $region !== null ? (int) $region->id : null,
                'text' => $region !== null ? $region->getDisplayName() : $result->region,
            ];
        }

        if ($result->city !== null) {
            $city = City::find()->active()->andWhere(['like', 'name', trim($result->city)]);

            if ($countryId !== null) {
                $city->andWhere(['country_id' => $countryId]);
            }

            $city = $city->one();

            $parts['city'] = [
                'id' => $city !== null ? (int) $city->id : null,
                'text' => $city !== null ? $city->getDisplayName() : $result->city,
            ];
        }

        if ($result->street !== null) {
            $parts['street'] = ['id' => null, 'text' => $result->street];
        }

        if ($result->house !== null) {
            $parts['house'] = ['id' => null, 'text' => trim((string) $result->house)];
        }

        $out = [];

        foreach ($parts as $level => $part) {
            $part['level'] = $level;

            // У части из справочника координаты свои: страна — центр
            // страны, город — центр города. Только для того, что не
            // заведено (улица и дом из OSM), верна точка клика.
            $model = null;

            if ($part['id'] !== null) {
                $classes = [
                    'country' => Country::class,
                    'region' => Region::class,
                    'city' => City::class,
                ];

                if (isset($classes[$level])) {
                    $model = $classes[$level]::findOne($part['id']);
                }
            }

            if ($model !== null && $model->latitude !== null) {
                $part['latitude'] = (float) $model->latitude;
                $part['longitude'] = (float) $model->longitude;
            } else {
                $part['latitude'] = $result->latitude;
                $part['longitude'] = $result->longitude;
            }

            $out[] = $part;
        }

        return $out;
    }

    /**
     * Страна для каскада.
     *
     * @param GeocodeResult|null $found
     * @param City|null          $city
     *
     * @return array|null
     */
    protected function nearbyCountry(?GeocodeResult $found, $city)
    {
        if ($city !== null && $city->country !== null) {
            return $this->packPlace($city->country, $city->country->getDisplayName());
        }

        if ($found === null || $found->country === null) {
            return null;
        }

        $country = null;

        if ($found->countryCode !== null) {
            $country = Country::find()->active()->whereCode(strtoupper($found->countryCode))->one();
        }

        if ($country === null) {
            $country = Country::find()
                ->active()
                ->andWhere(['like', 'name', trim($found->country)])
                ->one();
        }

        if ($country !== null) {
            return $this->packPlace($country, $country->getDisplayName());
        }

        return $this->osmPlace($found->country, $found);
    }

    /**
     * Регион для каскада.
     *
     * @param GeocodeResult|null $found
     * @param City|null          $city
     *
     * @return array|null
     */
    protected function nearbyRegion(?GeocodeResult $found, $city)
    {
        if ($city !== null && $city->region !== null) {
            return $this->packPlace($city->region, $city->region->getDisplayName());
        }

        if ($found === null || $found->region === null) {
            return null;
        }

        $country = $this->nearbyCountry($found, $city);
        $countryId = $country !== null && !empty($country['id']) ? $country['id'] : null;

        if ($countryId !== null) {
            $region = Region::find()
                ->active()
                ->whereCountry($countryId)
                ->andWhere(['like', 'name', trim($found->region)])
                ->one();

            if ($region !== null) {
                return $this->packPlace($region, $region->getDisplayName());
            }
        }

        return $this->osmPlace($found->region, $found);
    }

    /**
     * Город для каскада.
     *
     * @param GeocodeResult|null $found
     * @param City|null          $city
     *
     * @return array|null
     */
    protected function nearbyCity(?GeocodeResult $found, $city)
    {
        if ($city !== null) {
            return $this->packPlace($city, $city->getDisplayName());
        }

        // Города рядом нет — но OSM знает название. Отдаём его, иначе
        // селект города остаётся пустым при заполненных улице и доме.
        if ($found !== null && $found->city !== null) {
            return $this->osmPlace($found->city, $found);
        }

        return null;
    }

    /**
     * Разобрать адрес одной строкой.
     *
     * @return array
     */
    public function actionResolve()
    {
        $address = (string) $this->param('address', '');

        if (trim($address) === '') {
            return $this->json(['error' => Yii::t('geo', 'Address is required.')], 422);
        }

        $module = Yii::$app->getModule('geo');
        $autofill = $this->boolParam('autofill')
            && $module !== null
            && $module->geocoderEnabled
            && !Yii::$app->getUser()->getIsGuest();

        $resolved = $this->resolver()->resolve($address, [
            'autofill' => $autofill,
        ]);

        return $this->json([
            'country' => $this->pack($resolved['country']),
            'region' => $this->pack($resolved['region']),
            'city' => $this->pack($resolved['city']),
            'street' => $this->pack($resolved['street']),
            'house' => $this->pack($resolved['house']),
            'display' => $resolved['display'],
        ]);
    }

    /**
     * Общая точка автодополнения.
     *
     * @param string $level
     * @param array  $context
     *
     * @return array
     */
    protected function suggest($level, array $context = [])
    {
        $query = (string) $this->param('q', '');
        $module = Yii::$app->getModule('geo');

        /*
         * Минимальная длина запроса — защита от лавины подсказок по одной
         * букве. К номерам домов она не применима: «1», «5», «7» — это
         * полноценные номера, и при minQueryLength = 2 каскад домов на
         * односимвольный запрос не находил ничего. Для уровня house
         * действует собственный порог: хотя бы один символ.
         */
        $minLength = $level === 'house' ? 1 : (int) ($module !== null ? $module->minQueryLength : 2);

        if ($module !== null && mb_strlen(trim($query), 'UTF-8') > 0
            && mb_strlen(trim($query), 'UTF-8') < $minLength) {
            return $this->json(['results' => []]);
        }

        $options = ['limit' => (int) ($this->param('limit') ?? ($module !== null ? $module->suggestLimit : 20))];

        if ($this->param('autofill') !== null) {
            $options['autofill'] = $this->boolParam('autofill')
                && $module !== null
                && $module->geocoderEnabled
                && !Yii::$app->getUser()->getIsGuest();
        } else {
            $options['autofill'] = false;
        }

        try {
            $results = $this->resolver()->suggest($level, $query, $context, $options);
        } catch (InvalidConfigException $e) {
            Yii::error('Geo suggest misconfigured: ' . $e->getMessage(), __METHOD__);

            return $this->json(['results' => [], 'error' => 'configuration'], 500);
        }

        return $this->json(['results' => $results]);
    }

    /**
     * Улица для каскада.
     *
     * Сначала ищем в базе — в пределах известного города. Если записи нет,
     * отдаём название из OSM: селект не должен оставаться пустым из-за
     * того, что улицу ещё не заводили.
     *
     * @param GeocodeResult|null $found
     * @param City|null          $city
     *
     * @return array|null
     */
    protected function nearbyStreet(?GeocodeResult $found, $city)
    {
        if ($found === null || $found->street === null) {
            return null;
        }

        $name = trim((string) $found->street);

        if ($city !== null) {
            $street = Street::find()
                ->active()
                ->whereCity($city->id)
                ->andWhere(['like', 'name', $name])
                ->one();

            if ($street !== null) {
                return $this->packPlace($street, $street->getDisplayName());
            }
        }

        return $this->osmPlace($name, $found);
    }

    /**
     * Дом для каскада.
     *
     * @param GeocodeResult|null $found
     * @param City|null          $city
     *
     * @return array|null
     */
    protected function nearbyHouse(?GeocodeResult $found, $city)
    {
        if ($found === null || $found->house === null) {
            return null;
        }

        $number = trim((string) $found->house);

        if ($city !== null) {
            $street = Street::find()
                ->active()
                ->whereCity($city->id)
                ->andWhere(['like', 'name', trim((string) $found->street)])
                ->one();

            if ($street !== null) {
                $house = House::find()
                    ->active()
                    ->whereStreet($street->id)
                    ->whereNumber($number)
                    ->one();

                if ($house !== null) {
                    return $this->packPlace($house, $this->houseLabel($house));
                }
            }
        }

        return $this->osmPlace($number, $found);
    }

    /**
     * Запись, которой ещё нет в справочнике: только подпись и координаты.
     *
     * `id => null` — сигнал странице, что выбирать нечего и при сохранении
     * это значение отправлять не нужно.
     *
     * @param string        $text
     * @param GeocodeResult $found
     *
     * @return array
     */
    protected function osmPlace($text, GeocodeResult $found)
    {
        return [
            'id' => null,
            'text' => (string) $text,
            'latitude' => $found->latitude,
            'longitude' => $found->longitude,
            'source' => 'osm',
        ];
    }

    /**
     * Подпись дома: номер без улицы и города — они уже стоят выше.
     *
     * @param \vyiiw\geo\Model\House $house
     *
     * @return string
     */
    protected function houseLabel($house)
    {
        $text = trim((string) $house->number);

        if ($house->building !== null && $house->building !== '') {
            $text .= ', ' . $house->building;
        }

        return $text;
    }

    /**
     * Сущность справочника для JSON: id, подпись, координаты.
     *
     * @param \yii\db\ActiveRecord $model
     * @param string                 $text
     *
     * @return array
     */
    protected function packPlace($model, $text)
    {
        $lat = isset($model->latitude) && $model->latitude !== null ? (float) $model->latitude : null;
        $lng = isset($model->longitude) && $model->longitude !== null ? (float) $model->longitude : null;

        return [
            'id' => (int) $model->getPrimaryKey(),
            'text' => (string) $text,
            'latitude' => $lat,
            'longitude' => $lng,
            'source' => 'local',
        ];
    }

    /**
     * Параметр запроса.
     *
     * @param string $name
     * @param mixed  $default
     *
     * @return mixed
     */
    protected function param($name, $default = null)
    {
        // GET — основной источник (подсказки и так ходят GET-ом).
        // `alias` принимает POST, и без чтения тела он не увидел бы ни
        // уровень, ни синоним.
        $value = Yii::$app->request->get($name);

        if ($value === null) {
            $value = Yii::$app->request->post($name);
        }

        return $value === null ? $default : $value;
    }

    /**
     * Логический параметр: «1», «true», «on», «yes».
     *
     * @param string $name
     *
     * @return bool
     */
    protected function boolParam($name)
    {
        $value = $this->param($name);

        if ($value === null) {
            return false;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * @return LocalityResolver
     */
    protected function resolver()
    {
        return Yii::createObject(LocalityResolver::class);
    }

    /**
     * Сущность для JSON.
     *
     * @param \yii\db\ActiveRecord|null $model
     *
     * @return array|null
     */
    /**
     * Упаковка записи справочника или названия из геокодера.
     *
     * `pack()` ждёт ActiveRecord; у `locate()` улица и дом приходят
     * объектами из ответа геокодера, у них id нет.
     *
     * @param mixed $model
     *
     * @return array|null
     */
    protected function packAny($model)
    {
        if ($model === null) {
            return null;
        }

        if ($model instanceof \yii\db\ActiveRecord) {
            return $this->pack($model);
        }

        return [
            'id' => $model->id ?? null,
            'text' => (string) ($model->name ?? ''),
            'latitude' => $model->latitude ?? null,
            'longitude' => $model->longitude ?? null,
        ];
    }

    protected function pack($model)
    {
        if ($model === null) {
            return null;
        }

        return [
            'id' => (int) $model->getPrimaryKey(),
            'text' => $model->getDisplayName(),
        ];
    }

    /**
     * @param array $data
     * @param int   $statusCode
     *
     * @return array
     */
    protected function json(array $data, $statusCode = 200)
    {
        $response = Yii::$app->response;
        $response->format = Response::FORMAT_JSON;
        $response->statusCode = $statusCode;

        return $data;
    }
}
