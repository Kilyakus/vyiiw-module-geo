<?php

/*
 * This file is part of the kilyakus/vyiiw-module-geo project.
 *
 * (c) Kilyakus <https://github.com/Kilyakus>
 *
 * For the full copyright and license information, please view
 * the LICENSE.md file that was distributed with this source code.
 */

/**
 * @var yii\web\View $this
 * @var string       $name
 * @var string       $entity
 * @var int|null     $entityId
 * @var \vyiiw\geo\Model\Alias[] $manual
 * @var \vyiiw\geo\Model\Alias[] $fromOsm
 * @var \vyiiw\geo\Model\Alias[] $auto
 * @var int        $total
 */

use vyiiw\geo\Widget\AliasInput;
use yii\helpers\Html;

$textareaId = 'geo-alias-' . substr(md5($entity . '-' . (int) $entityId), 0, 10);

?>
<div class="col-12">
    <div class="card">
        <div class="card-header py-2 d-flex align-items-center gap-2">
            <strong><?= Html::encode(Yii::t('geo', 'Synonyms')) ?></strong>
            <?php if ($total > 0): ?>
                <span class="badge text-bg-secondary"><?= (int) $total ?></span>
            <?php endif; ?>
            <span class="text-body-secondary small">
                <?= Html::encode(Yii::t('geo', 'Alternative names used by search: «Мск», «Almaty», «Алма-Ата».')) ?>
            </span>
        </div>

        <div class="card-body">
            <div class="mb-3">
                <label class="form-label small text-body-secondary" for="<?= Html::encode($textareaId) ?>">
                    <?= Html::encode(Yii::t('geo', 'Entered manually')) ?>
                </label>

                <textarea
                    class="form-control"
                    id="<?= Html::encode($textareaId) ?>"
                    name="<?= Html::encode($name) ?>"
                    rows="2"
                    placeholder="<?= Html::encode(Yii::t('geo', 'Мск, Питер, Екб')) ?>"
                ><?= Html::encode(AliasInput::manualValue($manual)) ?></textarea>

                <div class="form-text">
                    <?= Html::encode(Yii::t('geo', 'Comma separated. Removed here — removed from search.')) ?>
                </div>
            </div>

            <?php if ($fromOsm !== []): ?>
                <div class="mb-3">
                    <div class="small text-body-secondary mb-1">
                        <?= Html::encode(Yii::t('geo', 'From OpenStreetMap')) ?>
                    </div>

                    <div class="d-flex flex-wrap gap-1">
                        <?php foreach (AliasInput::lines($fromOsm) as $line): ?>
                            <span class="badge text-bg-light border"><?= Html::encode($line) ?></span>
                        <?php endforeach; ?>
                    </div>

                    <div class="form-text">
                        <?= Html::encode(Yii::t('geo', 'Come from alt_name, old_name, int_name and name:* on import. Not removed automatically.')) ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($auto !== []): ?>
                <div>
                    <div class="small text-body-secondary mb-1">
                        <?= Html::encode(Yii::t('geo', 'Generated automatically')) ?>
                    </div>

                    <div class="d-flex flex-wrap gap-1">
                        <?php foreach (AliasInput::lines($auto) as $line): ?>
                            <span class="badge text-bg-light border text-body-secondary"><?= Html::encode($line) ?></span>
                        <?php endforeach; ?>
                    </div>

                    <div class="form-text">
                        <?= Html::encode(Yii::t('geo', 'Latin spelling of the name, rebuilt after each save.')) ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($fromOsm === [] && $auto === [] && $manual === [] && $entityId === null): ?>
                <div class="form-text">
                    <?= Html::encode(Yii::t('geo', 'Save the record first — then synonyms can be added.')) ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
