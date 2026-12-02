<?php

/*
 * Форма страны.
 *
 * ActiveForm в Bootstrap 5 сам расставляет .form-label / .form-control,
 * поэтому инлайновых стилей здесь больше нет.
 *
 * @var yii\web\View $this
 * @var vyiiw\geo\Model\Country $model
 */

use vyiiw\geo\Data\Continents;
use vyiiw\geo\Helper\Flag;
use vyiiw\geo\Helper\FormLock;
use vyiiw\geo\Helper\GeoUrl;
use vyiiw\geo\Model\Country;
use vyiiw\geo\Widget\AliasInput;
use vyiiw\geo\Widget\GeoMap;
use vyiiw\geo\Widget\TranslationInput;
use yii\helpers\Html;
use yii\helpers\Url;
use yii\widgets\ActiveForm;

$this->title = $model->isNewRecord ? Yii::t('geo', 'New country') : $model->getDisplayName();
$this->params['breadcrumbs'][] = ['label' => Yii::t('geo', 'Countries'), 'url' => GeoUrl::to(['index'])];
$this->params['breadcrumbs'][] = $this->title;

$isNew = $model->isNewRecord;
$level = 'country';
?>

<?php $this->beginContent(__DIR__ . '/../../shared/_admin_layout.php') ?>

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
 * Код и флаг — рядом: флаг определяется кодом (`resources/flags/{code}.svg`),
 * и при смене кода его видно сразу, без сохранения. Поле ввода живёт в
 * своей колонке, флаг — превью справа от него.
 *
 * После сохранения код заблокирован: по нему импорт находит страну, и
 * правка кода отвязала бы запись от OSM — следующий клик по карте завёл
 * бы её заново.
 */
$codeField = $form->field($model, 'code')->textInput(FormLock::attributes($level, 'code', $isNew, [
    'maxlength' => 2,
    'placeholder' => 'RU',
    'style' => 'text-transform:uppercase',
    'id' => 'country-code-input',
]));

if (FormLock::isLocked($level, 'code', $isNew)) {
    $codeField->hint(FormLock::reason('code'));
}
?>
<div class="col-md-6">
    <div class="d-flex align-items-start gap-3">
        <div class="flex-grow-1"><?= $codeField ?></div>
        <div class="pt-4" id="country-flag-preview">
            <?= Flag::html($model->code, ['class' => 'geo-flag shadow-sm rounded', 'width' => 40, 'height' => 30, 'title' => $model->code]) ?>
        </div>
    </div>
</div>
<?= TranslationInput::widget([
    'entity' => Country::ALIAS_ENTITY,
    'entityId' => $model->id,
    'model' => $model,
    'attribute' => 'name',
]) ?>
<?php // список континентов — единый источник: форма, миграция, фильтры ?>
<?= $form->field($model, 'continent')->dropDownList(Continents::list(), ['prompt' => '—']) ?>
<?= $form->field($model, 'phone_code')->textInput(['maxlength' => 8, 'placeholder' => '+7']) ?>
<?= $form->field($model, 'currency')->textInput(['maxlength' => 3, 'placeholder' => 'RUB']) ?>
<?= $form->field($model, 'timezone')->textInput(['maxlength' => 64, 'placeholder' => 'Asia/Yekaterinburg']) ?>
<?php
$sortField = $form->field($model, 'sort_order')->input('number', FormLock::attributes($level, 'sort_order', $isNew));

if (FormLock::isLocked($level, 'sort_order', $isNew)) {
    $sortField->hint(FormLock::reason('sort_order'));
}

echo $sortField;
?>

<?php
/*
 * Координаты — центр страны из OSM. Правка руками сдвигает страну на
 * карте относительно реальной, а импорт этого не замечает: он привязывает
 * запись по коду и координаты не пересчитывает. Поэтому после сохранения
 * поля заблокированы.
 */
foreach (['latitude', 'longitude'] as $attribute) {
    $field = $form->field($model, $attribute)->textInput(
        FormLock::attributes($level, $attribute, $isNew, ['step' => 'any'])
    );

    if (FormLock::isLocked($level, $attribute, $isNew)) {
        $field->hint(FormLock::reason($attribute, $level));
    }

    echo $field;
}
?>

<div class="col-md-6 d-flex align-items-end">
    <?= $form->field($model, 'is_active')->checkbox() ?>
</div>

<?= AliasInput::widget([
    'entity' => Country::ALIAS_ENTITY,
    'entityId' => $model->id,
    'name' => 'aliases',
    'ownName' => $model->name,
]) ?>

<?php
/*
 * Карта — после полей и до кнопок: администратор видит, где страна, и
 * сразу замечает, если координаты уехали. Кадр подгоняется под границы
 * страны, а не ставит маркер в центре: «Россия» целиком в границах,
 * а не точка посреди Сибири.
 *
 * Новую страну показывать нечем — координат ещё нет, поэтому карта
 * появляется после первого сохранения.
 */
if (!$isNew): ?>
    <div class="col-12">
        <label class="form-label d-block"><?= Yii::t('geo', 'On the map') ?></label>
        <?= GeoMap::widget([
            'model' => $model,
            'level' => $level,
            'editable' => false,
        ]) ?>
    </div>
<?php endif; ?>

<div class="col-12 d-flex gap-2 mt-4">
    <button type="submit" class="btn btn-primary"><?= Yii::t('geo', 'Save') ?></button>

    <?php if (!$isNew): ?>
        <?= Html::a(
            Yii::t('geo', 'Regions ({n})', ['n' => $model->getRegions()->count()]),
            GeoUrl::to(['regions', 'id' => $model->id]),
            ['class' => 'btn btn-outline-secondary']
        ) ?>
    <?php endif; ?>

    <?= Html::a(Yii::t('geo', 'Back to list'), GeoUrl::to(['index']), ['class' => 'btn btn-outline-secondary']) ?>
</div>

<?php ActiveForm::end() ?>

<?php
/*
 * Живое превью флага по коду.
 *
 * Раньше сюда встраивалась карта «код → разметка флага» на все 249 стран:
 * страница весила 1,9 МБ, потому что полный каталог SVG лежит рядом с
 * полем ввода одного кода. Теперь превью запрашивает ровно один файл —
 * тот, который нужен:
 *
 *   GET /geo/flag/ru → image/svg+xml (или 404)
 *
 * Запрос идёт с задержкой 250 мс после последнего нажатия: пока код
 * набирают, за файлом не ходим. Ответ кешируется браузером, и повторный
 * набор того же кода уже не запрашивает ничего.
 */
$this->registerJs(
    '(function(){'
    . 'var input=document.getElementById("country-code-input");'
    . 'var box=document.getElementById("country-flag-preview");'
    . 'if(!input||!box||input.disabled){return;}'
    . 'var timer=null,last=null;'
    . 'input.addEventListener("input",function(){'
    . '  var code=input.value.toUpperCase().replace(/[^A-Z]/g,"").slice(0,2);'
    . '  clearTimeout(timer);'
    . '  if(code.length<2){box.innerHTML="";return;}'
    . '  if(code===last){return;}'
    . '  timer=setTimeout(function(){'
    . '    last=code;'
    . '    var img=document.createElement("img");'
    . '    img.className="geo-flag shadow-sm rounded";'
    . '    img.width=40;img.height=30;img.alt=code;img.title=code;'
    . '    img.onerror=function(){box.innerHTML="";};'
    . '    img.src="' . Url::to(['/geo/flag/render']) . '?code="+code;'
    . '    box.innerHTML="";'
    . '    box.appendChild(img);'
    . '  },250);'
    . '});'
    . '})();',
    \yii\web\View::POS_READY,
    'geo-country-flag-preview'
);
?>

<?php $this->endContent() ?>
