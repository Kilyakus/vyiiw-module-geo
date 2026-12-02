<?php

/*
 * Форма страны.
 *
 * Страна — предустановленный объект, как континент: код ISO, английское
 * название, континент, координаты и часовой пояс приходят из каталога
 * ([[\vyiiw\geo\Data\Countries]]) и здесь только показываются. Править
 * можно то, что относится к установке, а не к фактам о стране:
 *
 *  - телефон и валюту — они меняются в мире;
 *  - активность и порядок сортировки;
 *  - переводы названия и синонимы.
 *
 * Так сделано намеренно. Если дать править название и код, у страны
 * появится второй источник истины: в коде «North Macedonia», в базе
 * «Macedonia», и обновление пакета молча затрёт правку. А правка кода
 * ещё и отвяжет страну от OSM: импорт ищет её по коду, и следующая
 * загрузка адреса заведёт дубликат.
 *
 * Заблокированные поля показаны обычными строками таблицы, а не серыми
 * инпутами: у серого поля остаётся вид поля ввода, и администратор
 * щёлкает в него, чтобы понять, что оно не работает. Справочная строка
 * читается сразу.
 *
 * @var yii\web\View $this
 * @var vyiiw\geo\Model\Country $model
 */

use vyiiw\geo\Data\Continents;
use vyiiw\geo\Data\Countries;
use vyiiw\geo\Helper\Flag;
use vyiiw\geo\Helper\FormLock;
use vyiiw\geo\Helper\GeoUrl;
use vyiiw\geo\Model\Country;
use vyiiw\geo\Widget\AliasInput;
use vyiiw\geo\Widget\GeoMap;
use vyiiw\geo\Widget\TranslationInput;
use yii\helpers\Html;
use yii\widgets\ActiveForm;

$this->title = $model->getDisplayName();
$this->params['breadcrumbs'][] = ['label' => Yii::t('geo', 'Countries'), 'url' => GeoUrl::to(['index'])];
$this->params['breadcrumbs'][] = $this->title;

$level = 'country';

// строка каталога: отсюда берутся значения заблокированных полей, чтобы
// форма не зависела от того, что лежит в базе, если они вдруг разошлись
$catalog = Countries::find($model->code);

$fixed = function (string $label, string $value) {
    return Html::tag(
        'div',
        Html::tag('div', Html::encode($label), ['class' => 'small text-body-secondary'])
        . Html::tag('div', $value !== '' ? Html::encode($value) : '—', ['class' => 'fw-medium']),
        ['class' => 'col-md-6']
    );
};
?>

<?php $this->beginContent(__DIR__ . '/../../shared/_admin_layout.php') ?>

<div class="d-flex flex-wrap align-items-center gap-3 mb-3">
    <?= Flag::html($model->code, ['class' => 'geo-flag shadow-sm rounded', 'width' => 64, 'height' => 48, 'title' => $model->code]) ?>

    <div class="flex-grow-1">
        <div class="h4 m-0"><?= Html::encode($model->getDisplayName()) ?></div>
        <div class="text-body-secondary small">
            <?= Html::encode($model->code) ?>
            ·
            <?= Html::encode($model->name) ?>
            <?php if ($model->continent !== null && $model->continent !== ''): ?>
                ·
                <?= Html::encode(Continents::list()[$model->continent] ?? $model->continent) ?>
            <?php endif; ?>
        </div>
    </div>

    <div class="d-flex gap-2">
        <?= Html::a(
            Yii::t('geo', 'Country card'),
            GeoUrl::to(['view', 'id' => $model->id]),
            ['class' => 'btn btn-outline-secondary']
        ) ?>
        <?= Html::a(
            Yii::t('geo', 'Regions ({n})', ['n' => $model->getRegions()->count()]),
            GeoUrl::to(['regions', 'id' => $model->id]),
            ['class' => 'btn btn-outline-secondary']
        ) ?>
    </div>
</div>

<div class="alert alert-light border small">
    <?= Yii::t('geo', 'This is a fixed catalog entry. The code, English name, continent, coordinates and time zone come from the package and cannot be changed here.') ?>
</div>

<?php $form = ActiveForm::begin([
    'id' => 'country-form',
    'options' => ['class' => 'row g-3'],
    'fieldConfig' => ['options' => ['class' => 'col-md-6']],
]) ?>

<?php if ($model->hasErrors()): ?>
    <div class="col-12">
        <?= $form->errorSummary($model) ?>
    </div>
<?php endif; ?>

<?php
/*
 * Заблокированные поля — справочной строкой. Значения берутся из
 * каталога, а не из модели: если база разошлась с каталогом (старая
 * установка), форма покажет то, что реально задано кодом, — ровно то,
 * что вернёт следующая миграция синхронизации.
 */
$catalogName = $catalog !== null ? (string) $catalog[1] : (string) $model->name;
$catalogContinent = $catalog !== null ? (string) $catalog[2] : (string) $model->continent;
$catalogLat = $catalog !== null ? (string) $catalog[5] : (string) $model->latitude;
$catalogLng = $catalog !== null ? (string) $catalog[6] : (string) $model->longitude;
?>

<div class="col-12"><h6 class="mt-2 mb-0"><?= Yii::t('geo', 'Catalog data') ?></h6></div>

<?= $fixed(Yii::t('geo', 'ISO code'), (string) $model->code) ?>
<?= $fixed(Yii::t('geo', 'English name'), $catalogName) ?>
<?= $fixed(Yii::t('geo', 'Continent'), (string) (Continents::list()[$catalogContinent] ?? $catalogContinent)) ?>
<?= $fixed(Yii::t('geo', 'Time zone'), (string) $model->timezone) ?>
<?= $fixed(Yii::t('geo', 'Latitude'), $catalogLat) ?>
<?= $fixed(Yii::t('geo', 'Longitude'), $catalogLng) ?>

<?= TranslationInput::widget([
    'entity' => Country::ALIAS_ENTITY,
    'entityId' => $model->id,
    'model' => $model,
    'attribute' => 'name',
    // `name` задан каталогом: вкладка EN показывается, но только читается
    'lockBase' => true,
]) ?>

<div class="col-12"><h6 class="mt-2 mb-0"><?= Yii::t('geo', 'Editable data') ?></h6></div>

<?= $form->field($model, 'phone_code')->textInput([
    'maxlength' => 8,
    'placeholder' => '+7',
])->hint(Yii::t('geo', 'The international dialing prefix. You can change it when a country updates it.')) ?>

<?= $form->field($model, 'currency')->textInput([
    'maxlength' => 3,
    'placeholder' => 'RUB',
    'style' => 'text-transform:uppercase',
])->hint(Yii::t('geo', 'ISO 4217 currency code. You can change it when a country switches currency.')) ?>

<?php
$sortField = $form->field($model, 'sort_order')->input('number');

$sortField->hint(Yii::t('geo', 'Order in lists and on the map. Zero means the default order.'));
echo $sortField;
?>

<div class="col-md-6 d-flex align-items-end">
    <?= $form->field($model, 'is_active')->checkbox()->hint(Yii::t('geo', 'Inactive countries stay in the catalog but are hidden from suggestions.')) ?>
</div>

<?= AliasInput::widget([
    'entity' => Country::ALIAS_ENTITY,
    'entityId' => $model->id,
    'name' => 'aliases',
    'ownName' => $model->name,
]) ?>

<?php
/*
 * Карта страны — просмотр. Координаты из каталога, маркер не двигается:
 * правка сдвинула бы страну относительно реальной, а импорт этого не
 * заметит — он привязывает запись по коду.
 */
?>
<div class="col-12">
    <label class="form-label d-block"><?= Yii::t('geo', 'On the map') ?></label>
    <?= GeoMap::widget([
        'model' => $model,
        'level' => $level,
        'editable' => false,
    ]) ?>
</div>

<div class="col-12 d-flex gap-2 mt-4">
    <button type="submit" class="btn btn-primary"><?= Yii::t('geo', 'Save') ?></button>
    <?= Html::a(Yii::t('geo', 'Back to list'), GeoUrl::to(['index']), ['class' => 'btn btn-outline-secondary']) ?>
</div>

<?php ActiveForm::end() ?>

<?php $this->endContent() ?>
