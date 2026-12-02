<?php

/*
 * This file is part of the kilyakus/vyiiw-module-geo project.
 *
 * (c) Kilyakus <https://github.com/Kilyakus>
 *
 * For the full copyright and license information, please view
 * the LICENSE.md file that was distributed with this source code.
 */

/*
 * Название с переводами: основное поле + вкладки языков.
 *
 * @var yii\web\View $this
 * @var string $name
 * @var string $label
 * @var string $baseLanguage
 * @var bool $showBaseBadge
 * @var string $baseValue
 * @var string[] $languages
 * @var array<string, string> $translations
 * @var string $inputType
 * @var array $inputOptions
 * @var bool $forceTabs
 * @var string[] $filled
 */

use vyiiw\geo\Widget\TranslationInput;
use yii\helpers\Html;

$id = 'translation-base-' . substr(md5($name), 0, 8);
$tabsId = 'translations-' . substr(md5($name), 0, 8);
$hasTabs = $forceTabs || count($languages) > 0;

$input = function (string $fieldName, string $value, array $options) use ($inputType, $inputOptions) {
    $options = array_merge(['class' => 'form-control'], $inputOptions, $options);

    if ($inputType === 'textArea') {
        return Html::textarea($fieldName, $value, $options);
    }

    return Html::input('text', $fieldName, $value, $options);
};
?>

<div class="col-md-6 translation-input" data-translation-input>
    <label class="form-label" for="<?= Html::encode($id) ?>">
        <?= Html::encode($label) ?>
        <?php // бейдж языка основного поля скрыт: подпись «Name [EN]» рядом с русским названием читается как ошибка ?>
        <?php if ($showBaseBadge && $baseLanguage !== ''): ?>
            <span class="badge text-bg-secondary ms-1"><?= Html::encode(strtoupper($baseLanguage)) ?></span>
        <?php endif; ?>
    </label>

    <?php // основное название: обычная колонка `name`, а не geo_alias ?>
    <?= $input($name, $baseValue, [
        'id' => $id,
        'required' => true,
    ]) ?>

    <?php if ($hasTabs): ?>
        <div class="mt-2">
            <div class="text-body-secondary small mb-1">
                <?= Yii::t('geo', 'Name in other languages') ?>
                <?php if (!empty($filled)): ?>
                    <span class="badge text-bg-light border ms-1"><?= count($filled) ?></span>
                <?php endif; ?>
            </div>

            <ul class="nav nav-tabs" role="tablist">
                <?php foreach ($languages as $index => $language): ?>
                    <?php $hasValue = isset($translations[$language]) && $translations[$language] !== ''; ?>
                    <li class="nav-item" role="presentation">
                        <button
                            class="nav-link<?= $index === 0 ? ' active' : '' ?>"
                            id="<?= Html::encode($tabsId . '-tab-' . $language) ?>"
                            data-bs-toggle="tab"
                            data-bs-target="#<?= Html::encode($tabsId . '-pane-' . $language) ?>"
                            type="button"
                            role="tab"
                            aria-controls="<?= Html::encode($tabsId . '-pane-' . $language) ?>"
                            aria-selected="<?= $index === 0 ? 'true' : 'false' ?>"
                        >
                            <?= Html::encode(strtoupper($language)) ?>
                            <?php if ($hasValue): ?>
                                <i class="bi bi-check2 text-success" title="<?= Html::encode(Yii::t('geo', 'Filled')) ?>"></i>
                            <?php endif; ?>
                        </button>
                    </li>
                <?php endforeach; ?>
            </ul>

            <div class="tab-content border border-top-0 rounded-bottom p-2">
                <?php foreach ($languages as $index => $language): ?>
                    <div
                        class="tab-pane fade<?= $index === 0 ? ' show active' : '' ?>"
                        id="<?= Html::encode($tabsId . '-pane-' . $language) ?>"
                        role="tabpanel"
                        aria-labelledby="<?= Html::encode($tabsId . '-tab-' . $language) ?>"
                    >
                        <?= $input('translations[' . $language . ']', $translations[$language] ?? '', [
                            'id' => $tabsId . '-input-' . $language,
                            'placeholder' => TranslationInput::languageLabel($language),
                        ]) ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
</div>
