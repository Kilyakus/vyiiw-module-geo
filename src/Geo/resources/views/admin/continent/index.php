<?php

/*
 * Список континентов.
 *
 * Раздел выглядит как обычный справочник, хотя таблицы за ним нет:
 * карточки с иконкой материка, названием, переводами и числом стран.
 * Правятся только переводы — само название и состав заданы в справочнике.
 *
 * @var yii\web\View $this
 * @var array $items [['code', 'name', 'translations', 'countries'], …]
 */

use vyiiw\geo\Helper\ContinentIcon;
use vyiiw\geo\Helper\GeoUrl;
use yii\helpers\Html;

$this->title = Yii::t('geo', 'Continents');
$this->params['breadcrumbs'][] = $this->title;
?>

<?php $this->beginContent(__DIR__ . '/../../shared/_admin_layout.php') ?>

<div class="row g-3">
    <?php foreach ($items as $item): ?>
        <?php
        $code = $item['code'];
        $detail = [];

        foreach ($item['translations'] as $language => $translation) {
            $detail[] = mb_strtoupper($language) . ': ' . $translation;
        }
        ?>
        <div class="col-md-6 col-xl-4">
            <div class="card h-100">
                <div class="card-body d-flex gap-3">
                    <div class="flex-shrink-0">
                        <?= Html::a(
                            ContinentIcon::html($code, ['width' => 56, 'height' => 56, 'title' => $item['name']]),
                            GeoUrl::to(['view', 'code' => $code]),
                            ['class' => 'd-inline-block']
                        ) ?>
                    </div>
                    <div class="flex-grow-1 min-w-0">
                        <h5 class="card-title mb-1">
                            <?= Html::a(Html::encode($item['name']), GeoUrl::to(['view', 'code' => $code])) ?>
                        </h5>
                        <div class="text-body-secondary small mb-2">
                            <?= Yii::t('geo', 'Countries: {n}', ['n' => $item['countries']]) ?>
                        </div>
                        <?php if ($detail !== []): ?>
                            <div class="small text-body-secondary text-truncate" title="<?= Html::encode(implode(' · ', $detail)) ?>">
                                <?= Html::encode(implode(' · ', $detail)) ?>
                            </div>
                        <?php else: ?>
                            <div class="small text-body-secondary fst-italic">
                                <?= Yii::t('geo', 'No translations') ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="card-footer d-flex gap-2 py-2">
                    <?= Html::a(
                        Yii::t('geo', 'Translations'),
                        GeoUrl::to(['update', 'code' => $code]),
                        ['class' => 'btn btn-sm btn-outline-primary']
                    ) ?>
                    <?= Html::a(
                        Yii::t('geo', 'Countries'),
                        GeoUrl::to(['view', 'code' => $code]),
                        ['class' => 'btn btn-sm btn-outline-secondary']
                    ) ?>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<?php $this->endContent() ?>
