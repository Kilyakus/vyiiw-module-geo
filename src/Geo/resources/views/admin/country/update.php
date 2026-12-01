<?php

/*
 * Форма страны.
 *
 * ActiveForm в Bootstrap 5 сам расставляет .form-label / .form-control,
 * поэтому инлайновых стилей здесь больше нет.
 *
 * @var yii\web\View $this
 * @var vyiiw\geo\Model\Country $model
 */

use vyiiw\geo\Helper\GeoUrl;
use vyiiw\geo\Widget\AliasInput;
use yii\helpers\Html;
use yii\widgets\ActiveForm;

$this->title = $model->isNewRecord ? Yii::t('geo', 'New country') : $model->getDisplayName();
$this->params['breadcrumbs'][] = ['label' => Yii::t('geo', 'Countries'), 'url' => GeoUrl::to(['index'])];
$this->params['breadcrumbs'][] = $this->title;

$isNew = $model->isNewRecord;
?>

<?php $this->beginContent(__DIR__ . '/../../shared/_admin_layout.php') ?>

<?php $form = ActiveForm::begin([
    'id' => 'country-form',
    'options' => ['class' => 'row g-3'],
    'fieldConfig' => ['options' => ['class' => 'col-md-6']],
]) ?>

<?php if ($model->hasErrors()): ?>
    <div class="col-12">
        <?= $form->errorSummary($model) ?>
    </div>
<?php endif; ?>

<?= $form->field($model, 'code')->textInput(['maxlength' => 2, 'placeholder' => 'RU', 'style' => 'text-transform:uppercase']) ?>
<?= $form->field($model, 'name')->textInput(['maxlength' => true]) ?>
<?= $form->field($model, 'name_en')->textInput(['maxlength' => true]) ?>
<?= $form->field($model, 'continent')->dropDownList([
    'EU' => Yii::t('geo', 'Europe'),
    'AS' => Yii::t('geo', 'Asia'),
    'AF' => Yii::t('geo', 'Africa'),
    'NA' => Yii::t('geo', 'North America'),
    'SA' => Yii::t('geo', 'South America'),
    'OC' => Yii::t('geo', 'Oceania'),
    'AN' => Yii::t('geo', 'Antarctica'),
], ['prompt' => '—']) ?>
<?= $form->field($model, 'phone_code')->textInput(['maxlength' => 8, 'placeholder' => '+7']) ?>
<?= $form->field($model, 'currency')->textInput(['maxlength' => 3, 'placeholder' => 'RUB']) ?>
<?= $form->field($model, 'timezone')->textInput(['maxlength' => 64, 'placeholder' => 'Asia/Yekaterinburg']) ?>
<?= $form->field($model, 'sort_order')->input('number') ?>
<?= $form->field($model, 'latitude')->textInput() ?>
<?= $form->field($model, 'longitude')->textInput() ?>

<div class="col-md-6 d-flex align-items-end">
    <?= $form->field($model, 'is_active')->checkbox() ?>
</div>

<?= AliasInput::widget([
    'entity' => Country::ALIAS_ENTITY,
    'entityId' => $model->id,
    'name' => 'aliases',
    'ownName' => $model->name,
]) ?>

<div class="col-12 d-flex gap-2 mt-4">
    <button type="submit" class="btn btn-primary"><?= Yii::t('geo', 'Save') ?></button>

    <?php if (!$isNew): ?>
        <?= Html::a(
            Yii::t('geo', 'Regions ({n})', ['n' => $model->getRegions()->count()]),
            GeoUrl::to(['regions', 'id' => $model->id]),
            ['class' => 'btn btn-outline-secondary']
        ) ?>
    <?php endif; ?>

    <?= Html::a(Yii::t('geo', 'Back to list'), GeoUrl::to(['index']), ['class' => 'btn btn-outline-secondary']) ?>
</div>

<?php ActiveForm::end() ?>

<?php $this->endContent() ?>
