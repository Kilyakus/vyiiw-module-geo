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

use vyiiw\geo\Model\Country;

/**
 * Поиск в списке «Country».
 */
class CountrySearch extends BaseSearch
{
    /** @var mixed */
    public $code;

    /** @var mixed */
    public $name;

    /** @var string|null ISO-код континента: EU, AS, AF, NA, SA, OC, AN */
    public $continent;

    /** @var mixed */

    /** @var mixed */
    public $is_active;

    /**
     * {@inheritdoc}
     */
    protected function modelClass()
    {
        return Country::class;
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            // континент приходит из URL: значение вне списка — это не
            // «ничего не найдено», а мусор в ссылке; отбрасываем его
            [['continent'], 'in', 'range' => \vyiiw\geo\Data\Continents::codes()],
            [['code', 'name'], 'safe'],
            [['is_active'], 'safe'],
        ];
    }

    /**
     * Континент — точное совпадение кода, а не LIKE.
     *
     * Общий [[BaseSearch::applyFilters()]] ищет по подстроке: `EU` через
     * `LIKE '%EU%'` нашёл бы... ничего лишнего, но `AN` — «Антарктиду» и
     * любую страну, где эти буквы встретятся в другом поле. Здесь поле —
     * код из семи значений, поэтому сравнение строгое.
     *
     * @param \yii\db\ActiveQuery $query
     */
    protected function applyFilters(\yii\db\ActiveQuery $query)
    {
        parent::applyFilters($query);

        if ($this->continent !== null && $this->continent !== '') {
            $query->andWhere(['continent' => $this->continent]);
        }
    }

    /**
     * {@inheritdoc}
     */
    protected function searchableAttributes()
    {
        return ['code', 'name', 'is_active'];
    }
}
