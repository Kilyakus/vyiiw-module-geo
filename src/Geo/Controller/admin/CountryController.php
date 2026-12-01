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
use vyiiw\geo\Model\Country;
use vyiiw\geo\Model\Region;
use vyiiw\geo\Search\CountrySearch;

/**
 * Страны в админке.
 */
class CountryController extends BaseController
{
    use CrudTrait;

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
    protected function searchClass()
    {
        return CountrySearch::class;
    }

    /**
     * {@inheritdoc}
     */
    protected function viewPath()
    {
        return 'admin/country';
    }

    /**
     * Регионы страны — для дерева в её карточке.
     *
     * @param int $id
     *
     * @return string
     */
    public function actionRegions($id)
    {
        $country = $this->findModel(Country::class, $id);

        return $this->render('regions', [
            'country' => $country,
            'regions' => Region::find()
                ->whereCountry($country->id)
                ->ordered()
                ->with('cities')
                ->all(),
        ]);
    }
}
