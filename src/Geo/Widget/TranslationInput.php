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
 * Название объекта с переводами: вкладки языков.
 *
 * Заменяет колонку `name_en`, из-за которой английское название жило в
 * отдельном поле, а остальные языки — нигде.
 *
 * ---------------------------------------------------------------------------
 * Как это устроено
 * ---------------------------------------------------------------------------
 * Колонка `name` — **системная**: в ней всегда английское название. В
 * форме она не показывается отдельным полем: администратор видит один
 * блок с вкладками языков, и вкладка `en` — это и есть `name`.
 *
 * Вкладки — все языки из [[languages]] в том порядке, в каком их задали.
 * По умолчанию это `urlManager->languages` / `params['languages']`, а
 * если языков в приложении не объявлено — `ru, en`.
 *
 * ---------------------------------------------------------------------------
 * Что пишется в базу
 * ---------------------------------------------------------------------------
 * Вкладка языка системной колонки (`en`) — атрибут `name` модели.
 * Остальные вкладки — строки `geo_alias` с `source = 'name'` и кодом
 * языка в `language`.
 *
 * Пустая вкладка удаляет перевод именно этого языка. Пустая вкладка
 * английского не стирает `name`: колонка обязательна и служит ключом
 * для поиска — англичане проверят её вручную через импорт.
 *
 * ---------------------------------------------------------------------------
 * Что видно в списках
 * ---------------------------------------------------------------------------
 * Списки и автодополнение показывают перевод на язык интерфейса, а если
 * его нет — английское значение из `name`. Это делает
 * [[\vyiiw\geo\Model\GeoModel::getDisplayName()]].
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
     * Сущность для пар «название — перевод».
     *
     * Обязательна, потому что Widget::run() не знает, к какой таблице
     * относится модель.
     *
     * @var string|null
     */
    public $entity;

    /** @var int|null id объекта; null — новый, переводы не читаются */
    public $entityId;

    /** @var GeoModel|null модель — источник системного названия */
    public $model;

    /** @var string атрибут с системным названием (английским) */
    public $attribute = 'name';

    /**
     * Языки вкладок.
     *
     * Не задано — берём из модуля ([[\vyiiw\geo\Module::languages()]]),
     * а без модуля — `urlManager->languages` → `params['languages']` →
     * `['ru', 'en']`.
     *
     * @var array<string|int, string>|null
     */
    public $languages;

    /**
     * Язык системной колонки `name`.
     *
     * Не задано — [[\vyiiw\geo\Module::dataLanguage()]], а без модуля `en`.
     * Вкладка этого языка пишет в `name` модели.
     *
     * @var string|null
     */
    public $baseLanguage;

    /** @var string 'textInput' | 'textArea' */
    public $inputType = 'textInput';

    /** @var array дополнительные атрибуты поля */
    public $inputOptions = [];

    /** @var string подпись блока */
    public $label;

    /** @var bool показывать вкладки, даже если язык один */
    public $forceTabs = true;

    /**
     * @var bool системное название нельзя править — только читать
     *
     * У обычного справочника вкладка системного языка (`en`) пишет в
     * колонку `name`: это и есть то, что правит администратор. У страны
     * `name` задано каталогом ([[\vyiiw\geo\Data\Countries]]), и правка
     * разошлась бы со справочником; поэтому вкладка показывается, но
     * поле заблокировано, а [[save()]] её значение не пишет.
     *
     * Вкладку не убираем: администратор должен видеть английское
     * название, по которому ищет импорт и которое уходит в `geo_alias`.
     */
    public $lockBase = false;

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
            $this->baseLanguage = static::dataLanguage();
        } else {
            $this->baseLanguage = static::normalizeLanguage($this->baseLanguage);
        }

        if ($this->languages === null) {
            $this->languages = static::detectLanguages();
        } else {
            $this->languages = array_values(array_filter(array_map(
                [static::class, 'normalizeLanguage'],
                array_values($this->languages)
            )));
        }

        if ($this->entityId === null && $this->model->getPrimaryKey() !== null) {
            $this->entityId = (int) $this->model->getPrimaryKey();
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

        /*
         * Языки вкладок в заданном порядке. Системный язык (обычно `en`)
         * добавляется в конец, если его не перечислили в конфиге: без
         * вкладки английского колонку `name` нельзя ни увидеть, ни
         * поправить. В начало его не ставим — порядок языков задаёт
         * администратор, и «RU первой» из конфига должен сохраняться.
         */
        $languages = $this->languages;

        if (!in_array($this->baseLanguage, $languages, true)) {
            $languages[] = $this->baseLanguage;
        }

        /*
         * Языки, переведённые раньше, но выпавшие из списка приложения,
         * не должны стать невидимыми: перевод есть в базе, а вкладки нет —
         * администратор не сможет его ни увидеть, ни стереть. Поэтому
         * добавляем их к вкладкам (по алфавиту, после штатных).
         */
        $missing = array_values(array_diff(array_keys(array_filter($translations, function ($value) {
            return $value !== '';
        })), $languages));

        sort($missing);

        $languages = array_merge($languages, $missing);

        $filled = array_values(array_filter($languages, function ($language) use ($translations) {
            if ($language === $this->baseLanguage) {
                return trim((string) $this->model->getAttribute($this->attribute)) !== '';
            }

            return isset($translations[$language]) && $translations[$language] !== '';
        }));

        return $this->render('translation-input', [
            'label' => $this->label !== null
                ? $this->label
                : ($this->model->getAttributeLabel($this->attribute)),
            'baseLanguage' => $this->baseLanguage,
            'baseName' => Html::getInputName($this->model, $this->attribute),
            /*
             * Системное значение — сырой атрибут, а не `getDisplayName()`:
             * у модели с переводами `getDisplayName()` отдаёт перевод на
             * язык интерфейса, и вкладка EN показала бы то же слово, что
             * и RU. Системная колонка — это английское написание.
             *
             * `getAttribute()` у континента переопределён и таблицы не
             * требует; у обычных моделей это обычное чтение колонки.
             */
            'baseValue' => (string) $this->model->getAttribute($this->attribute),
            'languages' => $languages,
            'translations' => $translations,
            'inputType' => $this->inputType,
            'inputOptions' => $this->inputOptions,
            'forceTabs' => $this->forceTabs,
            'filled' => $filled,
            'lockBase' => $this->lockBase,
            'baseTitle' => $this->model->getAttributeLabel($this->attribute),
        ]);
    }

    /**
     * Сохранить вкладки языков из POST.
     *
     * Вызывается контроллером после сохранения модели — тогда у неё уже
     * есть id, к которому привязываются переводы.
     *
     * Формат POST: `translations[ru] => 'Зимбабве'`.
     *
     * Вкладка языка системной колонки (по умолчанию `en`) пишется в
     * `name` модели, остальные — в `geo_alias` с `source = 'name'`.
     *
     * @param GeoModel $model
     * @param string   $entity
     * @param array    $options `lockBase` — не писать вкладку системного
     *                          языка в колонку `name` (название задано
     *                          каталогом, а не администратором)
     *
     * @return void
     */
    public static function save($model, $entity, array $options = [])
    {
        $input = Yii::$app->request->post('translations');

        // поля не было в форме — не трогаем вовсе
        if (!is_array($input)) {
            return;
        }

        if ($model === null || $model->getPrimaryKey() === null) {
            return;
        }

        $baseLanguage = static::dataLanguage();
        $lockBase = !empty($options['lockBase']);

        /*
         * Вкладка системного языка пишет в `name`. Пустое значение не
         * затирает колонку: она обязательна, и её значение — ключ поиска
         * по латинице. Очистить название вкладкой нельзя намеренно.
         *
         * При `lockBase` вкладка только читается: название задано
         * каталогом, и писать в `name` нечего.
         */
        if (isset($input[$baseLanguage])) {
            $value = trim((string) $input[$baseLanguage]);

            if (!$lockBase && $value !== '' && trim((string) $model->getAttribute('name')) !== $value) {
                $model->setAttribute('name', $value);
                $model->save(false);
            }

            unset($input[$baseLanguage]);
        }

        Alias::replaceNameTranslations($entity, (int) $model->getPrimaryKey(), $input, $baseLanguage);

        // список мог быть отрисован с прежними переводами в этом же
        // запросе (редирект после сохранения) — кэш названий устарел
        GeoModel::resetNameCache();
    }

    /**
     * Текущие переводы вида «ru» => «Зимбабве».
     *
     * Системный язык сюда не входит: он в колонке `name`.
     *
     * @return array<string, string>
     */
    protected function readTranslations()
    {
        if ($this->entityId === null) {
            return [];
        }

        $rows = Alias::nameTranslations($this->entity, (int) $this->entityId);

        unset($rows[$this->baseLanguage]);

        /*
         * Системный язык у предустановленного объекта задан каталогом:
         * его значение приходит из модели, а не из `geo_alias`. Но в
         * `geo_alias` мог остаться старый перевод этого языка — например,
         * русское «Европа» с `language = 'en'` от прежних версий или от
         * импорта. Если оставить, вкладка EN покажет русское слово рядом
         * с английским названием. Лишнюю строку убираем при чтении: форма
         * открывается — и старая запись исчезает из базы.
         */
        if ($this->lockBase && isset($rows[$this->baseLanguage])) {
            Alias::deleteAll([
                'entity' => $this->entity,
                'entity_id' => (int) $this->entityId,
                'language' => $this->baseLanguage,
                'source' => Alias::SOURCE_NAME,
            ]);

            unset($rows[$this->baseLanguage]);
        }

        return $rows;
    }

    /**
     * Язык системной колонки `name`.
     *
     * Берётся из [[\vyiiw\geo\Module::$dataLanguage]]. Модуля нет (виджет
     * подключили в чужом приложении) — `en`: колонка `name` во всём
     * модуле считается английской.
     *
     * @return string
     */
    public static function dataLanguage()
    {
        $module = \vyiiw\geo\Module::instance();

        if ($module !== null) {
            return $module->dataLanguage();
        }

        return 'en';
    }

    /**
     * Откуда брать список языков.
     *
     * Порядок источников:
     *  1. [[\vyiiw\geo\Module::$languages]] — если задан в конфиге;
     *  2. `urlManager->languages` — совместимо с
     *     `kilyakus/yii2-component-urlmanager` (формат может быть и
     *     списком кодов, и картой «сегмент URL» => «язык»);
     *  3. `params['languages']` — обычный массив кодов;
     *  4. `['ru', 'en']` — чтобы вкладки были всегда.
     *
     * @return string[]
     */
    public static function detectLanguages()
    {
        $module = \vyiiw\geo\Module::instance();

        if ($module !== null && is_array($module->languages) && $module->languages !== []) {
            return $module->languages();
        }

        $raw = null;

        $urlManager = Yii::$app->getUrlManager();

        if ($urlManager !== null && property_exists($urlManager, 'languages')) {
            $raw = $urlManager->languages;
        }

        if (empty($raw)) {
            $raw = Yii::$app->params['languages'] ?? null;
        }

        if (empty($raw) || !is_array($raw)) {
            return ['ru', 'en'];
        }

        $languages = [];

        foreach ($raw as $key => $value) {
            // карта «сегмент URL» => «язык»: берём значение
            $language = static::normalizeLanguage($value);

            if ($language !== '' && !in_array($language, $languages, true)) {
                $languages[] = $language;
            }
        }

        return $languages !== [] ? $languages : ['ru', 'en'];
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
