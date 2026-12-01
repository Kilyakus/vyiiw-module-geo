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

use vyiiw\geo\Model\House;

/**
 * Поиск в списке «House».
 */
class HouseSearch extends BaseSearch
{
    /** @var mixed */
    public $number;

    /** @var mixed */
    public $building;

    /** @var mixed */
    public $street_id;

    /** @var mixed */
    public $postal_code;

    /**
     * {@inheritdoc}
     */
    protected function modelClass()
    {
        return House::class;
    }

    /**
     * {@inheritdoc}
     */
    protected function searchableAttributes()
    {
        return ['number', 'building', 'street_id', 'postal_code'];
    }
}
