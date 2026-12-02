<?php

/*
 * Форма дома.
 *
 * Единственное место, где координаты правятся руками: точка дома —
 * предмет ручной правки, сервис её не знает точнее владельца. Маркер на
 * карте можно перетащить или поставить кликом, поля координат обновятся
 * сами.
 *
 * @var yii\web\View $this
 * @var vyiiw\geo\Model\House $model
 */

use vyiiw\geo\Helper\FormLock;
use vyiiw\geo\Helper\GeoUrl;
use vyiiw\geo\Model\Street;
use vyiiw\geo\Widget\GeoMap;
use yii\helpers\Html;
use yii\widgets\ActiveForm;

$this->title = $model->isNewRecord
    ? Yii::t('geo', 'New house')
    : Yii::t('geo', 'House {number}', ['number' => $model->number]);
$this->params['breadcrumbs'][] = ['label' => Yii::t('geo', 'Houses'), 'url' => GeoUrl::to(['index'])];
$this->params['breadcrumbs'][] = $this->title;

$isNew = $model->isNewRecord;
$level = 'house';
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

<?php
/* Улица — адресная привязка дома: после сохранения не меняется, иначе
 * дом переезжает без изменения истории адреса. */
$street = $form->field($model, 'street_id')->dropDownList(
    Street::listData(),
    FormLock::attributes($level, 'street_id', $isNew, ['prompt' => '—'])
);

if (FormLock::isLocked($level, 'street_id', $isNew)) {
    $street->hint(FormLock::reason('street_id', $level));
}

echo $street;
?>
<?= $form->field($model, 'number')->textInput(['maxlength' => 16]) ?>
<?= $form->field($model, 'building')->textInput(['maxlength' => 16]) ?>
<?= $form->field($model, 'postal_code')->textInput(['maxlength' => 16]) ?>

<?php
/*
 * Координаты дома. Поля видимы и редактируемы, но связаны с картой:
 * если карта не загрузилась (нет JS), значения всё равно можно ввести
 * руками — форма остаётся работоспособной.
 */
foreach (['latitude', 'longitude'] as $attribute) {
    echo $form->field($model, $attribute)->textInput(
        FormLock::attributes($level, $attribute, $isNew, ['step' => 'any'])
    );
}
?>

<div class="col-md-6 d-flex align-items-end">
    <?= $form->field($model, 'is_active')->checkbox() ?>
</div>

<?php
/*
 * Карта дома. Новому дому показывать нечего, пока нет координат:
 * виджет возьмёт точку улицу или центр по умолчанию, и администратор
 * поставит маркер сам.
 */
$mapModel = $model;

if ($isNew && ($model->latitude === null || $model->longitude === null) && $model->street_id !== null) {
    // новому дому — кадр его улицы, чтобы не искать город на глобусе
    $streetModel = $model->street;

    if ($streetModel !== null && $streetModel->city !== null) {
        $mapModel = $streetModel->city;
    }
}
?>
<div class="col-12">
    <label class="form-label d-block"><?= Yii::t('geo', 'On the map') ?></label>
    <?= GeoMap::widget([
        'model' => $mapModel,
        'level' => $mapModel === $model ? $level : 'city',
        'editable' => true,
        // поля координат уже есть в форме: карта пишет в них, а не
        // создаёт вторую пару с тем же именем
        'showInputs' => false,
        'latitudeInputId' => 'house-latitude',
        'longitudeInputId' => 'house-longitude',
        'height' => 420,
    ]) ?>
</div>

<div class="col-12 d-flex gap-2 mt-4">
    <button type="submit" class="btn btn-primary"><?= Yii::t('geo', 'Save') ?></button>
    <?= Html::a(Yii::t('geo', 'Back to list'), GeoUrl::to(['index']), ['class' => 'btn btn-outline-secondary']) ?>
</div>

<?php ActiveForm::end() ?>

<?php $this->endContent() ?>
