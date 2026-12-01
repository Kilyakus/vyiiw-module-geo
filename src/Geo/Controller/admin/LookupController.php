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

use vyiiw\geo\Contract\GeocoderInterface;
use vyiiw\geo\Controller\BaseController;
use vyiiw\geo\Dto\GeocodeResult;
use vyiiw\geo\Model\City;
use vyiiw\geo\Service\AddressImporter;
use Yii;

/**
 * Поиск адреса и координат вручную.
 *
 * Две операции, которые нужны администратору:
 *  - ввёл адрес строкой → видишь, что нашлось, и можешь это сохранить;
 *  - ввёл координаты → видишь город и ближайшие объекты (гаверсинус,
 *    а не `substr(..., 0, 4)` из `MapsController::getLocate()`).
 */
class LookupController extends BaseController
{
    /**
     * Страница поиска.
     *
     * @return string
     */
    public function actionIndex()
    {
        $module = Yii::$app->getModule('geo');

        return $this->render('index', [
            'cityExample' => City::find()->active()->roots()->ordered()->one(),
            'geocoderEnabled' => $module !== null && (bool) $module->geocoderEnabled,
        ]);
    }

    /**
     * Поиск по строке адреса.
     *
     * @return array
     */
    public function actionSearch()
    {
        $address = trim((string) Yii::$app->request->get('address', ''));

        if ($address === '') {
            return $this->json(['error' => Yii::t('geo', 'Address is required.')], 422);
        }

        $resolver = Yii::createObject(\vyiiw\geo\Service\LocalityResolver::class);

        $local = $resolver->resolve($address, ['autofill' => false]);

        $response = [
            'local' => [
                'country' => $this->pack($local['country']),
                'region' => $this->pack($local['region']),
                'city' => $this->pack($local['city']),
                'street' => $this->pack($local['street']),
                'house' => $this->pack($local['house']),
                'display' => $local['display'],
            ],
            'external' => [],
            'externalAvailable' => false,
        ];

        $geocoder = Yii::createObject(GeocoderInterface::class);
        $response['externalAvailable'] = $geocoder->isEnabled();

        if ($geocoder->isEnabled() && Yii::$app->request->get('external') !== null) {
            foreach ($geocoder->geocode($address, ['limit' => 5]) as $result) {
                if ($result instanceof GeocodeResult) {
                    $response['external'][] = $result->toArray();
                }
            }
        }

        return $this->json($response);
    }

    /**
     * Определение места по координатам.
     *
     * @return array
     */
    public function actionCoords()
    {
        $lat = Yii::$app->request->get('lat');
        $lng = Yii::$app->request->get('lng');

        if (!is_numeric($lat) || !is_numeric($lng)) {
            return $this->json(['error' => Yii::t('geo', 'Coordinates are required.')], 422);
        }

        $radius = (int) Yii::$app->request->get('radius', 50);

        $cities = City::find()
            ->active()
            ->roots()
            ->nearby((float) $lat, (float) $lng, $radius, 10)
            ->all();

        $result = [];

        foreach ($cities as $city) {
            $result[] = [
                'id' => (int) $city->id,
                'text' => $city->getDisplayName(),
                // координаты — чтобы страница могла поставить точки на карте
                'latitude' => $city->latitude !== null ? (float) $city->latitude : null,
                'longitude' => $city->longitude !== null ? (float) $city->longitude : null,
                'distance' => round((float) $city->getComputed('distance', 0), 2),
                'region' => $city->region !== null ? $city->region->getDisplayName() : null,
                'country' => $city->country !== null ? $city->country->getDisplayName() : null,
            ];
        }

        // Локальная база — единственный быстрый источник, но она знает только
        // те города, что уже заведены. Если рядом с точкой в ней пусто,
        // спрашиваем геокодер (Nominatim) — он скажет, что это вообще за место.
        // Нужен geocoderEnabled + geocoderEmail; без них обратный поиск просто
        // пропускается, ошибки нет.
        $external = null;
        $geocoder = Yii::createObject(GeocoderInterface::class);

        if ($geocoder->isEnabled()) {
            $found = $geocoder->reverse((float) $lat, (float) $lng);

            if ($found instanceof GeocodeResult) {
                $external = $found->toArray();
            }
        }

        return $this->json([
            'latitude' => (float) $lat,
            'longitude' => (float) $lng,
            'radius' => $radius,
            'cities' => $result,
            'external' => $external,
            'externalAvailable' => $geocoder->isEnabled(),
        ]);
    }

    /**
     * @param \yii\db\ActiveRecord|null $model
     *
     * @return array|null
     */
    protected function pack($model)
    {
        if ($model === null) {
            return null;
        }

        return [
            'id' => (int) $model->getPrimaryKey(),
            'text' => $model->getDisplayName(),
        ];
    }

    /**
     * {@inheritdoc}
     */
    protected function viewPath()
    {
        return 'admin/lookup';
    }
}
