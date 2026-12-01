<?php

/*
 * Форма города.
 *
 * @var yii\web\View $this
 * @var vyiiw\geo\Model\City $model
 */

use vyiiw\geo\Helper\GeoUrl;
use vyiiw\geo\Model\City;
use vyiiw\geo\Model\Country;
use vyiiw\geo\Model\Region;
use vyiiw\geo\Widget\AliasInput;
use vyiiw\geo\Widget\TranslationInput;
use yii\helpers\Html;
use yii\widgets\ActiveForm;

$this->title = $model->isNewRecord ? Yii::t('geo', 'New city') : $model->getDisplayName();
$this->params['breadcrumbs'][] = ['label' => Yii::t('geo', 'Cities'), 'url' => GeoUrl::to(['index'])];
$this->params['breadcrumbs'][] = $this->title;
?>

<?php $this->beginContent(__DIR__ . '/../../shared/_admin_layout.php') ?>

<?php $form = ActiveForm::begin([
    'id' => 'city-form',
    'options' => ['class' => 'row g-3'],
    'fieldConfig' => ['options' => ['class' => 'col-md-6']],
]) ?>

<?php if ($model->hasErrors()): ?>
    <div class="col-12">
        <?= $form->errorSummary($model) ?>
    </div>
<?php endif; ?>

<?= $form->field($model, 'country_id')->dropDownList(Country::listData(), ['prompt' => '—']) ?>
<?= $form->field($model, 'region_id')->dropDownList(
    Region::listData($model->country_id, 'country_id'),
    ['prompt' => Yii::t('geo', '— none —')]
) ?>
<?= TranslationInput::widget([
    'entity' => City::ALIAS_ENTITY,
    'entityId' => $model->id,
    'model' => $model,
    'attribute' => 'name',
    'name' => 'name',
]) ?>
<?= $form->field($model, 'type')->dropDownList(City::typeList()) ?>
<?= $form->field($model, 'postal_code')->textInput(['maxlength' => 16]) ?>
<?= $form->field($model, 'population')->input('number') ?>
<?= $form->field($model, 'timezone')->textInput(['maxlength' => 64]) ?>
<?= $form->field($model, 'latitude')->textInput() ?>
<?= $form->field($model, 'longitude')->textInput() ?>

<div class="col-md-6 d-flex align-items-end">
    <?= $form->field($model, 'is_active')->checkbox() ?>
</div>

<?= AliasInput::widget([
    'entity' => City::ALIAS_ENTITY,
    'entityId' => $model->id,
    'name' => 'aliases',
    'ownName' => $model->name,
]) ?>

<div class="col-12 d-flex gap-2 mt-4">
    <button type="submit" class="btn btn-primary"><?= Yii::t('geo', 'Save') ?></button>

    <?php if (!$model->isNewRecord): ?>
        <?= Html::a(
            Yii::t('geo', 'Streets ({n})', ['n' => $model->getStreets()->count()]),
            GeoUrl::to(['streets', 'id' => $model->id]),
            ['class' => 'btn btn-outline-secondary']
        ) ?>
    <?php endif; ?>

    <?= Html::a(Yii::t('geo', 'Back to list'), GeoUrl::to(['index']), ['class' => 'btn btn-outline-secondary']) ?>
</div>

<?php ActiveForm::end() ?>

<?php $this->endContent() ?>
