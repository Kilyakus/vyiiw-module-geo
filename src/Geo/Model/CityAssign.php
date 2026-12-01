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
use vyiiw\geo\Query\CityAssignQuery;
use Yii;
use yii\behaviors\TimestampBehavior;
use yii\db\ActiveRecord;

/**
 * Привязка объекта к городу: «этот товар продаётся в Екатеринбурге».
 *
 * В оригинале это делалось записью в `maps_city_assign` с полями
 * `class`, `item_id`, `map_id`, `category_id`, `parent_id`, `status`,
 * `sort_order` — и выборкой `['like', 'map_id', $id]`, из-за которой
 * город `1` собирал объекты городов `12`, `21`, `100`.
 *
 * @property int         $id
 * @property int         $city_id
 * @property string      $owner_type
 * @property int         $owner_id
 * @property int         $created_at
 *
 * @property City        $city
 */
class CityAssign extends ActiveRecord
{
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return TableNameHelper::quoted(TableNameHelper::CITY_ASSIGN);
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
                    ActiveRecord::EVENT_BEFORE_INSERT => ['created_at'],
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
            [['city_id', 'owner_type', 'owner_id'], 'required'],
            [['city_id', 'owner_id'], 'integer'],
            [['owner_type'], 'string', 'max' => 64],
            [['owner_type'], 'trim'],
            [['city_id'], 'exist', 'targetClass' => City::class, 'targetAttribute' => 'id'],
            [['city_id', 'owner_type', 'owner_id'], 'unique', 'targetAttribute' => ['city_id', 'owner_type', 'owner_id']],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'id' => Yii::t('geo', 'ID'),
            'city_id' => Yii::t('geo', 'City'),
            'owner_type' => Yii::t('geo', 'Owner type'),
            'owner_id' => Yii::t('geo', 'Owner ID'),
            'created_at' => Yii::t('geo', 'Created at'),
        ];
    }

    /**
     * {@inheritdoc}
     * @return CityAssignQuery
     */
    public static function find()
    {
        return new CityAssignQuery(static::class);
    }

    /**
     * @return \yii\db\ActiveQuery
     */
    public function getCity()
    {
        return $this->hasOne(City::class, ['id' => 'city_id']);
    }

    /**
     * Привязать объект к городу, если ещё не привязан.
     *
     * @param int    $cityId
     * @param string $ownerType
     * @param int    $ownerId
     *
     * @return bool
     */
    public static function attach($cityId, $ownerType, $ownerId)
    {
        $exists = self::find()
            ->andWhere(['city_id' => $cityId, 'owner_type' => $ownerType, 'owner_id' => $ownerId])
            ->exists();

        if ($exists) {
            return true;
        }

        $model = new self();
        $model->city_id = $cityId;
        $model->owner_type = $ownerType;
        $model->owner_id = $ownerId;

        return $model->save();
    }

    /**
     * Отвязать.
     *
     * @param int    $cityId
     * @param string $ownerType
     * @param int    $ownerId
     *
     * @return int
     */
    public static function detach($cityId, $ownerType, $ownerId)
    {
        return self::deleteAll([
            'city_id' => $cityId,
            'owner_type' => $ownerType,
            'owner_id' => $ownerId,
        ]);
    }
}
