<?php
/*
 * @var yii\web\View $this
 * @var vyiiw\geo\Search\StreetSearch $searchModel
 * @var yii\data\ActiveDataProvider $dataProvider
 */
use vyiiw\geo\Model\City;
use vyiiw\geo\Model\Street;
use yii\helpers\Html;

$this->title = Yii::t('geo', 'Streets');
?>
<h1 class="geo-admin__title" style="margin:0 0 16px"><?= Html::encode($this->title) ?></h1>

<?= $this->render('@vyiiw/geo/resources/views/shared/_filter', [
    'searchModel' => $searchModel,
    'fields' => [
        'name' => ['label' => Yii::t('geo', 'Name')],
        'city_id' => ['type' => 'select', 'label' => Yii::t('geo', 'City'), 'options' => City::listData()],
    ],
]) ?>

<?= $this->render('@vyiiw/geo/resources/views/shared/_grid', [
    'dataProvider' => $dataProvider,
    'columns' => [
        'name' => ['label' => Yii::t('geo', 'Name')],
        'city' => [
            'label' => Yii::t('geo', 'City'),
            'value' => static function (Street $model) {
                return $model->city !== null ? $model->city->getDisplayName() : '';
            },
        ],
        'type' => [
            'label' => Yii::t('geo', 'Type'),
            'value' => static function (Street $model) {
                return $model->getTypeLabel();
            },
        ],
        'houses' => [
            'label' => Yii::t('geo', 'Houses'),
            'value' => static function (Street $model) {
                return $model->getHouses()->count();
            },
        ],
        'postal_code' => ['label' => Yii::t('geo', 'Postal code')],
    ],
    'actions' => [
        ['label' => Yii::t('geo', 'Edit'), 'url' => ['update', 'id' => '{id}']],
        ['label' => Yii::t('geo', 'Delete'), 'url' => ['delete', 'id' => '{id}'], 'method' => 'post', 'class' => 'geo-btn--danger'],
    ],
    'createUrl' => ['create'],
    'createLabel' => Yii::t('geo', 'New street'),
]) ?>
