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
use vyiiw\geo\Query\HouseQuery;
use Yii;

/**
 * Дом.
 *
 * @property int         $id
 * @property int         $street_id
 * @property string      $number
 * @property string|null $building
 * @property string|null $postal_code
 * @property string|null $latitude
 * @property string|null $longitude
 * @property bool        $is_active
 *
 * @property Street      $street
 */
class House extends GeoModel
{
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return TableNameHelper::quoted(TableNameHelper::HOUSE);
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return array_merge(parent::rules(), [
            [['street_id', 'number'], 'required'],
            [['street_id'], 'integer'],
            [['street_id'], 'exist', 'targetClass' => Street::class, 'targetAttribute' => 'id'],
            [['number', 'building'], 'string', 'max' => 32],
            [['postal_code'], 'string', 'max' => 16],
            // номер дома + корпус уникальны в пределах улицы
            [['number'], 'unique', 'targetAttribute' => ['street_id', 'number', 'building']],
        ]);
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return array_merge(parent::attributeLabels(), [
            'street_id' => Yii::t('geo', 'Street'),
            'number' => Yii::t('geo', 'House number'),
            'building' => Yii::t('geo', 'Building'),
        ]);
    }

    /**
     * {@inheritdoc}
     * @return HouseQuery
     */
    public static function find()
    {
        return new HouseQuery(static::class);
    }

    /**
     * @return \yii\db\ActiveQuery
     */
    public function getStreet()
    {
        return $this->hasOne(Street::class, ['id' => 'street_id']);
    }

    /**
     * Полный адрес дома.
     *
     * @return string
     */
    public function getFullName()
    {
        $parts = [];

        if ($this->street !== null) {
            if ($this->street->city !== null) {
                $parts[] = $this->street->city->getDisplayName();
            }
            $parts[] = $this->street->getDisplayName();
        }

        $number = trim((string) $this->number);
        if ($this->building !== null && $this->building !== '') {
            $number .= ', ' . $this->building;
        }
        $parts[] = $number;

        return implode(', ', array_filter($parts));
    }
}
