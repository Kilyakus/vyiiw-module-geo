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

use vyiiw\geo\Model\City;

/**
 * Поиск в списке «City».
 */
class CitySearch extends BaseSearch
{
    /** @var mixed */
    public $name;

    /** @var mixed */
    public $name_en;

    /** @var mixed */
    public $country_id;

    /** @var mixed */
    public $region_id;

    /** @var mixed */
    public $type;

    /** @var mixed */
    public $postal_code;

    /**
     * {@inheritdoc}
     */
    protected function modelClass()
    {
        return City::class;
    }

    /**
     * {@inheritdoc}
     */
    protected function searchableAttributes()
    {
        return ['name', 'name_en', 'country_id', 'region_id', 'type', 'postal_code'];
    }
}
