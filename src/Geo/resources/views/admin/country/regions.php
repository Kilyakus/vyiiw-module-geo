<?php

/*
 * Регионы страны.
 *
 * @var yii\web\View $this
 * @var vyiiw\geo\Model\Country $country
 * @var vyiiw\geo\Model\Region[] $regions
 */

use yii\helpers\Html;
use yii\helpers\Url;

$this->title = Yii::t('geo', 'Regions of {name}', ['name' => $country->getDisplayName()]);
?>
<h1 class="geo-admin__title" style="margin:0 0 16px"><?= Html::encode($this->title) ?></h1>

<div class="geo-admin__card">
    <?php if ($regions === []): ?>
        <p style="color:#6b7280"><?= Yii::t('geo', 'No regions yet.') ?></p>
    <?php else: ?>
        <table class="geo-table">
            <thead>
            <tr>
                <th><?= Yii::t('geo', 'Name') ?></th>
                <th><?= Yii::t('geo', 'Type') ?></th>
                <th><?= Yii::t('geo', 'Cities') ?></th>
                <th style="text-align:right"><?= Yii::t('geo', 'Actions') ?></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($regions as $region): ?>
                <tr>
                    <td><?= Html::encode($region->getDisplayName()) ?></td>
                    <td><?= Html::encode($region->getTypeLabel()) ?></td>
                    <td><?= count($region->cities) ?></td>
                    <td style="text-align:right">
                        <a href="<?= Html::encode(Url::to(['/geo/admin/region/update', 'id' => $region->id])) ?>" class="geo-btn"><?= Yii::t('geo', 'Edit') ?></a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <div class="geo-form-actions">
        <a href="<?= Html::encode(Url::to(['/geo/admin/region/create', 'country_id' => $country->id])) ?>" class="geo-btn geo-btn--primary">
            <?= Yii::t('geo', 'New region') ?>
        </a>
        <a href="<?= Html::encode(Url::to(['update', 'id' => $country->id])) ?>" class="geo-btn"><?= Yii::t('geo', 'Back') ?></a>
    </div>
</div>
