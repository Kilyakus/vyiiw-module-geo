<?php

/*
 * Карточка дома.
 *
 * @var yii\web\View $this
 * @var vyiiw\geo\Model\House $model
 */

use vyiiw\geo\Helper\GeoUrl;
use yii\helpers\Html;
use yii\widgets\DetailView;

$this->title = $model->getFullName();
$this->params['breadcrumbs'][] = ['label' => Yii::t('geo', 'Houses'), 'url' => GeoUrl::to(['index'])];
$this->params['breadcrumbs'][] = $this->title;
?>

<?php $this->beginContent(__DIR__ . '/../../shared/_admin_layout.php') ?>

<?= DetailView::widget([
    'model' => $model,
    'options' => ['class' => 'table table-striped table-bordered align-middle detail-view'],
    'attributes' => [
        [
            'attribute' => 'street_id',
            'value' => $model->street !== null ? $model->street->getDisplayName() : '',
        ],
        'number',
        'building',
        'postal_code',
        'latitude',
        'longitude',
        [
            'attribute' => 'is_active',
            'format' => 'raw',
            'value' => $model->is_active
                ? '<span class="badge bg-success">' . Yii::t('geo', 'Yes') . '</span>'
                : '<span class="badge bg-secondary">' . Yii::t('geo', 'No') . '</span>',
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
