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
 * Название с переводами: один блок вкладок по языкам.
 *
 * Отдельного поля «Name» нет: колонка `name` системная (английская), и
 * правится она вкладкой своего языка. Владелец модели в списках
 * показывает перевод на язык интерфейса с откатом на `name` —
 * см. `GeoModel::getDisplayName()`.
 *
 * @var yii\web\View $this
 * @var string $label
 * @var string $baseLanguage
 * @var string $baseName   имя поля колонки `name` в форме (`Country[name]`)
 * @var string $baseValue
 * @var string[] $languages
 * @var array<string, string> $translations
 * @var string $inputType
 * @var array $inputOptions
 * @var bool $forceTabs
 * @var string[] $filled
 * @var bool $lockBase   системное название только для чтения
 * @var string $baseTitle подпись системного поля для `title`
 */

use vyiiw\geo\Widget\TranslationInput;
use yii\helpers\Html;

$tabsId = 'translations-' . substr(md5($baseName), 0, 8);
$hasTabs = $forceTabs || count($languages) > 1;

$input = function (string $fieldName, string $value, array $options) use ($inputType, $inputOptions) {
    $options = array_merge(['class' => 'form-control'], $inputOptions, $options);

    if ($inputType === 'textArea') {
        return Html::textarea($fieldName, $value, $options);
    }

    return Html::input('text', $fieldName, $value, $options);
};

/*
 * Значение вкладки: язык системной колонки читает `name` модели,
 * остальные — перевод из `geo_alias`.
 */
$valueOf = function (string $language) use ($baseLanguage, $baseValue, $translations) {
    if ($language === $baseLanguage) {
        return $baseValue;
    }

    return $translations[$language] ?? '';
};

$fieldName = function (string $language) use ($baseLanguage, $baseName) {
    if ($language === $baseLanguage) {
        return $baseName;
    }

    return 'translations[' . $language . ']';
};
?>

<div class="col-md-6 translation-input" data-translation-input>
    <label class="form-label">
        <?= Html::encode($label) ?>
        <?php if (!empty($filled)): ?>
            <span class="text-body-secondary small"><?= count($filled) ?>/<?= count($languages) ?></span>
        <?php endif; ?>
    </label>

    <?php if (!$hasTabs): ?>
        <?php // один язык: без вкладок, обычное поле ?>
        <?= $input($fieldName($languages[0]), $valueOf($languages[0]), [
            'id' => $tabsId . '-input-' . $languages[0],
            'required' => $languages[0] === $baseLanguage,
        ]) ?>
    <?php else: ?>
        <ul class="nav nav-tabs" role="tablist">
            <?php foreach ($languages as $index => $language): ?>
                <?php $hasValue = trim($valueOf($language)) !== ''; ?>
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
                        <span class="visually-hidden"><?= Html::encode(TranslationInput::languageLabel($language)) ?></span>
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
                    <?php
                    /*
                     * Системный язык у предустановленного объекта
                     * (`lockBase`) только читается: значение пришло из
                     * каталога, и правка разошлась бы со справочником.
                     * Поле не `disabled`, а `readonly`: значение
                     * остаётся в форме, его видно и можно скопировать,
                     * но браузер не даст его изменить.
                     */
                    $options = [
                        'id' => $tabsId . '-input-' . $language,
                        'placeholder' => TranslationInput::languageLabel($language),
                        'required' => $language === $baseLanguage,
                    ];

                    /*
                     * Заблокированное системное поле рисуется без `name`:
                     * значение всё равно не должно попасть в POST, а
                     * `readonly` это не гарантирует (запрос собирают и
                     * руками). Значение видно, скопировать можно, но
                     * браузер его не отправит — см. `$input` ниже.
                     */
                    if ($lockBase && $language === $baseLanguage) {
                        $options['readonly'] = true;
                        $options['class'] = 'form-control';
                        $options['title'] = $baseTitle . ' — '
                            . Yii::t('geo', 'set by the catalog and cannot be changed here.');
                    }
                    ?>
                    <?php
                    $fieldNameOf = $lockBase && $language === $baseLanguage
                        ? ''
                        : $fieldName($language);
                    ?>
                    <?= $input($fieldNameOf, $valueOf($language), $options) ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
