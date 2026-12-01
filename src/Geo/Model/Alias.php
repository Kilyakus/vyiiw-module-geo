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
use vyiiw\geo\Query\AliasQuery;
use Yii;
use yii\behaviors\TimestampBehavior;
use yii\db\ActiveRecord;

/**
 * Синоним названия: «Питер» → Санкт-Петербург, «Ekb» → Екатеринбург.
 *
 * Заменяет поле `relations` в старых таблицах, которое хранило JSON со
 * списком вариантов и искалось через `['like', 'relations', $name]`.
 * Там `LIKE '%...%'` по JSON находил синоним чужого объекта, если строка
 * встречалась как подстрока.
 *
 * Здесь одна строка — один синоним, с уникальным индексом
 * `(entity, entity_id, name_normalized)` и обычным индексом по
 * `name_normalized` для поиска.
 *
 * @property int         $id
 * @property string      $entity     country | region | city | street
 * @property int         $entity_id
 * @property string      $name
 * @property string      $name_normalized
 * @property string|null $language
 * @property int         $created_at
 */
class Alias extends ActiveRecord
{
    /** @var string */
    public const ENTITY_COUNTRY = 'country';
    /** @var string */
    public const ENTITY_REGION = 'region';
    /** @var string */
    public const ENTITY_CITY = 'city';
    /** @var string */
    public const ENTITY_STREET = 'street';

    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return TableNameHelper::quoted(TableNameHelper::ALIAS);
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
            [['entity', 'entity_id', 'name'], 'required'],
            [['entity'], 'in', 'range' => array_keys(self::entityList())],
            [['entity_id'], 'integer'],
            [['name'], 'trim'],
            [['name'], 'string', 'max' => 255],
            [['language'], 'string', 'max' => 8],
            [['name_normalized'], 'string', 'max' => 255],
            [
                ['entity', 'entity_id', 'name_normalized'],
                'unique',
                'message' => Yii::t('geo', 'This alias already exists for the object.'),
            ],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'id' => Yii::t('geo', 'ID'),
            'entity' => Yii::t('geo', 'Entity'),
            'entity_id' => Yii::t('geo', 'Entity ID'),
            'name' => Yii::t('geo', 'Alias'),
            'name_normalized' => Yii::t('geo', 'Normalized alias'),
            'language' => Yii::t('geo', 'Language'),
        ];
    }

    /**
     * {@inheritdoc}
     * @return AliasQuery
     */
    public static function find()
    {
        return new AliasQuery(static::class);
    }

    /**
     * {@inheritdoc}
     */
    public function beforeSave($insert)
    {
        $this->name = trim((string) $this->name);
        $this->name_normalized = GeoModel::normalize($this->name);

        return parent::beforeSave($insert);
    }

    /**
     * Сущности, у которых бывают синонимы.
     *
     * @return array<string, string>
     */
    public static function entityList()
    {
        return [
            self::ENTITY_COUNTRY => Yii::t('geo', 'Country'),
            self::ENTITY_REGION => Yii::t('geo', 'Region'),
            self::ENTITY_CITY => Yii::t('geo', 'City'),
            self::ENTITY_STREET => Yii::t('geo', 'Street'),
        ];
    }

    /**
     * Сохранить набор синонимов для объекта, не дублируя существующие.
     *
     * @param string $entity
     * @param int    $entityId
     * @param array  $names
     * @param string|null $language
     *
     * @return int сколько записей добавлено
     */
    public static function sync($entity, $entityId, array $names, $language = null)
    {
        $added = 0;
        $existing = self::find()
            ->forEntity($entity, $entityId)
            ->select('name_normalized')
            ->column();

        $existing = array_flip($existing);

        foreach ($names as $name) {
            $name = trim((string) $name);

            if ($name === '') {
                continue;
            }

            $normalized = GeoModel::normalize($name);

            if (isset($existing[$normalized])) {
                continue;
            }

            $alias = new self();
            $alias->entity = $entity;
            $alias->entity_id = $entityId;
            $alias->name = $name;
            $alias->language = $language;

            if ($alias->save()) {
                $existing[$normalized] = true;
                $added++;
            }
        }

        return $added;
    }

    /**
     * Модель объекта, к которому относится синоним.
     *
     * @return GeoModel|null
     */
    public function getTarget()
    {
        $map = [
            self::ENTITY_COUNTRY => Country::class,
            self::ENTITY_REGION => Region::class,
            self::ENTITY_CITY => City::class,
            self::ENTITY_STREET => Street::class,
        ];

        $class = $map[$this->entity] ?? null;

        if ($class === null) {
            return null;
        }

        return $class::findOne($this->entity_id);
    }
}
