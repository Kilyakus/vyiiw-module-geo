<?php
/*
 * @var yii\web\View $this
 * @var vyiiw\geo\Model\Region $model
 */
use yii\helpers\Html;
use yii\helpers\Url;

$this->title = $model->getDisplayName();

$rows = [
    Yii::t('geo', 'Country') => $model->country !== null ? $model->country->getDisplayName() : '',
    Yii::t('geo', 'Parent') => $model->parent !== null ? $model->parent->getDisplayName() : '',
    Yii::t('geo', 'Code') => $model->code,
    Yii::t('geo', 'Type') => $model->getTypeLabel(),
    Yii::t('geo', 'Latitude') => $model->latitude,
    Yii::t('geo', 'Longitude') => $model->longitude,
];
?>
<h1 class="geo-admin__title" style="margin:0 0 16px"><?= Html::encode($this->title) ?></h1>

<div class="geo-admin__card">
    <table class="geo-table">
        <?php foreach ($rows as $label => $value): ?>
            <tr>
                <th style="width:220px"><?= Html::encode($label) ?></th>
                <td><?= Html::encode((string) $value) ?></td>
            </tr>
        <?php endforeach; ?>
        <tr>
            <th><?= Yii::t('geo', 'Cities') ?></th>
            <td><?= $model->getCities()->count() ?></td>
        </tr>
    </table>

    <div class="geo-form-actions">
        <a href="<?= Html::encode(Url::to(['update', 'id' => $model->id])) ?>" class="geo-btn geo-btn--primary"><?= Yii::t('geo', 'Edit') ?></a>
        <a href="<?= Html::encode(Url::to(['index'])) ?>" class="geo-btn"><?= Yii::t('geo', 'Back to list') ?></a>
    </div>
</div>
