<?php

/*
 * This file is part of the kilyakus/vyiiw-module-geo project.
 *
 * (c) Kilyakus <https://github.com/Kilyakus>
 *
 * For the full copyright and license information, please view
 * the LICENSE.md file that was distributed with this source code.
 */

namespace vyiiw\geo\Model;

use vyiiw\geo\Data\Continents;

/**
 * Континент как модель — только чтобы работать с переводом названия.
 *
 * ---------------------------------------------------------------------------
 * Зачем модель, если таблицы нет
 * ---------------------------------------------------------------------------
 * [[\vyiiw\geo\Widget\TranslationInput]] устроен вокруг модели: он берёт из
 * неё системное название (`name`), подпись поля и форму для имён ввода.
 * Континенты живут в коде ([[Continents]]), а не в таблице, и раньше их
 * форма рисовала поля перевода вручную — отдельным циклом по языкам.
 * Получалось два разных вида формы для одного и того же действия:
 * у стран вкладки RU DE ES EN с отметками заполненности, у континентов —
 * сетка полей без вкладок и без EN.
 *
 * Эта модель закрывает разрыв: она выглядит как обычная запись
 * справочника, но не ходит в базу за строкой — название берёт из
 * [[Continents]]. Всё остальное делает тот же виджет, что и у стран.
 *
 * ---------------------------------------------------------------------------
 * Что здесь настоящего, а что нет
 * ---------------------------------------------------------------------------
 *  - `name` — английское название из справочника, **только чтение**;
 *  - `id` — устойчивый номер континента (`EU` → 1): к нему привязаны
 *    переводы в `geo_alias` (`entity = 'continent'`);
 *  - таблицы нет: [[tableName()]] вернёт `null`, и ActiveRecord не будет
 *    пытаться что-то сохранить. Модель используется только для чтения
 *    названий и как «держатель» для виджета.
 *
 * @property string $name
 * @property int    $id
 *
 * @see \vyiiw\geo\Data\Continents
 * @see \vyiiw\geo\Widget\TranslationInput
 */
class ContinentForm extends GeoModel
{
    /** @var string сущность в таблице синонимов */
    public const ALIAS_ENTITY = Alias::ENTITY_CONTINENT;

    /** @var string ISO-код континента */
    public $code = '';

    /** @var string английское название из справочника */
    public $name = '';

    /** @var int устойчивый номер для `geo_alias.entity_id` */
    public $id = 0;

    /**
     * Таблицы нет — как у континентов в справочнике.
     *
     * Возвращаем `null`, а не имя: ActiveRecord с `null` не строит
     * запросы, и случайный `save()` здесь невозможен.
     *
     * @return string|null
     */
    public static function tableName()
    {
        return null;
    }

    /**
     * Модель для континента по коду.
     *
     * @param string $code
     *
     * @return self|null null — такого континента нет
     */
    public static function forCode($code)
    {
        $code = strtoupper(trim((string) $code));

        /*
         * `names()`, а не `list()`: `list()` переводит названия на язык
         * интерфейса, а здесь нужно системное английское — оно уходит в
         * вкладку EN формы. Перевод — это отдельная строка `geo_alias`,
         * и её показывает вкладка своего языка.
         */
        $names = Continents::names();

        if (!isset($names[$code])) {
            return null;
        }

        $model = new self();
        $model->code = $code;
        $model->name = $names[$code];
        $model->id = Alias::continentEntityId($code);

        return $model;
    }

    /**
     * Сущность отсутствует: латинское название континента не пишется.
     *
     * `LatinAliasBehavior` у континента не нужен — английское название
     * задано справочником, и транслит «Европа» → «Evropa» в синонимах
     * был бы мусором рядом с реальным английским названием.
     *
     * @return null
     */
    public static function aliasEntity()
    {
        return null;
    }

    /**
     * Поведений нет: у предустановленного объекта нечего штамповать.
     *
     * `GeoModel` по умолчанию подключает `created_at`/`updated_at` и
     * латинский синоним. Первому некуда писать (таблицы нет), второй
     * добавил бы «Evropa» рядом с настоящим английским названием.
     * Поэтому набор пустой — наследовать нечего.
     *
     * @return array
     */
    public function behaviors()
    {
        return [];
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [];
    }

    /**
     * Название для показа — всегда английское, без перевода.
     *
     * `GeoModel::getDisplayName()` отдаёт перевод на язык интерфейса:
     * в русской админке «Европа». Здесь это неверно: `name` у континента
     * системное, и вкладка EN формы должна показывать «Europe», а не то
     * же слово, что и вкладка RU. Переводы — это отдельные строки
     * `geo_alias`, и они выводятся своими вкладками.
     *
     * @return string
     */
    public function getDisplayName()
    {
        return (string) $this->name;
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'name' => \Yii::t('geo', 'Name'),
            'code' => \Yii::t('geo', 'Code'),
        ];
    }

    /**
     * Модель не сохраняется — только служит источником названия.
     *
     * @return bool
     */
    public function getIsNewRecord()
    {
        return true;
    }

    /**
     * Атрибуты модели без обращения к таблице.
     *
     * `ActiveRecord::getAttribute()` лезет в схему, чтобы проверить имя
     * колонки, а таблицы у континента нет: `SHOW FULL COLUMNS FROM ''`
     * валится синтаксической ошибкой. Поэтому набор колонок задан здесь
     * явно — этого хватает и валидации, и форме, и виджету переводов.
     *
     * @return string[]
     */
    public function attributes()
    {
        return ['id', 'code', 'name'];
    }

    /**
     * Чтение атрибута мимо схемы.
     *
     * @param string $name
     *
     * @return mixed
     */
    public function getAttribute($name)
    {
        if (!in_array($name, $this->attributes(), true)) {
            return null;
        }

        return $this->{$name};
    }

    /**
     * Запись атрибута мимо схемы.
     *
     * @param string $name
     * @param mixed  $value
     *
     * @return void
     */
    public function setAttribute($name, $value)
    {
        if (in_array($name, $this->attributes(), true)) {
            $this->{$name} = $value;
        }
    }

    /**
     * Есть ли у модели такой атрибут.
     *
     * @param string $name
     *
     * @return bool
     */
    public function hasAttribute($name)
    {
        return in_array($name, $this->attributes(), true);
    }

    /**
     * Первичный ключ — устойчивый номер континента.
     *
     * @return int
     */
    public function getPrimaryKey($asArray = false)
    {
        return $asArray ? ['id' => (int) $this->id] : (int) $this->id;
    }
}
