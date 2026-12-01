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
use vyiiw\geo\Model\City;
use vyiiw\geo\Model\Street;
use vyiiw\geo\Search\CitySearch;

/**
 * Города в админке.
 */
class CityController extends BaseController
{
    use CrudTrait;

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
    protected function searchClass()
    {
        return CitySearch::class;
    }

    /**
     * {@inheritdoc}
     */
    protected function viewPath()
    {
        return 'admin/city';
    }

    /**
     * Улицы города.
     *
     * @param int $id
     *
     * @return string
     */
    public function actionStreets($id)
    {
        $city = $this->findModel(City::class, $id);

        return $this->render('streets', [
            'city' => $city,
            'streets' => Street::find()
                ->whereCity($city->id)
                ->ordered()
                ->with('houses')
                ->all(),
        ]);
    }
}
