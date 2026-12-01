<?php

/*
 * Список улиц — как admin/index.php у user.
 *
 * @var yii\web\View $this
 * @var vyiiw\geo\Search\StreetSearch $searchModel
 * @var yii\data\ActiveDataProvider $dataProvider
 */

use vyiiw\geo\Helper\GeoUrl;
use vyiiw\geo\Model\City;
use vyiiw\geo\Model\Street;
use yii\bootstrap5\BootstrapIconAsset;
use yii\grid\ActionColumn;
use yii\grid\GridView;
use yii\helpers\Html;
use yii\widgets\Pjax;

$this->title = Yii::t('geo', 'Streets');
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
                'attribute' => 'city_id',
                'header' => Yii::t('geo', 'City'),
                'value' => function (Street $model) {
                    return $model->city !== null ? $model->city->getDisplayName() : '';
                },
                'filter' => City::listData(),
                'options' => ['style' => 'width: 26%'],
            ],
            [
                'attribute' => 'type',
                'header' => Yii::t('geo', 'Type'),
                'value' => function (Street $model) {
                    return $model->getTypeLabel();
                },
                'filter' => Street::typeList(),
                'options' => ['style' => 'width: 18%'],
            ],
            [
                'header' => Yii::t('geo', 'Houses'),
                'value' => function (Street $model) {
                    return $model->getHouses()->count();
                },
                'filter' => false,
                'enableSorting' => false,
                'options' => ['style' => 'width: 8%'],
            ],
            [
                'attribute' => 'postal_code',
                'header' => Yii::t('geo', 'Postal code'),
                'options' => ['style' => 'width: 12%'],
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
        '<i class="bi bi-plus-lg"></i> ' . Yii::t('geo', 'New street'),
        GeoUrl::to(['create']),
        ['class' => 'btn btn-primary']
    ) ?>
</div>

<?php $this->endContent() ?>
