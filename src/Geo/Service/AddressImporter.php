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
use vyiiw\geo\Helper\TableNameHelper;
use vyiiw\geo\Helper\Transliterator;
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
use yii\db\ActiveQuery;
use yii\db\ActiveRecord;
use yii\db\Exception as DbException;

/**
 * Складывает разобранный адрес в справочники.
 *
 * Единственное место в модуле, где создаются страны, регионы, города,
 * улицы и дома из внешних данных. Всё остальное (автодополнение,
 * виджет, импорт из файла) вызывает этот сервис.
 *
 * ---------------------------------------------------------------------------
 * Про язык названий
 * ---------------------------------------------------------------------------
 * Колонка `name` — системная и всегда английская, остальные языки живут
 * переводами в `geo_alias` (`source = 'name'`).
 *
 * Nominatim же отдаёт `address` на языке запроса, а у нас это русский:
 * `state` = «Московская область». Поэтому писать `address` в `name`
 * напрямую нельзя — получится английская колонка с русским текстом,
 * вкладка EN в форме покажет русское, а RU останется пустой.
 *
 * Английское название берётся из `namedetails` (`name:en`), а если его
 * нет — из отдельного запроса на языке `name`. Поиск существующей записи
 * идёт по `name` и по переводам сразу, иначе повторный импорт создаст
 * «Московская область» рядом с «Moscow Oblast».
 *
 * ---------------------------------------------------------------------------
 * Остальные правила
 * ---------------------------------------------------------------------------
 *  - ничего не перезаписывается молча: если запись уже есть, остаются её
 *    данные, дописываются только отсутствующие координаты;
 *  - всё в одной транзакции — половина адреса в БД не появится;
 *  - повторный вызов для того же адреса не создаёт дублей;
 *  - исходное написание сохраняется синонимом (см. [[saveAlias]]).
 */
class AddressImporter extends Component
{
    /** @var bool писать в лог, что было создано */
    public $verbose = false;

    /**
     * Язык системной колонки `name`.
     *
     * Совпадает с [[Module::dataLanguage()]]; хранится здесь, чтобы
     * импортёр не зависел от наличия модуля в приложении (например, в
     * консольной команде или в тестах).
     *
     * @var string
     */
    public $baseLanguage = 'en';

    /**
     * Языки, которые нужно заполнить вкладками перевода.
     *
     * Пустой массив — брать из [[Module::languages()]].
     *
     * @var string[]
     */
    public $languages = [];

    /**
     * Импортировать разобранный адрес.
     *
     * @param GeocodeResult $result
     * @param array         $options `alias` => bool, `source` => строка для лога
     *
     * @return array{country: Country|null, region: Region|null, city: City|null, street: Street|null, house: House|null, created: string[]}
     */
    public function import(GeocodeResult $result, array $options = [])
    {
        $created = [];

        $transaction = $this->db()->beginTransaction();

        try {
            $country = $this->resolveCountry($result, $created);
            $region = $this->resolveRegion($result, $country, $created);
            $city = $this->resolveCity($result, $country, $region, $created);
            $street = $this->resolveStreet($result, $city, $created);
            $house = $this->resolveHouse($result, $street, $created);

            $transaction->commit();
        } catch (\Throwable $e) {
            $transaction->rollBack();

            Yii::warning('Address import failed: ' . $e->getMessage(), __METHOD__);

            return [
                'country' => null, 'region' => null, 'city' => null,
                'street' => null, 'house' => null, 'created' => [],
            ];
        }

        if ($this->verbose && $created !== []) {
            Yii::info('Geo import created: ' . implode(', ', $created), __METHOD__);
        }

        return [
            'country' => $country,
            'region' => $region,
            'city' => $city,
            'street' => $street,
            'house' => $house,
            'created' => $created,
        ];
    }

    /* ------------------------------ уровни ------------------------------ */

    /**
     * @param GeocodeResult $result
     * @param array         $created
     *
     * @return Country|null
     */
    protected function resolveCountry(GeocodeResult $result, array &$created)
    {
        $code = $result->countryCode !== null ? strtoupper($result->countryCode) : null;

        if ($code !== null) {
            $country = Country::find()->whereCode($code)->one();

            if ($country !== null) {
                $this->fillLevel($country, $result, 'country', $result->country);

                return $country;
            }
        }

        if ($result->country === null) {
            return null;
        }

        // Страна могла быть заведена вручную без кода
        $country = $this->findLevel(Country::find(), $result, 'country', $result->country);

        if ($country !== null) {
            if ($code !== null && ($country->code === null || $country->code === '')) {
                // код был неизвестен — импорт его знает, дописываем
                $country->code = $code;
                $country->save(false);
            }

            $this->fillLevel($country, $result, 'country', $result->country);

            return $country;
        }

        $country = new Country();
        // у страны код обязателен — если сервис его не дал, подставляем
        // служебный код, который легко найти в админке
        $country->code = $code !== null ? $code : $this->guessCountryCode($result->country);

        $names = $this->levelNames($result, 'country', $result->country);
        $country->name = $names['name'];

        // Координаты — центр страны, а не точка, где кликнули. Иначе
        // страна получает координаты случайного дома: по ним потом
        // двигается карта, и «выбрать Россию» уводит в чужой двор.
        $country->latitude = $names['point'][0];
        $country->longitude = $names['point'][1];
        $country->is_active = true;

        if (!$this->save($country, 'country «' . $result->country . '»')) {
            return null;
        }

        $created[] = 'country:' . $country->id;

        $this->fillTranslations($country, $names['translations']);
        $this->fillAliases($country, $result, 'country', $result->country);

        return $country;
    }

    /**
     * @param GeocodeResult $result
     * @param Country|null  $country
     * @param array         $created
     *
     * @return Region|null
     */
    protected function resolveRegion(GeocodeResult $result, ?Country $country, array &$created)
    {
        if ($result->region === null || $country === null) {
            return null;
        }

        $region = $this->findLevel(
            Region::find()->whereCountry($country->id),
            $result,
            'region',
            $result->region
        );

        if ($region !== null) {
            $this->fillLevel($region, $result, 'region', $result->region);

            return $region;
        }

        $names = $this->levelNames(
            $result,
            'region',
            $result->region,
            trim($result->region . ', ' . (string) $result->country)
        );

        $region = new Region();
        $region->country_id = $country->id;
        $region->name = $names['name'];
        $region->type = Region::TYPE_ADMINISTRATIVE;
        $region->latitude = $names['point'][0];
        $region->longitude = $names['point'][1];
        $region->is_active = true;

        if (!$this->save($region, 'region «' . $result->region . '»')) {
            return null;
        }

        $created[] = 'region:' . $region->id;

        $this->fillTranslations($region, $names['translations']);
        $this->fillAliases($region, $result, 'region', $result->region);

        return $region;
    }

    /**
     * @param GeocodeResult $result
     * @param Country|null  $country
     * @param Region|null   $region
     * @param array         $created
     *
     * @return City|null
     */
    protected function resolveCity(GeocodeResult $result, ?Country $country, ?Region $region, array &$created)
    {
        if ($result->city === null) {
            return null;
        }

        $city = $this->findCity($result->city, $country, $region, $result);

        if ($city !== null) {
            $this->fillLevel($city, $result, 'city', $result->city);

            return $city;
        }

        // Центр города, а не дом, рядом с которым стоял курсор.
        $names = $this->levelNames(
            $result,
            'city',
            $result->city,
            trim($result->city . ', ' . (string) $result->region . ', ' . (string) $result->country)
        );

        $city = new City();
        $city->country_id = $country !== null ? $country->id : null;
        $city->region_id = $region !== null ? $region->id : null;
        $city->name = $names['name'];
        $city->type = City::TYPE_CITY;
        $city->latitude = $names['point'][0];
        $city->longitude = $names['point'][1];

        if ($result->postalCode !== null) {
            $city->postal_code = $result->postalCode;
        }

        $city->is_active = true;

        // Город — корень дерева: поведение nested sets проставит lft/rgt/depth
        if (!$this->save($city, 'city «' . $result->city . '»')) {
            return null;
        }

        $created[] = 'city:' . $city->id;

        $this->fillTranslations($city, $names['translations']);
        $this->fillAliases($city, $result, 'city', $result->city);

        return $city;
    }

    /**
     * @param GeocodeResult $result
     * @param City|null     $city
     * @param array         $created
     *
     * @return Street|null
     */
    protected function resolveStreet(GeocodeResult $result, ?City $city, array &$created)
    {
        if ($result->street === null || $city === null) {
            return null;
        }

        $street = $this->findLevel(
            Street::find()->whereCity($city->id),
            $result,
            'street',
            $result->street
        );

        if ($street !== null) {
            $this->fillLevel($street, $result, 'street', $result->street);

            return $street;
        }

        // Улица — это и есть точка клика: координаты берём как есть,
        // отдельный запрос за центром улицы не нужен.
        $names = $this->levelNames($result, 'street', $result->street);

        $street = new Street();
        $street->city_id = $city->id;
        $street->name = $names['name'];
        $street->type = $this->detectStreetType($result->street);
        $street->is_active = true;

        if (!$this->save($street, 'street «' . $result->street . '»')) {
            return null;
        }

        $created[] = 'street:' . $street->id;

        $this->fillTranslations($street, $names['translations']);
        $this->fillAliases($street, $result, 'street', $result->street);

        return $street;
    }

    /**
     * @param GeocodeResult $result
     * @param Street|null   $street
     * @param array         $created
     *
     * @return House|null
     */
    protected function resolveHouse(GeocodeResult $result, ?Street $street, array &$created)
    {
        if ($result->house === null || $street === null) {
            return null;
        }

        $house = House::find()
            ->whereStreet($street->id)
            ->whereNumber($result->house)
            ->one();

        if ($house !== null) {
            $this->fillCoordinates($house, $result);

            return $house;
        }

        $house = new House();
        $house->street_id = $street->id;
        $house->number = $result->house;
        $house->postal_code = $result->postalCode;
        $house->latitude = $result->latitude;
        $house->longitude = $result->longitude;
        $house->is_active = true;

        if (!$this->save($house, 'house «' . $result->house . '»')) {
            return null;
        }

        $created[] = 'house:' . $house->id;

        return $house;
    }

    /* --------------------------- названия и языки --------------------------- */

    /**
     * Название уровня на всех языках и координаты центра.
     *
     * Один запрос к геокодеру на уровень — тот же, что раньше делался
     * только за координатами ([[pointOf()]]). Из его ответа берётся:
     *
     *   - `name`      английское название для системной колонки;
     *   - `name:ru`   русское и любые другие языки — во вкладки перевода;
     *   - `lat`/`lon` центр объекта, если координат точки не хватает.
     *
     * Если английского названия в OSM нет, `name` остаётся исходным
     * значением: пустая системная колонка хуже, чем название на языке
     * записи — администратор видит его вкладкой EN и поправит.
     *
     * @param GeocodeResult $result
     * @param string        $level        country|region|city|street
     * @param string|null   $fallback     название из `address`
     * @param string|null   $search       запрос для поиска центра объекта
     *
     * @return array{name: string, translations: array<string, string>, point: array{0: float|null, 1: float|null}}
     */
    protected function levelNames(GeocodeResult $result, $level, $fallback, $search = null)
    {
        $fallback = trim((string) $fallback);

        $out = [
            'name' => $fallback,
            'translations' => [],
            'point' => [$result->latitude, $result->longitude],
        ];

        /*
         * `namedetails` исходного ответа описывает один объект — чаще
         * всего улицу или город, а не страну. Берём их, только когда
         * название совпало с уровнем.
         */
        $out['translations'] = $this->translationsOf($result, $fallback);

        // Улица — точка клика: за её центром в сервис не ходим.
        if ($level === 'street') {
            return $out;
        }

        $found = $this->lookup($result, $level, $search !== null ? $search : $fallback);

        if ($found === null) {
            return $out;
        }

        // `address` найденного объекта — на языке системной колонки:
        // он заполнен, когда `accept-language` начинается с английского
        $english = trim((string) ($found['name'] ?? ''));

        if ($english !== '' && Transliterator::isLatin($english)) {
            $out['name'] = $english;
        }

        /*
         * Результат отдельного поиска относится к запрошенному объекту
         * по определению — сверять его с `address` не нужно и вредно:
         * у страны в `namedetails` сотни языков, и случайное совпадение
         * вроде «ak => Russia» пропустило бы их все.
         */
        $out['translations'] = array_merge(
            $out['translations'],
            $this->translationsOf($found, null)
        );

        if ($found['latitude'] !== null && $found['longitude'] !== null) {
            $out['point'] = [$found['latitude'], $found['longitude']];
        }

        return $out;
    }

    /**
     * Найти объект уровня в геокодере и вернуть его названия.
     *
     * @param GeocodeResult $result
     * @param string        $level
     * @param string|null   $query
     *
     * @return array{name: string|null, translations: array<string, string>, latitude: float|null, longitude: float|null}|null
     */
    protected function lookup(GeocodeResult $result, $level, $query)
    {
        $query = trim((string) $query);

        if ($query === '') {
            return null;
        }

        try {
            $geocoder = $this->getGeocoder();
        } catch (\Throwable $e) {
            return null;
        }

        if (!$geocoder->isEnabled()) {
            return null;
        }

        // Просьба указать уровень: без неё «Россия» может найтись как
        // населённый пункт, и страна получит его координаты.
        $found = $geocoder->geocode($query, ['limit' => 1, 'level' => $level]);

        if ($found === [] || !$found[0] instanceof GeocodeResult) {
            return null;
        }

        return $this->namesOf($found[0]);
    }

    /**
     * Название и переводы из ответа геокодера.
     *
     * `GeocodeResult::translations` содержит `source` (тег `name` без
     * языка) и `name:xx`. Английское название приходит как `name:en`,
     * если OSM его знает; иначе `source` — уже на языке запроса, то есть
     * английском ([[NominatimGeocoder::acceptLanguage()]] ставит его
     * первым).
     *
     * @param GeocodeResult $result
     *
     * @return array{name: string|null, translations: array<string, string>, latitude: float|null, longitude: float|null}
     */
    protected function namesOf(GeocodeResult $result)
    {
        $translations = [];
        $source = null;

        foreach ((array) $result->translations as $language => $value) {
            $language = strtolower(trim((string) $language));
            $value = trim((string) $value);

            if ($language === '' || $value === '') {
                continue;
            }

            if ($language === 'source') {
                $source = $value;

                continue;
            }

            // «en-US» → «en», «be-tarask» оставляем как есть
            $short = (string) (preg_split('/[-_]/', $language)[0] ?: $language);
            $translations[$short] = $value;
        }

        $english = $translations[$this->baseLanguage] ?? $source;

        return [
            'name' => $english !== null ? trim((string) $english) : null,
            'translations' => $translations,
            'latitude' => $result->latitude,
            'longitude' => $result->longitude,
        ];
    }

    /**
     * Переводы названия, относящиеся к этому уровню.
     *
     * `namedetails` описывает один объект (чаще всего улицу или город),
     * а метод зовут для всех уровней сразу. «Almaty» — перевод города
     * Алматы, а не страны Казахстан. Признак «свой»: какое-то из
     * значений совпадает с исходным названием уровня.
     *
     * `$fallback === null` — переводы принадлежат объекту по определению
     * (результат отдельного поиска), фильтровать не нужно.
     *
     * @param GeocodeResult|array{translations?: array<string, string>} $result
     * @param string|null                                               $fallback
     *
     * @return array<string, string>
     */
    protected function translationsOf($result, $fallback)
    {
        $fallback = $fallback !== null ? trim((string) $fallback) : null;

        $translations = [];

        $source = $result instanceof GeocodeResult ? $result->translations : ($result['translations'] ?? []);

        foreach ((array) $source as $language => $value) {
            $language = strtolower(trim((string) $language));
            $value = trim((string) $value);

            if ($language === '' || $language === 'source' || $value === '') {
                continue;
            }

            $short = (string) (preg_split('/[-_]/', $language)[0] ?: $language);
            $translations[$short] = $value;
        }

        if ($translations === [] || $fallback === null) {
            return $translations;
        }

        if ($fallback === '') {
            return [];
        }

        foreach ($translations as $value) {
            if ($value === $fallback) {
                return $translations;
            }
        }

        return [];
    }

    /**
     * Дописать всё, что нужно существующей записи: координаты, `name`
     * на английском и переводы.
     *
     * @param GeoModel      $model
     * @param GeocodeResult $result
     * @param string        $level
     * @param string|null   $fallback
     *
     * @return void
     */
    protected function fillLevel($model, GeocodeResult $result, $level, $fallback)
    {
        $this->fillCoordinates($model, $result);

        $name = trim((string) $model->getAttribute('name'));

        if ($name === '') {
            return;
        }

        // Название записи уже английское — переводы берём из того же
        // ответа, что пришёл вместе с адресом.
        if (Transliterator::isLatin($name)) {
            $this->fillTranslations($model, $this->translationsOf($result, $fallback));

            return;
        }

        // В колонке не латиница: запись завели до перехода на модель
        // «name — английский». Дотягиваем английское название и переводы.
        $names = $this->levelNames($result, $level, $name, $this->searchOf($result, $level));

        if (Transliterator::isLatin($names['name'])) {
            $model->setAttribute('name', $names['name']);
            $model->save(false);
        }

        $this->fillTranslations($model, $names['translations']);

        if ($names['translations'] === [] && !Transliterator::isLatin((string) $model->getAttribute('name'))) {
            // прежнее значение — русское, оно и есть перевод
            $this->fillTranslations($model, [$this->uiLanguage() => $name]);
        }
    }

    /**
     * Запрос на поиск центра объекта уровня.
     *
     * @param GeocodeResult $result
     * @param string        $level
     *
     * @return string|null
     */
    protected function searchOf(GeocodeResult $result, $level)
    {
        switch ($level) {
            case 'country':
                return $result->country;
            case 'region':
                return trim((string) $result->region . ', ' . (string) $result->country);
            case 'city':
                return trim((string) $result->city . ', ' . (string) $result->region . ', ' . (string) $result->country);
            default:
                return null;
        }
    }

    /**
     * Записать переводы названия во вкладки.
     *
     * Язык системной колонки в переводах не дублируется: он и так в
     * `name`. Существующий перевод не перезаписывается — администратор
     * мог поправить название руками, и импорт не должен затирать правку.
     *
     * @param GeoModel              $model
     * @param array<string, string> $translations
     *
     * @return int сколько переводов записано
     */
    protected function fillTranslations($model, array $translations)
    {
        if ($translations === []) {
            return 0;
        }

        $entity = $this->entityOf($model);

        if ($entity === null || $model->getPrimaryKey() === null) {
            return 0;
        }

        $base = $this->baseLanguage();
        $allowed = $this->languages();
        $values = [];

        foreach ($translations as $language => $value) {
            $language = strtolower(trim((string) $language));
            $value = trim((string) $value);

            if ($language === '' || $value === '' || $language === $base) {
                continue;
            }

            // лишние языки не засоряют таблицу: вкладок для них нет
            if ($allowed !== [] && !in_array($language, $allowed, true)) {
                continue;
            }

            $values[$language] = $value;
        }

        if ($values === []) {
            return 0;
        }

        // существующие переводы не трогаем
        $existing = Alias::nameTranslations($entity, (int) $model->getPrimaryKey());

        foreach (array_keys($values) as $language) {
            if (isset($existing[$language]) && trim((string) $existing[$language]) !== '') {
                unset($values[$language]);
            }
        }

        if ($values === []) {
            return 0;
        }

        Alias::replaceNameTranslations($entity, (int) $model->getPrimaryKey(), $values, $base);

        return count($values);
    }

    /**
     * Найти существующую запись уровня по названию на любом языке.
     *
     * `$result->region` приходит на языке запроса, а `name` в справочнике
     * английское. Поиск только по одной колонке промахнётся и создаст
     * дубль «Московская область» рядом с «Moscow Oblast».
     *
     * @param ActiveQuery   $query
     * @param GeocodeResult $result
     * @param string        $level
     * @param string|null   $name
     *
     * @return ActiveRecord|null
     */
    protected function findLevel(ActiveQuery $query, GeocodeResult $result, $level, $name)
    {
        $name = trim((string) $name);

        if ($name === '') {
            return null;
        }

        // 1. точное совпадение по `name` — частый случай, JOIN не нужен
        $found = (clone $query)->andWhere(['like', 'name', $name])->one();

        if ($found !== null) {
            return $found;
        }

        // 2. `name` на английском: «Московская область» → «Moscow Oblast»
        $english = $this->englishName($result, $level, $name);

        if ($english !== null && $english !== $name) {
            $found = (clone $query)->andWhere(['like', 'name', $english])->one();

            if ($found !== null) {
                return $found;
            }
        }

        // 3. перевод: русское название из OSM против английского `name`
        $modelClass = $query->modelClass;
        $entity = (string) $modelClass::aliasEntity();

        if ($entity !== '') {
            // `{{%...}}` Yii разворачивает только в FROM/JOIN, внутри сырого
            // условия нужен готовый квотированный идентификатор
            $table = $this->db()->quoteTableName($modelClass::tableName());

            foreach ($this->variantsOf($result, $level, $name) as $variant) {
                $candidate = (clone $query)
                    ->innerJoin(
                        ['na' => TableNameHelper::quoted(TableNameHelper::ALIAS)],
                        'na.entity_id = ' . $table . '.id'
                        . ' AND na.entity = ' . $this->db()->quoteValue($entity)
                        . " AND na.source = 'name'"
                    )
                    ->andWhere(['na.name' => $variant])
                    ->one();

                if ($candidate !== null) {
                    return $candidate;
                }
            }
        }

        return null;
    }

    /**
     * Возможные написания названия для поиска.
     *
     * @param GeocodeResult $result
     * @param string        $level
     * @param string        $name
     *
     * @return string[]
     */
    protected function variantsOf(GeocodeResult $result, $level, $name)
    {
        $variants = [$name];

        foreach ($this->translationsOf($result, $name) as $value) {
            $variants[] = $value;
        }

        // транслит: «Московская область» → «Moskovskaya oblast». Точного
        // совпадения с `name` не даст, но закроет случай, когда запись
        // завели вручную без переводов.
        if (!Transliterator::isLatin($name)) {
            $variants[] = Transliterator::toLatin($name);
        }

        return array_values(array_unique(array_filter($variants)));
    }

    /**
     * Английское название уровня.
     *
     * Сперва `name:en` из того же ответа; если его нет — отдельный
     * запрос на языке системной колонки ([[lookup()]]).
     *
     * @param GeocodeResult $result
     * @param string        $level
     * @param string        $name
     *
     * @return string|null
     */
    protected function englishName(GeocodeResult $result, $level, $name)
    {
        $translations = $this->translationsOf($result, $name);

        $english = trim((string) ($translations[$this->baseLanguage()] ?? ''));

        if ($english !== '') {
            return $english;
        }

        $found = $this->lookup($result, $level, $this->searchOf($result, $level));

        return $found['name'] ?? null;
    }

    /* ------------------------------ прочее ------------------------------ */

    /**
     * Найти город по названию в пределах страны/региона.
     *
     * @param string             $name
     * @param Country|null       $country
     * @param Region|null        $region
     * @param GeocodeResult|null $result  ответ геокодера, если есть
     *
     * @return City|null
     */
    public function findCity($name, ?Country $country = null, ?Region $region = null, ?GeocodeResult $result = null)
    {
        $query = City::find()->whereTerm($name)->active();

        if ($region !== null) {
            $query->andWhere(['region_id' => $region->id]);
        } elseif ($country !== null) {
            $query->andWhere(['country_id' => $country->id]);
        }

        $city = $query->one();

        if ($city !== null) {
            return $city;
        }

        // перевод или английское написание: «Москва» против `name` Moscow
        if ($result !== null) {
            $city = $this->findLevel(
                City::find()->active(),
                $result,
                'city',
                $name
            );

            if ($city !== null) {
                return $city;
            }
        }

        // синоним: «Питер» → Санкт-Петербург
        $alias = Alias::find()
            ->matching($name, Alias::ENTITY_CITY)
            ->one();

        if ($alias !== null) {
            return City::findOne($alias->entity_id);
        }

        return null;
    }

    /**
     * Записать синоним исходного написания.
     *
     * Если пользователь написал «екб», а в справочнике город зовётся
     * «Екатеринбург», то в следующий раз этот ввод уже не потребует
     * внешнего сервиса.
     *
     * @param string      $entity
     * @param int         $entityId
     * @param string      $name
     * @param string|null $language
     *
     * @return bool
     */
    public function saveAlias($entity, $entityId, $name, $language = null)
    {
        $normalized = GeoModel::normalize($name);

        if ($normalized === '') {
            return false;
        }

        return Alias::sync($entity, $entityId, [$name], $language) > 0;
    }

    /**
     * Сущность `geo_alias` для модели записи.
     *
     * @param ActiveRecord $model
     *
     * @return string|null
     */
    protected function entityOf($model)
    {
        if (!method_exists($model, 'aliasEntity')) {
            return null;
        }

        $entity = $model::aliasEntity();

        return $entity !== null && $entity !== '' ? (string) $entity : null;
    }

    /**
     * Записать синонимы названия из OSM.
     *
     * Берутся только те, что относятся к этому уровню: `namedetails`
     * описывает один объект (обычно город или улицу), а метод зовут для
     * страны, региона, города и улицы сразу.
     *
     * @param GeoModel      $model
     * @param GeocodeResult $result
     * @param string        $level
     * @param string|null   $fallback
     *
     * @return int сколько синонимов добавлено
     */
    protected function fillAliases($model, GeocodeResult $result, $level = null, $fallback = null)
    {
        if ($result->aliases === []) {
            return 0;
        }

        if ($level !== null) {
            // синонимы относятся к объекту, чьё название совпадает с тем,
            // что вернул геокодер
            $fallback = trim((string) $fallback);

            if ($fallback !== '' && !$this->belongsToLevel($result, $fallback)) {
                return 0;
            }
        }

        $entity = $this->entityOf($model);

        if ($entity === null || $model->getPrimaryKey() === null) {
            return 0;
        }

        return Alias::sync(
            $entity,
            (int) $model->getPrimaryKey(),
            $result->aliases,
            null,
            Alias::SOURCE_OSM
        );
    }

    /**
     * Относится ли `namedetails` к этому уровню.
     *
     * @param GeocodeResult $result
     * @param string        $name
     *
     * @return bool
     */
    protected function belongsToLevel(GeocodeResult $result, $name)
    {
        if ($this->translationsOf($result, $name) !== []) {
            return true;
        }

        $source = trim((string) ($result->translations['source'] ?? ''));

        return $source === '' || $source === $name;
    }

    /**
     * Дописать координаты, если их не было.
     *
     * Существующие координаты не перезаписываются: администратор мог
     * поправить метку руками, и импорт не должен её сдвигать.
     *
     * @param GeoModel      $model
     * @param GeocodeResult $result
     *
     * @return void
     */
    protected function fillCoordinates($model, GeocodeResult $result)
    {
        if ($result->latitude === null || $result->longitude === null) {
            return;
        }

        // У модели нет координат (улица их не хранит) — писать некуда
        if (!$model->hasAttribute('latitude') || !$model->hasAttribute('longitude')) {
            return;
        }

        // Дом — это и есть точка клика, для него координаты верны.
        // Стране, региону и городу так подставлять нельзя: получится, что
        // Москва стоит в том дворе, где администратор щёлкнул мышью.
        $level = null;

        if ($model instanceof Country) {
            $level = 'country';
        } elseif ($model instanceof Region) {
            $level = 'region';
        } elseif ($model instanceof City) {
            $level = 'city';
        }

        $point = [$result->latitude, $result->longitude];

        if ($level !== null) {
            $name = trim((string) $model->getAttribute('name'));

            if ($name !== '') {
                $found = $this->lookup($result, $level, $this->searchOf($result, $level));

                if ($found !== null && $found['latitude'] !== null && $found['longitude'] !== null) {
                    $point = [$found['latitude'], $found['longitude']];
                }
            }
        }

        $changed = false;

        if ($model->getAttribute('latitude') === null || $model->getAttribute('latitude') === '') {
            $model->setAttribute('latitude', $point[0]);
            $changed = true;
        }

        if ($model->getAttribute('longitude') === null || $model->getAttribute('longitude') === '') {
            $model->setAttribute('longitude', $point[1]);
            $changed = true;
        }

        if ($changed) {
            $model->save(false);
        }
    }

    /**
     * @return GeocoderInterface
     * @throws InvalidConfigException
     */
    protected function getGeocoder()
    {
        return Yii::createObject(GeocoderInterface::class);
    }

    /**
     * Язык системной колонки `name`.
     *
     * @return string
     */
    protected function baseLanguage()
    {
        return strtolower(trim((string) $this->baseLanguage)) !== ''
            ? strtolower(trim((string) $this->baseLanguage))
            : 'en';
    }

    /**
     * Языки вкладок: из настройки импортёра или из модуля.
     *
     * @return string[]
     */
    protected function languages()
    {
        if (is_array($this->languages) && $this->languages !== []) {
            return array_values(array_filter(array_map('strval', $this->languages)));
        }

        $module = \vyiiw\geo\Module::instance();

        return $module !== null ? $module->languages() : [];
    }

    /**
     * Язык интерфейса — для сохранения исходного написания переводом.
     *
     * @return string
     */
    protected function uiLanguage()
    {
        $language = defined('Yii::$app') && Yii::$app !== null ? (string) Yii::$app->language : 'en';
        $short = (string) (preg_split('/[-_]/', $language)[0] ?: $language);

        return $short !== '' ? $short : 'en';
    }

    /**
     * Определить тип улицы по названию.
     *
     * @param string $name
     *
     * @return string
     */
    protected function detectStreetType($name)
    {
        $lower = mb_strtolower(trim((string) $name), 'UTF-8');

        $map = [
            Street::TYPE_AVENUE => ['проспект', 'пр-т', 'просп'],
            Street::TYPE_BOULEVARD => ['бульвар', 'б-р'],
            Street::TYPE_LANE => ['переулок', 'пер.'],
            Street::TYPE_SQUARE => ['площадь', 'пл.'],
            Street::TYPE_HIGHWAY => ['шоссе'],
        ];

        foreach ($map as $type => $prefixes) {
            foreach ($prefixes as $prefix) {
                if (mb_strpos($lower, $prefix, 0, 'UTF-8') === 0) {
                    return $type;
                }
            }
        }

        return Street::TYPE_STREET;
    }

    /**
     * Служебный код страны, если сервис его не сообщил.
     *
     * @param string $name
     *
     * @return string
     */
    protected function guessCountryCode($name)
    {
        $code = strtoupper(substr(GeoModel::normalize($name), 0, 2));

        // код из двух латинских букв; иначе — заглушка XX
        return preg_match('/^[A-Z]{2}$/', $code) ? $code : 'XX';
    }

    /**
     * Сохранить модель и записать имя созданного объекта в лог.
     *
     * @param GeoModel $model
     * @param string   $label
     *
     * @return bool
     */
    protected function save($model, $label)
    {
        if ($model->save()) {
            return true;
        }

        Yii::warning(
            'Cannot save ' . $label . ': ' . implode('; ', $model->getFirstErrors()),
            __METHOD__
        );

        return false;
    }

    /**
     * @return \yii\db\Connection
     */
    protected function db()
    {
        $module = Yii::$app->getModule('geo');

        if ($module !== null && method_exists($module, 'getDb')) {
            return $module->getDb();
        }

        return Yii::$app->getDb();
    }
}
