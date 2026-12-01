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
use vyiiw\geo\Model\City;
use vyiiw\geo\Model\Country;
use vyiiw\geo\Model\House;
use vyiiw\geo\Model\Region;
use vyiiw\geo\Model\Street;
use vyiiw\geo\Service\AddressImporter;
use vyiiw\geo\Service\LocalityResolver;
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
     * Страница импорта перенесена в Lookup.
     *
     * Раньше было две страницы с пересекающимся смыслом: «Import» (строка
     * адреса + CSV) и «Lookup» (строка + карта). Ввод адреса теперь один —
     * на странице Lookup. Здесь оставлен редирект, чтобы не ломать
     * закладки; CSV-загрузка тоже переехала туда.
     *
     * @return \yii\web\Response
     */
    public function actionIndex()
    {
        return $this->redirect(\vyiiw\geo\Helper\GeoUrl::to(['lookup/index']));
    }

    /**
     * Импорт из строки.
     *
     * @return array
     */
    /**
     * @return LocalityResolver
     */
    protected function resolver()
    {
        return Yii::createObject(LocalityResolver::class);
    }

    /**
     * Сохранить адрес, который администратор уже выбрал в виджете.
     *
     * Никакого геокодирования: id пришли из подсказок модуля, записи уже
     * есть в базе. Метод только проверяет, что они существуют, и отвечает
     * тем же форматом, что и OSM-импорт, — страница не различает источник.
     *
     * @param array  $ids     id по уровням: country, region, city, street, house
     * @param string $address подпись адреса для ответа
     *
     * @return array
     */
    /**
     * Дозаполнить уровни, которых нет среди id.
     *
     * Виджет присылает id только для того, что уже есть в справочнике.
     * Остальное известно лишь строкой адреса — здесь оно ищется в базе
     * по названию. Чего нет и там, не сохраняется: создавать записи
     * должен импортёр, у него для этого есть вся цепочка.
     *
     * @param array  $found   уровень => запись
     * @param string $address
     *
     * @return array
     */
    protected function fillMissingLevels(array $found, string $address)
    {
        $parts = array_values(array_filter(array_map('trim', explode(',', $address)), static function ($part) {
            return $part !== '';
        }));

        if ($parts === []) {
            return $found;
        }

        if (!isset($found['country']) && isset($parts[0])) {
            $country = Country::find()->active()->andWhere(['like', 'name', $parts[0]])->one();

            if ($country !== null) {
                $found['country'] = $country;
            }
        }

        $countryId = isset($found['country']) ? (int) $found['country']->id : null;

        if (!isset($found['region']) && isset($parts[1])) {
            $region = Region::find()->active()->andWhere(['like', 'name', $parts[1]]);

            if ($countryId !== null) {
                $region->andWhere(['country_id' => $countryId]);
            }

            $region = $region->one();

            if ($region !== null) {
                $found['region'] = $region;
            }
        }

        if (!isset($found['city'])) {
            foreach ($parts as $part) {
                $city = City::find()->active()->andWhere(['like', 'name', $part]);

                if ($countryId !== null) {
                    $city->andWhere(['country_id' => $countryId]);
                }

                $city = $city->one();

                if ($city !== null) {
                    $found['city'] = $city;
                    break;
                }
            }
        }

        if (!isset($found['street']) && isset($found['city'])) {
            foreach ($parts as $part) {
                $street = Street::find()
                    ->active()
                    ->whereCity((int) $found['city']->id)
                    ->andWhere(['like', 'name', $part])
                    ->one();

                if ($street !== null) {
                    $found['street'] = $street;
                    break;
                }
            }
        }

        if (!isset($found['house']) && isset($found['street'])) {
            $last = end($parts);

            if ($last !== false) {
                $house = House::find()
                    ->active()
                    ->whereStreet((int) $found['street']->id)
                    ->whereNumber($last)
                    ->one();

                if ($house !== null) {
                    $found['house'] = $house;
                }
            }
        }

        return $found;
    }

    protected function saveFromIds(array $ids, string $address)
    {
        $classes = [
            'country' => Country::class,
            'region' => Region::class,
            'city' => City::class,
            'street' => Street::class,
            'house' => House::class,
        ];

        $labels = [
            'country' => Yii::t('geo', 'Country'),
            'region' => Yii::t('geo', 'Region'),
            'city' => Yii::t('geo', 'City'),
            'street' => Yii::t('geo', 'Street'),
            'house' => Yii::t('geo', 'House'),
        ];

        $found = [];
        $missing = [];

        foreach ($ids as $level => $id) {
            $class = $classes[$level];
            $model = $class::findOne($id);

            if ($model === null) {
                $missing[] = $labels[$level];
                continue;
            }

            $found[$level] = $model;
        }

        if ($missing !== []) {
            return $this->json([
                'error' => Yii::t('geo', 'Some of the selected records no longer exist: {levels}.', [
                    'levels' => implode(', ', $missing),
                ]),
                'missing' => $missing,
            ], 422);
        }

        // Улица и дом могли не дойти как id: их нет в справочнике, и
        // виджет прислал только название. Без этого шага сохранение
        // молча теряло половину адреса — записывался один город.
        $found = $this->fillMissingLevels($found, $address);

        $deepest = null;

        foreach (['house', 'street', 'city', 'region', 'country'] as $level) {
            if (isset($found[$level])) {
                $deepest = $found[$level];
                break;
            }
        }

        $ids = [];

        foreach ($found as $level => $model) {
            $ids[$level] = (int) $model->getPrimaryKey();
        }

        // У дома нет name: getDisplayName() вернул бы пустую строку,
        // и в списке результатов появилась бы пустая строка.
        if ($deepest instanceof House) {
            $display = trim((string) $deepest->number);

            if ($deepest->building !== null && $deepest->building !== '') {
                $display .= ', ' . $deepest->building;
            }
        } elseif ($deepest !== null) {
            $display = $deepest->getDisplayName();
        } else {
            $display = $address;
        }

        $result = [
            'display' => $display,
            'created' => [],
            'ids' => $ids,
            'latitude' => $deepest !== null ? $deepest->latitude : null,
            'longitude' => $deepest !== null ? $deepest->longitude : null,
        ];

        $result['results'] = [$result];

        return $this->json($result);
    }

    public function actionOsm()
    {
        $address = trim((string) Yii::$app->request->post('address', ''));

        if ($address === '') {
            return $this->json(['error' => Yii::t('geo', 'Address is required.')], 422);
        }

        // Адрес мог быть выбран из нашей же базы в виджете — тогда все
        // id уже известны и геокодер не нужен вовсе. Это главный сценарий
        // кнопки «Save this address»: администратор нашёл город подсказкой,
        // а не заставил модуль заново ходить в Nominatim.
        // Виджет отдаёт поля пачкой: geo-import[city_id], geo-import[latitude]…
        // Плоские имена (city, city_id) тоже принимаем — этим же действием
        // пользуются обычные формы и старый curl-сценарий.
        // Виджет отдаёт поля пачкой с любым префиксом: geo-lookup[city_id],
        // geo-import[city_id], form[city_id]. Поэтому ищем первый массив
        // в POST, где есть хоть один *_id, а не гадаем имя.
        $batch = [];

        foreach (Yii::$app->request->post() as $value) {
            if (!is_array($value)) {
                continue;
            }

            foreach ($value as $name => $item) {
                if (substr((string) $name, -3) === '_id' && $item !== '' && $item !== null) {
                    $batch = $value;
                    break 2;
                }
            }
        }

        $ids = [];

        foreach (['country', 'region', 'city', 'street', 'house'] as $level) {
            $value = Yii::$app->request->post($level);

            if (($value === null || $value === '') && isset($batch[$level . '_id'])) {
                $value = $batch[$level . '_id'];
            }

            if ($value !== null && $value !== '' && (int) $value > 0) {
                $ids[$level] = (int) $value;
            }
        }

        $preview = (string) Yii::$app->request->post('save', '1') === '0';

        if ($ids !== [] && !$preview) {
            return $this->saveFromIds($ids, $address);
        }

        $geocoder = Yii::createObject(GeocoderInterface::class);

        if (!$geocoder->isEnabled()) {
            return $this->json(['error' => Yii::t('geo', 'The geocoder is disabled in the module settings.')], 403);
        }

        $results = $geocoder->geocode($address, ['limit' => 5]);

        if ($results === []) {
            return $this->json(['error' => Yii::t('geo', 'Nothing found.'), 'results' => []], 404);
        }

        // save=0 — только показать, что нашлось, ничего не записывая.
        // Нужно кнопке «Find in OpenStreetMap» в импорте: администратор
        // сначала смотрит результат, и лишь потом сохраняет через виджет.
        if ((string) Yii::$app->request->post('save', '1') === '0') {
            $preview = [];

            foreach ($results as $result) {
                $preview[] = [
                    'display' => $result->toDisplayString(),
                    'latitude' => $result->latitude,
                    'longitude' => $result->longitude,
                    'created' => [],
                ];
            }

            return $this->json(['results' => $preview]);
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
        // Геокодер здесь больше не обязателен: сначала пробуем разобрать
        // строку по своей базе (LocalityResolver), и только если не вышло —
        // идём в OpenStreetMap (и только когда он включён).
        $geocoder = Yii::createObject(GeocoderInterface::class);
        $resolver = $this->resolver();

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

        // Раньше здесь бралась только первая колонка: файл с адресом
        // «Россия, Свердловская область, Екатеринбург» превращался в
        // «Россия» и, естественно, не находился. Теперь запятая — такой же
        // разделитель частей адреса, как и пробел, и строка идёт целиком.
        // Точка с запятой по-прежнему отделяет колонки, если файл выгружен
        // из таблицы: там первая колонка — адрес.

        $importer = Yii::createObject(AddressImporter::class);
        $stats = ['lines' => 0, 'imported' => 0, 'created' => 0, 'errors' => []];

        foreach ($lines as $index => $line) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            $stats['lines']++;

            $address = $line;

            if (strpos($line, ';') !== false) {
                $address = trim(strtok($line, ';'));
            }

            if ($address === '') {
                continue;
            }

            $resolved = $resolver->resolve($address, ['autofill' => false]);

            if (($resolved['city'] ?? null) !== null) {
                // адрес уже есть в базе — ничего не пишем, просто считаем
                $stats['imported']++;
                $stats['local'] = ($stats['local'] ?? 0) + 1;
                continue;
            }

            if (!$geocoder->isEnabled()) {
                $stats['errors'][] = [
                    'line' => $index + 1,
                    'address' => $address,
                    'error' => Yii::t('geo', 'Not found in the local database, and the geocoder is disabled.'),
                ];
                continue;
            }

            $results = $geocoder->geocode($address, ['limit' => 1]);

            if ($results === []) {
                $stats['errors'][] = ['line' => $index + 1, 'address' => $address, 'error' => Yii::t('geo', 'Not found')];
                continue;
            }

            $imported = $importer->import($results[0]);
            $stats['imported']++;

            if ($imported['created'] !== []) {
                $stats['created'] += count($imported['created']);
            }
            $stats['osm'] = ($stats['osm'] ?? 0) + 1;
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
