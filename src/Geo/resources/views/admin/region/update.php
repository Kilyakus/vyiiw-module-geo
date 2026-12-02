<?php

/*
 * Форма региона.
 *
 * @var yii\web\View $this
 * @var vyiiw\geo\Model\Region $model
 */

use vyiiw\geo\Helper\FormLock;
use vyiiw\geo\Helper\GeoUrl;
use vyiiw\geo\Model\Country;
use vyiiw\geo\Model\Region;
use vyiiw\geo\Widget\AliasInput;
use vyiiw\geo\Widget\GeoMap;
use vyiiw\geo\Widget\TranslationInput;
use yii\helpers\Html;
use yii\widgets\ActiveForm;

$this->title = $model->isNewRecord ? Yii::t('geo', 'New region') : $model->getDisplayName();
$this->params['breadcrumbs'][] = ['label' => Yii::t('geo', 'Regions'), 'url' => GeoUrl::to(['index'])];
$this->params['breadcrumbs'][] = $this->title;

$isNew = $model->isNewRecord;
$level = 'region';
?>

<?php $this->beginContent(__DIR__ . '/../../shared/_admin_layout.php') ?>

<?php $form = ActiveForm::begin([
    'id' => 'region-form',
    'options' => ['class' => 'row g-3'],
    'fieldConfig' => ['options' => ['class' => 'col-md-6']],
]) ?>

<?php if ($model->hasErrors()): ?>
    <div class="col-12">
        <?= $form->errorSummary($model) ?>
    </div>
<?php endif; ?>

<?= $form->field($model, 'country_id')->dropDownList(Country::listData(), ['prompt' => '—']) ?>
<?php
/* Родитель задаёт место в дереве: после сохранения он зафиксирован,
 * иначе регион переезжает вместе со всеми городами и улицами. */
$parent = $form->field($model, 'parent_id')->dropDownList(
    Region::listData($model->country_id, 'country_id'),
    FormLock::attributes($level, 'parent_id', $isNew, ['prompt' => Yii::t('geo', '— none —')])
);

if (FormLock::isLocked($level, 'parent_id', $isNew)) {
    $parent->hint(FormLock::reason('parent_id', $level));
}

echo $parent;
?>
<?= TranslationInput::widget([
    'entity' => Region::ALIAS_ENTITY,
    'entityId' => $model->id,
    'model' => $model,
    'attribute' => 'name',
]) ?>
<?= $form->field($model, 'code')->textInput(['maxlength' => true]) ?>
<?php
$sortField = $form->field($model, 'sort_order')->input('number', FormLock::attributes($level, 'sort_order', $isNew));

if (FormLock::isLocked($level, 'sort_order', $isNew)) {
    $sortField->hint(FormLock::reason('sort_order'));
}

echo $sortField;
?>

<?php
$typeField = $form->field($model, 'type')->dropDownList(Region::typeList(), FormLock::attributes($level, 'type', $isNew));

if (FormLock::isLocked($level, 'type', $isNew)) {
    $typeField->hint(FormLock::reason('type'));
}

echo $typeField;
?>
<?php
/* Координаты — центр региона из OSM, блокируются после сохранения. */
foreach (['latitude', 'longitude'] as $attribute) {
    $field = $form->field($model, $attribute)->textInput(
        FormLock::attributes($level, $attribute, $isNew, ['step' => 'any'])
    );

    if (FormLock::isLocked($level, $attribute, $isNew)) {
        $field->hint(FormLock::reason($attribute, $level));
    }

    echo $field;
}
?>

<?= AliasInput::widget([
    'entity' => Region::ALIAS_ENTITY,
    'entityId' => $model->id,
    'name' => 'aliases',
    'ownName' => $model->name,
]) ?>

<?php if (!$isNew): ?>
    <div class="col-12">
        <label class="form-label d-block"><?= Yii::t('geo', 'On the map') ?></label>
        <?= GeoMap::widget([
            'model' => $model,
            'level' => $level,
            'editable' => false,
        ]) ?>
    </div>
<?php endif; ?>

<div class="col-12 d-flex gap-2 mt-4">
    <button type="submit" class="btn btn-primary"><?= Yii::t('geo', 'Save') ?></button>
    <?= Html::a(Yii::t('geo', 'Back to list'), GeoUrl::to(['index']), ['class' => 'btn btn-outline-secondary']) ?>
</div>

<?php ActiveForm::end() ?>

<?php $this->endContent() ?>
