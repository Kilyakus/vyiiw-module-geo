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

// side: карта второй колонкой справа. stacked: карта отдельной строкой
// (нужно, когда виджет стоит в узкой колонке админки).
$sideBySide = $hasMap && ($mapLayout ?? 'side') === 'side';
$mapStyle = ['height' => (int) ($config['map']['height'] ?? 300) . 'px'];
?>
<div class="<?= $sideBySide ? 'row g-3' : '' ?> geo-address" data-geo-address-input
     data-config="<?= Html::encode(Json::encode($config)) ?>"
    <?= $position !== null ? ' data-position="' . Html::encode($position[0] . ',' . $position[1]) . '"' : '' ?>>

    <div class="<?= $sideBySide ? 'col-12 col-lg-7' : '' ?>">

        <?php /* ---------- строка быстрого ввода ---------- */ ?>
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

        <?php /* ---------- каскад уровней ---------- */ ?>
        <div class="row g-2 geo-cascade" data-role="cascade">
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
                <div class="col-12 col-sm-6" data-role="field" data-level="<?= Html::encode($level) ?>">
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

        <?php /* ---------- координаты ---------- */ ?>
        <div class="d-flex flex-wrap align-items-center gap-2 mt-2 small text-body-secondary"
            <?= $position === null ? 'hidden' : '' ?>>
            <?= Html::tag('code', Html::encode($position !== null ? $position[0] . ', ' . $position[1] : ''), [
                'data-role' => 'position-label',
            ]) ?>
            <span data-role="position-hint"></span>
        </div>

        <?= Html::hiddenInput($config['_latName'] ?? 'latitude', $position !== null ? $position[0] : '', [
            'data-role' => 'latitude',
        ]) ?>
        <?= Html::hiddenInput($config['_lngName'] ?? 'longitude', $position !== null ? $position[1] : '', [
            'data-role' => 'longitude',
        ]) ?>
    </div>

    <?php if ($hasMap): ?>
        <div class="<?= $sideBySide ? 'col-12 col-lg-5' : '' ?>">
            <div class="geo-map border rounded" data-role="map" style="<?= Html::encode('height:' . $mapStyle['height']) ?>"></div>
        </div>
    <?php endif; ?>
</div>
