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
     * @var array<int, array<string, mixed>> точки поверх карты
     *
     * Формат одной точки:
     *
     *     [
     *         'lat' => 55.75, 'lng' => 37.61,
     *         'label' => 'Россия',           // подсказка
     *         'flag' => 'RU',                // ISO-код: рисуем флаг
     *         'url' => '/admin/geo/countries/191', // клик
     *         'meta' => [                    // карточка, раскрываемая кликом
     *             'RU' => 'ISO code',
     *             'Europe' => 'Continent',
     *         ],
     *     ]
     *
     * Нужны на карточке континента: рамка показывает материк целиком, а
     * где именно какая страна — видно только по точкам. Флагзик в
     * маркере узнаётся быстрее подписи, поэтому `flag` важнее `label`.
     *
     * `meta` — пары «значение => подпись» для карточки, которая
     * раскрывается кликом по метке: флаг слева, название и справочные
     * данные справа. Порядок пар сохраняется. Пусто — карточки нет, метка
     * ведёт на `url`, как раньше.
     *
     * Пустой массив — карта без точек (формы стран, регионов, городов).
     */
    public $markers = [];

    /**
     * @var bool раскрывать карточку по клику на метку
     *
     * Если у метки есть `meta`, клик по ней не уводит со страницы, а
     * раскрывает рядом панель: флаг слева, название и справочные данные
     * справа. Ссылка на карточку записи остаётся внутри панели — переход
     * никуда не пропал, просто перестал быть единственным действием.
     *
     * Так удобнее на карточке континента: администратор смотрит «где
     * какая страна», щёлкает метку и сразу видит код, континент, валюту
     * и число регионов, не уходя со страницы и не теряя кадр карты.
     */
    public $expandable = true;

    /**
     * @var bool инлайнить флаги в маркерах
     *
     * У континента их до 58, и каждый флаг — около 6 КБ: инлайн даёт
     * лишние 350 КБ HTML. Поэтому по умолчанию — ссылкой на
     * `/geo/flag/{code}`, браузер кеширует на месяц.
     */
    public $inlineMarkerFlags = false;

    /**
     * @var int радиус группировки меток, экранные пиксели
     *
     * 0 — не группировать. Радиус в пикселях, а не в градусах: метки
     * одного размера, и «слиплись» — свойство экрана. При приближении
     * группы распадаются сами, отдельного порога «отключать на зуме N»
     * не нужно.
     */
    public $clusterRadius = 44;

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

        $markers = $this->prepareMarkers();

        $this->registerAssets($center, $bounds, $marker, $markers);

        return $this->renderCanvas($bounds, $marker);
    }

    /**
     * Точки для карты: координаты, подпись, флаг, ссылка.
     *
     * Всё, что нужно скрипту, готовится здесь: DOM-элементы маркеров тоже
     * собираются на сервере (см. [[renderCanvas]]) — так подсказка и
     * флаг работают без JS, а скрипту остаётся только расставить готовые
     * узлы по координатам.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function prepareMarkers()
    {
        $markers = [];

        foreach ($this->markers as $marker) {
            if (!isset($marker['lat'], $marker['lng'])) {
                continue;
            }

            if (!is_numeric($marker['lat']) || !is_numeric($marker['lng'])) {
                continue;
            }

            $meta = [];

            if (isset($marker['meta']) && is_array($marker['meta'])) {
                foreach ($marker['meta'] as $value => $label) {
                    $value = trim((string) $value);

                    if ($value === '' || $value === '—') {
                        continue;
                    }

                    $meta[] = ['value' => $value, 'label' => (string) $label];
                }
            }

            $markers[] = [
                'lat' => (float) $marker['lat'],
                'lng' => (float) $marker['lng'],
                'label' => isset($marker['label']) ? (string) $marker['label'] : '',
                'flag' => isset($marker['flag']) ? (string) $marker['flag'] : '',
                'url' => isset($marker['url']) ? (string) $marker['url'] : '',
                'meta' => $meta,
            ];
        }

        return $markers;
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

        $map = Html::tag('div', $this->renderMarkers(), [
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
     * Разметка точек: «капля» с флагом внутри, подсказка, ссылка.
     *
     * Остриё капли рисуется CSS-треугольником (`::after`), а координата
     * ставится на само остриё — поэтому метка не закрывает точку, к
     * которой относится.
     *
     * Маркеры собираются на сервере, а не скриптом: флаг — это `<img>`
     * на `/geo/flag/{code}`, браузер кеширует его на месяц, и без JS
     * точки всё равно видны. Скрипт только ставит каждый готовый узел в
     * нужную точку кадра и поднимает z-index по широте: нижние маркеры
     * поверх верхних, как на настоящей карте.
     *
     * @return string
     */
    protected function renderMarkers()
    {
        if ($this->markers === []) {
            return '';
        }

        $layer = Html::beginTag('div', ['class' => 'geo-map-pins']);

        foreach ($this->prepareMarkers() as $marker) {
            $label = $marker['label'];

            // флаг — ссылкой: инлайн 58 флагов дал бы сотни килобайт HTML
            $flag = '';

            if ($marker['flag'] !== '' && preg_match('/^[A-Za-z]{2}$/', $marker['flag'])) {
                /*
                 * Квадратный набор, а не горизонтальный. Метка круглая:
                 * обрезать 4:3 в круг — терять края у каждого флага
                 * по-своему — у России белую полосу, у Японии поля, у
                 * США звёзды. В наборе 1x1 флаг уже нарисован под
                 * квадрат, и в круге он стоит ровно.
                 *
                 * Размеры — только в CSS: атрибуты width/height
                 * заставили бы браузер отрисовать флаг до загрузки
                 * стилей.
                 */
                $flag = Html::img(Flag::url($marker['flag'], Flag::SHAPE_SQUARE), [
                    'class' => 'geo-map-pin-flag',
                    'alt' => '',
                    'loading' => 'lazy',
                ]);
            }

            $body = Html::tag('span', $flag, ['class' => 'geo-map-pin-body']);

            /*
             * Два режима метки.
             *
             *  - **карточка есть** (`meta`, `expandable`): тело метки —
             *    кнопка. Клик раскрывает панель рядом, страница не
             *    меняется. Ссылка на карточку записи лежит внутри панели —
             *    переход остался, но перестал быть единственным
             *    действием клика;
             *  - **карточки нет**: тело — ссылка, как раньше.
             *
             * Кнопка, а не ссылка: `<a>` без `href` не получает клик с
             * клавиатуры, а `<a href="#">` с `preventDefault` ломает
             * «открыть в новой вкладке». Кнопка семантически честнее —
             * она раскрывает панель, а не переходит.
             */
            $hasCard = $this->expandable && $marker['meta'] !== [];

            if ($hasCard) {
                /*
                 * Раскрытая метка — не отдельная всплывашка рядом, а тот же
                 * маркер, который раздвинулся: круглый флаг остаётся
                 * слева, к нему добавляется название с кодом, ниже —
                 * справочные строки и ссылка на карточку.
                 *
                 * Поэтому флаг здесь один, а не два. Раньше в теле метки
                 * был флаг 1x1, а в панели — второй, 4:3: два разных
                 * изображения одной страны в одной сущности.
                 */
                $heading = Html::tag('span', implode('', [
                    Html::tag('span', Html::encode($label), ['class' => 'geo-map-pin-name']),
                    $marker['flag'] !== ''
                        ? Html::tag('span', Html::encode($marker['flag']), ['class' => 'geo-map-pin-code'])
                        : '',
                ]), ['class' => 'geo-map-pin-heading']);

                $rows = '';

                foreach ($marker['meta'] as $item) {
                    $rows .= Html::tag('div', implode('', [
                        Html::tag('dt', Html::encode($item['label']), ['class' => 'geo-map-pin-card-label']),
                        Html::tag('dd', Html::encode($item['value']), ['class' => 'geo-map-pin-card-value']),
                    ]), ['class' => 'geo-map-pin-card-row']);
                }

                $open = $marker['url'] !== ''
                    ? Html::a(
                        Yii::t('geo', 'Open the country card'),
                        $marker['url'],
                        ['class' => 'geo-map-pin-card-open', 'data-pjax' => '0']
                    )
                    : '';

                /*
                 * Одна белая поверхность, а не две.
                 *
                 * Раньше заливка, тень и скругление были у КАЖДОГО из
                 * двух узлов: у кнопки-пилюли с флагом и у отдельного
                 * `div` с содержимым под ней. В раскрытом виде это
                 * читалось как два блока — «шапка» и приклеенный к ней
                 * прямоугольник, с швом посередине. Хуже того, карточка
                 * гасла отдельно от шапки, и на кадре раскрытия шов
                 * был особенно виден.
                 *
                 * Теперь белая фигура одна — обёртка `geo-map-pin-face`.
                 * Она держит заливку, тень, скругление и маску, и она
                 * же растёт: круг 34×34 → прямоугольник на всю карточку,
                 * скругление 50% → 10px, одним переходом. Кнопка и
                 * содержимое внутри прозрачные — они только содержимое
                 * одной поверхности, и шву взяться неоткуда.
                 *
                 * Ссылка «Открыть карточку» живёт внутри содержимого,
                 * а не внутри кнопки: интерактивный элемент внутри
                 * `<button>` — невалидный HTML, и браузер вынес бы
                 * ссылку из кнопки сам.
                 */
                $content = Html::tag('div', implode('', [
                    Html::button($body . $heading, [
                        'type' => 'button',
                        'class' => 'geo-map-pin-toggle',
                        'title' => $label,
                        'aria-expanded' => 'false',
                        'data-role' => 'geo-map-pin-toggle',
                    ]),
                    Html::tag('div', implode('', [
                        Html::tag('dl', $rows, ['class' => 'geo-map-pin-card-meta']),
                        $open,
                    ]), [
                        'class' => 'geo-map-pin-card',
                        'data-role' => 'geo-map-pin-card',
                    ]),
                ]), ['class' => 'geo-map-pin-face', 'data-role' => 'geo-map-pin-face']);
            } else {
                $content = $body;

                if ($marker['url'] !== '') {
                    $content = Html::a($content, $marker['url'], [
                        'class' => 'geo-map-pin-link',
                        'title' => $label,
                        // ссылка ведёт на страницу страны: Pjax-перехода
                        // здесь нет, а карта грузится обычным запросом
                        'data-pjax' => '0',
                    ]);
                }
            }

            $layer .= Html::tag('div', $content, [
                'class' => 'geo-map-pin',
                'data-lat' => $marker['lat'],
                'data-lng' => $marker['lng'],
                'title' => $hasCard ? $label : '',
            ]);
        }

        $layer .= Html::endTag('div');

        return $layer;
    }

    /**
     * Подключить разметку и данные для скрипта.
     *
     * @param array      $center
     * @param array|null $bounds
     * @param array|null $marker
     * @param array      $markers
     *
     * @return void
     */
    protected function registerAssets($center, $bounds, $marker, array $markers = [])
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
            // радиус и подписи групп: словарь подписей — здесь, чтобы
            // модуль не тянул i18n в JS
            'clusterRadius' => (int) $this->clusterRadius,
            'labels' => [
                'cluster' => Yii::t('geo', '{n} on this spot — click to zoom in'),
            ],
            // точки уже в разметке: скрипту нужны только их координаты,
            // в том же порядке
            'pins' => $markers !== [] ? array_map(function ($item) {
                return [$item['lat'], $item['lng']];
            }, $markers) : [],
        ];

        $view->registerJs(
            'window.geoFormMaps=window.geoFormMaps||[];window.geoFormMaps.push(' . Json::htmlEncode($data) . ');',
            \yii\web\View::POS_END,
            'geo-form-map-' . $this->id
        );
    }
}
