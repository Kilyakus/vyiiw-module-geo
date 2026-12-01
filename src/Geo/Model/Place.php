<?php

/*
 * This file is part of the kilyakus/vyiiw-module-geo project.
 *
 * (c) Kilyakus <https://github.com/Kilyakus>
 *
 * For the full copyright and license information, please view
 * the LICENSE.md file that was distributed with this source code.
 */

namespace vyiiw\geo\Model;

use vyiiw\geo\Helper\TableNameHelper;
use vyiiw\geo\Query\PlaceQuery;
use Yii;
use yii\behaviors\TimestampBehavior;
use yii\db\ActiveRecord;

/**
 * Точка на карте — адрес объекта любого модуля.
 *
 * Заменяет `maps_street_assign` из оригинала, где в одной таблице лежали
 * `class`, `item_id`, `map_id`, `category_id`, `parent_id`, `status`,
 * `sort_order` и прочее, а поиск шёл через `['like', 'map_id', $id]`.
 * Условие `LIKE` по числовому полю: `map_id = 1` находил и `1`, и `12`,
 * и `21` — это была самая дорогая ошибка старой схемы.
 *
 * Здесь адрес разложен по уровням (ссылки на справочники), а привязка
 * к объекту — одна пара `owner_type` + `owner_id` с обычным индексом.
 *
 * @property int         $id
 * @property int|null    $country_id
 * @property int|null    $region_id
 * @property int|null    $city_id
 * @property int|null    $street_id
 * @property int|null    $house_id
 * @property string      $title
 * @property string|null $address_note
 * @property string      $latitude
 * @property string      $longitude
 * @property string|null $owner_type
 * @property int|null    $owner_id
 * @property bool        $is_active
 * @property int         $created_at
 * @property int         $updated_at
 *
 * @property Country|null $country
 * @property Region|null  $region
 * @property City|null    $city
 * @property Street|null  $street
 * @property House|null   $house
 */
class Place extends ActiveRecord
{
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return TableNameHelper::quoted(TableNameHelper::PLACE);
    }

    /**
     * {@inheritdoc}
     */
    public function behaviors()
    {
        return [
            'timestamp' => [
                'class' => TimestampBehavior::class,
                'attributes' => [
                    ActiveRecord::EVENT_BEFORE_INSERT => ['created_at', 'updated_at'],
                    ActiveRecord::EVENT_BEFORE_UPDATE => ['updated_at'],
                ],
            ],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['title'], 'required'],
            [['title'], 'trim'],
            [['title'], 'string', 'max' => 255],
            [['address_note'], 'trim'],
            [['address_note'], 'string', 'max' => 255],
            [['latitude', 'longitude'], 'required'],
            [['latitude'], 'number', 'min' => -90, 'max' => 90],
            [['longitude'], 'number', 'min' => -180, 'max' => 180],
            [['country_id', 'region_id', 'city_id', 'street_id', 'house_id', 'owner_id'], 'integer'],
            [['owner_type'], 'string', 'max' => 64],
            [['is_active'], 'boolean'],
            [['owner_type', 'owner_id'], 'required', 'when' => static function (self $model) {
                return $model->owner_id !== null;
            }, 'whenClient' => null],
            [['country_id'], 'exist', 'targetClass' => Country::class, 'targetAttribute' => 'id', 'skipOnEmpty' => true],
            [['region_id'], 'exist', 'targetClass' => Region::class, 'targetAttribute' => 'id', 'skipOnEmpty' => true],
            [['city_id'], 'exist', 'targetClass' => City::class, 'targetAttribute' => 'id', 'skipOnEmpty' => true],
            [['street_id'], 'exist', 'targetClass' => Street::class, 'targetAttribute' => 'id', 'skipOnEmpty' => true],
            [['house_id'], 'exist', 'targetClass' => House::class, 'targetAttribute' => 'id', 'skipOnEmpty' => true],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'id' => Yii::t('geo', 'ID'),
            'country_id' => Yii::t('geo', 'Country'),
            'region_id' => Yii::t('geo', 'Region'),
            'city_id' => Yii::t('geo', 'City'),
            'street_id' => Yii::t('geo', 'Street'),
            'house_id' => Yii::t('geo', 'House'),
            'title' => Yii::t('geo', 'Title'),
            'address_note' => Yii::t('geo', 'Address note'),
            'latitude' => Yii::t('geo', 'Latitude'),
            'longitude' => Yii::t('geo', 'Longitude'),
            'owner_type' => Yii::t('geo', 'Owner type'),
            'owner_id' => Yii::t('geo', 'Owner ID'),
            'is_active' => Yii::t('geo', 'Active'),
            'created_at' => Yii::t('geo', 'Created at'),
            'updated_at' => Yii::t('geo', 'Updated at'),
        ];
    }

    /**
     * {@inheritdoc}
     * @return PlaceQuery
     */
    public static function find()
    {
        return new PlaceQuery(static::class);
    }

    /**
     * @return \yii\db\ActiveQuery
     */
    public function getCountry()
    {
        return $this->hasOne(Country::class, ['id' => 'country_id']);
    }

    /**
     * @return \yii\db\ActiveQuery
     */
    public function getRegion()
    {
        return $this->hasOne(Region::class, ['id' => 'region_id']);
    }

    /**
     * @return \yii\db\ActiveQuery
     */
    public function getCity()
    {
        return $this->hasOne(City::class, ['id' => 'city_id']);
    }

    /**
     * @return \yii\db\ActiveQuery
     */
    public function getStreet()
    {
        return $this->hasOne(Street::class, ['id' => 'street_id']);
    }

    /**
     * @return \yii\db\ActiveQuery
     */
    public function getHouse()
    {
        return $this->hasOne(House::class, ['id' => 'house_id']);
    }

    /**
     * Адрес одной строкой: «Россия, Свердловская область, Екатеринбург,
     * ул. Ленина, 1».
     *
     * Собирается из связанных моделей. В оригинале `GeoBehavior::getAddress()`
     * делал то же самое, но обращался к `$this->owner->city->title` без
     * проверки на null и ронял страницу, если город не был задан.
     *
     * @param string $separator
     *
     * @return string
     */
    public function getAddress($separator = ', ')
    {
        $parts = [];

        foreach (['country', 'region', 'city', 'street'] as $level) {
            $related = $this->{$level};

            if ($related !== null) {
                $name = $related->getDisplayName();
                if ($name !== '') {
                    $parts[] = $name;
                }
            }
        }

        if ($this->house !== null) {
            $house = trim((string) $this->house->number);

            if ($this->house->building !== null && $this->house->building !== '') {
                $house .= ', ' . $this->house->building;
            }

            if ($house !== '') {
                $parts[] = $house;
            }
        }

        if ($this->address_note !== null && $this->address_note !== '') {
            $parts[] = $this->address_note;
        }

        return implode($separator, $parts);
    }

    /**
     * Уровень конкретного объекта — для дозаполнения «сверху вниз».
     *
     * @return Place|null
     */
    public function getOwner()
    {
        if ($this->owner_type === null || $this->owner_id === null) {
            return null;
        }

        $module = Yii::$app->getModule('geo');
        $classes = $module !== null && !empty($module->ownerTypes) ? $module->ownerTypes : [];

        if (!isset($classes[$this->owner_type])) {
            return null;
        }

        $class = $classes[$this->owner_type];

        if (!class_exists($class)) {
            return null;
        }

        return $class::findOne($this->owner_id);
    }

    /**
     * Точка объекта по строке адреса.
     *
     * В старом коде это делал `MapsController::actionCreateStreet()`:
     * разбирал `$_POST['MapsStreet']` по полям, писал `MapsStreetAssign`,
     * и если хоть одно поле не пришло — создавал запись с нулями. Здесь
     * один вызов: адрес разбирается тем же импортёром, что и в админке,
     * недостающие записи создаются сверху вниз в транзакции.
     *
     *     $place = Place::fromAddress('catalog_item', 42, 'Екатеринбург, Ленина 1');
     *
     * Координаты:
     *  - если переданы готовые `$latitude`/`$longitude` — берём их
     *    (точка клика по карте);
     *  - иначе — координаты дома из разобранного адреса, а если и их нет,
     *    то центра города.
     *
     * @param string      $ownerType
     * @param int         $ownerId
     * @param string      $address
     * @param float|null  $latitude
     * @param float|null  $longitude
     * @param array       $options title, address_note, is_active
     *
     * @return self|null null — адрес не разобрался
     */
    public static function fromAddress($ownerType, $ownerId, $address, $latitude = null, $longitude = null, array $options = [])
    {
        // тот же сервис, что и в админке: своя база → геокодер → запись
        $resolver = Yii::createObject(\vyiiw\geo\Service\LocalityResolver::class);

        $resolved = $resolver->resolve($address, [
            // создавать недостающие записи: без этого адрес «Академгородок,
            // 12» не превратится в строки справочника
            'autofill' => $options['autofill'] ?? true,
        ]);

        if (empty($resolved['display']) && empty($resolved['city'])) {
            return null;
        }

        $place = new self();
        $place->owner_type = (string) $ownerType;
        $place->owner_id = (int) $ownerId;

        foreach (['country', 'region', 'city', 'street', 'house'] as $level) {
            $model = $resolved[$level] ?? null;

            if ($model !== null) {
                $place->{$level . '_id'} = (int) $model->id;
            }
        }

        $place->title = (string) ($options['title'] ?? ($resolved['display'] ?? $address));

        if (isset($options['address_note'])) {
            $place->address_note = $options['address_note'];
        }

        $place->is_active = array_key_exists('is_active', $options) ? (bool) $options['is_active'] : true;

        // координаты: точка клика важнее, чем центр дома; центр города —
        // запасной вариант, когда ни того, ни другого нет
        [$lat, $lng] = self::coordinatesOf($resolved, $latitude, $longitude);

        if ($lat !== null) {
            $place->latitude = $lat;
            $place->longitude = $lng;
        }

        if (!$place->save()) {
            return null;
        }

        return $place;
    }

    /**
     * Поставить точку объекта по строке адреса, заменив прежние.
     *
     * У объекта из каталога обычно одна точка, но у магазина их может
     * быть несколько — поэтому метод не удаляет чужие строки, а только
     * свои (`owner_type` + `owner_id`), и только если `$replace`.
     *
     * @param string $ownerType
     * @param int    $ownerId
     * @param string $address
     * @param array  $options см. fromAddress() + replace (bool)
     *
     * @return self|null
     */
    public static function assign($ownerType, $ownerId, $address, array $options = [])
    {
        $place = self::fromAddress(
            $ownerType,
            $ownerId,
            $address,
            $options['latitude'] ?? null,
            $options['longitude'] ?? null,
            $options
        );

        if ($place === null) {
            return null;
        }

        if (!empty($options['replace'])) {
            self::deleteAll([
                'and',
                ['owner_type' => (string) $ownerType],
                ['owner_id' => (int) $ownerId],
                ['<>', 'id', $place->id],
            ]);
        }

        return $place;
    }

    /**
     * Координаты для точки: клик → дом → город.
     *
     * @param array      $resolved
     * @param float|null $latitude
     * @param float|null $longitude
     *
     * @return array{0: float|null, 1: float|null}
     */
    private static function coordinatesOf(array $resolved, $latitude, $longitude)
    {
        if (is_numeric($latitude) && is_numeric($longitude)) {
            return [(float) $latitude, (float) $longitude];
        }

        foreach (['house', 'street', 'city', 'region', 'country'] as $level) {
            $model = $resolved[$level] ?? null;

            if ($model === null) {
                continue;
            }

            // у улицы координат нет вовсе — она получает их от города,
            // поэтому проверяем колонку, а не полагаемся на __get()
            if (!$model instanceof \yii\db\ActiveRecord
                && !property_exists($model, 'latitude') && !isset($model->latitude)
            ) {
                continue;
            }

            try {
                $lat = $model->latitude;
                $lng = $model->longitude;
            } catch (\yii\base\UnknownPropertyException $e) {
                continue;
            }

            if ($lat !== null && $lng !== null) {
                return [(float) $lat, (float) $lng];
            }
        }

        return [null, null];
    }
}
