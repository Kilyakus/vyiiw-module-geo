<?php

/*
 * Карточка континента.
 *
 * Как страница страны: иконка материка, переводы, карта с границами и
 * список стран. Правка — только переводы (кнопка в шапке), потому что
 * список континентов задан справочником, а не таблицей.
 *
 * @var yii\web\View $this
 * @var string $code
 * @var string $name
 * @var array<string, string> $translations
 * @var vyiiw\geo\Model\Country[] $countries
 * @var array|null $bounds
 */

use vyiiw\geo\Helper\ContinentIcon;
use vyiiw\geo\Helper\Flag;
use vyiiw\geo\Helper\GeoUrl;
use vyiiw\geo\Widget\GeoMap;
use yii\helpers\Html;

$this->title = $name;
$this->params['breadcrumbs'][] = ['label' => Yii::t('geo', 'Continents'), 'url' => GeoUrl::to(['index'])];
$this->params['breadcrumbs'][] = $name;
?>

<?php $this->beginContent(__DIR__ . '/../../shared/_admin_layout.php') ?>

<div class="d-flex flex-wrap align-items-center gap-3 mb-3">
    <?= ContinentIcon::html($code, ['width' => 72, 'height' => 72, 'title' => $name]) ?>

    <div class="flex-grow-1">
        <div class="h4 m-0"><?= Html::encode($name) ?></div>
        <div class="text-body-secondary small">
            <?= Yii::t('geo', 'Code: {code}', ['code' => $code]) ?>
            ·
            <?= Yii::t('geo', 'Countries: {n}', ['n' => count($countries)]) ?>
        </div>
    </div>

    <div class="d-flex gap-2">
        <?= Html::a(
            Yii::t('geo', 'Translations'),
            GeoUrl::to(['update', 'code' => $code]),
            ['class' => 'btn btn-primary']
        ) ?>
        <?= Html::a(
            Yii::t('geo', 'Countries'),
            GeoUrl::to(['country/index', 'CountrySearch[continent]' => $code]),
            ['class' => 'btn btn-outline-secondary']
        ) ?>
    </div>
</div>

<?php if ($translations !== []): ?>
    <div class="mb-3">
        <?php foreach ($translations as $language => $translation): ?>
            <span class="badge text-bg-light border me-1">
                <?= Html::encode(mb_strtoupper($language)) ?>: <?= Html::encode($translation) ?>
            </span>
        <?php endforeach; ?>
    </div>
<?php else: ?>
    <p class="text-body-secondary fst-italic mb-3"><?= Yii::t('geo', 'No translations') ?></p>
<?php endif; ?>

<?php
/*
 * Карта материка. Границы заданы в справочнике и передаются виджету
 * напрямую — сервис спрашивать не нужно, у континента нет строки в
 * таблице и нечего кэшировать.
 *
 * `editable = false`: координат у континента нет вовсе, маркер ставить
 * некуда, а кадр всегда показывает материк целиком.
 */
?>
<label class="form-label d-block"><?= Yii::t('geo', 'On the map') ?></label>
<?= GeoMap::widget([
    'model' => null,
    'level' => 'continent',
    'bounds' => $bounds,
    'editable' => false,
    'height' => 460,
]) ?>

<?php if ($countries !== []): ?>
    <h5 class="mt-4"><?= Yii::t('geo', 'Countries') ?></h5>
    <div class="d-flex flex-wrap gap-1">
        <?php foreach ($countries as $country): ?>
            <?= Html::a(
                Flag::html($country->code, ['width' => 20, 'height' => 15, 'class' => 'geo-flag rounded-sm']) . ' ' . Html::encode($country->getDisplayName()),
                GeoUrl::to(['country/view', 'id' => $country->id]),
                ['class' => 'btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-2']
            ) ?>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php $this->endContent() ?>
