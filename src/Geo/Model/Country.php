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
use vyiiw\geo\Query\CountryQuery;
use Yii;

/**
 * Страна.
 *
 * @property int         $id
 * @property string      $code       ISO 3166-1 alpha-2
 * @property string      $name
 * @property string|null $continent
 * @property string|null $phone_code
 * @property string|null $currency
 * @property string|null $latitude
 * @property string|null $longitude
 * @property string|null $timezone
 * @property bool        $is_active
 * @property int         $sort_order
 * @property int         $created_at
 * @property int         $updated_at
 *
 * @property Region[]    $regions
 * @property City[]      $cities
 */
class Country extends GeoModel
{
    /** @var string сущность в таблице синонимов — для латинского названия */
    public const ALIAS_ENTITY = Alias::ENTITY_COUNTRY;

    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return TableNameHelper::quoted(TableNameHelper::COUNTRY);
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return array_merge(parent::rules(), [
            [['code'], 'required'],
            [['code'], 'string', 'length' => 2],
            [['code'], 'match', 'pattern' => '/^[A-Z]{2}$/'],
            [['continent'], 'string', 'max' => 2],
            [['phone_code'], 'string', 'max' => 8],
            [['currency'], 'string', 'max' => 3],
            [['timezone'], 'string', 'max' => 64],
            [['code'], 'unique'],
        ]);
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return array_merge(parent::attributeLabels(), [
            'code' => Yii::t('geo', 'ISO code'),
            'continent' => Yii::t('geo', 'Continent'),
            'phone_code' => Yii::t('geo', 'Phone code'),
            'currency' => Yii::t('geo', 'Currency'),
        ]);
    }

    /**
     * {@inheritdoc}
     * @return CountryQuery
     */
    public static function find()
    {
        return new CountryQuery(static::class);
    }

    /**
     * @return \yii\db\ActiveQuery
     */
    public function getRegions()
    {
        return $this->hasMany(Region::class, ['country_id' => 'id']);
    }

    /**
     * @return \yii\db\ActiveQuery
     */
    public function getCities()
    {
        return $this->hasMany(City::class, ['country_id' => 'id']);
    }

    /**
     * Код ISO в верхнем регистре и с обрезкой — чтобы «ru» и «RU » совпадали.
     *
     * Нормализация идёт до валидации, а не в `beforeSave()`: правило
     * `match` проверяет `/^[A-Z]{2}$/`, и «ru», введённое в форме, до
     * сохранения не доходило — форма отвечала «Значение «Код ISO» неверно».
     * Ошибка выглядела как строгая валидация, хотя поле просто не было
     * приведено к регистру до проверки.
     *
     * @return bool
     */
    public function beforeValidate()
    {
        $this->code = strtoupper(trim((string) $this->code));

        return parent::beforeValidate();
    }

    /**
     * {@inheritdoc}
     */
    public function beforeSave($insert)
    {
        // на случай сохранения без валидации (`save(false)`)
        $this->code = strtoupper(trim((string) $this->code));

        return parent::beforeSave($insert);
    }
}
