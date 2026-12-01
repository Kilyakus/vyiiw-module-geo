<?php
/*
 * @var yii\web\View $this
 * @var vyiiw\geo\Model\City $model
 */
use vyiiw\geo\Model\City;
use vyiiw\geo\Model\Country;
use vyiiw\geo\Model\Region;
use yii\helpers\Html;
use yii\helpers\Url;
use yii\widgets\ActiveForm;

$this->title = $model->isNewRecord ? Yii::t('geo', 'New city') : $model->getDisplayName();
?>
<h1 class="geo-admin__title" style="margin:0 0 16px"><?= Html::encode($this->title) ?></h1>

<div class="geo-admin__card">
    <?php $form = ActiveForm::begin(['id' => 'city-form']) ?>

    <?php if ($model->hasErrors()): ?>
        <div class="geo-flash geo-flash--error"><?= Html::errorSummary($model, ['header' => '']) ?></div>
    <?php endif; ?>

    <?= $form->field($model, 'country_id')->dropDownList(Country::listData(), ['prompt' => '—']) ?>
    <?= $form->field($model, 'region_id')->dropDownList(
        Region::listData($model->country_id, 'country_id'),
        ['prompt' => Yii::t('geo', '— none —')]
    ) ?>
    <?= $form->field($model, 'name')->textInput(['maxlength' => true]) ?>
    <?= $form->field($model, 'name_en')->textInput(['maxlength' => true]) ?>
    <?= $form->field($model, 'type')->dropDownList(City::typeList()) ?>
    <?= $form->field($model, 'postal_code')->textInput(['maxlength' => 16]) ?>
    <?= $form->field($model, 'population')->input('number') ?>
    <?= $form->field($model, 'timezone')->textInput(['maxlength' => 64]) ?>
    <?= $form->field($model, 'latitude')->textInput() ?>
    <?= $form->field($model, 'longitude')->textInput() ?>
    <?= $form->field($model, 'is_active')->checkbox() ?>

    <div class="geo-form-actions">
        <button type="submit" class="geo-btn geo-btn--primary"><?= Yii::t('geo', 'Save') ?></button>
        <?php if (!$model->isNewRecord): ?>
            <a href="<?= Html::encode(Url::to(['streets', 'id' => $model->id])) ?>" class="geo-btn">
                <?= Yii::t('geo', 'Streets ({n})', ['n' => $model->getStreets()->count()]) ?>
            </a>
        <?php endif; ?>
        <a href="<?= Html::encode(Url::to(['index'])) ?>" class="geo-btn"><?= Yii::t('geo', 'Back to list') ?></a>
    </div>

    <?php ActiveForm::end() ?>
</div>
