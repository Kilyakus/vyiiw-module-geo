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
use vyiiw\geo\Service\AddressImporter;
use Yii;
use yii\helpers\Json;
use yii\web\UploadedFile;

/**
 * Импорт адресов.
 *
 * Три источника:
 *  1. строка вручную — «Екатеринбург, Ленина 1»;
 *  2. файл CSV — по одному адресу в строке;
 *  3. OpenStreetMap — только если [[Module::$geocoderEnabled]] включён.
 *
 * Загрузка файла — POST с CSRF-проверкой (см. `CrudTrait`/`BaseController`),
 * в отличие от старого `MapsController`, где `actionGeocode` принимал
 * адрес из `$_GET` и сразу писал в базу.
 */
class ImportController extends BaseController
{
    /**
     * Страница импорта.
     *
     * @return string
     */
    public function actionIndex()
    {
        $geocoder = Yii::createObject(GeocoderInterface::class);

        return $this->render('index', [
            'geocoderEnabled' => $geocoder->isEnabled(),
        ]);
    }

    /**
     * Импорт из строки.
     *
     * @return array
     */
    public function actionOsm()
    {
        $address = trim((string) Yii::$app->request->post('address', ''));

        if ($address === '') {
            return $this->json(['error' => Yii::t('geo', 'Address is required.')], 422);
        }

        $geocoder = Yii::createObject(GeocoderInterface::class);

        if (!$geocoder->isEnabled()) {
            return $this->json(['error' => Yii::t('geo', 'The geocoder is disabled in the module settings.')], 403);
        }

        $results = $geocoder->geocode($address, ['limit' => 5]);

        if ($results === []) {
            return $this->json(['error' => Yii::t('geo', 'Nothing found.'), 'results' => []], 404);
        }

        /** @var AddressImporter $importer */
        $importer = Yii::createObject(AddressImporter::class);
        $created = [];

        foreach ($results as $result) {
            $imported = $importer->import($result);
            $created[] = [
                'display' => $result->toDisplayString(),
                'created' => $imported['created'],
                'ids' => [
                    'country' => $imported['country'] !== null ? (int) $imported['country']->id : null,
                    'region' => $imported['region'] !== null ? (int) $imported['region']->id : null,
                    'city' => $imported['city'] !== null ? (int) $imported['city']->id : null,
                    'street' => $imported['street'] !== null ? (int) $imported['street']->id : null,
                    'house' => $imported['house'] !== null ? (int) $imported['house']->id : null,
                ],
            ];
        }

        return $this->json(['results' => $created]);
    }

    /**
     * Импорт из CSV: первый столбец — адрес.
     *
     * Формат намеренно простой: одна строка — один адрес, разделитель
     * определяется автоматически. Никаких «умных» CSV-парсеров с
     * предположениями о кодировке.
     *
     * @return array
     */
    public function actionUpload()
    {
        $geocoder = Yii::createObject(GeocoderInterface::class);

        if (!$geocoder->isEnabled()) {
            return $this->json(['error' => Yii::t('geo', 'The geocoder is disabled in the module settings.')], 403);
        }

        $file = UploadedFile::getInstanceByName('file');

        if ($file === null) {
            return $this->json(['error' => Yii::t('geo', 'No file uploaded.')], 422);
        }

        $content = file_get_contents($file->tempName);

        if ($content === false) {
            return $this->json(['error' => Yii::t('geo', 'Cannot read the file.')], 422);
        }

        // UTF-8 BOM ломает первую строку
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);

        $lines = preg_split('/\r\n|\r|\n/', $content);
        $delimiter = strpos((string) $lines[0], ';') !== false ? ';' : ',';

        $importer = Yii::createObject(AddressImporter::class);
        $stats = ['lines' => 0, 'imported' => 0, 'created' => 0, 'errors' => []];

        foreach ($lines as $index => $line) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            $stats['lines']++;

            $address = trim(strtok($line, $delimiter));

            if ($address === '') {
                continue;
            }

            $results = $geocoder->geocode($address, ['limit' => 1]);

            if ($results === []) {
                $stats['errors'][] = ['line' => $index + 1, 'address' => $address, 'error' => Yii::t('geo', 'Not found')];
                continue;
            }

            $imported = $importer->import($results[0]);

            if ($imported['created'] === []) {
                $stats['imported']++;
            } else {
                $stats['imported']++;
                $stats['created'] += count($imported['created']);
            }
        }

        return $this->json(['stats' => $stats]);
    }

    /**
     * {@inheritdoc}
     */
    protected function viewPath()
    {
        return 'admin/import';
    }
}
