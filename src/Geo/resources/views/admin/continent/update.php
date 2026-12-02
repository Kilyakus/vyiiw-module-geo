<?php

/*
 * Форма континента: название и переводы.
 *
 * Код и состав стран заданы справочником ([[\vyiiw\geo\Data\Continents]])
 * и здесь не правятся — иначе список континентов разошёлся бы с
 * миграцией и фильтром стран.
 *
 * Переводы рисует [[TranslationInput]] — тот же виджет, что в форме
 * страны, региона, города и улицы. Раньше здесь был свой цикл по языкам:
 * сетка полей без вкладок и без EN, тогда как у остальных справочников —
 * вкладки RU DE ES EN с отметками заполненности. Одно действие в двух
 * видах — ровно то, чего не должно быть.
 *
 * EN-вкладка у континента только для чтения: английское название задано
 * справочником. Остальные языки пишутся в `geo_alias`
 * (`entity = 'continent'`, `entity_id` — устойчивый номер континента).
 *
 * @var yii\web\View $this
 * @var string $code
 * @var string $name
 * @var vyiiw\geo\Model\ContinentForm $model
 * @var array<string, string> $translations
 */

use vyiiw\geo\Helper\ContinentIcon;
use vyiiw\geo\Helper\GeoUrl;
use vyiiw\geo\Model\ContinentForm;
use vyiiw\geo\Widget\AliasInput;
use vyiiw\geo\Widget\TranslationInput;
use yii\helpers\Html;
use yii\widgets\ActiveForm;

$this->title = Yii::t('geo', 'Translations: {name}', ['name' => $name]);
$this->params['breadcrumbs'][] = ['label' => Yii::t('geo', 'Continents'), 'url' => GeoUrl::to(['index'])];
$this->params['breadcrumbs'][] = ['label' => $name, 'url' => GeoUrl::to(['view', 'code' => $code])];
$this->params['breadcrumbs'][] = Yii::t('geo', 'Translations');
?>

<?php $this->beginContent(__DIR__ . '/../../shared/_admin_layout.php') ?>

<?php $form = ActiveForm::begin([
    'id' => 'continent-form',
    'options' => ['class' => 'row g-3'],
]) ?>

<div class="col-12 d-flex align-items-center gap-3 mb-2">
    <?= ContinentIcon::html($code, ['width' => 48, 'height' => 48, 'title' => $name]) ?>
    <div>
        <div class="h5 m-0"><?= Html::encode($name) ?></div>
        <div class="text-body-secondary small">
            <?= Yii::t('geo', 'Code: {code}', ['code' => $code]) ?>
        </div>
    </div>
</div>

<div class="col-12">
    <div class="alert alert-light border small mb-0">
        <?= Yii::t('geo', 'The name and country list are fixed by the module. Edit translations, aliases and sort order below.') ?>
    </div>
</div>

<?= TranslationInput::widget([
    'entity' => ContinentForm::ALIAS_ENTITY,
    'entityId' => $model->id,
    'model' => $model,
    'attribute' => 'name',
    // «Europe» задано справочником: вкладка EN только читается
    'lockBase' => true,
]) ?>

<?= AliasInput::widget([
    'entity' => ContinentForm::ALIAS_ENTITY,
    'entityId' => $model->id,
    'name' => 'aliases',
    'ownName' => $model->name,
]) ?>

<div class="col-12 d-flex gap-2 mt-4">
    <button type="submit" class="btn btn-primary"><?= Yii::t('geo', 'Save') ?></button>
    <?= Html::a(
        Yii::t('geo', 'Back to continent'),
        GeoUrl::to(['view', 'code' => $code]),
        ['class' => 'btn btn-outline-secondary']
    ) ?>
</div>

<?php ActiveForm::end() ?>

<?php $this->endContent() ?>
