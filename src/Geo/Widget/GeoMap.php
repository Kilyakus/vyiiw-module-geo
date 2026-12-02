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

use vyiiw\geo\Helper\Flag;
use Yii;
use yii\base\Widget;
use yii\helpers\Html;
use yii\helpers\Json;
use yii\helpers\Url;

/**
 * Карта для формы редактирования записи справочника.
 *
 * Показывает объект целиком — континент, страну, регион, город, улицу или
 * дом — и позволяет поправить точку перетаскиванием маркера.
 *
 * ---------------------------------------------------------------------------
 * Что значит «целиком»
 * ---------------------------------------------------------------------------
 * Для формы страны мало поставить маркер в координаты: если открыть
 * «Африку», маркер окажется в одной точке, а весь материк — за кадром.
 * Поэтому виджет берёт **рамку** объекта и подгоняет под неё кадр:
 *
 *   - континент — приблизительные границы из [[\vyiiw\geo\Data\Continents::bounds()]];
 *   - страна, регион, город — `boundingbox` из OpenStreetMap, полученный
 *     по названию и коду (кэшируется в `geo_map_bounds`);
 *   - нет рамки из OSM — считаем по координатам вложенных записей;
 *   - нет и их — маркер и крупный зум.
 *
 * ---------------------------------------------------------------------------
 * Почему свой движок
 * ---------------------------------------------------------------------------
 * Карта виджета адреса (`geo-address-input.js`) уже рисует тайлы вручную:
 * проекция Меркатора, перетаскивание, зум, маркер. Здесь тот же подход —
 * ноль внешних библиотек, работает без CDN и без интернета у посетителя
 * (тайлы, разумеется, требуют сети, но код — нет).
 *
 * Пример:
 *
 *     <?= \vyiiw\geo\Widget\GeoMap::widget([
 *         'model' => $model,
 *         'level' => 'country',
 *         'editable' => false,
 *     ]) ?>
 */
class GeoMap extends Widget
{
    /**
     * @var \yii\db\ActiveRecord|null запись, которую показываем
     */
    public $model;

    /**
     * @var string уровень: `continent`, `country`, `region`, `city`,
     *             `street`, `house`
     */
    public $level = 'country';

    /**
     * @var bool показывать ли поля координат под картой
     *
     * Для дома они уже есть в форме (`house-latitude`), и второй такой
     * же input с тем же именем — дубль в POST: браузер отправит оба, а
     * `populate()` возьмёт последний. Поэтому дом передаёт `false`, а
     * карта правит существующие поля формы.
     */
    public $showInputs = true;

    /**
     * @var string|null id существующих полей координат в форме
     *
     * Если заданы, карта пишет в них, а не создаёт свои. Пусто —
     * виджет рисует свои поля (см. [[showInputs]]).
     */
    public $latitudeInputId;
    public $longitudeInputId;

    /**
     * @var bool можно ли двигать маркер и писать координаты
     *
     * Выключено по умолчанию: у страны, региона, города и улицы
     * координаты приходят из OSM, и ручная правка создаёт расхождение с
     * сервисом — при следующем импорте запись ищется по названию, а
     * координаты уже не совпадают с реальными. Дом — исключение: его
     * точка и есть предмет ручной правки.
     */
    public $editable = false;

    /**
     * @var array|null готовая рамка `[юг, запад, север, восток]`
     *
     * Передаётся, когда вызывающий уже знает границы (например, карточка
     * континента). Если `null`, виджет спросит у [[bounds()]].
     */
    public $bounds;

    /**
     * @var int высота карты, пиксели
     *
     * 460 — компромисс: при кадре 900×460 объект вписывается по высоте,
     * и Африка занимает около 300 px, а не 220. Ниже 400 карта выглядит
     * полоской, выше 520 занимает весь экран формы.
     */
    public $height = 460;

    /**
     * @var string идентификатор контейнера
     */
    public $id;

    /**
     * @var string класс-обёртка
     */
    public $options = ['class' => 'geo-map-form'];

    /**
     * {@inheritdoc}
     */
    public function init()
    {
        parent::init();

        if ($this->id === null) {
            $this->id = $this->getId();
        }
    }

    /**
     * {@inheritdoc}
     */
    public function run()
    {
        $center = $this->center();
        $bounds = $this->bounds !== null ? $this->bounds : $this->resolveBounds();

        // маркер показываем, только если есть координаты записи; рамка
        // материка без координат маркер не ставит — иначе точка в океане
        $marker = $this->marker();

        $this->registerAssets($center, $bounds, $marker);

        return $this->renderCanvas($bounds, $marker);
    }

    /**
     * Координаты записи.
     *
     * @return array{0: float, 1: float}|null
     */
    protected function marker()
    {
        if ($this->model === null) {
            return null;
        }

        $latitude = $this->attributeOf('latitude');
        $longitude = $this->attributeOf('longitude');

        if ($latitude === null || $longitude === null || !is_numeric($latitude) || !is_numeric($longitude)) {
            return null;
        }

        return [(float) $latitude, (float) $longitude];
    }

    /**
     * Центр кадра по умолчанию, если границ нет.
     *
     * @return array{0: float, 1: float}
     */
    protected function center()
    {
        $marker = $this->marker();

        if ($marker !== null) {
            return $marker;
        }

        return [20.0, 0.0];
    }

    /**
     * Атрибут модели, если он есть.
     *
     * @param string $name
     *
     * @return mixed
     */
    protected function attributeOf($name)
    {
        if ($this->model === null || !$this->model->hasAttribute($name)) {
            return null;
        }

        return $this->model->getAttribute($name);
    }

    /**
     * Рамка объекта `[юг, запад, север, восток]`.
     *
     * @return array{0: float, 1: float, 2: float, 3: float}|null
     */
    protected function resolveBounds()
    {
        $bounds = \vyiiw\geo\Service\MapBounds::forRecord($this->level, $this->model);

        return $bounds;
    }

    /**
     * Разметка: контейнер карты и (для редактируемых) поля координат.
     *
     * @param array|null $bounds
     * @param array|null $marker
     *
     * @return string
     */
    protected function renderCanvas($bounds, $marker)
    {
        $height = (int) $this->height;

        $map = Html::tag('div', '', [
            'id' => $this->id . '-canvas',
            'class' => 'geo-map rounded border',
            'style' => "height:{$height}px",
            'data-role' => 'geo-form-map',
        ]);

        $hint = '';

        if ($bounds !== null) {
            $hint = Html::tag(
                'div',
                Yii::t('geo', 'The map fits the whole object within its borders.'),
                ['class' => 'form-text']
            );
        }

        $controls = '';

        if ($this->editable && $this->showInputs && $this->latitudeInputId === null) {
            $prefix = $this->model !== null ? $this->model->formName() : 'Geo';

            $latitude = $marker !== null ? $marker[0] : '';
            $longitude = $marker !== null ? $marker[1] : '';

            $controls = Html::tag('div', implode('', [
                Html::tag('div', Html::textInput(
                    $prefix . '[latitude]',
                    $latitude,
                    [
                        'class' => 'form-control',
                        'id' => $this->id . '-latitude',
                        'step' => 'any',
                        'data-role' => 'geo-map-latitude',
                    ]
                ), ['class' => 'col-auto']),
                Html::tag('div', Html::textInput(
                    $prefix . '[longitude]',
                    $longitude,
                    [
                        'class' => 'form-control',
                        'id' => $this->id . '-longitude',
                        'step' => 'any',
                        'data-role' => 'geo-map-longitude',
                    ]
                ), ['class' => 'col-auto']),
                Html::tag('div', Html::button(
                    Yii::t('geo', 'Clear point'),
                    ['class' => 'btn btn-outline-secondary', 'type' => 'button', 'data-role' => 'geo-map-clear']
                ), ['class' => 'col-auto']),
                Html::tag('div', Yii::t('geo', 'Drag the marker or click the map to set the point.'), [
                    'class' => 'col form-text mb-0 align-self-center',
                ]),
            ]), ['class' => 'row g-2 align-items-center mt-2']);
        }

        return Html::tag('div', $map . $hint . $controls, $this->options);
    }

    /**
     * Подключить разметку и данные для скрипта.
     *
     * @param array      $center
     * @param array|null $bounds
     * @param array|null $marker
     *
     * @return void
     */
    protected function registerAssets($center, $bounds, $marker)
    {
        $view = $this->getView();

        // CSS модуля — обычным бандлом; JS карты — точечно, потому что
        // он нужен только формам, а не спискам
        GeoAsset::register($view);

        $view->registerJsFile(Url::to(['/geo/asset/map']), [
            'position' => \yii\web\View::POS_END,
        ]);

        $data = [
            'canvas' => $this->id . '-canvas',
            'center' => $center,
            'bounds' => $bounds,
            'marker' => $marker,
            'editable' => (bool) $this->editable,
            // карта пишет в существующие поля формы, если их дали,
            // иначе — в свои
            'latitude' => $this->latitudeInputId !== null ? $this->latitudeInputId : $this->id . '-latitude',
            'longitude' => $this->longitudeInputId !== null ? $this->longitudeInputId : $this->id . '-longitude',
            'zoom' => $bounds !== null ? null : ($marker !== null ? 13 : 4),
        ];

        $view->registerJs(
            'window.geoFormMaps=window.geoFormMaps||[];window.geoFormMaps.push(' . Json::htmlEncode($data) . ');',
            \yii\web\View::POS_END,
            'geo-form-map-' . $this->id
        );
    }
}
