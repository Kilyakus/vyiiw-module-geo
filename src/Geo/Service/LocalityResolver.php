<?php

/*
 * This file is part of the kilyakus/vyiiw-module-geo project.
 *
 * (c) Kilyakus <https://github.com/Kilyakus>
 *
 * For the full copyright and license information, please view
 * the LICENSE.md file that was distributed with this source code.
 */

namespace vyiiw\geo\Service;

use vyiiw\geo\Contract\GeocoderInterface;
use vyiiw\geo\Dto\GeocodeResult;
use vyiiw\geo\Model\Alias;
use vyiiw\geo\Model\City;
use vyiiw\geo\Model\Country;
use vyiiw\geo\Model\GeoModel;
use vyiiw\geo\Model\House;
use vyiiw\geo\Model\Region;
use vyiiw\geo\Model\Street;
use Yii;
use yii\base\Component;
use yii\base\InvalidConfigException;
use vyiiw\geo\Service\Geocoder\NominatimGeocoder;

/**
 * Гибридный поиск: сначала своя база, при промахе — внешний сервис.
 *
 * Ровно та логика, которой не хватало в оригинале. Там фронтенд-виджет
 * (`_form.php:184`) дёргал `/maps/country-list`, `/maps/region-list`,
 * `/maps/city-list`, и каждый такой запрос лез в Nominatim напрямую из
 * браузера пользователя — с его IP, без кэша, со задержкой в секунды и
 * без возможности показать хоть что-то, если сервис недоступен.
 *
 * Здесь вызывающая сторона видит только этот класс:
 *
 *     $resolver->suggest('city', 'Екат', ['country' => 1]);
 *     // → [['id' => 3, 'text' => 'Екатеринбург'], ...]
 *
 * Порядок работы:
 *  1. ищем в своей БД (название, английское название, синонимы);
 *  2. если нашли — отдаём сразу, внешний сервис не трогаем;
 *  3. если не нашли и [[autofill]] включён — спрашиваем геокодер,
 *     кладём результат в справочники и возвращаем уже из БД;
 *  4. если сервис недоступен — возвращаем пустой список, не ошибку.
 *
 * Ни один метод не бросает исключение наружу: автодополнение не должно
 * ронять форму.
 */
class LocalityResolver extends Component
{
    /** @var GeocoderInterface|array|string */
    public $geocoder = GeocoderInterface::class;

    /** @var AddressImporter|array|string */
    public $importer = AddressImporter::class;

    /** @var bool создавать недостающие записи автоматически */
    public $autofill = true;

    /** @var \vyiiw\geo\Module|null */
    public $module;

    /** @var GeocoderInterface|null */
    private $_geocoder;
    /** @var AddressImporter|null */
    private $_importer;

    /**
     * {@inheritdoc}
     */
    public function init()
    {
        parent::init();

        if ($this->module === null) {
            $module = Yii::$app->getModule('geo');
            $this->module = $module instanceof \vyiiw\geo\Module ? $module : null;
        }
    }

    /**
     * Подсказки для автодополнения.
     *
     * @param string $level   country | region | city | street | house
     * @param string $query   введённая строка
     * @param array  $context ограничители: country, region, city, street
     * @param array  $options limit, autofill
     *
     * @return array<int, array{id: int, text: string, hint: string|null}>
     */
    public function suggest($level, $query, array $context = [], array $options = [])
    {
        $level = strtolower(trim((string) $level));
        $query = trim((string) $query);
        $limit = (int) ($options['limit'] ?? $this->limit());
        $autofill = array_key_exists('autofill', $options) ? (bool) $options['autofill'] : $this->autofill;

        if ($query === '') {
            // Пустой ввод — весь список в рамках контекста, без поиска по
            // подстроке. Раньше ветка включалась только когда контекста не
            // было вовсе, и пустой q уходил в searchLocal: там
            // House::whereNumber('') искал номер, равный пустой строке, и
            // дома улицы не находились никогда. Каскадный селект дома
            // всегда спрашивает с q=''.
            return $this->suggestAll($level, $context, $limit);
        }

        $items = $this->searchLocal($level, $query, $context, $limit);

        if ($items !== [] || !$autofill) {
            return $items;
        }

        if ($query === '') {
            return [];
        }

        // промах по своей БД — спрашиваем сервис и складываем к себе
        $this->warmUp($level, $query, $context);

        return $this->searchLocal($level, $query, $context, $limit);
    }

    /**
     * Все записи уровня в рамках родителя — для каскадных списков.
     *
     * @param string $level
     * @param array  $context
     * @param int    $limit
     *
     * @return array
     */
    protected function suggestAll($level, array $context, $limit)
    {
        switch ($level) {
            case 'country':
                $query = Country::find()->active()->ordered()->limit($limit);
                break;

            case 'region':
                $query = Region::find()->active()->ordered()->limit($limit);
                if (!empty($context['country'])) {
                    $query->whereCountry($context['country']);
                }
                break;

            case 'city':
                $query = City::find()->active()->roots()->ordered()->limit($limit);
                if (!empty($context['region'])) {
                    $query->whereRegion($context['region']);
                } elseif (!empty($context['country'])) {
                    $query->whereCountry($context['country']);
                }
                break;

            case 'street':
                $query = Street::find()->active()->ordered()->limit($limit);
                if (!empty($context['city'])) {
                    $query->whereCity($context['city']);
                } else {
                    return [];
                }
                break;

            case 'house':
                $query = House::find()->active()->orderBy(['number' => SORT_ASC])->limit($limit);
                if (!empty($context['street'])) {
                    $query->whereStreet($context['street']);
                } else {
                    return [];
                }
                break;

            default:
                return [];
        }

        return $this->format($level, $query->all());
    }

    /**
     * Поиск только в своей БД.
     *
     * @param string $level
     * @param string $query
     * @param array  $context
     * @param int    $limit
     *
     * @return array
     */
    public function searchLocal($level, $query, array $context = [], $limit = null)
    {
        $limit = $limit === null ? $this->limit() : (int) $limit;

        switch ($level) {
            case 'country':
                // relevanceOrder вместо ordered(): при поиске по коду и
                // короткому термину точное совпадение должно быть первым,
                // а не тем, что раньше вставлено в таблицу
                $models = Country::find()
                    ->active()
                    ->whereTerm($query)
                    ->relevanceOrder($query)
                    ->limit($limit)
                    ->all();
                break;

            case 'region':
                $q = Region::find()->active()->whereTerm($query)->ordered();
                if (!empty($context['country'])) {
                    $q->whereCountry($context['country']);
                }
                $models = $q->limit($limit)->all();
                break;

            case 'city':
                $q = City::find()->active()->roots()->whereTerm($query)->ordered();
                if (!empty($context['region'])) {
                    $q->whereRegion($context['region']);
                } elseif (!empty($context['country'])) {
                    $q->whereCountry($context['country']);
                }
                $models = $q->limit($limit)->all();
                break;

            case 'street':
                $q = Street::find()->active()->whereTerm($query)->ordered();
                if (!empty($context['city'])) {
                    $q->whereCity($context['city']);
                }
                $models = $q->limit($limit)->all();
                break;

            case 'house':
                $q = House::find()->active()->whereNumber($query);
                if (!empty($context['street'])) {
                    $q->whereStreet($context['street']);
                }
                $models = $q->limit($limit)->all();
                break;

            default:
                return [];
        }

        $items = $this->format($level, $models);

        // добавки из синонимов: «Питер», «Екб», «Ленинградский пр»
        foreach ($this->aliasesFor($level, $query) as $model) {
            foreach ($items as $item) {
                if ($item['id'] === (int) $model->id) {
                    continue 2;
                }
            }

            $items[] = $this->formatOne($level, $model);
        }

        return array_slice($items, 0, $limit);
    }

    /**
     * Спросить внешний сервис и разложить результат по БД.
     *
     * @param string $level
     * @param string $query
     * @param array  $context
     *
     * @return int количество созданных записей
     */
    public function warmUp($level, $query, array $context = [])
    {
        $geocoder = $this->getGeocoder();

        if (!$geocoder->isEnabled()) {
            return 0;
        }

        $search = $query;

        // контекст помогает сервису не перепутать «Ленина» в двух городах
        if (!empty($context['search_hint'])) {
            $search = $query . ', ' . $context['search_hint'];
        }

        $results = $geocoder->geocode($search, ['limit' => 5]);

        if ($results === []) {
            return 0;
        }

        $created = 0;

        foreach ($results as $result) {
            if (!$result instanceof GeocodeResult || !$result->isResolvable()) {
                continue;
            }

            $imported = $this->getImporter()->import($result);
            $created += count($imported['created']);

            // сохраняем то, что ввёл пользователь, синонимом найденного объекта
            $this->rememberAlias($level, $imported, $query);
        }

        return $created;
    }

    /**
     * Определить город по координатам.
     *
     * @param float $latitude
     * @param float $longitude
     * @param array $options `radius` (км), `geocode` (спрашивать сервис при промахе)
     *
     * @return City|null
     */
    public function cityByCoordinates($latitude, $longitude, array $options = [])
    {
        $radius = (int) ($options['radius'] ?? $this->radius());
        $city = City::find()->active()->roots()->nearest($latitude, $longitude, $radius);

        if ($city !== null) {
            return $city;
        }

        if (!empty($options['geocode']) && $this->getGeocoder()->isEnabled()) {
            $result = $this->getGeocoder()->reverse($latitude, $longitude);

            if ($result !== null) {
                $imported = $this->getImporter()->import($result);

                return $imported['city'];
            }
        }

        return null;
    }

    /**
     * Дозавести дом, номер которого есть в адресе, но не в справочнике.
     *
     * Номер ищется в хвосте строки: «Ленина 1», «Ленина д. 1», «Ленина, 1».
     * Если номера нет — ничего не делает.
     *
     * @param string $address
     * @param Street $street
     *
     * @return House|null
     */
    protected function createHouse($address, Street $street)
    {
        if (preg_match('/(?:^|[,\s])(?:д\.?\s*)?(\d+[а-яa-z]?(?:\s*\/\s*\d+)?)\s*$/iu', trim($address), $m) !== 1) {
            return null;
        }

        $number = trim($m[1]);

        $existing = House::find()
            ->active()
            ->whereNumber($number)
            ->whereStreet($street->id)
            ->one();

        if ($existing !== null) {
            return $existing;
        }

        $house = new House();
        $house->street_id = $street->id;
        $house->number = $number;
        $house->is_active = true;

        // точка дома — точка улицы: у улиц координат нет, у города —
        // центр, и он заведомо точнее, чем ничего
        if ($street->city !== null) {
            $house->latitude = $street->city->latitude;
            $house->longitude = $street->city->longitude;
        }

        if (!$house->save()) {
            return null;
        }

        return $house;
    }

    /**
     * Обратный адрес: координаты → названия уровней, без записи в базу.
     *
     * В старом `MapsController::getLocate()` наоборот: сперва искал город
     * по усечённым до четырёх знаков координатам (`substr($latitude, 0, 4)` —
     * «56.83» превращалось в «56.8», а «-56.83» в «-56.»), при промахе
     * звал геокодер и **создавал** записи. Здесь два разных метода:
     * `locate()` только отвечает, `cityByCoordinates()` — находит город,
     * импорт — отдельно, через `AddressImporter`.
     *
     * @param float $latitude
     * @param float $longitude
     * @param array $options радиус поиска города
     *
     * @return array{country: Country|null, region: Region|null, city: City|null, street: Street|null, house: House|null, display: string|null}|null
     */
    public function locate($latitude, $longitude, array $options = [])
    {
        $latitude = (float) $latitude;
        $longitude = (float) $longitude;

        $radius = (int) ($options['radius'] ?? $this->radius());
        $city = City::find()->active()->roots()->nearest($latitude, $longitude, $radius);

        // в справочнике нет города рядом — спрашиваем геокодер,
        // но ничего не записываем: это операция «показать», не «завести»
        $geocoded = null;

        if ($city === null && $this->getGeocoder()->isEnabled()) {
            $geocoded = $this->getGeocoder()->reverse($latitude, $longitude);
        }

        $resolved = [
            'country' => $city !== null ? $city->country : null,
            'region' => $city !== null ? $city->region : null,
            'city' => $city,
            'street' => null,
            'house' => null,
            'display' => $city !== null ? $city->getFullName() : null,
        ];

        if ($geocoded !== null) {
            // названия домов и улиц из геокодера — как есть, без записи
            $resolved['street'] = $geocoded->street !== null ? (object) [
                'id' => null,
                'name' => $geocoded->street,
                'latitude' => $geocoded->latitude,
                'longitude' => $geocoded->longitude,
            ] : null;

            $resolved['house'] = $geocoded->house !== null ? (object) [
                'id' => null,
                'name' => $geocoded->house,
                'latitude' => $geocoded->latitude,
                'longitude' => $geocoded->longitude,
            ] : null;

            if ($resolved['city'] === null && $geocoded->city !== null) {
                $resolved['city'] = (object) ['id' => null, 'name' => $geocoded->city];
            }

            $resolved['display'] = $geocoded->toDisplayString();
        }

        if ($resolved['display'] === null) {
            return null;
        }

        return $resolved;
    }

    /**
     * Разобрать адрес одной строкой и найти его в справочниках.
     *
     * @param string $address
     * @param array  $options `autofill` (bool), `country` (ISO-код)
     *
     * @return array{country: Country|null, region: Region|null, city: City|null, street: Street|null, house: House|null, display: string|null}
     */
    public function resolve($address, array $options = [])
    {
        $address = trim((string) $address);
        $empty = [
            'country' => null, 'region' => null, 'city' => null,
            'street' => null, 'house' => null, 'display' => null,
        ];

        if ($address === '') {
            return $empty;
        }

        $autofill = array_key_exists('autofill', $options) ? (bool) $options['autofill'] : $this->autofill;

        // 1. локально: последний осмысленный фрагмент — это дом или улица,
        //    предпоследний — город; ищем от частного к общему
        $local = $this->resolveLocal($address);

        if ($local['city'] !== null || $local['street'] !== null) {
            // улица нашлась, а дома в справочнике нет — заводим, если
            // разрешено. Старый `MapsController::actionCreateStreet()`
            // делал только это и только для улиц; здесь тот же шаг, но
            // ещё и для номера, иначе адрес «Ленина 1» теряет дом.
            if ($autofill && $local['street'] !== null && $local['house'] === null) {
                $house = $this->createHouse($address, $local['street']);
                $local['house'] = $house;
            }

            $local['display'] = $this->displayOf($local);

            return $local;
        }

        // 2. сервис
        if (!$autofill || !$this->getGeocoder()->isEnabled()) {
            $local['display'] = $this->displayOf($local);

            return $local;
        }

        $geocoderOptions = [];

        if (!empty($options['country'])) {
            $geocoderOptions['country'] = $options['country'];
        }

        $results = $this->getGeocoder()->geocode($address, $geocoderOptions);

        if ($results === []) {
            return $empty;
        }

        $imported = $this->getImporter()->import($results[0]);
        $imported['display'] = $this->displayOf($imported);

        return $imported;
    }

    /**
     * Локальный разбор: перебираем фрагменты адреса справа налево.
     *
     * «Екатеринбург, Ленина 1» → город «Екатеринбург», улица «Ленина»,
     * дом «1». Перебор идёт от хвоста, потому что город обычно ближе к
     * концу, чем страна. Число фрагментов невелико (2–6), поэтому
     * отдельные запросы дешевле, чем один хитрый SQL с разбором строки.
     *
     * @param string $address
     *
     * @return array
     */
    protected function resolveLocal($address)
    {
        $result = [
            'country' => null, 'region' => null, 'city' => null,
            'street' => null, 'house' => null, 'display' => null,
        ];

        $parts = array_values(array_filter(array_map('trim', preg_split('/[,;]/u', $address)), static function ($part) {
            return $part !== '';
        }));

        if ($parts === []) {
            return $result;
        }

        // страна — самое начало, если совпала по коду или названию
        $last = null;

        foreach ($parts as $index => $part) {
            $country = Country::find()->active()->whereTerm($part)->one();

            if ($country !== null) {
                $result['country'] = $country;
                unset($parts[$index]);
                break;
            }
        }

        $parts = array_values($parts);

        foreach (array_reverse($parts) as $part) {
            // «Ленина 1» — улица и номер дома в одном фрагменте: так пишут
            // в одной строке чаще, чем через запятую. Разделяем хвостовой
            // номер, иначе поиск по «Ленина 1» не находит ни улицу, ни дом.
            if ($result['street'] === null
                && preg_match('/^(.+?)\s+(\d+[а-яa-z]?(?:\s*\/\s*\d+)?)$/iu', $part, $split) === 1
            ) {
                $street = Street::find()->active()->whereTerm(trim($split[1]))->one();

                if ($street !== null) {
                    $result['street'] = $street;

                    if ($result['city'] === null && $street->city_id !== null) {
                        $result['city'] = City::findOne($street->city_id);
                        $result['region'] = $result['city']->region ?? null;

                        if ($result['country'] === null) {
                            $result['country'] = $result['city']->country ?? null;
                        }
                    }

                    if ($result['house'] === null) {
                        $result['house'] = House::find()
                            ->active()
                            ->whereNumber($split[2])
                            ->whereStreet($street->id)
                            ->one();
                    }

                    continue;
                }
            }

            if ($result['house'] === null && preg_match('/^\d+[а-яa-z]?(\s*\/\s*\d+)?$/iu', $part)) {
                $result['house'] = House::find()
                    ->active()
                    ->whereNumber($part)
                    ->orderBy(['id' => SORT_DESC])
                    ->one();
                continue;
            }

            if ($result['street'] === null) {
                $street = Street::find()->active()->whereTerm($part)->one();
                if ($street !== null) {
                    $result['street'] = $street;
                    // город улицы считаем найденным
                    if ($result['city'] === null && $street->city_id !== null) {
                        $result['city'] = City::findOne($street->city_id);
                    }
                    continue;
                }
            }

            if ($result['city'] === null) {
                $city = City::find()->active()->whereTerm($part)->one();
                if ($city !== null) {
                    $result['city'] = $city;
                    $result['region'] = $city->region;
                    if ($result['country'] === null) {
                        $result['country'] = $city->country;
                    }
                    continue;
                }
            }

            if ($result['region'] === null) {
                $region = Region::find()->active()->whereTerm($part)->one();
                if ($region !== null) {
                    $result['region'] = $region;
                    if ($result['country'] === null) {
                        $result['country'] = $region->country;
                    }
                }
            }
        }

        return $result;
    }

    /**
     * Синонимы, подходящие под введённое, с загруженными моделями.
     *
     * @param string $level
     * @param string $query
     *
     * @return GeoModel[]
     */
    protected function aliasesFor($level, $query)
    {
        $map = [
            'country' => [Country::class, Alias::ENTITY_COUNTRY],
            'region' => [Region::class, Alias::ENTITY_REGION],
            'city' => [City::class, Alias::ENTITY_CITY],
            'street' => [Street::class, Alias::ENTITY_STREET],
        ];

        if (!isset($map[$level])) {
            return [];
        }

        [$class, $entity] = $map[$level];

        $ids = Alias::find()
            ->matching($query, $entity)
            ->limit(50)
            ->select('entity_id')
            ->column();

        if ($ids === []) {
            return [];
        }

        // `WHERE id IN (...)` порядок из массива не сохраняет — MySQL
        // вернёт строки как ему удобно. Ранжирование из matching()
        // («точное → с начала → внутри») при этом терялось, и запрос
        // «United States» ставил «Внешние малые острова США» перед США.
        // Порядок восстанавливаем явно, по позиции в $ids.
        $models = $class::find()
            ->active()
            ->andWhere(['id' => $ids])
            ->limit(10)
            ->all();

        $order = array_flip(array_map('intval', $ids));

        usort($models, function ($a, $b) use ($order) {
            return ($order[(int) $a->id] ?? PHP_INT_MAX) <=> ($order[(int) $b->id] ?? PHP_INT_MAX);
        });

        return $models;
    }

    /**
     * Сохранить введённое пользователем как синоним найденного объекта.
     *
     * @param string $level
     * @param array  $imported
     * @param string $query
     */
    protected function rememberAlias($level, array $imported, $query)
    {
        $map = [
            'country' => ['country', Alias::ENTITY_COUNTRY],
            'region' => ['region', Alias::ENTITY_REGION],
            'city' => ['city', Alias::ENTITY_CITY],
            'street' => ['street', Alias::ENTITY_STREET],
        ];

        if (!isset($map[$level])) {
            return;
        }

        [$key, $entity] = $map[$level];
        $model = $imported[$key] ?? null;

        if ($model === null) {
            return;
        }

        $normalized = GeoModel::normalize($query);

        // если ввод совпал с названием — синоним не нужен
        if ($normalized === '' || $normalized === GeoModel::normalize($model->getDisplayName())) {
            return;
        }

        $this->getImporter()->saveAlias($entity, $model->id, $query, $this->language());
    }

    /**
     * Привести модели к виду для автодополнения.
     *
     * @param string      $level
     * @param GeoModel[]  $models
     *
     * @return array
     */
    protected function format($level, array $models)
    {
        $items = [];

        foreach ($models as $model) {
            $items[] = $this->formatOne($level, $model);
        }

        return $items;
    }

    /**
     * @param string   $level
     * @param GeoModel $model
     *
     * @return array{id: int, text: string, hint: string|null}
     */
    protected function formatOne($level, $model)
    {
        // У дома нет name — getDisplayName() вернул бы пустую строку, и в
        // селекте появился бы вариант без подписи. Для дома подпись —
        // номер, а улица уходит в hint: иначе в строке адреса улица и
        // город повторяются дважды («…, улица Ленина, Екатеринбург,
        // улица Ленина, 1»).
        $text = $model->getDisplayName();

        if ($model instanceof House) {
            $text = trim((string) $model->number);

            if ($model->building !== null && $model->building !== '') {
                $text .= ', ' . $model->building;
            }
        }

        $item = [
            'id' => (int) $model->getPrimaryKey(),
            'text' => $text,
            'hint' => $this->hintFor($level, $model),
            'latitude' => null,
            'longitude' => null,
        ];

        // Координаты нужны виджету, чтобы подвинуть карту на выбранный
        // город и поставить маркер. У окончательного дома — дом, у
        // остальных — сам объект.
        $source = $model;

        if ($level === 'house' && $model instanceof House) {
            $source = $model;
        }

        if (in_array('latitude', $source->attributes(), true) && $source->latitude !== null) {
            $item['latitude'] = (float) $source->latitude;
            $item['longitude'] = (float) $source->longitude;
        } elseif ($model instanceof Street && $model->city !== null && $model->city->latitude !== null) {
            $item['latitude'] = (float) $model->city->latitude;
            $item['longitude'] = (float) $model->city->longitude;
        }

        // Вышестоящие уровни: выбрав в подсказке город, виджет должен сам
        // заполнить страну и регион, иначе форма сохранит город без
        // страны и адрес соберётся не полностью.
        $item['ancestors'] = $this->ancestorsOf($level, $model);

        // `parents` — плоская карта «уровень → id». Старый виджет читал
        // именно её (`data.parents.city`), и сторонние формы, написанные
        // под него, продолжают работать без переделки. Содержимое то же,
        // что в `ancestors`, плюс id самого выбранного объекта.
        $item['parents'] = [];

        foreach ($item['ancestors'] as $ancestor) {
            $item['parents'][$ancestor['level']] = (int) $ancestor['id'];
        }

        $item['parents'][$level] = (int) $model->getPrimaryKey();

        return $item;
    }

    /**
     * Цепочка «родитель → родитель» для выбранного уровня.
     *
     * @param string   $level
     * @param GeoModel $model
     *
     * @return array<int, array{level: string, id: int, text: string}>
     */
    protected function ancestorsOf($level, GeoModel $model)
    {
        $chain = [];

        if ($level === 'house' && $model instanceof House && $model->street !== null) {
            // порядок от общего к частному: страна, регион, город, улица.
            // Раньше город выпадал — `ancestorsOf('city')` отдаёт только
            // страну с регионом, — и выбор дома оставлял город пустым.
            $street = $model->street;

            if ($street->city !== null) {
                $chain = $this->ancestorsOf('city', $street->city);

                $chain[] = [
                    'level' => 'city',
                    'id' => (int) $street->city->id,
                    'text' => $street->city->getDisplayName(),
                ];
            }

            $chain[] = [
                'level' => 'street',
                'id' => (int) $street->id,
                'text' => $street->getDisplayName(),
            ];
        } elseif ($level === 'street' && $model instanceof Street) {
            if ($model->city !== null) {
                // сперва страна и регион города, затем сам город: без него
                // выбор подсказки «Ленина» оставлял поле города пустым
                $chain = $this->ancestorsOf('city', $model->city);

                $chain[] = [
                    'level' => 'city',
                    'id' => (int) $model->city->id,
                    'text' => $model->city->getDisplayName(),
                ];
            }
        } elseif ($level === 'city' && $model instanceof City) {
            if ($model->region !== null) {
                $chain[] = [
                    'level' => 'region',
                    'id' => (int) $model->region->id,
                    'text' => $model->region->getDisplayName(),
                ];
            }

            if ($model->country !== null) {
                array_unshift($chain, [
                    'level' => 'country',
                    'id' => (int) $model->country->id,
                    'text' => $model->country->getDisplayName(),
                ]);
            }
        } elseif ($level === 'region' && $model instanceof Region) {
            if ($model->country !== null) {
                $chain[] = [
                    'level' => 'country',
                    'id' => (int) $model->country->id,
                    'text' => $model->country->getDisplayName(),
                ];
            }
        }

        return $chain;
    }

    /**
     * Уточнение для подсказки: «Свердловская область» у города,
     * «Екатеринбург» у улицы.
     *
     * @param string   $level
     * @param GeoModel $model
     *
     * @return string|null
     */
    protected function hintFor($level, GeoModel $model)
    {
        if ($level === 'city' && $model instanceof City) {
            return $model->region !== null ? $model->region->getDisplayName() : null;
        }

        if ($level === 'street' && $model instanceof Street) {
            return $model->city !== null ? $model->city->getDisplayName() : null;
        }

        if ($level === 'region' && $model instanceof Region) {
            return $model->country !== null ? $model->country->getDisplayName() : null;
        }

        if ($level === 'house' && $model instanceof House) {
            return $model->street !== null ? $model->street->getDisplayName() : null;
        }

        return null;
    }

    /**
     * Строка адреса для показа.
     *
     * @param array $parts
     *
     * @return string
     */
    protected function displayOf(array $parts)
    {
        $names = [];

        foreach (['country', 'region', 'city', 'street', 'house'] as $level) {
            $model = $parts[$level] ?? null;

            if ($model === null) {
                continue;
            }

            if ($model instanceof House) {
                $number = trim((string) $model->number);
                if ($model->building !== null && $model->building !== '') {
                    $number .= ', ' . $model->building;
                }
                $names[] = $number;
            } else {
                $names[] = $model->getDisplayName();
            }
        }

        return implode(', ', array_filter($names));
    }

    /**
     * @param array $context
     *
     * @return bool
     */
    protected function hasContext(array $context)
    {
        foreach (['country', 'region', 'city', 'street'] as $key) {
            if (!empty($context[$key])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return GeocoderInterface
     * @throws InvalidConfigException
     */
    public function getGeocoder()
    {
        if ($this->_geocoder === null) {
            try {
                $this->_geocoder = $this->resolveComponent($this->geocoder, GeocoderInterface::class);
            } catch (\Throwable $e) {
                // контейнер не настроен (модуль подключён без bootstrap):
                // работаем на настройках модуля, а не падаем
                $this->_geocoder = new NominatimGeocoder([
                    'baseUrl' => $this->module !== null ? $this->module->geocoderBaseUrl : 'https://nominatim.openstreetmap.org',
                    'email' => $this->module !== null ? $this->module->geocoderEmail : null,
                    'language' => $this->language(),
                    'enabled' => $this->module !== null && (bool) $this->module->geocoderEnabled,
                ]);
            }
        }

        return $this->_geocoder;
    }

    /**
     * @return AddressImporter
     * @throws InvalidConfigException
     */
    public function getImporter()
    {
        if ($this->_importer === null) {
            $this->_importer = $this->resolveComponent($this->importer, AddressImporter::class);
        }

        return $this->_importer;
    }

    /**
     * @param mixed  $definition
     * @param string $interface
     *
     * @return object
     * @throws InvalidConfigException
     */
    protected function resolveComponent($definition, $interface)
    {
        if (is_object($definition) && !$definition instanceof \Closure) {
            return $definition;
        }

        if (is_string($definition) && class_exists($definition)) {
            return Yii::createObject($definition);
        }

        $resolved = Yii::createObject($definition);

        if (!$resolved instanceof $interface) {
            throw new InvalidConfigException('Component must implement ' . $interface);
        }

        return $resolved;
    }

    /**
     * @return int
     */
    protected function limit()
    {
        return $this->module !== null ? (int) $this->module->suggestLimit : 20;
    }

    /**
     * @return int
     */
    protected function radius()
    {
        return $this->module !== null ? (int) $this->module->nearbyRadius : 50;
    }

    /**
     * @return string
     */
    protected function language()
    {
        return $this->module !== null ? (string) $this->module->geocoderLanguage : 'ru';
    }
}
