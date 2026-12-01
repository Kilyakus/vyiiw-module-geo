<?php

/*
 * Панель фильтров для админских списков.
 *
 * @var yii\web\View $this
 * @var yii\base\Model $searchModel
 * @var array $fields  ['attribute' => ['type' => 'text|select|number', 'label' => '…', 'options' => [...]]]
 * @var string $action
 */

use yii\helpers\Html;
use yii\helpers\Url;

$fields = $fields ?? [];
$action = $action ?? null;
?>
<form class="geo-filter" method="get" action="<?= Html::encode($action !== null ? Url::to([$action]) : '') ?>" style="display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end;margin:0 0 16px">
    <?php foreach ($fields as $attribute => $field): ?>
        <div style="min-width:150px">
            <label for="f-<?= Html::encode($attribute) ?>" style="display:block;font-size:12px;font-weight:600;color:#6b7280;margin:0 0 4px">
                <?= Html::encode($field['label'] ?? $searchModel->getAttributeLabel($attribute)) ?>
            </label>
            <?php if (($field['type'] ?? 'text') === 'select'): ?>
                <?= Html::dropDownList(
                    $attribute,
                    $searchModel->{$attribute},
                    $field['options'] ?? [],
                    ['id' => 'f-' . $attribute, 'prompt' => '—', 'style' => 'width:100%;padding:8px 10px;border:1px solid #d7dbe0;border-radius:8px;font-size:14px']
                ) ?>
            <?php else: ?>
                <?= Html::textInput(
                    $attribute,
                    $searchModel->{$attribute},
                    ['id' => 'f-' . $attribute, 'style' => 'width:100%;padding:8px 10px;border:1px solid #d7dbe0;border-radius:8px;font-size:14px']
                ) ?>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
    <button type="submit" class="geo-btn geo-btn--primary"><?= Yii::t('geo', 'Filter') ?></button>
    <a href="<?= Html::encode(Url::to(['index'])) ?>" class="geo-btn"><?= Yii::t('geo', 'Reset') ?></a>
</form>
