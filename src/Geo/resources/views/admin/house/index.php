<?php

/*
 * Список домов — как admin/index.php у user.
 *
 * @var yii\web\View $this
 * @var vyiiw\geo\Search\HouseSearch $searchModel
 * @var yii\data\ActiveDataProvider $dataProvider
 */

use vyiiw\geo\Helper\GeoUrl;
use vyiiw\geo\Model\House;
use vyiiw\geo\Model\Street;
use yii\bootstrap5\BootstrapIconAsset;
use yii\grid\ActionColumn;
use yii\grid\GridView;
use yii\helpers\Html;
use yii\widgets\Pjax;

$this->title = Yii::t('geo', 'Houses');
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
                'attribute' => 'number',
                'header' => Yii::t('geo', 'Number'),
                'format' => 'raw',
                'value' => function ($model) {
                    return Html::a(
                        Html::encode($model->getFullName()),
                        GeoUrl::to(['view', 'id' => $model->id])
                    );
                },
                'options' => ['style' => 'width: 22%'],
            ],
            [
                'attribute' => 'building',
                'header' => Yii::t('geo', 'Building'),
                'options' => ['style' => 'width: 10%'],
            ],
            [
                'attribute' => 'street_id',
                'header' => Yii::t('geo', 'Street'),
                'value' => function (House $model) {
                    if ($model->street === null) {
                        return '';
                    }

                    return $model->street->city !== null
                        ? $model->street->city->getDisplayName() . ', ' . $model->street->getDisplayName()
                        : $model->street->getDisplayName();
                },
                'filter' => Street::listData(),
            ],
            [
                'attribute' => 'postal_code',
                'header' => Yii::t('geo', 'Postal code'),
                'options' => ['style' => 'width: 12%'],
            ],
            [
                'header' => Yii::t('geo', 'Coordinates'),
                'value' => function (House $model) {
                    return $model->latitude !== null ? $model->latitude . ', ' . $model->longitude : '';
                },
                'filter' => false,
                'enableSorting' => false,
                'options' => ['style' => 'width: 16%'],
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
        '<i class="bi bi-plus-lg"></i> ' . Yii::t('geo', 'New house'),
        GeoUrl::to(['create']),
        ['class' => 'btn btn-primary']
    ) ?>
</div>

<?php $this->endContent() ?>
