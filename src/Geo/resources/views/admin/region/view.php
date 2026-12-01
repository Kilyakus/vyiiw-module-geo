<?php

/*
 * Карточка региона.
 *
 * @var yii\web\View $this
 * @var vyiiw\geo\Model\Region $model
 */

use vyiiw\geo\Helper\GeoUrl;
use yii\helpers\Html;
use yii\widgets\DetailView;

$this->title = $model->getDisplayName();
$this->params['breadcrumbs'][] = ['label' => Yii::t('geo', 'Regions'), 'url' => GeoUrl::to(['index'])];
$this->params['breadcrumbs'][] = $this->title;
?>

<?php $this->beginContent(__DIR__ . '/../../shared/_admin_layout.php') ?>

<?= DetailView::widget([
    'model' => $model,
    'options' => ['class' => 'table table-striped table-bordered align-middle detail-view'],
    'attributes' => [
        [
            'attribute' => 'country_id',
            'value' => $model->country !== null ? $model->country->getDisplayName() : '',
        ],
        [
            'attribute' => 'parent_id',
            'value' => $model->parent !== null ? $model->parent->getDisplayName() : '',
        ],
        'code',
        [
            'attribute' => 'type',
            'value' => $model->getTypeLabel(),
        ],
        'latitude',
        'longitude',
        [
            'label' => Yii::t('geo', 'Cities'),
            'value' => $model->getCities()->count(),
        ],
    ],
]) ?>

<div class="d-flex gap-2 mt-3">
    <?= Html::a(
        '<i class="bi bi-pencil"></i> ' . Yii::t('geo', 'Edit'),
        GeoUrl::to(['update', 'id' => $model->id]),
        ['class' => 'btn btn-primary']
    ) ?>
    <?= Html::a(Yii::t('geo', 'Back to list'), GeoUrl::to(['index']), ['class' => 'btn btn-outline-secondary']) ?>
</div>

<?php $this->endContent() ?>
