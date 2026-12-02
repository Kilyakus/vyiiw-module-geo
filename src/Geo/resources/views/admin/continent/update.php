<?php

/*
 * Форма континента: только переводы.
 *
 * Код, английское название и состав стран заданы справочником
 * ([[\vyiiw\geo\Data\Continents]]) и здесь не правятся — иначе список
 * континентов разошёлся бы с миграцией и фильтром стран.
 *
 * @var yii\web\View $this
 * @var string $code
 * @var string $name
 * @var array<string, string> $translations
 */

use vyiiw\geo\Helper\ContinentIcon;
use vyiiw\geo\Helper\GeoUrl;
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
        <?= Yii::t('geo', 'The name and country list are fixed by the module. Only translations can be edited.') ?>
    </div>
</div>

<?php
/*
 * Поле английского названия — чтобы форма выглядела как у стран, но
 * заблокировано: английское название задано справочником.
 */
?>
<div class="col-md-6">
    <label class="form-label" for="continent-name"><?= Yii::t('geo', 'English name') ?></label>
    <?= Html::textInput('name', $name, [
        'class' => 'form-control bg-body-secondary',
        'id' => 'continent-name',
        'disabled' => true,
    ]) ?>
    <div class="form-text"><?= Yii::t('geo', 'Set by the module list and cannot be changed.') ?></div>
</div>

<div class="col-12">
    <h6 class="mt-3 mb-2"><?= Yii::t('geo', 'Name translations') ?></h6>
</div>

<?php
/*
 * Переводы: поля по языкам интерфейса. Язык системного названия не
 * показывается — он и есть английское название выше.
 */
$module = Yii::$app->getModule('geo');
$languages = $module !== null && method_exists($module, 'languages') ? $module->languages() : ['ru'];
$baseLanguage = $module !== null && method_exists($module, 'dataLanguage') ? $module->dataLanguage() : 'en';

foreach ($languages as $language):
    if ($language === $baseLanguage) {
        continue;
    }
    ?>
    <div class="col-md-6">
        <label class="form-label" for="continent-translation-<?= Html::encode($language) ?>">
            <?= Html::encode(mb_strtoupper($language)) ?>
        </label>
        <?= Html::textInput(
            'translations[' . $language . ']',
            $translations[$language] ?? '',
            ['class' => 'form-control', 'id' => 'continent-translation-' . $language]
        ) ?>
        <div class="form-text">
            <?= Yii::t('geo', 'An empty field removes the translation.') ?>
        </div>
    </div>
    <?php
endforeach;
?>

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
