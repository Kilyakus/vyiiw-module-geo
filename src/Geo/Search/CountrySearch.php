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

    /** @var mixed */
    public $name_en;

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
    protected function searchableAttributes()
    {
        return ['code', 'name', 'name_en', 'is_active'];
    }
}
