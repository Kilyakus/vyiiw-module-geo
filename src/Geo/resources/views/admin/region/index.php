<?php
/*
 * @var yii\web\View $this
 * @var vyiiw\geo\Search\RegionSearch $searchModel
 * @var yii\data\ActiveDataProvider $dataProvider
 */
use vyiiw\geo\Model\Country;
use vyiiw\geo\Model\Region;
use yii\helpers\Html;

$this->title = Yii::t('geo', 'Regions');
?>
<h1 class="geo-admin__title" style="margin:0 0 16px"><?= Html::encode($this->title) ?></h1>

<?= $this->render('@vyiiw/geo/resources/views/shared/_filter', [
    'searchModel' => $searchModel,
    'fields' => [
        'name' => ['label' => Yii::t('geo', 'Name')],
        'country_id' => ['type' => 'select', 'label' => Yii::t('geo', 'Country'), 'options' => Country::listData()],
    ],
]) ?>

<?= $this->render('@vyiiw/geo/resources/views/shared/_grid', [
    'dataProvider' => $dataProvider,
    'columns' => [
        'name' => ['label' => Yii::t('geo', 'Name')],
        'country' => [
            'label' => Yii::t('geo', 'Country'),
            'value' => static function (Region $model) {
                return $model->country !== null ? $model->country->getDisplayName() : '';
            },
        ],
        'type' => [
            'label' => Yii::t('geo', 'Type'),
            'value' => static function (Region $model) {
                return $model->getTypeLabel();
            },
        ],
        'cities' => [
            'label' => Yii::t('geo', 'Cities'),
            'value' => static function (Region $model) {
                return $model->getCities()->count();
            },
        ],
    ],
    'actions' => [
        ['label' => Yii::t('geo', 'Edit'), 'url' => ['update', 'id' => '{id}']],
        ['label' => Yii::t('geo', 'Delete'), 'url' => ['delete', 'id' => '{id}'], 'method' => 'post', 'class' => 'geo-btn--danger'],
    ],
    'createUrl' => ['create'],
    'createLabel' => Yii::t('geo', 'New region'),
]) ?>
