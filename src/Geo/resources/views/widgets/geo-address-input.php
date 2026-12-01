<?php

/*
 * Шаблон виджета ввода адреса.
 *
 * @var yii\web\View $this
 * @var array $config
 * @var array $fields
 * @var array $values
 * @var array|null $position
 * @var bool $showMap
 */

use yii\helpers\Html;
use yii\helpers\Json;

$id = 'geo-address-' . substr(md5(uniqid('', true)), 0, 8);
$hasMap = $showMap && isset($config['map']) && $config['map'] !== false;

$wrapperOptions = [
    'id' => $id,
    'class' => 'geo-address'
        . ($hasMap ? ' geo-address--with-map' : '')
        . ($hasMap && ($mapLayout ?? 'side') === 'stacked' ? ' geo-address--stacked' : ''),
    'data' => [
        'geo-address-input' => true,
        'config' => Json::encode($config),
    ],
];

if ($position !== null) {
    $wrapperOptions['data-position'] = $position[0] . ',' . $position[1];
}

$icon = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s-7-5.6-7-11a7 7 0 1 1 14 0c0 5.4-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/></svg>';
$cross = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>';
?>
<div<?= Html::renderTagAttributes($wrapperOptions) ?>>

    <div class="geo-quick" data-role="quick">
        <label class="geo-quick-label" for="<?= Html::encode($id) ?>-quick">
            <?= Yii::t('geo', 'Address') ?>
        </label>
        <div class="geo-quick-row">
            <input
                type="text"
                id="<?= Html::encode($id) ?>-quick"
                class="geo-quick-input"
                data-role="quick-input"
                autocomplete="off"
                spellcheck="false"
                value="<?= Html::encode($config['_label'] ?? '') ?>"
                placeholder="<?= Html::encode(Yii::t('geo', 'Start typing: city, street, house')) ?>"
                aria-describedby="<?= Html::encode($id) ?>-hint"
            >
            <button type="button" class="geo-btn" data-role="locate" title="<?= Html::encode(Yii::t('geo', 'Detect my location')) ?>">
                <?= $icon ?>
                <?= Yii::t('geo', 'Locate') ?>
            </button>
            <button type="button" class="geo-btn" data-role="clear" title="<?= Html::encode(Yii::t('geo', 'Clear')) ?>">
                <?= $cross ?>
            </button>
        </div>
        <p id="<?= Html::encode($id) ?>-hint" class="geo-position" style="margin:8px 0 0">
            <?= Yii::t('geo', 'Pick a suggestion or fill the lists below — both write the same fields.') ?>
        </p>
    </div>

    <div class="geo-cascade" data-role="cascade">
        <?php foreach ($fields as $level => $field): ?>
            <div class="geo-field" data-role="field" data-level="<?= Html::encode($level) ?>">
                <label class="geo-field-label" for="<?= Html::encode($id) ?>-<?= Html::encode($level) ?>">
                    <?= Html::encode($field['label']) ?>
                </label>
                <select
                    id="<?= Html::encode($id) ?>-<?= Html::encode($level) ?>"
                    name="<?= Html::encode($field['name']) ?>"
                    class="geo-field-select"
                    data-level="<?= Html::encode($level) ?>"
                    <?= $field['disabled'] ? 'disabled' : '' ?>
                >
                    <option value="">—</option>
                    <?php foreach ($field['options'] as $optionId => $optionLabel): ?>
                        <option
                            value="<?= Html::encode($optionId) ?>"
                            <?= (string) $field['value'] === (string) $optionId ? 'selected' : '' ?>
                        ><?= Html::encode($optionLabel) ?></option>
                    <?php endforeach; ?>
                </select>
                <span data-role="list" hidden><?= Html::encode($field['value'] !== null && isset($field['options'][$field['value']]) ? (string) $field['options'][$field['value']] : '') ?></span>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if ($position !== null): ?>
        <div class="geo-position">
            <code data-role="position-label"><?= Html::encode($position[0] . ', ' . $position[1]) ?></code>
            <span data-role="position-hint"></span>
        </div>
    <?php else: ?>
        <div class="geo-position" hidden>
            <code data-role="position-label"></code>
            <span data-role="position-hint"></span>
        </div>
    <?php endif; ?>

    <input type="hidden" name="<?= Html::encode($config['_latName'] ?? 'latitude') ?>" data-role="latitude" value="<?= $position !== null ? Html::encode($position[0]) : '' ?>">
    <input type="hidden" name="<?= Html::encode($config['_lngName'] ?? 'longitude') ?>" data-role="longitude" value="<?= $position !== null ? Html::encode($position[1]) : '' ?>">

    <?php if ($hasMap): ?>
        <div class="geo-map-wrap">
            <div class="geo-map" data-role="map" style="height:<?= (int) ($config['map']['height'] ?? 300) ?>px"></div>
        </div>
    <?php endif; ?>
</div>
