<?php

/*
 * This file is part of the kilyakus/vyiiw-module-geo project.
 *
 * (c) Kilyakus <https://github.com/Kilyakus>
 *
 * For the full copyright and license information, please view
 * the LICENSE.md file that was distributed with this source code.
 */

namespace vyiiw\geo\Search;

use Yii;
use yii\base\Model;
use yii\data\ActiveDataProvider;
use yii\data\Sort;
use yii\db\ActiveQuery;
use yii\db\ActiveRecord;

/**
 * Общая база поиска для админских списков.
 *
 * В оригинале каждый `*Search` дублировал загрузку, валидацию и построение
 * `ActiveDataProvider`, а сортировка задавалась строкой в `sort->attributes`,
 * из-за чего сортировка по связанному полю падала.
 *
 * Здесь наследнику достаточно объявить `searchableAttributes()` и
 * `applyFilters()`, остальное — здесь.
 */
abstract class BaseSearch extends Model
{
    /**
     * Класс модели.
     *
     * @return string
     */
    abstract protected function modelClass();

    /**
     * Атрибуты, по которым можно фильтровать.
     *
     * @return string[]
     */
    abstract protected function searchableAttributes();

    /**
     * Класс запроса для списка.
     *
     * @return ActiveQuery
     */
    protected function baseQuery()
    {
        $class = $this->modelClass();

        /** @var ActiveRecord $class */
        return $class::find();
    }

    /**
     * Применить фильтры. По умолчанию — LIKE по всем объявленным атрибутам.
     *
     * @param ActiveQuery $query
     */
    protected function applyFilters(ActiveQuery $query)
    {
        foreach ($this->searchableAttributes() as $attribute) {
            $value = $this->{$attribute};

            if ($value === null || $value === '') {
                continue;
            }

            if (is_numeric($value) && $this->isIdAttribute($attribute)) {
                $query->andWhere([$attribute => (int) $value]);
            } else {
                $query->andWhere(['like', $attribute, trim((string) $value)]);
            }
        }
    }

    /**
     * Похоже ли имя атрибута на внешний ключ.
     *
     * @param string $attribute
     *
     * @return bool
     */
    protected function isIdAttribute($attribute)
    {
        return substr($attribute, -3) === '_id' || $attribute === 'id';
    }

    /**
     * Построить провайдер данных.
     *
     * @param array $params
     * @param int|null $pageSize
     *
     * @return ActiveDataProvider
     */
    public function search(array $params = [], $pageSize = null)
    {
        $query = $this->baseQuery();

        if ($pageSize === null) {
            $module = Yii::$app->getModule('geo');
            $pageSize = $module !== null ? (int) $module->pageSize : 50;
        }

        $dataProvider = new ActiveDataProvider([
            'query' => $query,
            'pagination' => ['pageSize' => $pageSize],
            'sort' => $this->sortDefinition(),
        ]);

        $this->load($params);

        if ($this->validate()) {
            $this->applyFilters($query);
        }

        return $dataProvider;
    }

    /**
     * Определение сортировки.
     *
     * @return array
     */
    protected function sortDefinition()
    {
        $attributes = $this->searchableAttributes();
        $attributes[] = 'id';
        $attributes[] = 'created_at';

        return [
            'defaultOrder' => ['id' => SORT_DESC],
            'attributes' => array_values(array_unique($attributes)),
        ];
    }

    /**
     * Объявить фильтруемые поля публичными свойствами.
     *
     * У `Model` нет «магических» атрибутов, как у `ActiveRecord`: чтобы
     * `Html::dropDownList('name', $searchModel->name, …)` и
     * `$searchModel->load($params)` работали, каждое фильтруемое поле
     * должно быть объявлено свойством в наследнике.
     *
     * Поэтому наследники перечисляют свойства явно — зато IDE их видит,
     * а фильтр по несуществующему у модели полю не пройдёт валидацию.
     */

    /**
     * {@inheritdoc}
     */
    public function formName()
    {
        return '';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [array_merge($this->searchableAttributes(), ['id']), 'safe'],
        ];
    }

    /**
     * Подписи полей — из модели, чтобы не дублировать.
     *
     * @return array
     */
    public function attributeLabels()
    {
        $class = $this->modelClass();

        return (new $class())->attributeLabels();
    }
}
