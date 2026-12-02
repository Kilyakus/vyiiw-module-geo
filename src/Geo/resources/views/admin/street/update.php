<?php

/*
 * Форма улицы.
 *
 * @var yii\web\View $this
 * @var vyiiw\geo\Model\Street $model
 */

use vyiiw\geo\Helper\FormLock;
use vyiiw\geo\Helper\GeoUrl;
use vyiiw\geo\Model\City;
use vyiiw\geo\Model\Street;
use vyiiw\geo\Widget\AliasInput;
use vyiiw\geo\Widget\GeoMap;
use vyiiw\geo\Widget\TranslationInput;
use yii\helpers\Html;
use yii\widgets\ActiveForm;

$this->title = $model->isNewRecord ? Yii::t('geo', 'New street') : $model->getDisplayName();
$this->params['breadcrumbs'][] = ['label' => Yii::t('geo', 'Streets'), 'url' => GeoUrl::to(['index'])];
$this->params['breadcrumbs'][] = $this->title;

$isNew = $model->isNewRecord;
$level = 'street';
?>

<?php $this->beginContent(__DIR__ . '/../../shared/_admin_layout.php') ?>

<?php $form = ActiveForm::begin([
    'id' => 'street-form',
    'options' => ['class' => 'row g-3'],
    'fieldConfig' => ['options' => ['class' => 'col-md-6']],
]) ?>

<?php if ($model->hasErrors()): ?>
    <div class="col-12">
        <?= $form->errorSummary($model) ?>
    </div>
<?php endif; ?>

<?php
/* Город определяет адрес улицы: после сохранения переезд запрещён —
 * дома и адреса остались бы с прежней привязкой. */
$city = $form->field($model, 'city_id')->dropDownList(
    City::listData(),
    FormLock::attributes($level, 'city_id', $isNew, ['prompt' => '—'])
);

if (FormLock::isLocked($level, 'city_id', $isNew)) {
    $city->hint(FormLock::reason('city_id', $level));
}

echo $city;
?>
<?= TranslationInput::widget([
    'entity' => Street::ALIAS_ENTITY,
    'entityId' => $model->id,
    'model' => $model,
    'attribute' => 'name',
]) ?>
<?php
$typeField = $form->field($model, 'type')->dropDownList(Street::typeList(), FormLock::attributes($level, 'type', $isNew));

if (FormLock::isLocked($level, 'type', $isNew)) {
    $typeField->hint(FormLock::reason('type'));
}

echo $typeField;
?>
<?= $form->field($model, 'postal_code')->textInput(['maxlength' => 16]) ?>

<?= AliasInput::widget([
    'entity' => Street::ALIAS_ENTITY,
    'entityId' => $model->id,
    'name' => 'aliases',
    'ownName' => $model->name,
]) ?>

<?php if (!$isNew): ?>
    <div class="col-12">
        <label class="form-label d-block"><?= Yii::t('geo', 'On the map') ?></label>
        <?php
        /*
         * У улицы нет своих координат в таблице: карта показывает город,
         * к которому она относится, и подсвечивает его кадром.
         */
        $streetCityModel = $model->city;
        ?>
        <?php if ($streetCityModel !== null): ?>
            <?= GeoMap::widget([
                'model' => $streetCityModel,
                'level' => 'city',
                'editable' => false,
                'height' => 300,
            ]) ?>
        <?php endif; ?>
    </div>
<?php endif; ?>

<div class="col-12 d-flex gap-2 mt-4">
    <button type="submit" class="btn btn-primary"><?= Yii::t('geo', 'Save') ?></button>
    <?= Html::a(Yii::t('geo', 'Back to list'), GeoUrl::to(['index']), ['class' => 'btn btn-outline-secondary']) ?>
</div>

<?php ActiveForm::end() ?>

<?php $this->endContent() ?>
