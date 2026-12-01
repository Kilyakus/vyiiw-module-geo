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

use vyiiw\geo\Model\Street;

/**
 * Поиск в списке «Street».
 */
class StreetSearch extends BaseSearch
{
    /** @var mixed */
    public $name;

    /** @var mixed */
    public $city_id;

    /** @var mixed */
    public $type;

    /**
     * {@inheritdoc}
     */
    protected function modelClass()
    {
        return Street::class;
    }

    /**
     * {@inheritdoc}
     */
    protected function searchableAttributes()
    {
        return ['name', 'city_id', 'type'];
    }
}
