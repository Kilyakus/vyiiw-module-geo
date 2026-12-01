<?php

/*
 * Карточка страны.
 *
 * Вместо самодельной таблицы с инлайновыми стилями — DetailView:
 * он сам рисует Bootstrap-таблицу, а атрибуты подписывает из
 * attributeLabels() модели.
 *
 * @var yii\web\View $this
 * @var vyiiw\geo\Model\Country $model
 */

use vyiiw\geo\Helper\Flag;
use vyiiw\geo\Helper\GeoUrl;
use yii\helpers\Html;
use yii\widgets\DetailView;

$this->title = $model->getDisplayName();
$this->params['breadcrumbs'][] = ['label' => Yii::t('geo', 'Countries'), 'url' => GeoUrl::to(['index'])];
$this->params['breadcrumbs'][] = $this->title;
?>

<?php $this->beginContent(__DIR__ . '/../../shared/_admin_layout.php') ?>

<?= DetailView::widget([
    'model' => $model,
    'options' => ['class' => 'table table-striped table-bordered align-middle detail-view'],
    'attributes' => [
        [
            'attribute' => 'code',
            'format' => 'raw',
            'value' => Flag::html($model->code, [
                'class' => 'geo-flag shadow-sm rounded me-2',
                'width' => 32,
                'height' => 24,
                'title' => $model->code,
            ]) . Html::encode($model->code),
        ],
        // название с флагом рядом: флаг — по коду, отдельной колонки нет
        [
            'attribute' => 'name',
            'format' => 'raw',
            'value' => Flag::html($model->code, [
                'class' => 'geo-flag me-2',
                'width' => 24,
                'height' => 18,
                'title' => $model->code,
            ]) . Html::encode($model->getDisplayName()),
        ],
        'continent',
        'phone_code',
        'currency',
        'timezone',
        'latitude',
        'longitude',
        [
            'attribute' => 'is_active',
            'format' => 'raw',
            'value' => $model->is_active
                ? '<span class="badge bg-success">' . Yii::t('geo', 'Yes') . '</span>'
                : '<span class="badge bg-secondary">' . Yii::t('geo', 'No') . '</span>',
        ],
        [
            'label' => Yii::t('geo', 'Regions'),
            'format' => 'raw',
            'value' => Html::a(
                $model->getRegions()->count(),
                GeoUrl::to(['regions', 'id' => $model->id])
            ),
        ],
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
