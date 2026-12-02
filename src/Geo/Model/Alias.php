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

use vyiiw\geo\Helper\AliasParser;
use vyiiw\geo\Helper\TableNameHelper;
use vyiiw\geo\Query\AliasQuery;
use Yii;
use yii\behaviors\TimestampBehavior;
use yii\db\ActiveRecord;

/**
 * Синоним названия: «Питер» → Санкт-Петербург, «Ekb» → Екатеринбург.
 *
 * Заменяет поле `relations` в старых таблицах, которое хранило JSON со
 * списком вариантов и искалось через `['like', 'relations', $name]`.
 * Там `LIKE '%...%'` по JSON находил синоним чужого объекта, если строка
 * встречалась как подстрока.
 *
 * Здесь одна строка — один синоним, с уникальным индексом
 * `(entity, entity_id, name_normalized)` и обычным индексом по
 * `name_normalized` для поиска.
 *
 * @property int         $id
 * @property string      $entity     country | region | city | street
 * @property int         $entity_id
 * @property string      $name
 * @property string      $name_normalized
 * @property string|null $language
 * @property int         $created_at
 */
class Alias extends ActiveRecord
{
    /** @var string */
    public const ENTITY_COUNTRY = 'country';
    /** @var string */
    public const ENTITY_REGION = 'region';
    /** @var string */
    public const ENTITY_CITY = 'city';
    /** @var string */
    public const ENTITY_STREET = 'street';

    /**
     * Континент.
     *
     * Своей таблицы у континентов нет — это семь неизменных строк из
     * [[\vyiiw\geo\Data\Continents]]. В `entity_id` лежит не код, а
     * число: колонка `int`, и менять её тип ради семи записей незачем.
     * Соответствие «код → число» задаёт [[continentEntityId()]].
     */
    public const ENTITY_CONTINENT = 'continent';

    /** @var string введён администратором в админке */
    public const SOURCE_MANUAL = 'manual';

    /** @var string пришёл из `namedetails` при импорте из OSM */
    public const SOURCE_OSM = 'osm';

    /** @var string латинская форма названия, пишется поведением после save */
    public const SOURCE_AUTO = 'auto';

    /**
     * @var string перевод самого названия на другой язык (не синоним)
     *
     * Отличие от [[SOURCE_MANUAL]]: синоним — другое имя того же объекта
     * («Екб», «Питер»), а запись этого источника — то же имя на другом
     * языке («Yekaterinburg», «Munich»). В админке они разведены по
     * разным полям: синонимы — в «Синонимы», название — во вкладках
     * языков под полем «Название».
     */
    public const SOURCE_NAME = 'name';

    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return TableNameHelper::quoted(TableNameHelper::ALIAS);
    }

    /**
     * {@inheritdoc}
     */
    public function behaviors()
    {
        return [
            'timestamp' => [
                'class' => TimestampBehavior::class,
                'attributes' => [
                    ActiveRecord::EVENT_BEFORE_INSERT => ['created_at'],
                ],
            ],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['entity', 'entity_id', 'name'], 'required'],
            [['entity'], 'in', 'range' => array_keys(self::entityList())],
            [
                ['entity_id'],
                'integer',
                // у континента `entity_id` — код (`AF`), а не число:
                // таблицы нет, а колонка в базе целочисленная
                'when' => function ($model) {
                    return $model->entity !== self::ENTITY_CONTINENT;
                },
            ],
            [['name'], 'trim'],
            [['name'], 'string', 'max' => 255],
            [['language'], 'string', 'max' => 8],
            [['source'], 'in', 'range' => array_keys(self::sourceList())],
            [['source'], 'default', 'value' => self::SOURCE_MANUAL],
            [['name_normalized'], 'string', 'max' => 255],
            [
                ['name_normalized'],
                'unique',
                // без targetAttribute валидатор строит условие по всем трём
                // полям, включая `entity_id`: синоним «Мск» у города 11
                // считался бы существующим и у города 12
                'targetAttribute' => ['entity', 'entity_id', 'name_normalized'],
                'message' => Yii::t('geo', 'This alias already exists for the object.'),
            ],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'id' => Yii::t('geo', 'ID'),
            'entity' => Yii::t('geo', 'Entity'),
            'entity_id' => Yii::t('geo', 'Entity ID'),
            'name' => Yii::t('geo', 'Alias'),
            'name_normalized' => Yii::t('geo', 'Normalized alias'),
            'language' => Yii::t('geo', 'Language'),
            'source' => Yii::t('geo', 'Source'),
        ];
    }

    /**
     * {@inheritdoc}
     * @return AliasQuery
     */
    public static function find()
    {
        return new AliasQuery(static::class);
    }

    /**
     * {@inheritdoc}
     */
    public function beforeSave($insert)
    {
        $this->normalizeName();

        return parent::beforeSave($insert);
    }

    /**
     * {@inheritdoc}
     *
     * `name_normalized` нужен валидатору `unique` ещё до сохранения:
     * `beforeSave()` выполняется уже после валидации, и без этого поле
     * приходило в валидатор пустым — тогда `unique` сверял пустую строку
     * со всеми пустыми строками таблицы, и **первый же** синоним любого
     * объекта отклонялся как «уже существует».
     */
    public function beforeValidate()
    {
        $this->normalizeName();

        return parent::beforeValidate();
    }

    /**
     * Привести название и нормализованную форму в порядок.
     *
     * @return void
     */
    protected function normalizeName()
    {
        $this->name = trim((string) $this->name);
        $this->name_normalized = GeoModel::normalize($this->name);
    }

    /**
     * Все источники записи: значение => подпись.
     *
     * Один список на валидатор, админку и документацию. Раньше значения
     * были перечислены прямо в `rules()`, и новый источник (`name` —
     * перевод названия) молча отбраковывался валидатором: запись не
     * сохранялась, ошибок не было.
     *
     * @return array<string, string>
     */
    public static function sourceList()
    {
        return [
            self::SOURCE_MANUAL => Yii::t('geo', 'Entered manually'),
            self::SOURCE_OSM => Yii::t('geo', 'Imported from OpenStreetMap'),
            self::SOURCE_AUTO => Yii::t('geo', 'Automatic (transliteration)'),
            self::SOURCE_NAME => Yii::t('geo', 'Name in another language'),
        ];
    }

    /**
     * Сущности, у которых бывают синонимы.
     *
     * @return array<string, string>
     */
    public static function entityList()
    {
        return [
            self::ENTITY_CONTINENT => Yii::t('geo', 'Continent'),
            self::ENTITY_COUNTRY => Yii::t('geo', 'Country'),
            self::ENTITY_REGION => Yii::t('geo', 'Region'),
            self::ENTITY_CITY => Yii::t('geo', 'City'),
            self::ENTITY_STREET => Yii::t('geo', 'Street'),
        ];
    }

    /**
     * Сохранить набор синонимов для объекта, не дублируя существующие.
     *
     * @param string      $entity
     * @param int         $entityId
     * @param array       $names    список имён или карта «имя => язык»
     * @param string|null $language язык для всех имён сразу
     * @param string      $source   manual | osm | auto
     *
     * @return int сколько записей добавлено
     */
    public static function sync($entity, $entityId, array $names, $language = null, $source = self::SOURCE_MANUAL)
    {
        $added = 0;

        // карта нормализованное имя → существующая запись: нужна и чтобы
        // не дублировать, и чтобы дописать язык там, где его не было
        $existing = [];

        foreach (self::find()->forEntity($entity, $entityId)->all() as $alias) {
            $existing[$alias->name_normalized] = $alias;
        }

        foreach ($names as $key => $value) {
            // две формы входа: список имён и карта «имя => язык»
            if (is_string($key)) {
                $name = $key;
                $itemLanguage = $value;
            } else {
                $name = $value;
                $itemLanguage = $language;
            }

            $name = trim((string) $name);

            if (mb_strlen($name, 'UTF-8') < 2) {
                continue;
            }

            $normalized = GeoModel::normalize($name);

            if ($normalized === '') {
                continue;
            }

            if (isset($existing[$normalized])) {
                // синоним уже есть — дозаполняем язык, если он известен,
                // а у записи его не было («Ekaterinburg» без языка,
                // пришедший из name:en позже)
                if ($itemLanguage !== null && $existing[$normalized]->language === null) {
                    $existing[$normalized]->language = $itemLanguage;
                    $existing[$normalized]->save(false, ['language']);
                }

                continue;
            }

            $alias = new self();
            $alias->entity = $entity;
            $alias->entity_id = $entityId;
            $alias->name = $name;
            $alias->language = $itemLanguage;
            $alias->source = $source;

            if ($alias->save()) {
                $existing[$normalized] = $alias;
                $added++;
            }
        }

        return $added;
    }

    /**
     * Заменить набор синонимов целиком (для формы в админке).
     *
     * `sync()` только добавляет, потому что при импорте из OSM удалять
     * ничего нельзя: там приходят новые варианты, а старые остаются
     * верными. Админка — другое дело: если администратор убрал строку
     * из поля, синоним должен исчезнуть.
     *
     * Но автоматические латинские синонимы, которые пишет
     * [[\vyiiw\geo\Behavior\LatinAliasBehavior]], терять нельзя: они
     * появляются после сохранения и в поле админки их не видно — иначе
     * каждая правка города стирала бы поиск по латинице.
     *
     * @param string   $entity
     * @param int      $entityId
     * @param string[] $names
     *
     * @return array{added: int, removed: int}
     */
    public static function replace($entity, $entityId, array $names)
    {
        $names = AliasParser::clean($names);
        $wanted = [];

        foreach ($names as $name) {
            $wanted[GeoModel::normalize($name)] = true;
        }

        $removed = 0;

        foreach (self::find()->forEntity($entity, $entityId)->all() as $alias) {
            if (isset($wanted[$alias->name_normalized])) {
                continue;
            }

            // всё, кроме ручного, не трогаем: автоматические (латиница),
            // импортированные (OSM) и переводы названия администратор
            // в этом поле не видел и не удалял
            if ($alias->source !== self::SOURCE_MANUAL) {
                continue;
            }

            $alias->delete();
            $removed++;
        }

        $added = self::sync($entity, $entityId, $names, null, self::SOURCE_MANUAL);

        return ['added' => $added, 'removed' => $removed];
    }

    /**
     * Переводы названия по языкам: «en» => «Yekaterinburg».
     *
     * Только [[SOURCE_NAME]]: синонимы и латиница в переводы не попадают,
     * иначе вкладка «en» показывала бы «Екб» и «ekaterinburg».
     *
     * @param string $entity
     * @param int    $entityId
     *
     * @return array<string, string>
     */
    public static function nameTranslations($entity, $entityId)
    {
        $rows = self::find()
            ->forEntity($entity, $entityId)
            ->andWhere(['source' => self::SOURCE_NAME])
            ->orderBy(['id' => SORT_ASC])
            ->all();

        $out = [];

        foreach ($rows as $row) {
            if ($row->language === null || $row->language === '') {
                continue;
            }

            $out[(string) $row->language] = (string) $row->name;
        }

        return $out;
    }

    /**
     * Записать переводы названия, не трогая синонимы и латиницу.
     *
     * Пустое значение удаляет перевод языка: администратор очистил
     * вкладку — значит, перевода на этот язык нет. Язык основного
     * названия (`$baseLanguage`) не хранится вовсе: оно и так лежит в
     * колонке `name` таблицы, дублировать его в `geo_alias` незачем.
     *
     * @param string                $entity
     * @param int                   $entityId
     * @param array<string, string> $values       «en» => «Yekaterinburg»
     * @param string|null           $baseLanguage язык колонки `name`
     *
     * @return void
     */
    public static function replaceNameTranslations($entity, $entityId, array $values, $baseLanguage = null)
    {
        $entityId = (int) $entityId;

        // текущие переводы: по ним понимаем, какие языки надо снять
        $existing = [];

        foreach (self::find()->forEntity($entity, $entityId)->andWhere(['source' => self::SOURCE_NAME])->all() as $row) {
            $existing[(string) $row->language] = $row;
        }

        /*
         * Строка `geo_alias` с языком системной колонки — мусор: это же
         * значение лежит в `name`. Раньше такие строки копились, когда
         * основным считался язык интерфейса, и всплывали переводом
         * языка, который в справочнике основой не является.
         */
        if ($baseLanguage !== null && $baseLanguage !== '' && isset($existing[$baseLanguage])) {
            $existing[$baseLanguage]->delete();
            unset($existing[$baseLanguage]);
        }

        foreach ($values as $language => $value) {
            $language = trim((string) $language);
            $value = trim((string) $value);

            // язык системной колонки живёт в `name`, не в переводах
            if ($language === '' || ($baseLanguage !== null && $language === $baseLanguage)) {
                continue;
            }

            if ($value === '') {
                if (isset($existing[$language])) {
                    $existing[$language]->delete();
                }

                continue;
            }

            if (isset($existing[$language])) {
                $existing[$language]->name = $value;
                $existing[$language]->save();

                continue;
            }

            $row = new self();
            $row->entity = $entity;
            $row->entity_id = $entityId;
            $row->name = $value;
            $row->language = $language;
            $row->source = self::SOURCE_NAME;
            $row->save();
        }
    }

    /**
     * Синонимы объекта как список строк.
     *
     * @param string $entity
     * @param int    $entityId
     * @param bool   $withLanguage добавлять «Москва (ru)»
     *
     * @return string[]
     */
    public static function namesOf($entity, $entityId, $withLanguage = false, $source = null)
    {
        $query = self::find()->forEntity($entity, $entityId)->orderBy(['id' => SORT_ASC]);

        if ($source !== null) {
            $query->andWhere(['source' => $source]);
        } else {
            // без явного источника переводы названия не выдаём: они лежат
            // в той же таблице, но синонимами не являются. Иначе «Island»
            // (перевод «Исландии») попадал в поле «Синонимы» и уезжал
            // обратно в базу ручным синонимом при первом же сохранении.
            $query->andWhere(['not', ['source' => self::SOURCE_NAME]]);
        }

        $rows = $query->all();

        $out = [];

        foreach ($rows as $row) {
            $out[] = $withLanguage && $row->language !== null
                ? $row->name . ' (' . $row->language . ')'
                : $row->name;
        }

        return $out;
    }

    /** @var array<string, int> код континента => значение entity_id */
    private static $continentIds = [
        'EU' => 1,
        'AS' => 2,
        'AF' => 3,
        'NA' => 4,
        'SA' => 5,
        'OC' => 6,
        'AN' => 7,
    ];

    /**
     * `entity_id` для континента.
     *
     * Таблицы нет, поэтому код переводят в устойчивое число: порядок
     * задан списком, и он не меняется между установками. Иначе перевод
     * «Африка» оказался бы привязан к разным континентам на разных
     * сайтах.
     *
     * @param string $code код континента (`EU`, `AS`, …)
     *
     * @return int
     */
    public static function continentEntityId($code)
    {
        $code = strtoupper(trim((string) $code));

        return self::$continentIds[$code] ?? 0;
    }

    /**
     * Код континента по `entity_id`.
     *
     * @param int|string $entityId
     *
     * @return string|null null — такого континента нет
     */
    public static function continentCodeOf($entityId)
    {
        $code = array_search((int) $entityId, self::$continentIds, true);

        return $code === false ? null : (string) $code;
    }

    /**
     * Модель объекта, к которому относится синоним.
     *
     * У континента модели нет — справочник статичный, поэтому `null`.
     *
     * @return GeoModel|null
     */
    public function getTarget()
    {
        $map = [
            self::ENTITY_COUNTRY => Country::class,
            self::ENTITY_REGION => Region::class,
            self::ENTITY_CITY => City::class,
            self::ENTITY_STREET => Street::class,
        ];

        $class = $map[$this->entity] ?? null;

        if ($class === null) {
            return null;
        }

        return $class::findOne($this->entity_id);
    }
}
