<?php
/*
 * @var yii\web\View $this
 * @var vyiiw\geo\Model\Street $model
 */
use vyiiw\geo\Model\City;
use vyiiw\geo\Model\Street;
use yii\helpers\Html;
use yii\helpers\Url;
use yii\widgets\ActiveForm;

$this->title = $model->isNewRecord ? Yii::t('geo', 'New street') : $model->getDisplayName();
?>
<h1 class="geo-admin__title" style="margin:0 0 16px"><?= Html::encode($this->title) ?></h1>

<div class="geo-admin__card">
    <?php $form = ActiveForm::begin(['id' => 'street-form']) ?>

    <?php if ($model->hasErrors()): ?>
        <div class="geo-flash geo-flash--error"><?= Html::errorSummary($model, ['header' => '']) ?></div>
    <?php endif; ?>

    <?= $form->field($model, 'city_id')->dropDownList(City::listData(), ['prompt' => '—']) ?>
    <?= $form->field($model, 'name')->textInput(['maxlength' => true]) ?>
    <?= $form->field($model, 'name_en')->textInput(['maxlength' => true]) ?>
    <?= $form->field($model, 'type')->dropDownList(Street::typeList()) ?>
    <?= $form->field($model, 'postal_code')->textInput(['maxlength' => 16]) ?>

    <div class="geo-form-actions">
        <button type="submit" class="geo-btn geo-btn--primary"><?= Yii::t('geo', 'Save') ?></button>
        <a href="<?= Html::encode(Url::to(['index'])) ?>" class="geo-btn"><?= Yii::t('geo', 'Back to list') ?></a>
    </div>

    <?php ActiveForm::end() ?>
</div>
