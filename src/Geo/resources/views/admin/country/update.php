<?php

/*
 * Форма страны.
 *
 * @var yii\web\View $this
 * @var vyiiw\geo\Model\Country $model
 */

use yii\helpers\Html;
use yii\widgets\ActiveForm;

$this->title = $model->isNewRecord ? Yii::t('geo', 'New country') : $model->getDisplayName();
$isNew = $model->isNewRecord;
?>
<h1 class="geo-admin__title" style="margin:0 0 16px"><?= Html::encode($this->title) ?></h1>

<div class="geo-admin__card">
    <?php $form = ActiveForm::begin(['id' => 'country-form']) ?>

    <?php if ($model->hasErrors()): ?>
        <div class="geo-flash geo-flash--error"><?= Html::errorSummary($model, ['header' => '']) ?></div>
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
    <?= $form->field($model, 'latitude')->textInput() ?>
    <?= $form->field($model, 'longitude')->textInput() ?>
    <?= $form->field($model, 'sort_order')->input('number') ?>
    <?= $form->field($model, 'is_active')->checkbox() ?>

    <div class="geo-form-actions">
        <button type="submit" class="geo-btn geo-btn--primary"><?= Yii::t('geo', 'Save') ?></button>
        <?php if (!$isNew): ?>
            <a href="<?= Html::encode(\yii\helpers\Url::to(['regions', 'id' => $model->id])) ?>" class="geo-btn">
                <?= Yii::t('geo', 'Regions ({n})', ['n' => $model->getRegions()->count()]) ?>
            </a>
        <?php endif; ?>
        <a href="<?= Html::encode(\yii\helpers\Url::to(['index'])) ?>" class="geo-btn"><?= Yii::t('geo', 'Back to list') ?></a>
    </div>

    <?php ActiveForm::end() ?>
</div>
