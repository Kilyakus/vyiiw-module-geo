<?php
/*
 * @var yii\web\View $this
 * @var vyiiw\geo\Model\House $model
 */
use vyiiw\geo\Model\Street;
use yii\helpers\Html;
use yii\helpers\Url;
use yii\widgets\ActiveForm;

$this->title = $model->isNewRecord
    ? Yii::t('geo', 'New house')
    : Yii::t('geo', 'House {number}', ['number' => $model->number]);
?>
<h1 class="geo-admin__title" style="margin:0 0 16px"><?= Html::encode($this->title) ?></h1>

<div class="geo-admin__card">
    <?php $form = ActiveForm::begin(['id' => 'house-form']) ?>

    <?php if ($model->hasErrors()): ?>
        <div class="geo-flash geo-flash--error"><?= Html::errorSummary($model, ['header' => '']) ?></div>
    <?php endif; ?>

    <?= $form->field($model, 'street_id')->dropDownList(Street::listData(), ['prompt' => '—']) ?>
    <?= $form->field($model, 'number')->textInput(['maxlength' => 16]) ?>
    <?= $form->field($model, 'building')->textInput(['maxlength' => 16]) ?>
    <?= $form->field($model, 'postal_code')->textInput(['maxlength' => 16]) ?>
    <?= $form->field($model, 'latitude')->textInput() ?>
    <?= $form->field($model, 'longitude')->textInput() ?>
    <?= $form->field($model, 'is_active')->checkbox() ?>

    <div class="geo-form-actions">
        <button type="submit" class="geo-btn geo-btn--primary"><?= Yii::t('geo', 'Save') ?></button>
        <a href="<?= Html::encode(Url::to(['index'])) ?>" class="geo-btn"><?= Yii::t('geo', 'Back to list') ?></a>
    </div>

    <?php ActiveForm::end() ?>
</div>
