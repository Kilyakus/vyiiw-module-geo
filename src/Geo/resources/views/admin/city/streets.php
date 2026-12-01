<?php
/*
 * @var yii\web\View $this
 * @var vyiiw\geo\Model\City $city
 * @var vyiiw\geo\Model\Street[] $streets
 */
use yii\helpers\Html;
use yii\helpers\Url;

$this->title = Yii::t('geo', 'Streets of {name}', ['name' => $city->getDisplayName()]);
?>
<h1 class="geo-admin__title" style="margin:0 0 16px"><?= Html::encode($this->title) ?></h1>

<div class="geo-admin__card">
    <?php if ($streets === []): ?>
        <p style="color:#6b7280"><?= Yii::t('geo', 'No streets yet.') ?></p>
    <?php else: ?>
        <table class="geo-table">
            <thead>
            <tr>
                <th><?= Yii::t('geo', 'Name') ?></th>
                <th><?= Yii::t('geo', 'Type') ?></th>
                <th><?= Yii::t('geo', 'Houses') ?></th>
                <th style="text-align:right"><?= Yii::t('geo', 'Actions') ?></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($streets as $street): ?>
                <tr>
                    <td><?= Html::encode($street->getDisplayName()) ?></td>
                    <td><?= Html::encode($street->getTypeLabel()) ?></td>
                    <td><?= count($street->houses) ?></td>
                    <td style="text-align:right">
                        <a href="<?= Html::encode(Url::to(['/geo/admin/street/update', 'id' => $street->id])) ?>" class="geo-btn"><?= Yii::t('geo', 'Edit') ?></a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <div class="geo-form-actions">
        <a href="<?= Html::encode(Url::to(['/geo/admin/street/create', 'city_id' => $city->id])) ?>" class="geo-btn geo-btn--primary">
            <?= Yii::t('geo', 'New street') ?>
        </a>
        <a href="<?= Html::encode(Url::to(['update', 'id' => $city->id])) ?>" class="geo-btn"><?= Yii::t('geo', 'Back') ?></a>
    </div>
</div>
