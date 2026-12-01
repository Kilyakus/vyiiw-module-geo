<?php
/*
 * @var yii\web\View $this
 * @var vyiiw\geo\Search\CitySearch $searchModel
 * @var yii\data\ActiveDataProvider $dataProvider
 */
use vyiiw\geo\Model\City;
use vyiiw\geo\Model\Country;
use vyiiw\geo\Model\Region;
use yii\helpers\Html;

$this->title = Yii::t('geo', 'Cities');
?>
<h1 class="geo-admin__title" style="margin:0 0 16px"><?= Html::encode($this->title) ?></h1>

<?= $this->render('@vyiiw/geo/resources/views/shared/_filter', [
    'searchModel' => $searchModel,
    'fields' => [
        'name' => ['label' => Yii::t('geo', 'Name')],
        'country_id' => ['type' => 'select', 'label' => Yii::t('geo', 'Country'), 'options' => Country::listData()],
        'region_id' => ['type' => 'select', 'label' => Yii::t('geo', 'Region'), 'options' => Region::listData()],
    ],
]) ?>

<?= $this->render('@vyiiw/geo/resources/views/shared/_grid', [
    'dataProvider' => $dataProvider,
    'columns' => [
        'name' => ['label' => Yii::t('geo', 'Name')],
        'region' => [
            'label' => Yii::t('geo', 'Region'),
            'value' => static function (City $model) {
                return $model->region !== null ? $model->region->getDisplayName() : '';
            },
        ],
        'type' => [
            'label' => Yii::t('geo', 'Type'),
            'value' => static function (City $model) {
                return $model->getTypeLabel();
            },
        ],
        'postal_code' => ['label' => Yii::t('geo', 'Postal code')],
        'coords' => [
            'label' => Yii::t('geo', 'Coordinates'),
            'value' => static function (City $model) {
                return $model->latitude !== null
                    ? $model->latitude . ', ' . $model->longitude
                    : '';
            },
        ],
        'streets' => [
            'label' => Yii::t('geo', 'Streets'),
            'value' => static function (City $model) {
                return $model->getStreets()->count();
            },
        ],
    ],
    'actions' => [
        ['label' => Yii::t('geo', 'Streets'), 'url' => ['streets', 'id' => '{id}']],
        ['label' => Yii::t('geo', 'Edit'), 'url' => ['update', 'id' => '{id}']],
        ['label' => Yii::t('geo', 'Delete'), 'url' => ['delete', 'id' => '{id}'], 'method' => 'post', 'class' => 'geo-btn--danger'],
    ],
    'createUrl' => ['create'],
    'createLabel' => Yii::t('geo', 'New city'),
]) ?>
