<?php

/*
 * Список регионов — как admin/index.php у user.
 *
 * @var yii\web\View $this
 * @var vyiiw\geo\Search\RegionSearch $searchModel
 * @var yii\data\ActiveDataProvider $dataProvider
 */

use vyiiw\geo\Helper\GeoUrl;
use vyiiw\geo\Model\Country;
use vyiiw\geo\Model\Region;
use yii\bootstrap5\BootstrapIconAsset;
use yii\grid\ActionColumn;
use yii\grid\GridView;
use yii\helpers\Html;
use yii\widgets\Pjax;

$this->title = Yii::t('geo', 'Regions');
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
                'attribute' => 'country_id',
                'header' => Yii::t('geo', 'Country'),
                'value' => function (Region $model) {
                    return $model->country !== null ? $model->country->getDisplayName() : '';
                },
                'filter' => Country::listData(),
                'options' => ['style' => 'width: 24%'],
            ],
            [
                'attribute' => 'type',
                'header' => Yii::t('geo', 'Type'),
                'value' => function (Region $model) {
                    return $model->getTypeLabel();
                },
                'filter' => Region::typeList(),
                'options' => ['style' => 'width: 20%'],
            ],
            [
                'header' => Yii::t('geo', 'Cities'),
                'value' => function (Region $model) {
                    return $model->getCities()->count();
                },
                'filter' => false,
                'enableSorting' => false,
                'options' => ['style' => 'width: 10%'],
            ],
            [
                'class' => ActionColumn::class,

                'urlCreator' => function ($action, $model) {

                    return GeoUrl::to([$action, 'id' => $model->getPrimaryKey()]);

                },
                'template' => '{view} {update} {delete}',
                'buttons' => [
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
                'options' => ['style' => 'width: 10%'],
            ],
        ],
    ]) ?>
</div>
<?php Pjax::end() ?>

<div class="mt-3">
    <?= Html::a(
        '<i class="bi bi-plus-lg"></i> ' . Yii::t('geo', 'New region'),
        GeoUrl::to(['create']),
        ['class' => 'btn btn-primary']
    ) ?>
</div>

<?php $this->endContent() ?>
