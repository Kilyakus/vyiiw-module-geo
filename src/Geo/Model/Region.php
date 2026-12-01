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
use vyiiw\geo\Query\RegionQuery;
use Yii;

/**
 * Регион: область, край, республика, штат.
 *
 * @property int         $id
 * @property int         $country_id
 * @property int|null    $parent_id
 * @property string|null $code
 * @property string      $name
 * @property string|null $name_en
 * @property string      $type
 * @property string|null $latitude
 * @property string|null $longitude
 * @property string|null $timezone
 * @property bool        $is_active
 * @property int         $sort_order
 *
 * @property Country     $country
 * @property Region|null $parent
 * @property City[]      $cities
 */
class Region extends GeoModel
{
    /** @var string сущность в таблице синонимов — для латинского названия */
    public const ALIAS_ENTITY = Alias::ENTITY_REGION;

    /** @var string область */
    public const TYPE_ADMINISTRATIVE = 'administrative';
    /** @var string округ/район */
    public const TYPE_DISTRICT = 'district';
    /** @var string муниципалитет */
    public const TYPE_MUNICIPALITY = 'municipality';
    /** @var string прочее */
    public const TYPE_OTHER = 'other';

    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return TableNameHelper::quoted(TableNameHelper::REGION);
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return array_merge(parent::rules(), [
            [['country_id'], 'required'],
            [['country_id', 'parent_id'], 'integer'],
            [['country_id'], 'exist', 'targetClass' => Country::class, 'targetAttribute' => 'id'],
            [['parent_id'], 'exist', 'targetClass' => self::class, 'targetAttribute' => 'id'],
            [['code'], 'string', 'max' => 16],
            [['type'], 'in', 'range' => array_keys(self::typeList())],
            [['timezone'], 'string', 'max' => 64],
            // код региона уникален в пределах страны
            [['code'], 'unique', 'targetAttribute' => ['country_id', 'code'], 'skipOnEmpty' => true],
            [['parent_id'], 'validateParent'],
        ]);
    }

    /**
     * Родителем не может быть сам регион или его потомок — иначе дерево
     * зациклится и `parents()` уйдёт в бесконечность.
     *
     * @param string $attribute
     */
    public function validateParent($attribute)
    {
        if ($this->isNewRecord || $this->getAttribute($attribute) === null) {
            return;
        }

        if ((int) $this->getAttribute($attribute) === (int) $this->id) {
            $this->addError($attribute, Yii::t('geo', 'A region cannot be its own parent.'));

            return;
        }

        $current = self::findOne((int) $this->getAttribute($attribute));
        $guard = 0;

        while ($current !== null && $guard++ < 100) {
            if ((int) $current->id === (int) $this->id) {
                $this->addError($attribute, Yii::t('geo', 'A region cannot be nested into its own child.'));

                return;
            }
            $current = $current->parent_id ? self::findOne((int) $current->parent_id) : null;
        }
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return array_merge(parent::attributeLabels(), [
            'country_id' => Yii::t('geo', 'Country'),
            'parent_id' => Yii::t('geo', 'Parent region'),
            'code' => Yii::t('geo', 'ISO code'),
        ]);
    }

    /**
     * Типы регионов для выпадающего списка.
     *
     * @return array<string, string>
     */
    public static function typeList()
    {
        return [
            self::TYPE_ADMINISTRATIVE => Yii::t('geo', 'Administrative region'),
            self::TYPE_DISTRICT => Yii::t('geo', 'District'),
            self::TYPE_MUNICIPALITY => Yii::t('geo', 'Municipality'),
            self::TYPE_OTHER => Yii::t('geo', 'Other'),
        ];
    }

    /**
     * {@inheritdoc}
     * @return RegionQuery
     */
    public static function find()
    {
        return new RegionQuery(static::class);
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
    public function getParent()
    {
        return $this->hasOne(self::class, ['id' => 'parent_id']);
    }

    /**
     * @return \yii\db\ActiveQuery
     */
    public function getChildren()
    {
        return $this->hasMany(self::class, ['parent_id' => 'id']);
    }

    /**
     * @return \yii\db\ActiveQuery
     */
    public function getCities()
    {
        return $this->hasMany(City::class, ['region_id' => 'id']);
    }

    /**
     * Полное название: «Свердловская область, Россия».
     *
     * @return string
     */
    public function getFullName()
    {
        $parts = [$this->getDisplayName()];

        if ($this->parent !== null) {
            $parts[] = $this->parent->getDisplayName();
        }

        if ($this->country !== null) {
            $parts[] = $this->country->getDisplayName();
        }

        return implode(', ', $parts);
    }
}
