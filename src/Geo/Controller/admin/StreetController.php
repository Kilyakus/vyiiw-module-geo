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
use vyiiw\geo\Model\Street;
use vyiiw\geo\Search\StreetSearch;

/**
 * Улицы в админке.
 */
class StreetController extends BaseController
{
    use CrudTrait;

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
    protected function searchClass()
    {
        return StreetSearch::class;
    }

    /**
     * {@inheritdoc}
     */
    protected function viewPath()
    {
        return 'admin/street';
    }
}
