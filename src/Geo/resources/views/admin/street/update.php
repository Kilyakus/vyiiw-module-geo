<?php

/*
 * Форма улицы.
 *
 * @var yii\web\View $this
 * @var vyiiw\geo\Model\Street $model
 */

use vyiiw\geo\Helper\GeoUrl;
use vyiiw\geo\Model\City;
use vyiiw\geo\Model\Street;
use vyiiw\geo\Widget\AliasInput;
use vyiiw\geo\Widget\TranslationInput;
use yii\helpers\Html;
use yii\widgets\ActiveForm;

$this->title = $model->isNewRecord ? Yii::t('geo', 'New street') : $model->getDisplayName();
$this->params['breadcrumbs'][] = ['label' => Yii::t('geo', 'Streets'), 'url' => GeoUrl::to(['index'])];
$this->params['breadcrumbs'][] = $this->title;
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

<?= $form->field($model, 'city_id')->dropDownList(City::listData(), ['prompt' => '—']) ?>
<?= TranslationInput::widget([
    'entity' => Street::ALIAS_ENTITY,
    'entityId' => $model->id,
    'model' => $model,
    'attribute' => 'name',
    'name' => 'name',
]) ?>
<?= $form->field($model, 'type')->dropDownList(Street::typeList()) ?>
<?= $form->field($model, 'postal_code')->textInput(['maxlength' => 16]) ?>

<?= AliasInput::widget([
    'entity' => Street::ALIAS_ENTITY,
    'entityId' => $model->id,
    'name' => 'aliases',
    'ownName' => $model->name,
]) ?>

<div class="col-12 d-flex gap-2 mt-4">
    <button type="submit" class="btn btn-primary"><?= Yii::t('geo', 'Save') ?></button>
    <?= Html::a(Yii::t('geo', 'Back to list'), GeoUrl::to(['index']), ['class' => 'btn btn-outline-secondary']) ?>
</div>

<?php ActiveForm::end() ?>

<?php $this->endContent() ?>
