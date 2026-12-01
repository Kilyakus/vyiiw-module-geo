<?php

/*
 * Список городов — как admin/index.php у user.
 *
 * @var yii\web\View $this
 * @var vyiiw\geo\Search\CitySearch $searchModel
 * @var yii\data\ActiveDataProvider $dataProvider
 */

use vyiiw\geo\Helper\GeoUrl;
use vyiiw\geo\Model\City;
use vyiiw\geo\Model\Country;
use vyiiw\geo\Model\Region;
use yii\bootstrap5\BootstrapIconAsset;
use yii\grid\ActionColumn;
use yii\grid\GridView;
use yii\helpers\Html;
use yii\widgets\Pjax;

$this->title = Yii::t('geo', 'Cities');
$this->params['breadcrumbs'][] = $this->title;

BootstrapIconAsset::register($this);
?>

<?php $this->beginContent(__DIR__ . '/../../shared/_admin_layout.php') ?>

<?php Pjax::begin() ?>
<div class="table-responsive">
    <?= GridView::widget([
        'dataProvider' => $dataProvider,
        'filterModel' => $searchModel,
        'layout' => "{items}\n{pager}",
        'tableOptions' => ['class' => 'table table-striped table-hover align-middle'],
        'columns' => [
            [
                'attribute' => 'name',
                'format' => 'raw',
                'value' => function ($model) {
                    return Html::a(
                        Html::encode($model->getDisplayName()),
                        GeoUrl::to(['view', 'id' => $model->id])
                    );
                },
            ],
            [
                'attribute' => 'region_id',
                'header' => Yii::t('geo', 'Region'),
                'value' => function (City $model) {
                    return $model->region !== null ? $model->region->getDisplayName() : '';
                },
                'filter' => Region::listData(),
                'options' => ['style' => 'width: 22%'],
            ],
            [
                'attribute' => 'type',
                'header' => Yii::t('geo', 'Type'),
                'value' => function (City $model) {
                    return $model->getTypeLabel();
                },
                'filter' => City::typeList(),
                'options' => ['style' => 'width: 16%'],
            ],
            [
                'attribute' => 'postal_code',
                'header' => Yii::t('geo', 'Postal code'),
                'options' => ['style' => 'width: 10%'],
            ],
            [
                'header' => Yii::t('geo', 'Coordinates'),
                'value' => function (City $model) {
                    return $model->latitude !== null ? $model->latitude . ', ' . $model->longitude : '';
                },
                'filter' => false,
                'enableSorting' => false,
                'options' => ['style' => 'width: 16%'],
            ],
            [
                'header' => Yii::t('geo', 'Streets'),
                'value' => function (City $model) {
                    return $model->getStreets()->count();
                },
                'filter' => false,
                'enableSorting' => false,
                'options' => ['style' => 'width: 8%'],
            ],
            [
                'class' => ActionColumn::class,

                'urlCreator' => function ($action, $model) {

                    return GeoUrl::to([$action, 'id' => $model->getPrimaryKey()]);

                },
                'template' => '{streets} {view} {update} {delete}',
                'buttons' => [
                    'streets' => function ($url, $model) {
                        return Html::a(
                            '<i class="bi bi-signpost-split"></i>',
                            GeoUrl::to(['streets', 'id' => $model->id]),
                            ['title' => Yii::t('geo', 'Streets'), 'data-pjax' => 0]
                        );
                    },
                    'view' => function ($url, $model) {
                        return Html::a('<i class="bi bi-eye"></i>', $url, ['title' => Yii::t('geo', 'View')]);
                    },
                    'update' => function ($url, $model) {
                        return Html::a('<i class="bi bi-pencil"></i>', $url, ['title' => Yii::t('geo', 'Edit')]);
                    },
                    'delete' => function ($url, $model) {
                        return Html::a('<i class="bi bi-trash"></i>', $url, [
                            'title' => Yii::t('geo', 'Delete'),
                            'data-method' => 'post',
                            'data-confirm' => Yii::t('geo', 'Are you sure?'),
                        ]);
                    },
                ],
                'options' => ['style' => 'width: 12%'],
            ],
        ],
    ]) ?>
</div>
<?php Pjax::end() ?>

<div class="mt-3">
    <?= Html::a(
        '<i class="bi bi-plus-lg"></i> ' . Yii::t('geo', 'New city'),
        GeoUrl::to(['create']),
        ['class' => 'btn btn-primary']
    ) ?>
</div>

<?php $this->endContent() ?>
