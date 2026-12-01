<?php

/*
 * Форма дома.
 *
 * @var yii\web\View $this
 * @var vyiiw\geo\Model\House $model
 */

use vyiiw\geo\Helper\GeoUrl;
use vyiiw\geo\Model\Street;
use yii\helpers\Html;
use yii\widgets\ActiveForm;

$this->title = $model->isNewRecord
    ? Yii::t('geo', 'New house')
    : Yii::t('geo', 'House {number}', ['number' => $model->number]);
$this->params['breadcrumbs'][] = ['label' => Yii::t('geo', 'Houses'), 'url' => GeoUrl::to(['index'])];
$this->params['breadcrumbs'][] = $this->title;
?>

<?php $this->beginContent(__DIR__ . '/../../shared/_admin_layout.php') ?>

<?php $form = ActiveForm::begin([
    'id' => 'house-form',
    'options' => ['class' => 'row g-3'],
    'fieldConfig' => ['options' => ['class' => 'col-md-6']],
]) ?>

<?php if ($model->hasErrors()): ?>
    <div class="col-12">
        <?= $form->errorSummary($model) ?>
    </div>
<?php endif; ?>

<?= $form->field($model, 'street_id')->dropDownList(Street::listData(), ['prompt' => '—']) ?>
<?= $form->field($model, 'number')->textInput(['maxlength' => 16]) ?>
<?= $form->field($model, 'building')->textInput(['maxlength' => 16]) ?>
<?= $form->field($model, 'postal_code')->textInput(['maxlength' => 16]) ?>
<?= $form->field($model, 'latitude')->textInput() ?>
<?= $form->field($model, 'longitude')->textInput() ?>

<div class="col-md-6 d-flex align-items-end">
    <?= $form->field($model, 'is_active')->checkbox() ?>
</div>

<div class="col-12 d-flex gap-2 mt-4">
    <button type="submit" class="btn btn-primary"><?= Yii::t('geo', 'Save') ?></button>
    <?= Html::a(Yii::t('geo', 'Back to list'), GeoUrl::to(['index']), ['class' => 'btn btn-outline-secondary']) ?>
</div>

<?php ActiveForm::end() ?>

<?php $this->endContent() ?>
