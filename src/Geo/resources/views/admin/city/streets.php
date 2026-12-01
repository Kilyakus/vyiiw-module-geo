<?php

/*
 * Улицы города.
 *
 * @var yii\web\View $this
 * @var vyiiw\geo\Model\City $city
 * @var vyiiw\geo\Model\Street[] $streets
 */

use vyiiw\geo\Helper\GeoUrl;
use yii\bootstrap5\BootstrapIconAsset;
use yii\data\ArrayDataProvider;
use yii\grid\ActionColumn;
use yii\grid\GridView;
use yii\helpers\Html;

$this->title = Yii::t('geo', 'Streets of {name}', ['name' => $city->getDisplayName()]);
$this->params['breadcrumbs'][] = ['label' => Yii::t('geo', 'Cities'), 'url' => GeoUrl::to(['city/index'])];
$this->params['breadcrumbs'][] = ['label' => $city->getDisplayName(), 'url' => GeoUrl::to(['city/view', 'id' => $city->id])];
$this->params['breadcrumbs'][] = Yii::t('geo', 'Streets');

BootstrapIconAsset::register($this);

$dataProvider = new ArrayDataProvider([
    'allModels' => $streets,
    'pagination' => false,
    'sort' => [
        'attributes' => ['name', 'type', 'id'],
        'defaultOrder' => ['name' => SORT_ASC],
    ],
]);
?>

<?php $this->beginContent(__DIR__ . '/../../shared/_admin_layout.php') ?>

<div class="table-responsive">
    <?= GridView::widget([
        'dataProvider' => $dataProvider,
        'layout' => "{items}",
        'tableOptions' => ['class' => 'table table-striped table-hover align-middle'],
        'columns' => [
            [
                'attribute' => 'name',
                'format' => 'raw',
                'value' => function ($model) {
                    return Html::a(
                        Html::encode($model->getDisplayName()),
                        GeoUrl::to(['street/view', 'id' => $model->id])
                    );
                },
            ],
            [
                'attribute' => 'type',
                'value' => function ($model) {
                    return $model->getTypeLabel();
                },
            ],
            [
                'header' => Yii::t('geo', 'Houses'),
                'value' => function ($model) {
                    return count($model->houses);
                },
            ],
            [
                'class' => ActionColumn::class,
                'template' => '{update}',
                'buttons' => [
                    'update' => function ($url, $model) {
                        return Html::a(
                            '<i class="bi bi-pencil"></i>',
                            GeoUrl::to(['street/update', 'id' => $model->id]),
                            ['title' => Yii::t('geo', 'Edit')]
                        );
                    },
                ],
                'options' => ['style' => 'width: 5%'],
            ],
        ],
    ]) ?>
</div>

<div class="d-flex gap-2 mt-3">
    <?= Html::a(
        '<i class="bi bi-plus-lg"></i> ' . Yii::t('geo', 'New street'),
        GeoUrl::to(['street/create', 'city_id' => $city->id]),
        ['class' => 'btn btn-primary']
    ) ?>
    <?= Html::a(
        Yii::t('geo', 'Back'),
        GeoUrl::to(['city/update', 'id' => $city->id]),
        ['class' => 'btn btn-outline-secondary']
    ) ?>
</div>

<?php $this->endContent() ?>
