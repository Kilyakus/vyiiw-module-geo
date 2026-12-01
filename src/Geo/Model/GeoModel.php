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

use vyiiw\geo\Behavior\LatinAliasBehavior;
use vyiiw\geo\Model\Alias;
use vyiiw\geo\Helper\TableNameHelper;
use Yii;
use yii\behaviors\TimestampBehavior;
use yii\db\ActiveRecord;
use yii\helpers\ArrayHelper;
use yii\helpers\Inflector;

/**
 * Общая база моделей модуля.
 *
 * Даёт три вещи, которые в оригинале были скопированы в каждую таблицу
 * (и в каждой разъехались):
 *
 *  1. `created_at` / `updated_at` через поведение, а не через
 *     `'default' => time()` в правилах валидации. В оригинале
 *     `['created_at','updated_at'], 'default', 'value' => time()` срабатывал
 *     только при валидации, поэтому у записей, сохранённых с `save(false)`,
 *     поля оставались нулевыми.
 *  2. Нормализация названий и slug — одинаково для всех уровней.
 *  3. Хелперы поиска: `searchByName()` и список для выпадающих.
 */
abstract class GeoModel extends ActiveRecord
{
    /**
     * Вычисляемые колонки, которые приходят из SELECT, но не являются
     * полями таблицы: `distance` у `CityQuery::nearby()`, счётчики,
     * агрегаты.
     *
     * `populateRecord()` раскладывает такие значения через `__set()`,
     * а без объявленного свойства это `UnknownPropertyException`.
     *
     * @var array<string, mixed>
     */
    private $_computed = [];

    /**
     * {@inheritdoc}
     */
    public function __get($name)
    {
        if (array_key_exists($name, $this->_computed)) {
            return $this->_computed[$name];
        }

        return parent::__get($name);
    }

    /**
     * {@inheritdoc}
     *
     * `populateRecord()` проверяет `canSetProperty()` и обходит `__set()`,
     * поэтому перехватываем заполнение здесь: иначе вычисляемая колонка
     * теряется молча.
     */
    public static function populateRecord($record, $row)
    {
        $columns = array_flip($record->attributes());
        $extra = [];

        foreach ($row as $name => $value) {
            if (!isset($columns[$name])) {
                $extra[$name] = $value;
                unset($row[$name]);
            }
        }

        parent::populateRecord($record, $row);

        foreach ($extra as $name => $value) {
            $record->_computed[$name] = $value;
        }
    }

    /**
     * {@inheritdoc}
     */
    public function __isset($name)
    {
        return array_key_exists($name, $this->_computed) || parent::__isset($name);
    }

    /**
     * Значение вычисляемой колонки.
     *
     * @param string $name
     * @param mixed  $default
     *
     * @return mixed
     */
    public function getComputed($name, $default = null)
    {
        return array_key_exists($name, $this->_computed) ? $this->_computed[$name] : $default;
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
            /*
             * Латинское написание названия само попадает в geo_alias:
             * «Ekaterinburg» → Екатеринбург без отдельной колонки name_en,
             * которую всё равно никто не заполняет. Entity берётся из
             * константы класса (ENTITY_CITY и т. п. в Alias).
             */
            'latinAlias' => static::aliasEntity() !== null
                ? [
                    'class' => LatinAliasBehavior::class,
                    'entity' => static::aliasEntity(),
                ]
                : [
                    // модель без сущности в geo_alias (дом): поведение
                    // подключается, но ничего не пишет
                    'class' => LatinAliasBehavior::class,
                    'entity' => null,
                ],
        ];
    }

    /**
     * Сущность этой модели в таблице синонимов.
     *
     * @return string|null
     */
    public static function aliasEntity()
    {
        // константа объявлена не у всех моделей (у дома сущности в
        // geo_alias нет) — проверяем существование, а не только значение
        if (!defined('static::ALIAS_ENTITY')) {
            return null;
        }

        return static::ALIAS_ENTITY;
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        $rules = [];

        // Набор колонок различается по уровням: у улицы нет координат
        // (точка ставится на доме), у дома нет названия — только номер.
        // Правило для несуществующего атрибута — это не «просто
        // игнорируется»: Yii пишет «Getting unknown property» и падает.
        $columns = $this->attributes();

        if (in_array('name', $columns, true)) {
            $rules[] = [['name'], 'required'];
            $rules[] = [['name'], 'trim'];
            $rules[] = [['name'], 'string', 'max' => 255];
        }

        if (in_array('latitude', $columns, true)) {
            $rules[] = [['latitude'], 'number', 'min' => -90, 'max' => 90];
        }

        if (in_array('longitude', $columns, true)) {
            $rules[] = [['longitude'], 'number', 'min' => -180, 'max' => 180];
        }

        if (in_array('is_active', $columns, true)) {
            $rules[] = [['is_active'], 'boolean'];
        }

        if (in_array('sort_order', $columns, true)) {
            $rules[] = [['sort_order'], 'integer'];
        }

        return $rules;
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        $labels = [
            'id' => Yii::t('geo', 'ID'),
            'name' => Yii::t('geo', 'Name'),
        ];

        $optional = [
            'code' => Yii::t('geo', 'Code'),
            'type' => Yii::t('geo', 'Type'),
            'postal_code' => Yii::t('geo', 'Postal code'),
            'latitude' => Yii::t('geo', 'Latitude'),
            'longitude' => Yii::t('geo', 'Longitude'),
            'timezone' => Yii::t('geo', 'Time zone'),
            'is_active' => Yii::t('geo', 'Active'),
            'sort_order' => Yii::t('geo', 'Sort order'),
            'created_at' => Yii::t('geo', 'Created at'),
            'updated_at' => Yii::t('geo', 'Updated at'),
        ];

        $columns = $this->attributes();

        foreach ($optional as $attribute => $label) {
            if (in_array($attribute, $columns, true)) {
                $labels[$attribute] = $label;
            }
        }

        return $labels;
    }

    /**
     * Название для показа.
     *
     * Колонки `name_en` больше нет: английское название — это перевод
     * (`geo_alias.source = 'name'`, язык `en`), а поле формы — вкладка
     * языка. Показывать перевод в списках вместо основного названия
     * неправильно: админка ведётся на языке администратора.
     *
     * В оригинале каждый класс имел свой `getName()` с `Json::decode($data)`
     * и падал, если `data` пустой или не JSON.
     *
     * @return string
     */
    public function getDisplayName()
    {
        return trim((string) $this->getAttribute('name'));
    }

    /**
     * Подпись типа записи: «Административный регион», «Посёлок».
     *
     * У моделей без типов этот метод не вызывается, но объявлен здесь,
     * чтобы шаблоны не проверяли `method_exists()` на каждой строке.
     *
     * @return string
     */
    public function getTypeLabel()
    {
        if (!$this->hasAttribute('type')) {
            return '';
        }

        $list = static::typeList();

        return $list[$this->getAttribute('type')] ?? (string) $this->getAttribute('type');
    }

    /**
     * Slug из названия — для URL вида /geo/city/ekaterinburg.
     *
     * @return string
     */
    public function getSlug()
    {
        return Inflector::slug($this->getDisplayName());
    }

    /**
     * Нормализованный вид строки для поиска.
     *
     * Приводит регистр, убирает лишние пробелы и «ё» → «е»: пользователи
     * вводят «Королёв» и «Королев» с примерно равной частотой.
     *
     * @param string $value
     *
     * @return string
     */
    public static function normalize($value)
    {
        $value = trim((string) $value);
        $value = mb_strtolower($value, 'UTF-8');
        $value = str_replace('ё', 'е', $value);
        $value = preg_replace('/\s+/u', ' ', $value);

        return $value;
    }

    /**
     * Область поиска по названию.
     *
     * @param string $name
     *
     * @return \yii\db\ActiveQuery
     */
    public static function searchByName($name)
    {
        return static::find()->andWhere(['like', 'name', trim((string) $name)]);
    }

    /**
     * Удаление записи вместе с её синонимами.
     *
     * `geo_alias` — полиморфная таблица (entity + entity_id), внешний ключ
     * на неё поставить нельзя: одна таблица ссылается на пять разных. Без
     * явной чистки строки остаются сиротами и продолжают находиться
     * поиском: удалённая страна «Тестландия» всплывает по синониму
     * «Testland» и ведёт в никуда.
     *
     * Удаление выполняется в [[beforeDelete()]], а не в afterDelete:
     * если сам `DELETE` упадёт на ограничении внешнего ключа (регион
     * используется городом), синонимы не должны исчезнуть раньше записи.
     * Ошибка `DELETE` откатит транзакцию вызывающего кода вместе с чисткой.
     *
     * {@inheritdoc}
     */
    public function beforeDelete()
    {
        if (!parent::beforeDelete()) {
            return false;
        }

        $entity = static::aliasEntity();

        if ($entity !== null && $this->getPrimaryKey() !== null) {
            Alias::deleteAll([
                'entity' => $entity,
                'entity_id' => (int) $this->getPrimaryKey(),
            ]);
        }

        return true;
    }

    /**
     * Карта «id => название» для выпадающих списков.
     *
     * @param int|null $parentId   ограничить по родителю, если он есть у модели
     * @param string   $parentAttr имя колонки родителя
     *
     * @return array<int, string>
     */
    public static function listData($parentId = null, $parentAttr = null)
    {
        $query = static::find()->ordered();

        if ($parentId !== null && $parentAttr !== null) {
            $query->andWhere([$parentAttr => $parentId]);
        }

        return ArrayHelper::map($query->all(), 'id', 'displayName');
    }
}
