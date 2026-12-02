<?php

/*
 * This file is part of the kilyakus/vyiiw-module-geo project.
 *
 * (c) Kilyakus <https://github.com/Kilyakus>
 *
 * For the full copyright and license information, please view
 * the LICENSE.md file that was distributed with this source code.
 */

namespace vyiiw\geo\Search;

use vyiiw\geo\Data\Continents;
use vyiiw\geo\Model\Alias;
use vyiiw\geo\Model\Country;
use Yii;
use yii\base\Model;
use yii\data\ArrayDataProvider;
use yii\db\Query;

/**
 * Поиск в списке «Continent».
 *
 * ---------------------------------------------------------------------------
 * Почему не BaseSearch
 * ---------------------------------------------------------------------------
 * [[BaseSearch]] построен вокруг ActiveQuery: он умеет сортировать и
 * фильтровать запрос к таблице. У континентов таблицы нет — семь записей
 * заданы в [[Continents]], и «фильтр» здесь означает отбор из массива.
 * Общее у них только поведение снаружи: те же `filterModel`, тот же
 * `GridView`, та же колонка действий.
 *
 * ---------------------------------------------------------------------------
 * Что фильтруется
 * ---------------------------------------------------------------------------
 *  - `code` — точное совпадение: значений семь;
 *  - `name` — подстрока в английском названии и во всех переводах. Общий
 *    поиск по `name` нашёл бы «Африку» только по-английски, а админ
 *    ищет тем словом, которое видит в карточке;
 *  - `country_id` — по континенту страны, выбранной в фильтре: «покажи
 *    континенты, где есть Мадагаскар».
 */
class ContinentSearch extends Model
{
    /** @var string|null ISO-код континента */
    public $code;

    /** @var string|null название на любом языке */
    public $name;

    /** @var int|string|null id страны из фильтра */
    public $country_id;

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['code'], 'in', 'range' => Continents::codes()],
            [['name'], 'string'],
            [['country_id'], 'integer'],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'code' => Yii::t('geo', 'Code'),
            'name' => Yii::t('geo', 'Name'),
            'country_id' => Yii::t('geo', 'Country'),
        ];
    }

    /**
     * Провайдер данных для GridView.
     *
     * @param array $params
     *
     * @return ArrayDataProvider
     */
    public function search(array $params = [])
    {
        $this->load($params);

        if (!$this->validate()) {
            // мусор в фильтре — это «ничего не найдено», а не весь список
            $this->code = $this->name = $this->country_id = null;
        }

        return new ArrayDataProvider([
            'allModels' => $this->rows(),
            'pagination' => false,
            'sort' => [
                'attributes' => ['code', 'name', 'countries'],
                'defaultOrder' => ['code' => SORT_ASC],
            ],
        ]);
    }

    /**
     * Все строки после фильтрации.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function rows()
    {
        $counts = $this->countryCounts();
        $translations = $this->translations();
        $countryContinent = $this->continentOfCountry();

        $rows = [];

        foreach (Continents::list() as $code => $label) {
            if ($this->code !== null && $this->code !== '' && $this->code !== $code) {
                continue;
            }

            $names = $translations[$code] ?? [];

            if ($this->name !== null && $this->name !== '') {
                $needle = mb_strtolower(trim($this->name));
                $haystack = mb_strtolower($label . ' ' . implode(' ', $names));

                if (mb_strpos($haystack, $needle) === false) {
                    continue;
                }
            }

            if ($this->country_id !== null && $this->country_id !== '') {
                if (($countryContinent[(int) $this->country_id] ?? null) !== $code) {
                    continue;
                }
            }

            $rows[] = [
                'code' => $code,
                'name' => $label,
                'translations' => $names,
                'countries' => (int) ($counts[$code] ?? 0),
            ];
        }

        return $rows;
    }

    /**
     * Число стран по континентам одним запросом.
     *
     * @return array<string, int>
     */
    protected function countryCounts()
    {
        // `indexBy()->column()` теряет ключи группировки — собираем вручную
        $rows = (new Query())
            ->select(['continent', 'total' => 'COUNT(*)'])
            ->from(Yii::$app->db->quoteTableName(Country::tableName()))
            ->where(['not', ['continent' => null]])
            ->groupBy('continent')
            ->all(Yii::$app->db);

        $counts = [];

        foreach ($rows as $row) {
            $counts[strtoupper((string) $row['continent'])] = (int) $row['total'];
        }

        return $counts;
    }

    /**
     * Переводы: `code` → `[язык => название]`.
     *
     * @return array<string, array<string, string>>
     */
    protected function translations()
    {
        $rows = (new Query())
            ->select(['entity_id', 'language', 'name'])
            ->from(Yii::$app->db->quoteTableName(Alias::tableName()))
            ->where(['entity' => Alias::ENTITY_CONTINENT])
            ->all(Yii::$app->db);

        $result = [];

        foreach ($rows as $row) {
            $code = Alias::continentCodeOf((int) $row['entity_id']);

            if ($code === null) {
                continue;
            }

            $result[$code][$row['language']] = $row['name'];
        }

        return $result;
    }

    /**
     * Континент каждой страны: `id` → код.
     *
     * `column()` здесь не годится: он вернул бы первый столбец, то есть
     * коды континентов подряд, без привязки к стране.
     *
     * @return array<int, string>
     */
    protected function continentOfCountry()
    {
        $rows = (new Query())
            ->select(['id', 'continent'])
            ->from(Yii::$app->db->quoteTableName(Country::tableName()))
            ->where(['not', ['continent' => null]])
            ->all(Yii::$app->db);

        $result = [];

        foreach ($rows as $row) {
            $result[(int) $row['id']] = strtoupper((string) $row['continent']);
        }

        return $result;
    }
}
