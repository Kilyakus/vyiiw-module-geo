<?php

/*
 * This file is part of the kilyakus/vyiiw-module-geo project.
 *
 * (c) Kilyakus <https://github.com/Kilyakus>
 *
 * For the full copyright and license information, please view
 * the LICENSE.md file that was distributed with this source code.
 */

namespace vyiiw\geo\Widget;

use vyiiw\geo\Model\Alias;
use vyiiw\geo\Model\GeoModel;
use Yii;
use yii\base\InvalidConfigException;
use yii\base\Widget;
use yii\helpers\Html;

/**
 * Название объекта с переводами: основное поле + вкладки языков.
 *
 * Заменяет колонку `name_en`, из-за которой английское название жило в
 * отдельном поле, а остальные языки — нигде. Идея взята из
 * `kilyakus\package\translate\widgets\TranslateForm` (вкладки по языкам,
 * основной язык активен, значения подставляются из основного поля), но
 * хранение — в `geo_alias`: у модуля уже есть таблица с колонками
 * `language` и `source`, и вторая таблица рядом с ней не нужна.
 *
 * ---------------------------------------------------------------------------
 * Как это выглядит
 * ---------------------------------------------------------------------------
 * Одно поле «Название» (основной язык приложения) и под ним вкладки
 * остальных языков из [[languages]]. Переведённые языки помечены
 * счётчиком — видно, какие вкладки заполнены, не открывая их.
 *
 * ---------------------------------------------------------------------------
 * Что пишется в базу
 * ---------------------------------------------------------------------------
 * Основное название — обычная колонка `name` модели.
 * Переводы — строки `geo_alias` с `source = 'name'` и `language = 'en'`.
 * Пустая вкладка удаляет перевод именно этого языка.
 *
 * ---------------------------------------------------------------------------
 * Типы полей
 * ---------------------------------------------------------------------------
 * Для названия дерева (страна, регион, город, улица) — `textInput`.
 * Для улицы и дома нужен другой набор: у улицы тип влияет на склонение
 * («улица Ленина» / «проспект Ленина»), у дома — только номер.
 *
 * @see \vyiiw\geo\Widget\AliasInput для синонимов («Екб», «Питер»)
 */
class TranslationInput extends Widget
{
    /**
     * Сущность для пар «основное название — перевод».
     *
     * Обязательна, потому что Widget::run() не знает, к какой таблице
     * относится модель.
     *
     * @var string|null
     */
    public $entity;

    /** @var int|null id объекта; null — новый, переводы не читаются */
    public $entityId;

    /** @var GeoModel|null модель — источник основного названия */
    public $model;

    /** @var string атрибут с основным названием */
    public $attribute = 'name';

    /** @var string имя поля основного названия в форме */
    public $name = 'name';

    /**
     * Языки для вкладок.
     *
     * Не задано — берём `Yii::$app->urlManager->languages` (совместимо
     * с `kilyakus/yii2-component-urlmanager`), затем
     * `Yii::$app->params['languages']`. Если ни там, ни там нет —
     * остаётся только `en`, чтобы вкладки всё равно были.
     *
     * @var array<string|int, string>|null
     */
    public $languages;

    /** @var string язык, который лежит в колонке `name` */
    public $baseLanguage;

    /** @var string 'textInput' | 'textArea' */
    public $inputType = 'textInput';

    /** @var array дополнительные атрибуты поля */
    public $inputOptions = [];

    /** @var string подпись блока */
    public $label;

    /** @var bool показывать вкладки, даже если языков меньше двух */
    public $forceTabs = false;

    /**
     * {@inheritdoc}
     */
    public function init()
    {
        parent::init();

        if ($this->entity === null) {
            throw new InvalidConfigException('Required `entity` param isn\'t set.');
        }

        if ($this->model === null) {
            throw new InvalidConfigException('Required `model` param isn\'t set.');
        }

        if ($this->baseLanguage === null) {
            $this->baseLanguage = static::normalizeLanguage(Yii::$app->language);
        }

        if ($this->languages === null) {
            $this->languages = static::detectLanguages();
        } else {
            $this->languages = array_values(array_filter(array_map(
                [static::class, 'normalizeLanguage'],
                array_values($this->languages)
            )));
        }
    }

    /**
     * Каталог шаблонов виджета.
     *
     * Как и у `GeoAddressInput`/`AliasInput`: `Widget::getViewPath()` по
     * умолчанию ищет `views` рядом с классом, а шаблоны модуля собраны
     * в `resources/views`.
     *
     * @return string
     */
    public function getViewPath()
    {
        return dirname(__DIR__) . '/resources/views/widgets';
    }

    /**
     * {@inheritdoc}
     */
    public function run()
    {
        $translations = $this->readTranslations();

        $others = array_values(array_filter($this->languages, function ($language) {
            return $language !== $this->baseLanguage;
        }));

        /*
         * Языки, переведённые раньше, но выпавшие из списка приложения,
         * не должны стать невидимыми: перевод есть в базе, а вкладки нет —
         * администратор не сможет его ни увидеть, ни стереть. Поэтому
         * добавляем их к вкладкам (по алфавиту, после штатных).
         */
        $missing = array_values(array_diff(array_keys(array_filter($translations, function ($value) {
            return $value !== '';
        })), $others));

        sort($missing);

        $others = array_merge($others, $missing);

        return $this->render('translation-input', [
            'name' => $this->name,
            'label' => $this->label !== null
                ? $this->label
                : ($this->model->getAttributeLabel($this->attribute)),
            'baseLanguage' => $this->baseLanguage,
            'baseValue' => (string) $this->model->getAttribute($this->attribute),
            'languages' => $others,
            'translations' => $translations,
            'inputType' => $this->inputType,
            'inputOptions' => $this->inputOptions,
            'forceTabs' => $this->forceTabs,
            'filled' => array_values(array_filter($others, function ($language) use ($translations) {
                return isset($translations[$language]) && $translations[$language] !== '';
            })),
        ]);
    }

    /**
     * Сохранить переводы из POST.
     *
     * Вызывается контроллером после сохранения модели — тогда у неё уже
     * есть id, к которому привязываются переводы.
     *
     * Формат POST: `translations[en] => 'Yekaterinburg'`.
     *
     * @param GeoModel $model
     * @param string   $entity
     *
     * @return void
     */
    public static function save($model, $entity)
    {
        $input = Yii::$app->request->post('translations');

        // поля не было в форме — не трогаем вовсе
        if (!is_array($input)) {
            return;
        }

        if ($model === null || $model->getPrimaryKey() === null) {
            return;
        }

        Alias::replaceNameTranslations(
            $entity,
            (int) $model->getPrimaryKey(),
            $input,
            static::normalizeLanguage(Yii::$app->language)
        );
    }

    /**
     * Текущие переводы вида «en» => «Yekaterinburg».
     *
     * Основной язык сюда не входит: он в колонке `name`.
     *
     * @return array<string, string>
     */
    protected function readTranslations()
    {
        if ($this->entityId === null && $this->model !== null && $this->model->getPrimaryKey() !== null) {
            $this->entityId = (int) $this->model->getPrimaryKey();
        }

        if ($this->entityId === null) {
            return [];
        }

        $rows = Alias::nameTranslations($this->entity, (int) $this->entityId);

        unset($rows[$this->baseLanguage]);

        return $rows;
    }

    /**
     * Откуда брать список языков.
     *
     * Три источника по приоритету:
     *  1. `urlManager->languages` — формат `kilyakus/yii2-component-urlmanager`
     *     (может быть и списком кодов, и картой «сегмент URL» => «язык»);
     *  2. `params['languages']` — обычный массив кодов;
     *  3. `['en']` — чтобы виджет не остался без вкладок.
     *
     * @return string[]
     */
    public static function detectLanguages()
    {
        $raw = null;

        $urlManager = Yii::$app->getUrlManager();

        if ($urlManager !== null && property_exists($urlManager, 'languages')) {
            $raw = $urlManager->languages;
        }

        if (empty($raw)) {
            $raw = Yii::$app->params['languages'] ?? null;
        }

        if (empty($raw) || !is_array($raw)) {
            return ['en'];
        }

        $languages = [];

        foreach ($raw as $key => $value) {
            // карта «сегмент URL» => «язык»: берём значение
            $language = is_string($key) && is_string($value) ? $value : $value;
            $language = static::normalizeLanguage($language);

            if ($language !== '' && !in_array($language, $languages, true)) {
                $languages[] = $language;
            }
        }

        return $languages !== [] ? $languages : ['en'];
    }

    /**
     * «ru-RU» → «ru», «EN» → «en».
     *
     * @param string|null $language
     *
     * @return string
     */
    public static function normalizeLanguage($language)
    {
        $language = strtolower(trim((string) $language));

        if ($language === '') {
            return '';
        }

        // базовый язык: колонки geo_alias.language объявлены как string(8),
        // и «ru-RU» в них влезает, но сравнивать «ru-RU» с «ru» нечем
        $short = preg_split('/[-_]/', $language)[0];

        return $short !== '' ? $short : $language;
    }

    /**
     * Человеческое название языка для заголовка вкладки.
     *
     * @param string $language
     *
     * @return string
     */
    public static function languageLabel($language)
    {
        $labels = [
            'ru' => Yii::t('geo', 'Russian'),
            'en' => Yii::t('geo', 'English'),
            'de' => Yii::t('geo', 'German'),
            'fr' => Yii::t('geo', 'French'),
            'es' => Yii::t('geo', 'Spanish'),
            'it' => Yii::t('geo', 'Italian'),
            'pt' => Yii::t('geo', 'Portuguese'),
            'tr' => Yii::t('geo', 'Turkish'),
            'kk' => Yii::t('geo', 'Kazakh'),
            'uk' => Yii::t('geo', 'Ukrainian'),
            'zh' => Yii::t('geo', 'Chinese'),
            'ja' => Yii::t('geo', 'Japanese'),
            'ar' => Yii::t('geo', 'Arabic'),
        ];

        return isset($labels[$language]) ? $labels[$language] : strtoupper($language);
    }

    /**
     * Поле перевода одного языка.
     *
     * @param string      $language
     * @param string|null $value
     *
     * @return string
     */
    public static function field($language, $value = null)
    {
        $options = array_merge([
            'class' => 'form-control',
            'id' => 'translation-' . $language,
            'placeholder' => static::languageLabel($language),
        ], (array) static::widgetOptions());

        return Html::input('text', 'translations[' . $language . ']', (string) $value, $options);
    }

    /**
     * Дополнительные атрибуты поля — переопределяется наследниками при
     * необходимости (например, для `data-*` в каскадном виджете).
     *
     * @return array
     */
    protected static function widgetOptions()
    {
        return [];
    }
}
