<?php

/*
 * This file is part of the kilyakus/vyiiw-module-geo project.
 *
 * (c) Kilyakus <https://github.com/Kilyakus>
 *
 * For the full copyright and license information, please view
 * the LICENSE.md file that was distributed with this source code.
 */

namespace vyiiw\geo\Widget;

use vyiiw\geo\Model\City;
use vyiiw\geo\Model\Country;
use vyiiw\geo\Model\House;
use vyiiw\geo\Model\Region;
use vyiiw\geo\Model\Street;
use Yii;
use yii\base\Widget;
use yii\helpers\ArrayHelper;
use yii\helpers\Html;
use yii\helpers\Json;
use yii\helpers\Url;

/**
 * Поле адреса: строка быстрого ввода, каскад и карта на одной форме.
 *
 * Пример:
 *
 *     <?= \vyiiw\geo\Widget\GeoAddressInput::widget([
 *         'model' => $model,
 *         'attribute' => 'address',
 *         'namePrefix' => 'Item',       // имена полей: Item[country_id] и т. д.
 *         'map' => true,
 *         'showMap' => true,
 *     ]) ?>
 *
 * Что кладёт в форму:
 *  - `{prefix}[country_id]`, `[region_id]`, `[city_id]`, `[street_id]`,
 *    `[house_id]` — обычные выпадающие списки, которые работают и без JS;
 *  - `{prefix}[latitude]`, `[longitude]` — скрытые поля с координатами;
 *  - `{prefix}[address]` — строка адреса, если задан `attribute`.
 *
 * Старый виджет каталога (`directory-shell`) в этом же месте дёргал
 * `/maps/country-list`, `/maps/region-list` и `/maps/city-list` через
 * `$.ajax` на каждое изменение выпадающего списка и подгружал Leaflet
 * с CDN. Здесь: один файл JS и один CSS, никаких внешних библиотек,
 * а подсказки идут с собственного контроллера модуля.
 */
class GeoAddressInput extends Widget
{
    /**
     * @var \yii\db\BaseActiveRecord|null модель формы
     */
    public $model;

    /**
     * Имя префикса полей.
     *
     * Если не задано — берётся имя формы модели, иначе `geo`.
     *
     * @var string|null
     */
    public $namePrefix;

    /**
     * Атрибут модели, в который пишется строка адреса.
     *
     * @var string|null
     */
    public $attribute = 'address';

    /**
     * Показывать карту.
     *
     * @var bool
     */
    public $showMap = true;

    /**
     * Как расположить карту относительно полей.
     *
     *  - `side`    — карта второй колонкой справа (по умолчанию: виджет
     *                на всю ширину контента);
     *  - `stacked` — карта отдельной строкой над полями. Нужно, когда
     *                виджет стоит внутри narrow-колонки админки и вторая
     *                колонка налезала бы на селекты.
     *
     * @var string
     */
    public $mapLayout = 'side';

    /**
     * Адрес глубокого поиска (кнопка-лупа).
     *
     * Пусто — берётся штатный `/geo/suggest/deep`. Странице админки не
     * нужно ничего указывать: виджет сам знает, куда идти.
     *
     * @var string|null
     */
    public $searchUrl;

    /**
     * Запоминать положение карты между заходами.
     *
     * Взято из старого `kilyakus/widget-maps`: там центр и зум писались в
     * куки `_gmP`/`_gmZ`, и карта открывалась там, где её оставили. Здесь
     * то же самое, но имена свои (`_geoMapP`, `_geoMapZ`) и запись только
     * при действиях пользователя.
     *
     * @var bool
     */
    public $rememberMapView = false;

    /**
     * Какие уровни показывать.
     *
     * @var string[]
     */
    public $levels = ['country', 'region', 'city', 'street', 'house'];

    /**
     * Подписи уровней. Пусто — берутся из моделей.
     *
     * @var array<string, string>
     */
    public $labels = [];

    /**
     * Начальные значения уровней, если модели нет.
     *
     * @var array<string, int|string|null>
     */
    public $values = [];

    /**
     * Загружать варианты каскада сразу при отрисовке.
     *
     * Если false — первый уровень заполнится по первому запросу, после
     * выбора страны. true удобнее, но делает больше запросов.
     *
     * @var bool
     */
    public $preloadOptions = true;

    /**
     * Настройки карты. `false` — карта выключена.
     *
     * @var array|bool
     */
    public $map = [
        'zoom' => 12,
        
    ];

    /**
     * Начальный центр карты, если координат нет.
     *
     * @var array{0: float, 1: float}
     */
    public $defaultCenter = [56.8389, 60.6057];

    /**
     * Каталог шаблонов виджета.
     *
     * `Widget::getViewPath()` ищет шаблон в `views` рядом с классом, а у
     * нас все шаблоны собраны в `resources/views`. Переопределяем метод,
     * а не свойство: шаблон ищется именно через него.
     *
     * @return string
     */
    public function getViewPath()
    {
        return dirname(__DIR__) . '/resources/views/widgets';
    }

    /**
     * {@inheritdoc}
     */
    public function init()
    {
        parent::init();

        if ($this->namePrefix === null) {
            $this->namePrefix = $this->model !== null && $this->model->formName() !== ''
                ? $this->model->formName()
                : 'geo';
        }
    }

    /**
     * {@inheritdoc}
     */
    public function run()
    {
        $module = Yii::$app->getModule('geo');
        $view = $this->getView();

        GeoAsset::register($view);

        $values = $this->resolveValues();
        $position = $this->resolvePosition();

        $config = [
            'suggestUrl' => Url::to(['/geo/suggest/index']),
            'resolveUrl' => Url::to(['/geo/suggest/resolve']),
            'nearbyUrl' => Url::to(['/geo/suggest/nearby']),
            'reverseUrl' => Url::to(['/geo/suggest/reverse']),
            'searchUrl' => $this->searchUrl !== null ? $this->searchUrl : Url::to(['/geo/suggest/deep']),
            'rememberMapView' => (bool) $this->rememberMapView,
            'minLength' => $module !== null ? (int) $module->minQueryLength : 2,
            'limit' => $module !== null ? (int) $module->suggestLimit : 20,
            'language' => $module !== null ? (string) $module->geocoderLanguage : 'ru',
            'map' => $this->showMap && $this->map !== false ? $this->normalizeMap() : false,
            'levels' => array_values($this->levels),
            'messages' => [
                'empty' => Yii::t('geo', 'Nothing found'),
                'loading' => Yii::t('geo', 'Searching…'),
                'deepLoading' => Yii::t('geo', 'Searching the database and OpenStreetMap…'),
                'deepEmptyNoOsm' => Yii::t('geo', 'Nothing in the database. The deep search is off: the geocoder is not configured.'),
                'error' => Yii::t('geo', 'Request failed'),
                'locate' => Yii::t('geo', 'Detect my location'),
                'clear' => Yii::t('geo', 'Clear'),
                'sourceLocal' => Yii::t('geo', 'database'),
                'sourceOsm' => Yii::t('geo', 'OSM'),
            ],
            // значения для шаблона — не уходят в JS-конфиг
            '_label' => $this->resolveLabel($values),
            '_labelName' => $this->namePrefix . '[address]',
            '_latName' => $this->namePrefix . '[latitude]',
            '_lngName' => $this->namePrefix . '[longitude]',
        ];

        return $this->render('geo-address-input', [
            'config' => $config,
            'fields' => $this->buildFields(),
            'values' => $values,
            'position' => $position,
            'showMap' => $config['map'] !== false,
            'mapLayout' => $this->mapLayout === 'stacked' ? 'stacked' : 'side',
        ]);
    }

    /**
     * Строка адреса для поля быстрого ввода при отрисовке.
     *
     * @param array $values
     *
     * @return string
     */
    protected function resolveLabel(array $values)
    {
        if ($this->model !== null && $this->attribute !== null && $this->model->hasAttribute($this->attribute)) {
            $value = trim((string) $this->model->getAttribute($this->attribute));

            if ($value !== '') {
                return $value;
            }
        }

        $names = [];

        foreach (['country', 'region', 'city', 'street', 'house'] as $level) {
            if (empty($values[$level])) {
                continue;
            }

            $model = $this->modelFor($level, $values[$level]);

            if ($model === null) {
                continue;
            }

            $names[] = $level === 'house' ? $model->fullName : $model->getDisplayName();
        }

        return implode(', ', $names);
    }

    /**
     * Настройки карты с центром по умолчанию.
     *
     * @return array
     */
    protected function normalizeMap()
    {
        $map = is_array($this->map) ? $this->map : [];

        $map['tileUrl'] = ArrayHelper::getValue($map, 'tileUrl', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png');
        $map['zoom'] = (int) ArrayHelper::getValue($map, 'zoom', 12);

        if (!isset($map['center'])) {
            $position = $this->resolvePosition();

            if ($position !== null) {
                $map['center'] = [(float) $position[0], (float) $position[1]];
            } else {
                // город по умолчанию: первый активный, если он есть
                $city = City::find()->active()->andWhere(['not', ['latitude' => null]])->ordered()->one();

                $map['center'] = $city !== null
                    ? [(float) $city->latitude, (float) $city->longitude]
                    : $this->defaultCenter;
            }
        }

        return $map;
    }

    /**
     * Значения уровней.
     *
     * @return array<string, int|string|null>
     */
    protected function resolveValues()
    {
        $values = [];

        foreach ($this->levels as $level) {
            $attribute = $level . '_id';

            if ($this->values !== [] && array_key_exists($attribute, $this->values)) {
                $values[$level] = $this->values[$attribute];
                continue;
            }

            if ($this->model !== null && $this->model->hasAttribute($attribute)) {
                $values[$level] = $this->model->getAttribute($attribute);
                continue;
            }

            $values[$level] = null;
        }

        return $values;
    }

    /**
     * Координаты для карты: из модели, из `values` или никакие.
     *
     * @return array{0: string, 1: string}|null
     */
    protected function resolvePosition()
    {
        $latitude = null;
        $longitude = null;

        if ($this->model !== null) {
            if ($this->model->hasAttribute('latitude')) {
                $latitude = $this->model->getAttribute('latitude');
            }
            if ($this->model->hasAttribute('longitude')) {
                $longitude = $this->model->getAttribute('longitude');
            }
        }

        if ($latitude === null && array_key_exists('latitude', $this->values)) {
            $latitude = $this->values['latitude'];
        }

        if ($longitude === null && array_key_exists('longitude', $this->values)) {
            $longitude = $this->values['longitude'];
        }

        // если точки нет, но дом выбран — берём координаты дома
        if ($latitude === null && !empty($this->values['house_id'])) {
            $house = House::findOne($this->values['house_id']);

            if ($house !== null && $house->latitude !== null) {
                $latitude = $house->latitude;
                $longitude = $house->longitude;
            }
        }

        if ($latitude === null || $longitude === null || $latitude === '' || $longitude === '') {
            return null;
        }

        return [(string) $latitude, (string) $longitude];
    }

    /**
     * Описание полей каскада: подпись, список вариантов, имя поля.
     *
     * @return array<string, array>
     */
    protected function buildFields()
    {
        $labels = array_merge([
            'country' => Yii::t('geo', 'Country'),
            'region' => Yii::t('geo', 'Region'),
            'city' => Yii::t('geo', 'City'),
            'street' => Yii::t('geo', 'Street'),
            'house' => Yii::t('geo', 'House'),
        ], $this->labels);

        $values = $this->resolveValues();
        $fields = [];

        foreach ($this->levels as $level) {
            $name = $this->namePrefix . '[' . $level . '_id]';
            $value = $values[$level];

            if ($this->preloadOptions) {
                $options = $this->optionsFor($level, $values);
            } else {
                $options = [];

                if ($value) {
                    $model = $this->modelFor($level, $value);

                    if ($model !== null) {
                        $options[] = [
                            'id' => (int) $model->getPrimaryKey(),
                            'text' => $this->optionLabel($level, $model),
                            'latitude' => isset($model->latitude) && $model->latitude !== null ? (float) $model->latitude : null,
                            'longitude' => isset($model->longitude) && $model->longitude !== null ? (float) $model->longitude : null,
                        ];
                    }
                }
            }

            $fields[$level] = [
                'name' => $name,
                'label' => $labels[$level],
                'options' => $options,
                'value' => $value,
                'disabled' => !$this->isEnabled($level, $values),
            ];
        }

        return $fields;
    }

    /**
     * Доступен ли уровень при текущем выборе вышестоящих.
     *
     * Уровень без родителя показывается всегда: пользователь может
     * начать выбор не со страны, а сразу с города.
     *
     * @param string $level
     * @param array  $values
     *
     * @return bool
     */
    protected function isEnabled($level, array $values)
    {
        switch ($level) {
            case 'region':
                return true;
            case 'city':
                return true;
            case 'street':
                return !empty($values['city']);
            case 'house':
                return !empty($values['street']);
            default:
                return true;
        }
    }

    /**
     * Варианты для выпадающего списка.
     *
     * @param string $level
     * @param array  $values
     *
     * @return array<int, string>
     */
    /**
     * Варианты уровней вместе с координатами.
     *
     * Раньше отдавались только id → подпись, и виджет не знал, куда
     * двигать карту при смене селекта. Теперь каждый вариант несёт
     * `latitude`/`longitude`, если они есть у записи: JS кладёт их в
     * `data-lat`/`data-lng`, и карта едет без лишнего запроса.
     *
     * @param string $level
     * @param array  $values
     *
     * @return array<int, array{id:int, text:string, latitude:float|null, longitude:float|null}>
     */
    protected function optionsFor($level, array $values)
    {
        $models = $this->modelsFor($level, $values);
        $options = [];

        foreach ($models as $model) {
            $options[] = [
                'id' => (int) $model->getPrimaryKey(),
                'text' => $this->optionLabel($level, $model),
                'latitude' => isset($model->latitude) && $model->latitude !== null ? (float) $model->latitude : null,
                'longitude' => isset($model->longitude) && $model->longitude !== null ? (float) $model->longitude : null,
            ];
        }

        return $options;
    }

    /**
     * Записи для уровня — запросы, как раньше в optionsFor().
     *
     * @param string $level
     * @param array  $values
     *
     * @return \yii\db\ActiveRecord[]
     */
    protected function modelsFor($level, array $values)
    {
        switch ($level) {
            case 'country':
                return Country::find()->active()->ordered()->all();

            case 'region':
                $query = Region::find()->active()->ordered();
                if (!empty($values['country'])) {
                    $query->whereCountry($values['country']);
                }

                return $query->all();

            case 'city':
                $query = City::find()->active()->roots()->ordered();
                if (!empty($values['region'])) {
                    $query->whereRegion($values['region']);
                } elseif (!empty($values['country'])) {
                    $query->whereCountry($values['country']);
                }

                return $query->all();

            case 'street':
                if (empty($values['city'])) {
                    return [];
                }

                return Street::find()->active()->whereCity($values['city'])->ordered()->all();

            case 'house':
                if (empty($values['street'])) {
                    return [];
                }

                return House::find()->active()->whereStreet($values['street'])->orderBy(['number' => SORT_ASC])->all();
        }

        return [];
    }

    /**
     * Подпись варианта для уровня.
     *
     * @param string $level
     * @param \yii\db\ActiveRecord $model
     *
     * @return string
     */
    protected function optionLabel($level, $model)
    {
        return $level === 'house' ? (string) $model->fullName : (string) $model->getDisplayName();
    }

    /**
     * @param string $level
     * @param mixed  $id
     *
     * @return \vyiiw\geo\Model\GeoModel|null
     */
    protected function modelFor($level, $id)
    {
        $map = [
            'country' => Country::class,
            'region' => Region::class,
            'city' => City::class,
            'street' => Street::class,
            'house' => House::class,
        ];

        if (!isset($map[$level])) {
            return null;
        }

        $class = $map[$level];

        return $class::findOne($id);
    }
}
