<?php

/*
 * Список континентов.
 *
 * Тот же GridView, что у стран, регионов, городов, улиц и домов: Pjax,
 * строка фильтров в шапке, ActionColumn с иконками. Разница только в
 * данных — провайдер строится из справочника, а не из таблицы.
 *
 * @var yii\web\View $this
 * @var vyiiw\geo\Search\ContinentSearch $searchModel
 * @var yii\data\ArrayDataProvider $dataProvider
 */

use vyiiw\geo\Data\Continents;
use vyiiw\geo\Helper\ContinentIcon;
use vyiiw\geo\Helper\GeoUrl;
use vyiiw\geo\Model\Country;
use yii\bootstrap5\BootstrapIconAsset;
use yii\grid\ActionColumn;
use yii\grid\GridView;
use yii\helpers\Html;
use yii\widgets\Pjax;

$this->title = Yii::t('geo', 'Continents');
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
                'attribute' => 'code',
                'header' => Yii::t('geo', 'Code'),
                'options' => ['style' => 'width: 6%'],
            ],
            [
                'attribute' => 'name',
                'format' => 'raw',
                'value' => function ($row) {
                    // иконка — по коду континента: файл называется так же
                    return ContinentIcon::html($row['code'], [
                        'class' => 'geo-continent-icon me-2',
                        'width' => 28,
                        'height' => 28,
                        'title' => $row['name'],
                    ]) . Html::a(
                        Html::encode($row['name']),
                        GeoUrl::to(['view', 'code' => $row['code']])
                    );
                },
            ],
            [
                'attribute' => 'translations',
                'header' => Yii::t('geo', 'Translations'),
                'format' => 'raw',
                'filter' => false,
                'enableSorting' => false,
                'options' => ['style' => 'width: 30%'],
                'value' => function ($row) {
                    if ($row['translations'] === []) {
                        return Html::tag('span', Yii::t('geo', 'No translations'), [
                            'class' => 'text-body-secondary fst-italic small',
                        ]);
                    }

                    $parts = [];

                    foreach ($row['translations'] as $language => $translation) {
                        $parts[] = Html::tag(
                            'span',
                            mb_strtoupper($language) . ': ' . Html::encode($translation),
                            ['class' => 'badge text-bg-light border me-1']
                        );
                    }

                    return implode('', $parts);
                },
            ],
            [
                'attribute' => 'countries',
                'header' => Yii::t('geo', 'Countries'),
                'format' => 'raw',
                'filter' => false,
                'enableSorting' => false,
                'options' => ['style' => 'width: 10%'],
                'value' => function ($row) {
                    return Html::a(
                        $row['countries'],
                        GeoUrl::to(['view', 'code' => $row['code']])
                    );
                },
            ],
            [
                'class' => ActionColumn::class,

                'urlCreator' => function ($action, $row) {
                    return GeoUrl::to([$action, 'code' => $row['code']]);
                },
                // континент не удаляется и не создаётся: он задан
                // справочником и есть всегда
                'template' => '{view} {update}',
                'buttons' => [
                    'view' => function ($url) {
                        return Html::a('<i class="bi bi-eye"></i>', $url, [
                            'title' => Yii::t('geo', 'View'),
                            'data-pjax' => 0,
                        ]);
                    },
                    'update' => function ($url) {
                        return Html::a('<i class="bi bi-pencil"></i>', $url, [
                            'title' => Yii::t('geo', 'Translations'),
                            'data-pjax' => 0,
                        ]);
                    },
                ],
                'options' => ['style' => 'width: 8%'],
            ],
        ],
    ]) ?>
</div>
<?php Pjax::end() ?>

<div class="mt-3 text-body-secondary small">
    <i class="bi bi-info-circle"></i>
    <?= Yii::t('geo', 'Continents are fixed: only name translations are edited.') ?>
</div>

<?php $this->endContent() ?>
