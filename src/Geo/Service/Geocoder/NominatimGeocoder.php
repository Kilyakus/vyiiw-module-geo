<?php

/*
 * This file is part of the kilyakus/vyiiw-module-geo project.
 *
 * (c) Kilyakus <https://github.com/Kilyakus>
 *
 * For the full copyright and license information, please view
 * the LICENSE.md file that was distributed with this source code.
 */

namespace vyiiw\geo\Service\Geocoder;

use vyiiw\geo\Contract\GeocoderInterface;
use vyiiw\geo\Helper\AliasParser;
use vyiiw\geo\Dto\GeocodeResult;
use Yii;
use yii\base\Component;
use yii\caching\CacheInterface;
use yii\helpers\Json;

/**
 * OpenStreetMap Nominatim.
 *
 * Что не так с оригиналом (`helpers/ApiNominatim.php`, 364 строки):
 *
 *  - `$_COOKIE['geocodingCall']` и `setcookie()` — ограничение частоты
 *    хранилось в cookie браузера, то есть на серверные вызовы не влияло
 *    вообще, а у первого же посетителя без cookie `sleep(5)`;
 *  - каждый вызов `createObject()` делал ещё 3–5 запросов
 *    `getDataInDetails()` — по одному на страну, регион, город;
 *  - ответ никак не кэшировался;
 *  - не было User-Agent, который политика Nominatim требует.
 *
 * Здесь: один запрос на операцию, кэш в `Yii::$app->cache`, ограничение
 * частоты через общий счётчик, честный User-Agent, таймаут и обработка
 * ошибок. Все параметры вынесены в свойства.
 */
class NominatimGeocoder extends Component implements GeocoderInterface
{
    /** @var string базовый адрес сервиса */
    public $baseUrl = 'https://nominatim.openstreetmap.org';
    /** @var string|null контакт для User-Agent (требование политики) */
    public $email;
    /**
     * Язык ответов по умолчанию.
     *
     * Обычно это язык системной колонки `name` (`Module::$dataLanguage`),
     * то есть английский. Запрос всегда содержит ещё и его через
     * запятую: если английского названия у объекта нет, Nominatim отдаст
     * запасной вариант, а не пустоту.
     *
     * @var string
     */
    public $language = 'en';

    /**
     * Язык интерфейса — его название тоже приходит в `namedetails`,
     * чтобы вкладка перевода не оставалась пустой после импорта.
     *
     * @var string|null
     */
    public $uiLanguage;
    /** @var bool включён ли сервис */
    public $enabled = false;
    /** @var int таймаут запроса, секунды */
    public $timeout = 8;
    /** @var int сколько секунд кэшировать ответ */
    public $cacheDuration = 86400;
    /** @var int максимальное число результатов */
    public $limit = 5;
    /** @var int минимальный интервал между запросами, миллисекунды */
    public $minInterval = 1000;
    /** @var string имя приложения для User-Agent */
    public $userAgent = 'vyiiw-module-geo';

    /** @var CacheInterface|false|null */
    private $_cache;

    /**
     * {@inheritdoc}
     */
    public function isEnabled()
    {
        return (bool) $this->enabled;
    }

    /**
     * {@inheritdoc}
     */
    public function geocode($query, array $options = [])
    {
        $query = trim((string) $query);

        if ($query === '' || !$this->isEnabled()) {
            return [];
        }

        // «56.8389, 60.6057» — это координаты, а не адрес
        if ($this->looksLikeCoordinates($query)) {
            [$lat, $lon] = $this->splitCoordinates($query);
            $result = $this->reverse($lat, $lon, $options);

            return $result === null ? [] : [$result];
        }

        $params = [
            'q' => $query,
            'format' => 'jsonv2',
            'addressdetails' => 1,
            // названия на других языках — одним запросом, без обхода XML
            // OSM по каждому уровню, как было в старом Handle::xml2array()
            'namedetails' => 1,
            'limit' => (int) ($options['limit'] ?? $this->limit),
            'accept-language' => $this->acceptLanguage($options),
        ];

        if (!empty($options['country'])) {
            $params['countrycodes'] = strtolower((string) $options['country']);
        }

        // Уровень нужен, когда ищем координаты самого объекта: страну —
        // среди стран, город — среди городов. Без этого «Россия» может
        // найтись как населённый пункт, и в справочник попадёт не то.
        $featureType = [
            'country' => 'country',
            'region' => 'state',
            'city' => 'city',
        ];

        if (!empty($options['level']) && isset($featureType[$options['level']])) {
            $params['featureType'] = $featureType[$options['level']];
        }

        $rows = $this->request('/search', $params);

        if (!is_array($rows)) {
            return [];
        }

        $results = [];

        foreach ($rows as $row) {
            $result = $this->normalize($row);
            if ($result !== null) {
                $results[] = $result;
            }
        }

        return $results;
    }

    /**
     * {@inheritdoc}
     */
    public function reverse($latitude, $longitude, array $options = [])
    {
        if (!$this->isEnabled() || !is_numeric($latitude) || !is_numeric($longitude)) {
            return null;
        }

        $params = [
            'lat' => (float) $latitude,
            'lon' => (float) $longitude,
            'format' => 'jsonv2',
            'addressdetails' => 1,
            'namedetails' => 1,
            'accept-language' => $this->acceptLanguage($options),
        ];

        $row = $this->request('/reverse', $params);

        if (!is_array($row) || isset($row['error'])) {
            return null;
        }

        return $this->normalize($row);
    }

    /**
     * `accept-language` для запроса.
     *
     * Nominatim отдаёт `address` на первом языке, который у него есть в
     * списке. Первым идёт язык системной колонки `name` (английский) —
     * именно его значение попадёт в `name` при импорте. Язык интерфейса
     * добавляется вторым, чтобы тексты вроде `display_name` и вспомога-
     * тельные поля не теряли родной язык, а `namedetails` всё равно
     * содержит все языки объекта.
     *
     * Явно переданный в `$options['language']` язык имеет приоритет.
     *
     * @param array $options
     *
     * @return string
     */
    protected function acceptLanguage(array $options)
    {
        if (!empty($options['language'])) {
            return (string) $options['language'];
        }

        $languages = [$this->language];

        if ($this->uiLanguage !== null && $this->uiLanguage !== '') {
            $languages[] = (string) $this->uiLanguage;
        }

        return implode(',', array_unique(array_filter($languages)));
    }

    /**
     * Названия объекта на других языках из `namedetails`.
     *
     * Nominatim отдаёт теги OSM как есть: `name`, `name:ru`, `name:en`,
     * `official_name`, `alt_name`. Нам нужны только языковые:
     *
     *     ["name:ru" => "Екатеринбург", "name:en" => "Yekaterinburg"]
     *     → ["ru" => "Екатеринбург", "en" => "Yekaterinburg"]
     *
     * `name` без языка кладётся в `source`. Старый модуль качал для
     * этого XML всей карточки объекта OSM и разбирал его `xml2array()`
     * отдельным запросом на каждый уровень адреса — до десяти лишних
     * запросов на одно геокодирование.
     *
     * @param array $row
     *
     * @return array<string, string>
     */
    protected function translations(array $row)
    {
        if (!isset($row['namedetails']) || !is_array($row['namedetails'])) {
            return [];
        }

        $out = [];

        foreach ($row['namedetails'] as $tag => $value) {
            if ($value === null || $value === '') {
                continue;
            }

            $tag = (string) $tag;

            if ($tag === 'name') {
                $out['source'] = (string) $value;
                continue;
            }

            // name:ru, name:en, name:be-tarask — берём всё, кроме служебных
            if (strncmp($tag, 'name:', 5) === 0) {
                $language = substr($tag, 5);

                if ($language !== '') {
                    $out[$language] = (string) $value;
                }
            }
        }

        return $out;
    }

    /**
     * Привести ответ Nominatim к плоской структуре.
     *
     * Соответствие полей OSM:
     *   country_code            → countryCode
     *   country                 → country
     *   state / region          → region
     *   city / town / village / municipality / county → city
     *   city_district / suburb / district            → district
     *   road / pedestrian / footway                  → street
     *   house_number                                  → house
     *   postcode                                      → postalCode
     *
     * В оригинале это было размазано на `createObject()` с пятью ветками
     * `if/elseif` по `state`/`province`/`state_district` и вызовами
     * `getDataInDetails()` на каждый уровень.
     *
     * @param array $row
     *
     * @return GeocodeResult|null
     */
    protected function normalize(array $row)
    {
        if (!isset($row['address']) || !is_array($row['address'])) {
            return null;
        }

        $address = $row['address'];

        $pick = static function (array $keys, array $source) {
            foreach ($keys as $key) {
                if (!empty($source[$key])) {
                    return (string) $source[$key];
                }
            }

            return null;
        };

        $result = new GeocodeResult();
        $result->countryCode = !empty($address['country_code'])
            ? strtoupper((string) $address['country_code'])
            : null;
        $result->country = $pick(['country'], $address);
        $result->region = $pick(['state', 'region', 'province', 'state_district'], $address);
        $result->city = $pick([
            'city', 'town', 'village', 'hamlet', 'municipality', 'city_district', 'county',
        ], $address);
        $result->district = $pick(['city_district', 'suburb', 'district', 'borough'], $address);
        $result->street = $pick(['road', 'pedestrian', 'footway', 'path', 'square'], $address);
        $result->house = $pick(['house_number'], $address);
        $result->postalCode = $pick(['postcode'], $address);
        $result->latitude = isset($row['lat']) ? (float) $row['lat'] : null;
        $result->longitude = isset($row['lon']) ? (float) $row['lon'] : null;
        $result->displayName = isset($row['display_name']) ? (string) $row['display_name'] : null;

        /*
         * `boundingbox` — границы объекта: [юг, север, запад, восток].
         * Порядок у Nominatim отличается от привычного [юг, запад, север,
         * восток], поэтому переставляем сразу здесь: дальше по коду
         * используется только один порядок.
         */
        if (!empty($row['boundingbox']) && is_array($row['boundingbox']) && count($row['boundingbox']) === 4) {
            $box = array_map('floatval', array_values($row['boundingbox']));
            $result->boundingBox = [$box[0], $box[2], $box[1], $box[3]];
        }
        $result->translations = $this->translations($row);
        $result->aliases = AliasParser::fromNamedetails(
            isset($row['namedetails']) && is_array($row['namedetails']) ? $row['namedetails'] : [],
            $result->city ?? $result->region ?? $result->country
        );
        $result->raw = $row;

        // если район совпал с городом — это не район
        if ($result->district !== null && $result->district === $result->city) {
            $result->district = null;
        }

        return $result;
    }

    /**
     * Один HTTP-запрос с кэшем и ограничением частоты.
     *
     * @param string $path
     * @param array  $params
     *
     * @return array|null
     */
    protected function request($path, array $params)
    {
        $this->throttle();

        $url = rtrim($this->baseUrl, '/') . $path . '?' . http_build_query($params);
        $cacheKey = __METHOD__ . ':' . md5($url);

        $cache = $this->getCache();

        if ($cache !== null) {
            $cached = $cache->get($cacheKey);
            if ($cached !== false) {
                return $cached;
            }
        }

        try {
            $body = $this->fetch($url);
        } catch (\Throwable $e) {
            Yii::warning('Geocoder request failed: ' . $e->getMessage(), __METHOD__);

            return null;
        }

        if ($body === null || $body === '') {
            return null;
        }

        try {
            $data = Json::decode($body);
        } catch (\Throwable $e) {
            Yii::warning('Geocoder returned invalid JSON', __METHOD__);

            return null;
        }

        if ($cache !== null) {
            $cache->set($cacheKey, $data, $this->cacheDuration);
        }

        return $data;
    }

    /**
     * Запрос без сторонних HTTP-клиентов: `file_get_contents` с контекстом.
     *
     * В тестовом окружении нет curl, а `yii2-httpclient` без транспорта
     * тянет лишние зависимости. Потоковый транспорт есть всегда —
     * это часть ядра PHP, если только не отключён `allow_url_fopen`.
     *
     * @param string $url
     *
     * @return string|null
     */
    protected function fetch($url)
    {
        $userAgent = $this->userAgent;

        if ($this->email) {
            $userAgent .= ' (' . $this->email . ')';
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => $this->timeout,
                'header' => implode("\r\n", [
                    'User-Agent: ' . $userAgent,
                    'Accept: application/json',
                    'Accept-Language: ' . $this->language,
                ]),
                'ignore_errors' => true,
            ],
        ]);

        $body = @file_get_contents($url, false, $context);

        if ($body === false) {
            return null;
        }

        // HTTP-статус лежит в $http_response_header — проверяем, что это 200
        if (isset($http_response_header[0]) && preg_match('#\s(\d{3})\s#', $http_response_header[0], $matches)) {
            if ((int) $matches[1] !== 200) {
                Yii::warning('Geocoder HTTP ' . $matches[1] . ' for ' . $url, __METHOD__);

                return null;
            }
        }

        return $body;
    }

    /**
     * Ограничение частоты: Nominatim просит не чаще одного запроса в секунду.
     *
     * В отличие от оригинала, счётчик общий для всех посетителей и живёт
     * в кэше, а не в cookie браузера.
     */
    protected function throttle()
    {
        $cache = $this->getCache();

        if ($cache === null || $this->minInterval <= 0) {
            return;
        }

        $key = __METHOD__ . ':last';
        $last = (float) $cache->get($key);
        $now = microtime(true);
        $wait = $last + ($this->minInterval / 1000) - $now;

        if ($wait > 0) {
            usleep((int) ($wait * 1e6));
        }

        $cache->set($key, microtime(true), 60);
    }

    /**
     * @return CacheInterface|null
     */
    protected function getCache()
    {
        if ($this->_cache === null) {
            $cache = Yii::$app->get('cache', false);
            $this->_cache = $cache instanceof CacheInterface ? $cache : false;
        }

        return $this->_cache === false ? null : $this->_cache;
    }

    /**
     * Похоже ли значение на пару координат.
     *
     * @param string $value
     *
     * @return bool
     */
    protected function looksLikeCoordinates($value)
    {
        return (bool) preg_match('/^\s*-?\d+(\.\d+)?\s*,\s*-?\d+(\.\d+)?\s*$/', (string) $value);
    }

    /**
     * @param string $value
     *
     * @return array{0: float, 1: float}
     */
    protected function splitCoordinates($value)
    {
        [$lat, $lon] = array_map('trim', explode(',', (string) $value, 2));

        return [(float) $lat, (float) $lon];
    }
}
