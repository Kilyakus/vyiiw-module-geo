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

use vyiiw\geo\Model\Region;

/**
 * Поиск в списке «Region».
 */
class RegionSearch extends BaseSearch
{
    /** @var mixed */
    public $name;

    /** @var mixed */
    public $country_id;

    /** @var mixed */
    public $type;

    /**
     * {@inheritdoc}
     */
    protected function modelClass()
    {
        return Region::class;
    }

    /**
     * {@inheritdoc}
     */
    protected function searchableAttributes()
    {
        return ['name', 'country_id', 'type'];
    }
}
