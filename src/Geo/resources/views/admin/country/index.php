<?php

/*
 * Список стран.
 *
 * Устроено как admin/index.php модуля user: GridView Bootstrap 5 внутри
 * общего каркаса (_admin_layout), фильтры — строка в шапке таблицы,
 * действия — ActionColumn с иконками.
 *
 * @var yii\web\View $this
 * @var vyiiw\geo\Search\CountrySearch $searchModel
 * @var yii\data\ActiveDataProvider $dataProvider
 */

use vyiiw\geo\Data\Continents;
use vyiiw\geo\Helper\Flag;
use vyiiw\geo\Helper\GeoUrl;
use yii\bootstrap5\BootstrapIconAsset;
use yii\grid\ActionColumn;
use yii\grid\GridView;
use yii\helpers\Html;
use yii\widgets\Pjax;

/** @var vyiiw\geo\Module $module */
$module = Yii::$app->getModule('geo');

$this->title = Yii::t('geo', 'Countries');
$this->params['breadcrumbs'][] = $this->title;

BootstrapIconAsset::register($this);
?>

<?php $this->beginContent(__DIR__ . '/../../shared/_admin_layout.php') ?>

<?php
/*
 * Сколько флагов на странице: по этому числу Helper\Flag решает, рисовать
 * SVG инлайном или ссылкой. Берём размер страницы, а не общее число стран:
 * GridView отдаёт одну страницу.
 */
$total = (int) $dataProvider->getPagination()->getPageSize();
?>
<?php Pjax::begin() ?>
<div class="table-responsive">
    <?= GridView::widget([
        'dataProvider' => $dataProvider,
        'filterModel' => $searchModel,
        'layout' => "{items}\n{pager}",
        'tableOptions' => ['class' => 'table table-striped table-hover align-middle'],
        'columns' => [
            [
                'attribute' => 'code',
                'header' => Yii::t('geo', 'Code'),
                'options' => ['style' => 'width: 6%'],
            ],
            [
                'attribute' => 'name',
                'format' => 'raw',
                'value' => function ($model) use ($total) {
                    // флаг — по ISO-коду: отдельной колонки в базе нет,
                    // файл называется так же, как `geo_country.code`
                    return Flag::html($model->code, [
                        'class' => 'geo-flag me-2',
                        'title' => $model->code,
                        'total' => $total,
                    ]) . Html::a(
                        Html::encode($model->getDisplayName()),
                        GeoUrl::to(['view', 'id' => $model->id])
                    );
                },
            ],
            [
                'attribute' => 'continent',
                'header' => Yii::t('geo', 'Continent'),
                'filter' => Continents::list(),
                'options' => ['style' => 'width: 13%'],
                'value' => function ($model) {
                    $continents = Continents::list();

                    return $continents[$model->continent] ?? $model->continent;
                },
            ],
            [
                'attribute' => 'phone_code',
                'header' => Yii::t('geo', 'Phone code'),
                'options' => ['style' => 'width: 9%'],
            ],
            [
                'header' => Yii::t('geo', 'Regions'),
                'format' => 'raw',
                'value' => function ($model) {
                    $count = $model->getRegions()->count();

                    return Html::a($count, GeoUrl::to(['regions', 'id' => $model->id]));
                },
                'options' => ['style' => 'width: 10%'],
                'filter' => false,
                'enableSorting' => false,
            ],
            [
                'attribute' => 'is_active',
                'header' => Yii::t('geo', 'Active'),
                'format' => 'raw',
                'value' => function ($model) {
                    return $model->is_active
                        ? '<i class="bi bi-check-lg text-success"></i>'
                        : '<i class="bi bi-dash text-muted"></i>';
                },
                'filter' => [1 => Yii::t('geo', 'Yes'), 0 => Yii::t('geo', 'No')],
                'options' => ['style' => 'width: 8%'],
            ],
            [
                'class' => ActionColumn::class,

                'urlCreator' => function ($action, $model) {

                    return GeoUrl::to([$action, 'id' => $model->getPrimaryKey()]);

                },
                'template' => '{regions} {view} {update} {delete}',
                'buttons' => [
                    'regions' => function ($url, $model) {
                        return Html::a(
                            '<i class="bi bi-diagram-3"></i>',
                            GeoUrl::to(['regions', 'id' => $model->id]),
                            ['title' => Yii::t('geo', 'Regions'), 'data-pjax' => 0]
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
                'options' => ['style' => 'width: 8%'],
            ],
        ],
    ]) ?>
</div>
<?php Pjax::end() ?>

<div class="mt-3">
    <?= Html::a(
        '<i class="bi bi-plus-lg"></i> ' . Yii::t('geo', 'New country'),
        GeoUrl::to(['create']),
        ['class' => 'btn btn-primary']
    ) ?>
</div>

<?php $this->endContent() ?>
