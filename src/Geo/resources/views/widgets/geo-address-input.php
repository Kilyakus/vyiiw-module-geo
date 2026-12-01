<?php

/*
 * Шаблон виджета ввода адреса.
 *
 * Разметка на чистом Bootstrap 5: поля, кнопки, сетка — штатные классы.
 * Свои классы остались только там, где Bootstrap ничего похожего не даёт:
 *  - .geo-map  — контейнер карты, внутри рисуются тайлы и маркер;
 *  - .geo-quick — обёртка строки поиска, к ней позиционируется список
 *    подсказок (position: relative + absolute).
 *
 * Расположение — как в макете администратора:
 *
 *   [ Address ..................................................... ]
 *   [ подсказка к полю                                          ]
 *   [ 56.8389, 60.6057  Екатеринбург ]   [                        ]
 *   [ Country                        ]   [                        ]
 *   [ Region                         ]   [        карта          ]
 *   [ City                           ]   [                        ]
 *   [ Street                         ]   [                        ]
 *   [ House                          ]   [                        ]
 *
 * Строка адреса занимает всю ширину, под ней слева идут координаты и
 * каскад в одну колонку, справа — карта на всю высоту этих полей.
 *
 * Все поля строятся через Html::*, никаких собственных стилей у форм.
 *
 * @var yii\web\View $this
 * @var array $config
 * @var array $fields
 * @var array $values
 * @var array|null $position
 * @var bool $showMap
 * @var string $mapLayout  side | stacked
 */

use yii\bootstrap5\BootstrapIconAsset as Icon;
use yii\helpers\Html;
use yii\helpers\Json;

Icon::register($this);

$id = 'geo-address-' . substr(md5(uniqid('', true)), 0, 8);
$hasMap = $showMap && isset($config['map']) && $config['map'] !== false;

// side: карта справа от каскада, на всю высоту полей. stacked: карта
// отдельной строкой под полями (нужно, когда виджет стоит в узкой
// колонке админки и вторая колонка налезала бы на селекты).
$sideBySide = $hasMap && ($mapLayout ?? 'side') === 'side';

// минимум для карты: поля слева занимают около 400 px, слот сверху —
// ещё ~150. Меньше 260 карта становится нечитаемой.
$mapHeight = max(260, (int) ($config['map']['height'] ?? 300));

// В режиме side высота карты задаётся растяжкой колонки (см. ниже),
// здесь — только запасная минимальная высота.
// в side карта тянется flex-grow, а это нижняя граница: со слотом
// сверху («What is here») карта не должна схлопнуться в полоску
$mapStyle = $sideBySide ? 'min-height:' . $mapHeight . 'px' : 'height:' . $mapHeight . 'px';
?>
<div class="geo-address" data-geo-address-input
     data-config="<?= Html::encode(Json::encode($config)) ?>"
    <?= $position !== null ? ' data-position="' . Html::encode($position[0] . ',' . $position[1]) . '"' : '' ?>>

    <?php /* ---------- строка быстрого ввода: во всю ширину ---------- */ ?>
    <div class="geo-quick" data-role="quick">
        <?= Html::label(Yii::t('geo', 'Address'), $id . '-quick', ['class' => 'form-label']) ?>
        <div class="input-group">
            <?= Html::textInput($config['_labelName'] ?? '', $config['_label'] ?? '', [
                'id' => $id . '-quick',
                'class' => 'form-control',
                'data-role' => 'quick-input',
                'autocomplete' => 'off',
                'spellcheck' => 'false',
                'placeholder' => Yii::t('geo', 'Start typing: city, street, house'),
                'aria-describedby' => $id . '-hint',
            ]) ?>
            <button type="button" class="btn btn-primary" data-role="deep"
                    title="<?= Html::encode(Yii::t('geo', 'Deep search: local database and OpenStreetMap')) ?>">
                <i class="bi bi-search" aria-hidden="true"></i>
                <span class="visually-hidden"><?= Yii::t('geo', 'Deep search') ?></span>
            </button>
            <button type="button" class="btn btn-outline-secondary" data-role="locate"
                    title="<?= Html::encode(Yii::t('geo', 'Detect my location')) ?>">
                <i class="bi bi-geo-alt" aria-hidden="true"></i>
                <span class="visually-hidden"><?= Yii::t('geo', 'Detect my location') ?></span>
            </button>
            <button type="button" class="btn btn-outline-secondary" data-role="clear"
                    title="<?= Html::encode(Yii::t('geo', 'Clear')) ?>">
                <i class="bi bi-x-lg" aria-hidden="true"></i>
                <span class="visually-hidden"><?= Yii::t('geo', 'Clear') ?></span>
            </button>
        </div>
        <div id="<?= $id ?>-hint" class="form-text">
            <?= Yii::t('geo', 'Start typing to search the local database. Press Enter or the search button for a deeper lookup in OpenStreetMap.') ?>
        </div>
    </div>

    <div class="row g-3 mt-0 align-items-stretch">

        <?php /* ---------- левая колонка: координаты и каскад ---------- */ ?>
        <div class="<?= $sideBySide ? 'col-12 col-lg-4' : 'col-12' ?>">

            <?php /* координаты — над Country, как в макете */ ?>
            <div class="d-flex flex-wrap align-items-center gap-2 small"
                <?= $position === null ? 'hidden' : '' ?>>
                <?= Html::tag('code', Html::encode($position !== null ? $position[0] . ', ' . $position[1] : ''), [
                    'data-role' => 'position-label',
                ]) ?>
                <span data-role="position-hint"></span>
            </div>

            <?php /* каскад уровней: одна колонка, поля друг под другом */ ?>
            <div class="geo-cascade" data-role="cascade">
                <?php foreach ($fields as $level => $field): ?>
                    <?php
                    // Варианты приходят списком [{id,text,latitude,longitude}].
                    // Html::dropDownList() массив в $items понимает как optgroup,
                    // поэтому подписи идут плоским списком, а data-атрибуты —
                    // через ключ 'options' (по значению).
                    $options = ['' => '—'];
                    $optionAttrs = [];
                    $selectedLabel = '';

                    foreach ($field['options'] as $option) {
                        $options[$option['id']] = $option['text'];

                        if ($option['latitude'] !== null) {
                            $optionAttrs[$option['id']]['data-lat'] = $option['latitude'];
                        }
                        if ($option['longitude'] !== null) {
                            $optionAttrs[$option['id']]['data-lng'] = $option['longitude'];
                        }

                        if ((string) $field['value'] === (string) $option['id']) {
                            $selectedLabel = $option['text'];
                        }
                    }
                    ?>
                    <div class="mb-2" data-role="field" data-level="<?= Html::encode($level) ?>">
                        <?= Html::label($field['label'], $id . '-' . $level, ['class' => 'form-label']) ?>
                        <?= Html::dropDownList($field['name'], $field['value'], $options, [
                            'id' => $id . '-' . $level,
                            'class' => 'form-select',
                            'data-level' => $level,
                            'disabled' => (bool) $field['disabled'],
                            'options' => $optionAttrs,
                        ]) ?>
                        <?php /* подпись выбранного элемента: JS склеивает из них строку адреса */ ?>
                        <span data-role="list" hidden><?= Html::encode($selectedLabel) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>

            <?= Html::hiddenInput($config['_latName'] ?? 'latitude', $position !== null ? $position[0] : '', [
                'data-role' => 'latitude',
            ]) ?>
            <?= Html::hiddenInput($config['_lngName'] ?? 'longitude', $position !== null ? $position[1] : '', [
                'data-role' => 'longitude',
            ]) ?>
        </div>

        <?php if ($hasMap): ?>
            <?php /* ---------- правая колонка: карта на всю высоту полей ---------- */ ?>
            <!-- position-relative обёртки + position-absolute карты: так она
                 занимает ровно высоту левой колонки, без вычислений в JS.
                 В макете карта заканчивается на уровне полей. -->
            <div class="<?= $sideBySide ? 'col-12 col-lg-8 d-flex flex-column' : 'col-12' ?>">
                <?php if ($sideBySide): ?>
                    <!-- карта занимает всю высоту колонки: её низ совпадает
                         с низом полей слева, flex-basis:0 не даёт контенту
                         карты распирать блок -->
                    <div class="geo-map border rounded flex-grow-1" style="flex-basis:0"
                         data-role="map"></div>
                <?php else: ?>
                    <div class="geo-map border rounded" data-role="map" style="<?= Html::encode($mapStyle) ?>"></div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
