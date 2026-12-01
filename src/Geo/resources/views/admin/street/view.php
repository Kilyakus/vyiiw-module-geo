<?php

/*
 * Карточка улицы.
 *
 * @var yii\web\View $this
 * @var vyiiw\geo\Model\Street $model
 */

use vyiiw\geo\Helper\GeoUrl;
use yii\helpers\Html;
use yii\widgets\DetailView;

$this->title = $model->getDisplayName();
$this->params['breadcrumbs'][] = ['label' => Yii::t('geo', 'Streets'), 'url' => GeoUrl::to(['index'])];
$this->params['breadcrumbs'][] = $this->title;
?>

<?php $this->beginContent(__DIR__ . '/../../shared/_admin_layout.php') ?>

<?= DetailView::widget([
    'model' => $model,
    'options' => ['class' => 'table table-striped table-bordered align-middle detail-view'],
    'attributes' => [
        [
            'attribute' => 'city_id',
            'value' => $model->city !== null ? $model->city->getDisplayName() : '',
        ],
        [
            'attribute' => 'type',
            'value' => $model->getTypeLabel(),
        ],
        'postal_code',
        [
            'label' => Yii::t('geo', 'Houses'),
            'value' => $model->getHouses()->count(),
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
