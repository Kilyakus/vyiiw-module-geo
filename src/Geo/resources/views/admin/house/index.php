<?php
/*
 * @var yii\web\View $this
 * @var vyiiw\geo\Search\HouseSearch $searchModel
 * @var yii\data\ActiveDataProvider $dataProvider
 */
use vyiiw\geo\Model\House;
use vyiiw\geo\Model\Street;
use yii\helpers\Html;

$this->title = Yii::t('geo', 'Houses');
?>
<h1 class="geo-admin__title" style="margin:0 0 16px"><?= Html::encode($this->title) ?></h1>

<?= $this->render('@vyiiw/geo/resources/views/shared/_filter', [
    'searchModel' => $searchModel,
    'fields' => [
        'number' => ['label' => Yii::t('geo', 'Number')],
        'street_id' => ['type' => 'select', 'label' => Yii::t('geo', 'Street'), 'options' => Street::listData()],
    ],
]) ?>

<?= $this->render('@vyiiw/geo/resources/views/shared/_grid', [
    'dataProvider' => $dataProvider,
    'columns' => [
        'number' => ['label' => Yii::t('geo', 'Number')],
        'building' => ['label' => Yii::t('geo', 'Building')],
        'street' => [
            'label' => Yii::t('geo', 'Street'),
            'value' => static function (House $model) {
                if ($model->street === null) {
                    return '';
                }

                return $model->street->city !== null
                    ? $model->street->city->getDisplayName() . ', ' . $model->street->getDisplayName()
                    : $model->street->getDisplayName();
            },
        ],
        'postal_code' => ['label' => Yii::t('geo', 'Postal code')],
        'coords' => [
            'label' => Yii::t('geo', 'Coordinates'),
            'value' => static function (House $model) {
                return $model->latitude !== null ? $model->latitude . ', ' . $model->longitude : '';
            },
        ],
    ],
    'actions' => [
        ['label' => Yii::t('geo', 'Edit'), 'url' => ['update', 'id' => '{id}']],
        ['label' => Yii::t('geo', 'Delete'), 'url' => ['delete', 'id' => '{id}'], 'method' => 'post', 'class' => 'geo-btn--danger'],
    ],
    'createUrl' => ['create'],
    'createLabel' => Yii::t('geo', 'New house'),
]) ?>
