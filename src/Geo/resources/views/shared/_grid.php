<?php

/*
 * Таблица списка.
 *
 * @var yii\web\View $this
 * @var yii\data\ActiveDataProvider $dataProvider
 * @var array $columns  ['attribute' => ['label' => '…', 'value' => callable|null, 'raw' => bool]]
 * @var array $actions  [['label' => '…', 'url' => ['update', 'id' => '{id}'], 'class' => '']]
 * @var string|null $createUrl
 * @var string|null $createLabel
 */

use yii\helpers\Html;
use yii\helpers\Url;
use yii\widgets\LinkPager;

$columns = $columns ?? [];
$actions = $actions ?? [];
?>
<div style="overflow-x:auto">
    <table class="geo-table">
        <thead>
        <tr>
            <?php foreach ($columns as $attribute => $column): ?>
                <th><?= Html::encode($column['label'] ?? $attribute) ?></th>
            <?php endforeach; ?>
            <?php if ($actions !== []): ?>
                <th style="text-align:right"><?= Yii::t('geo', 'Actions') ?></th>
            <?php endif; ?>
        </tr>
        </thead>
        <tbody>
        <?php if ($dataProvider->getCount() === 0): ?>
            <tr>
                <td colspan="<?= count($columns) + ($actions !== [] ? 1 : 0) ?>" style="padding:24px;text-align:center;color:#6b7280">
                    <?= Yii::t('geo', 'Nothing found.') ?>
                </td>
            </tr>
        <?php endif; ?>
        <?php foreach ($dataProvider->getModels() as $model): ?>
            <tr>
                <?php foreach ($columns as $attribute => $column): ?>
                    <td>
                        <?php
                        $value = isset($column['value']) && is_callable($column['value'])
                            ? call_user_func($column['value'], $model)
                            : $model->{$attribute};

                        if (!empty($column['raw'])) {
                            echo $value;
                        } else {
                            echo Html::encode((string) $value);
                        }
                        ?>
                    </td>
                <?php endforeach; ?>
                <?php if ($actions !== []): ?>
                    <td style="text-align:right;white-space:nowrap">
                        <?php foreach ($actions as $action): ?>
                            <?php
                            $url = $action['url'];

                            if (is_array($url)) {
                                foreach ($url as $key => $part) {
                                    if ($part === '{id}') {
                                        $url[$key] = $model->primaryKey;
                                    }
                                }
                            }

                            $attributes = ['class' => 'geo-btn ' . ($action['class'] ?? '')];

                            if (($action['method'] ?? null) === 'post') {
                                $attributes['data-method'] = 'post';
                                $attributes['data-confirm'] = Yii::t('geo', 'Are you sure?');
                            }
                            ?>
                            <a href="<?= Html::encode(Url::to($url)) ?>" <?= Html::renderTagAttributes($attributes) ?>>
                                <?= Html::encode($action['label']) ?>
                            </a>
                        <?php endforeach; ?>
                    </td>
                <?php endif; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<div style="display:flex;justify-content:space-between;align-items:center;margin-top:16px;flex-wrap:wrap;gap:10px">
    <div>
        <?php if (!empty($createUrl)): ?>
            <a href="<?= Html::encode(Url::to($createUrl)) ?>" class="geo-btn geo-btn--primary">
                <?= Html::encode($createLabel ?? Yii::t('geo', 'Create')) ?>
            </a>
        <?php endif; ?>
    </div>
    <div style="font-size:13px;color:#6b7280">
        <?= Yii::t('geo', 'Total: {n}', ['n' => $dataProvider->getTotalCount()]) ?>
    </div>
</div>

<div style="margin-top:12px">
    <?= LinkPager::widget([
        'pagination' => $dataProvider->getPagination(),
        'options' => ['style' => 'display:flex;gap:4px;flex-wrap:wrap;list-style:none;padding:0;margin:0'],
    ]) ?>
</div>
