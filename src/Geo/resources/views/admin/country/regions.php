<?php

/*
 * Регионы страны.
 *
 * Список приходит массивом (контроллер отдаёт ->all()), поэтому здесь
 * ArrayDataProvider — GridView умеет работать и с ним, а сортировка
 * уже сделана в запросе (->ordered()).
 *
 * @var yii\web\View $this
 * @var vyiiw\geo\Model\Country $country
 * @var vyiiw\geo\Model\Region[] $regions
 */

use vyiiw\geo\Helper\GeoUrl;
use yii\bootstrap5\BootstrapIconAsset;
use yii\data\ArrayDataProvider;
use yii\grid\ActionColumn;
use yii\grid\GridView;
use yii\helpers\Html;

$this->title = Yii::t('geo', 'Regions of {name}', ['name' => $country->getDisplayName()]);
$this->params['breadcrumbs'][] = ['label' => Yii::t('geo', 'Countries'), 'url' => GeoUrl::to(['country/index'])];
$this->params['breadcrumbs'][] = ['label' => $country->getDisplayName(), 'url' => GeoUrl::to(['country/view', 'id' => $country->id])];
$this->params['breadcrumbs'][] = Yii::t('geo', 'Regions');

BootstrapIconAsset::register($this);

$dataProvider = new ArrayDataProvider([
    'allModels' => $regions,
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
                        GeoUrl::to(['region/view', 'id' => $model->id])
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
                'header' => Yii::t('geo', 'Cities'),
                'value' => function ($model) {
                    return count($model->cities);
                },
                'footer' => '',
            ],
            [
                'class' => ActionColumn::class,
                'template' => '{update}',
                'buttons' => [
                    'update' => function ($url, $model) {
                        return Html::a(
                            '<i class="bi bi-pencil"></i>',
                            GeoUrl::to(['region/update', 'id' => $model->id]),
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
        '<i class="bi bi-plus-lg"></i> ' . Yii::t('geo', 'New region'),
        GeoUrl::to(['region/create', 'country_id' => $country->id]),
        ['class' => 'btn btn-primary']
    ) ?>
    <?= Html::a(
        Yii::t('geo', 'Back'),
        GeoUrl::to(['country/update', 'id' => $country->id]),
        ['class' => 'btn btn-outline-secondary']
    ) ?>
</div>

<?php $this->endContent() ?>
