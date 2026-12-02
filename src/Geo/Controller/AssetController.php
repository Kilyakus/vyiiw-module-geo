<?php

/*
 * This file is part of the kilyakus/vyiiw-module-geo project.
 *
 * (c) Kilyakus <https://github.com/Kilyakus>
 *
 * For the full copyright and license information, please view
 * the LICENSE.md file that was distributed with this source code.
 */

namespace vyiiw\geo\Controller;

use Yii;
use yii\web\Controller;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * Отдача отдельных файлов ресурсов по белому списку.
 *
 * ---------------------------------------------------------------------------
 * Зачем
 * ---------------------------------------------------------------------------
 * Форма редактирования записи подключает карту (`geo-form-map.js`) только
 * на тех страницах, где она есть. `AssetBundle` для этого не годится: он
 * копирует каталог целиком, а карта нужна не всегда — виджет адреса
 * включает один JS, форма — другой. Дублировать бандл ради одного файла
 * значит грузить лишнее на каждой странице списка.
 *
 * Здесь файл читается из пакета точечно, по белому списку: имя приходит
 * из URL, поэтому `../` в нём был бы чтением чего угодно на диске.
 *
 * ---------------------------------------------------------------------------
 * Публичность
 * ---------------------------------------------------------------------------
 * Это статика — код, который и так отдаётся браузеру. Проверка прав не
 * нужна: файл не содержит данных и одинаков для всех.
 */
class AssetController extends Controller
{
    /**
     * Данные не меняются, CSRF не нужен.
     *
     * @var bool
     */
    public $enableCsrfValidation = false;

    /**
     * Белый список: имя маршрута => файл внутри `resources/assets`.
     *
     * @var array<string, string>
     */
    private const FILES = [
        'map' => 'js/geo-form-map.js',
        'address' => 'js/geo-address-input.js',
        'css' => 'css/geo.css',
    ];

    /**
     * Файл ресурса.
     *
     * `GET /geo/asset/map` → `application/javascript`.
     *
     * @param string|null $name
     *
     * @return Response
     *
     * @throws NotFoundHttpException
     */
    public function actionIndex($name = null)
    {
        $name = $name !== null ? $name : Yii::$app->request->get('name');
        $name = strtolower(trim((string) $name));

        if (!isset(self::FILES[$name])) {
            throw new NotFoundHttpException(Yii::t('geo', 'Unknown asset.'));
        }

        $file = dirname(__DIR__) . '/resources/assets/' . self::FILES[$name];

        if (!is_file($file)) {
            throw new NotFoundHttpException(Yii::t('geo', 'Unknown asset.'));
        }

        $response = Yii::$app->response;
        $response->format = Response::FORMAT_RAW;

        $extension = pathinfo($file, PATHINFO_EXTENSION);
        $type = $extension === 'css' ? 'text/css' : 'application/javascript';

        $response->headers->set('Content-Type', $type . '; charset=UTF-8');
        // содержимое меняется только вместе с версией пакета
        $response->headers->set('Cache-Control', 'public, max-age=2592000, immutable');
        $response->data = (string) file_get_contents($file);

        return $response;
    }
}
