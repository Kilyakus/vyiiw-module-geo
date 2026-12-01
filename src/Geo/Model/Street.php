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
use vyiiw\geo\Query\StreetQuery;
use Yii;

/**
 * Улица.
 *
 * @property int         $id
 * @property int         $city_id
 * @property string      $name
 * @property string|null $name_en
 * @property string      $type
 * @property string|null $postal_code
 * @property bool        $is_active
 *
 * @property City        $city
 * @property House[]     $houses
 */
class Street extends GeoModel
{
    /** @var string сущность в таблице синонимов — для латинского названия */
    public const ALIAS_ENTITY = Alias::ENTITY_STREET;

    /** @var string улица */
    public const TYPE_STREET = 'street';
    /** @var string проспект */
    public const TYPE_AVENUE = 'avenue';
    /** @var string бульвар */
    public const TYPE_BOULEVARD = 'boulevard';
    /** @var string переулок */
    public const TYPE_LANE = 'lane';
    /** @var string площадь */
    public const TYPE_SQUARE = 'square';
    /** @var string шоссе */
    public const TYPE_HIGHWAY = 'highway';

    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return TableNameHelper::quoted(TableNameHelper::STREET);
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return array_merge(parent::rules(), [
            [['city_id'], 'required'],
            [['city_id'], 'integer'],
            [['city_id'], 'exist', 'targetClass' => City::class, 'targetAttribute' => 'id'],
            [['postal_code'], 'string', 'max' => 16],
            [['type'], 'in', 'range' => array_keys(self::typeList())],
            // улица с одинаковым названием в одном городе — это ошибка ввода,
            // а не два разных объекта
            [['name'], 'unique', 'targetAttribute' => ['city_id', 'name', 'type']],
        ]);
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return array_merge(parent::attributeLabels(), [
            'city_id' => Yii::t('geo', 'City'),
        ]);
    }

    /**
     * @return array<string, string>
     */
    public static function typeList()
    {
        return [
            self::TYPE_STREET => Yii::t('geo', 'Street'),
            self::TYPE_AVENUE => Yii::t('geo', 'Avenue'),
            self::TYPE_BOULEVARD => Yii::t('geo', 'Boulevard'),
            self::TYPE_LANE => Yii::t('geo', 'Lane'),
            self::TYPE_SQUARE => Yii::t('geo', 'Square'),
            self::TYPE_HIGHWAY => Yii::t('geo', 'Highway'),
        ];
    }

    /**
     * {@inheritdoc}
     * @return StreetQuery
     */
    public static function find()
    {
        return new StreetQuery(static::class);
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
    public function getHouses()
    {
        return $this->hasMany(House::class, ['street_id' => 'id']);
    }

    /**
     * @return string
     */
    public function getFullName()
    {
        $parts = [$this->getDisplayName()];

        if ($this->city !== null) {
            $parts[] = $this->city->getDisplayName();
        }

        return implode(', ', $parts);
    }
}
