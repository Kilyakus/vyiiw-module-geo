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

use vyiiw\geo\Behavior\NestedSetsBehavior;
use vyiiw\geo\Helper\TableNameHelper;
use vyiiw\geo\Query\CityQuery;
use Yii;

/**
 * Населённый пункт и его части.
 *
 * Дерево через nested sets: город — корень (depth = 0), район города —
 * depth = 1, микрорайон — depth = 2. Улицы привязываются к любому узлу.
 *
 * В оригинале `MapsCity` тянула `kilyakus\nestedsets\NestedSetsBehavior`,
 * а вместе с ним `kilyakus\modules\behaviors\SortableModel` — то есть
 * целый сторонний пакет ради одного поведения. Здесь используется
 * `creocoder/nestedsets` (или любой совместимый) — см. `Module::$nestedSetsClass`,
 * чтобы можно было подставить свой.
 *
 * @property int         $id
 * @property int         $country_id
 * @property int|null    $region_id
 * @property int         $tree
 * @property int         $lft
 * @property int         $rgt
 * @property int         $depth
 * @property string      $name
 * @property string|null $name_en
 * @property string      $type
 * @property string|null $postal_code
 * @property string|null $latitude
 * @property string|null $longitude
 * @property string|null $timezone
 * @property int|null    $population
 * @property bool        $is_active
 * @property int         $sort_order
 *
 * @property Country     $country
 * @property Region|null $region
 * @property City[]      $children
 * @property City|null   $parent
 * @property Street[]    $streets
 */
class City extends GeoModel
{
    /** @var string сущность в таблице синонимов — для латинского названия */
    public const ALIAS_ENTITY = Alias::ENTITY_CITY;

    /** @var string город */
    public const TYPE_CITY = 'city';
    /** @var string посёлок городского типа */
    public const TYPE_TOWN = 'town';
    /** @var string село */
    public const TYPE_VILLAGE = 'village';
    /** @var string деревня */
    public const TYPE_HAMLET = 'hamlet';
    /** @var string район города */
    public const TYPE_DISTRICT = 'district';
    /** @var string прочий населённый пункт */
    public const TYPE_LOCALITY = 'locality';

    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return TableNameHelper::quoted(TableNameHelper::CITY);
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return array_merge(parent::rules(), [
            [['country_id'], 'required'],
            [['country_id', 'region_id', 'population', 'tree', 'lft', 'rgt', 'depth'], 'integer'],
            [['country_id'], 'exist', 'targetClass' => Country::class, 'targetAttribute' => 'id'],
            [['region_id'], 'exist', 'targetClass' => Region::class, 'targetAttribute' => 'id'],
            [['postal_code'], 'string', 'max' => 16],
            [['timezone'], 'string', 'max' => 64],
            [['type'], 'in', 'range' => array_keys(self::typeList())],
            // город без координат бесполезен на карте, но не обязателен:
            // у части посёлков их просто нет в открытых данных
            [['latitude', 'longitude'], 'default', 'value' => null],
        ]);
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return array_merge(parent::attributeLabels(), [
            'country_id' => Yii::t('geo', 'Country'),
            'region_id' => Yii::t('geo', 'Region'),
            'population' => Yii::t('geo', 'Population'),
            'parent_id' => Yii::t('geo', 'Parent locality'),
        ]);
    }

    /**
     * Типы населённых пунктов.
     *
     * @return array<string, string>
     */
    public static function typeList()
    {
        return [
            self::TYPE_CITY => Yii::t('geo', 'City'),
            self::TYPE_TOWN => Yii::t('geo', 'Town'),
            self::TYPE_VILLAGE => Yii::t('geo', 'Village'),
            self::TYPE_HAMLET => Yii::t('geo', 'Hamlet'),
            self::TYPE_DISTRICT => Yii::t('geo', 'City district'),
            self::TYPE_LOCALITY => Yii::t('geo', 'Locality'),
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function behaviors()
    {
        $behaviors = parent::behaviors();

        $module = Yii::$app->getModule('geo');
        $class = $module !== null && !empty($module->nestedSetsClass)
            ? $module->nestedSetsClass
            : NestedSetsBehavior::class;

        if (class_exists($class)) {
            $behaviors['tree'] = [
                'class' => $class,
                'treeAttribute' => 'tree',
            ];
        }

        return $behaviors;
    }

    /**
     * {@inheritdoc}
     * @return CityQuery
     */
    public static function find()
    {
        return new CityQuery(static::class);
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
    public function getStreets()
    {
        return $this->hasMany(Street::class, ['city_id' => 'id']);
    }

    /**
     * Прямые районы города.
     *
     * Дерево хранится в `lft/rgt/depth` (nested sets), а не в `parent_id`,
     * поэтому «связи» в терминах Yii здесь нет: это запрос через
     * поведение. Возвращаем массив, а не `ActiveQuery` — шаблонам нужен
     * список, а фильтровать районы отдельно никому не нужно.
     *
     * @return City[]
     */
    public function getDistricts()
    {
        try {
            return $this->children()->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Полный адрес: «Екатеринбург, Свердловская область, Россия».
     *
     * @return string
     */
    public function getFullName()
    {
        $parts = [$this->getDisplayName()];

        // поднимаемся по дереву: район → город
        if ($this->depth > 0 && method_exists($this, 'parents')) {
            try {
                $parents = $this->parents()->andWhere(['>=', 'depth', 0])->all();
                $parents = array_reverse($parents);
                foreach ($parents as $parent) {
                    $parts[] = $parent->getDisplayName();
                }
            } catch (\Throwable $e) {
                // без поведения дерева просто не добавляем родителей
            }
        }

        if ($this->region !== null) {
            $parts[] = $this->region->getDisplayName();
        }

        if ($this->country !== null) {
            $parts[] = $this->country->getDisplayName();
        }

        return implode(', ', array_unique($parts));
    }

    /**
     * Строка для подсказки в автодополнении.
     *
     * В оригинале `Geo::address()` падал с фатальной ошибкой при любом
     * незаполненном уровне (`findRegion(null)->name`), а в одном месте
     * вообще обращался к `$street_number` вместо `$number`.
     *
     * @param bool $withCountry включать ли страну
     *
     * @return string
     */
    public function getSuggestion($withCountry = true)
    {
        $parts = [];

        if ($this->depth > 0) {
            try {
                $parent = $this->parents()->andWhere(['depth' => 0])->one();
                if ($parent !== null) {
                    $parts[] = $parent->getDisplayName();
                }
            } catch (\Throwable $e) {
            }
        }

        $parts[] = $this->getDisplayName();

        if ($this->region !== null) {
            $parts[] = $this->region->getDisplayName();
        }

        if ($withCountry && $this->country !== null) {
            $parts[] = $this->country->getDisplayName();
        }

        return implode(', ', array_unique($parts));
    }

    /**
     * Улицы города (включая улицы его районов).
     *
     * @return Street[]
     */
    public function getStreetsWithDistricts()
    {
        $ids = [$this->id];

        try {
            foreach ($this->children()->all() as $child) {
                $ids[] = $child->id;
            }
        } catch (\Throwable $e) {
        }

        return Street::find()->where(['city_id' => $ids])->ordered()->all();
    }
}
