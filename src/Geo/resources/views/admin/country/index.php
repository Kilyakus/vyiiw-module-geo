<?php

/*
 * Список стран.
 *
 * @var yii\web\View $this
 * @var vyiiw\geo\Search\CountrySearch $searchModel
 * @var yii\data\ActiveDataProvider $dataProvider
 */

use vyiiw\geo\Model\Country;
use yii\helpers\Html;

$this->title = Yii::t('geo', 'Countries');
?>
<h1 class="geo-admin__title" style="margin:0 0 16px"><?= Html::encode($this->title) ?></h1>

<?= $this->render('@vyiiw/geo/resources/views/shared/_filter', [
    'searchModel' => $searchModel,
    'fields' => [
        'name' => ['label' => Yii::t('geo', 'Name')],
        'code' => ['label' => Yii::t('geo', 'ISO code')],
    ],
]) ?>

<?= $this->render('@vyiiw/geo/resources/views/shared/_grid', [
    'dataProvider' => $dataProvider,
    'columns' => [
        'code' => ['label' => Yii::t('geo', 'Code')],
        'name' => ['label' => Yii::t('geo', 'Name')],
        'name_en' => ['label' => Yii::t('geo', 'Name (English)')],
        'phone_code' => ['label' => Yii::t('geo', 'Phone code')],
        'regions' => [
            'label' => Yii::t('geo', 'Regions'),
            'value' => static function (Country $model) {
                return $model->getRegions()->count();
            },
        ],
        'is_active' => [
            'label' => Yii::t('geo', 'Active'),
            'value' => static function (Country $model) {
                return $model->is_active ? '✓' : '—';
            },
        ],
    ],
    'actions' => [
        ['label' => Yii::t('geo', 'Regions'), 'url' => ['regions', 'id' => '{id}']],
        ['label' => Yii::t('geo', 'Edit'), 'url' => ['update', 'id' => '{id}']],
        ['label' => Yii::t('geo', 'Delete'), 'url' => ['delete', 'id' => '{id}'], 'method' => 'post', 'class' => 'geo-btn--danger'],
    ],
    'createUrl' => ['create'],
    'createLabel' => Yii::t('geo', 'New country'),
]) ?>
