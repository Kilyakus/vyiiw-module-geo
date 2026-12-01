<?php

/*
 * This file is part of the kilyakus/vyiiw-module-geo project.
 *
 * (c) Kilyakus <https://github.com/Kilyakus>
 *
 * For the full copyright and license information, please view
 * the LICENSE.md file that was distributed with this source code.
 */

namespace vyiiw\geo\Controller\admin;

use vyiiw\geo\Controller\BaseController;
use vyiiw\geo\Controller\CrudTrait;
use vyiiw\geo\Model\Region;
use vyiiw\geo\Search\RegionSearch;

/**
 * Регионы в админке.
 */
class RegionController extends BaseController
{
    use CrudTrait;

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
    protected function searchClass()
    {
        return RegionSearch::class;
    }

    /**
     * {@inheritdoc}
     */
    protected function viewPath()
    {
        return 'admin/region';
    }
}
