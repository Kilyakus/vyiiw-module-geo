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
use vyiiw\geo\Model\House;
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

        $radius = (int) ($this->param('radius') ?? 50);

        $city = City::find()
            ->active()
            ->roots()
            ->nearby($lat, $lng, $radius, 1)
            ->one();

        $response = [
            'latitude' => $lat,
            'longitude' => $lng,
            'city' => $this->packCity($city),
            'street' => null,
            'house' => null,
            'address' => null,
            'source' => $city !== null ? 'local' : null,
        ];

        // Город из своей базы не отменяет улицу и дом: клик рядом с домом
        // должен заполнить всю цепочку, а не только город. Раньше здесь
        // стоял ранний return, и селекты Street/House оставались пустыми,
        // хотя справа OSM показывал «…, Carrer de los Montesinos, 77».
        $geocoder = Yii::createObject(GeocoderInterface::class);

        if (!$geocoder->isEnabled()) {
            return $this->json($response);
        }

        $found = $geocoder->reverse($lat, $lng);

        if (!$found instanceof GeocodeResult) {
            return $this->json($response);
        }

        $response['source'] = 'osm';

        // Адрес — то, что показать человеку (правая панель).
        $response['address'] = $found->toArray();

        // Улица и дом: сначала ищем уже заведённые записи, чтобы клик не
        // плодил дубли, и только потом берём то, что пришло из OSM.
        $response['street'] = $this->nearbyStreet($found, $city);
        $response['house'] = $this->nearbyHouse($found, $response['street']);

        return $this->json($response);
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

        if ($module !== null && mb_strlen(trim($query), 'UTF-8') > 0
            && mb_strlen(trim($query), 'UTF-8') < (int) $module->minQueryLength) {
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
     * Город для JSON.
     *
     * @param \vyiiw\geo\Model\City|null $city
     *
     * @return array|null
     */
    protected function packCity($city)
    {
        if ($city === null) {
            return null;
        }

        return [
            'id' => (int) $city->id,
            'text' => $city->getDisplayName(),
            'latitude' => (float) $city->latitude,
            'longitude' => (float) $city->longitude,
            'distance' => round((float) $city->getComputed('distance', 0), 2),
            'region' => $city->region !== null ? $city->region->getDisplayName() : null,
            'country' => $city->country !== null ? $city->country->getDisplayName() : null,
            'region_id' => $city->region_id !== null ? (int) $city->region_id : null,
            'country_id' => (int) $city->country_id,
        ];
    }

    /**
     * Улица возле найденной точки.
     *
     * Сначала своя база: если улица уже заведена, селект должен выбрать
     * именно её, а не создать вторую с тем же названием. Имя из OSM
     * («Carrer de los Montesinos») в базу не пишется — для этого есть
     * импорт по явной команде; здесь нужен только ответ странице.
     *
     * @param GeocodeResult                   $found
     * @param \vyiiw\geo\Model\City|null    $city
     *
     * @return array|null
     */
    protected function nearbyStreet(GeocodeResult $found, $city)
    {
        if ($found->street === null) {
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

        return [
            'id' => null,
            'text' => $name,
            'latitude' => $found->latitude,
            'longitude' => $found->longitude,
            'city_id' => $city !== null ? (int) $city->id : null,
            'source' => 'osm',
        ];
    }

    /**
     * Дом возле найденной точки.
     *
     * @param GeocodeResult $found
     * @param array|null    $street
     *
     * @return array|null
     */
    protected function nearbyHouse(GeocodeResult $found, $street)
    {
        if ($found->house === null) {
            return null;
        }

        $number = trim((string) $found->house);

        if ($street !== null && !empty($street['id'])) {
            $house = House::find()
                ->active()
                ->whereStreet($street['id'])
                ->whereNumber($number)
                ->one();

            if ($house !== null) {
                // подпись — только номер: улица и город уже стоят выше в
                // строке адреса, полное имя дало бы их повтор
                $text = trim((string) $house->number);

                if ($house->building !== null && $house->building !== '') {
                    $text .= ', ' . $house->building;
                }

                return $this->packPlace($house, $text);
            }
        }

        return [
            'id' => null,
            'text' => $number,
            'latitude' => $found->latitude,
            'longitude' => $found->longitude,
            'street_id' => $street !== null && !empty($street['id']) ? (int) $street['id'] : null,
            'source' => 'osm',
        ];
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
        return Yii::$app->request->get($name, $default);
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
