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

use vyiiw\geo\Helper\ContinentIcon;
use vyiiw\geo\Helper\Flag;
use Yii;
use yii\web\Controller;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * Отдача SVG-флага по коду страны.
 *
 * `GET /geo/flag/ru` → `image/svg+xml`, `GET /geo/flag/TEST` → 404.
 *
 * ---------------------------------------------------------------------------
 * Зачем отдельный маршрут, а не публикация каталога
 * ---------------------------------------------------------------------------
 * Каталог флагов лежит внутри пакета. Отдавать его напрямую из `vendor/`
 * нельзя — оттуда читается весь код модуля. `AssetManager::publish()`
 * копирует файлы в `assets/`, но копирует **все** 249 файлов при первом
 * же обращении, даже если странице нужен один флаг: 2,3 МБ на диск ради
 * превью одного кода.
 *
 * Здесь файл читается из пакета точечно, а на диск не пишется ничего.
 * Кеш — на стороне браузера: имя флага совпадает с кодом страны, поэтому
 * `immutable` безопасен (файл не меняется, пока не обновится пакет).
 *
 * ---------------------------------------------------------------------------
 * Публичность
 * ---------------------------------------------------------------------------
 * Флаги не секретны и не зависят от прав: страна и так видна в подсказках.
 * Поэтому контроллер не наследует админскую проверку — иначе превью в
 * форме не работало бы у редактора без прав на модуль.
 */
class FlagController extends Controller
{
    /**
     * Данные не меняются, CSRF не нужен.
     *
     * @var bool
     */
    public $enableCsrfValidation = false;

    /**
     * Флаг по коду страны.
     *
     * Код принимается и в пути (`/geo/flag/ru`), и параметром
     * (`/geo/flag/render?code=ru`) — второй вариант используют превью в
     * админке, где код берётся из поля ввода.
     *
     * @param string|null $code
     *
     * @return Response
     *
     * @throws NotFoundHttpException флага нет
     */
    public function actionRender($code = null)
    {
        $code = $code !== null ? $code : Yii::$app->request->get('code');

        // набор: горизонтальный (по умолчанию) или квадратный
        $shape = (string) Yii::$app->request->get('shape', Flag::SHAPE_WIDE);
        $shape = $shape === Flag::SHAPE_SQUARE ? Flag::SHAPE_SQUARE : Flag::SHAPE_WIDE;

        $svg = Flag::svg($code, $shape);

        if ($svg === null) {
            throw new NotFoundHttpException(Yii::t('geo', 'Unknown country code.'));
        }

        $response = Yii::$app->response;
        $response->format = Response::FORMAT_RAW;
        $response->headers->set('Content-Type', 'image/svg+xml; charset=UTF-8');

        /*
         * Кеш на месяц, но не immutable для квадратного набора: URL
         * `/geo/flag/render?code=ru` одинаков для обоих наборов, и без
         * `Vary` браузер мог бы отдать горизонтальный флаг на запрос
         * квадратного. `Vary: …` по query тут не работает (кеши
         * смотрят на путь), поэтому адрес квадратного флага отличается
         * параметром `shape`, а ETag разводит версии.
         */
        $response->headers->set('Cache-Control', 'public, max-age=2592000');
        $response->headers->set('ETag', '"' . substr(md5($svg), 0, 16) . '"');
        $response->data = $svg;

        return $response;
    }

    /**
     * Иконка континента по коду.
     *
     * `GET /geo/flag/continent?code=EU` → `image/svg+xml`.
     *
     * Отдельного контроллера нет: иконки лежат рядом с флагами, отдаются
     * тем же способом и кешируются теми же заголовками. Код континента
     * один на всю поставку, поэтому `immutable` тут так же безопасен.
     *
     * @param string|null $code
     *
     * @return Response
     *
     * @throws NotFoundHttpException иконки нет
     */
    public function actionContinent($code = null)
    {
        $code = $code !== null ? $code : Yii::$app->request->get('code');
        $svg = ContinentIcon::svg($code);

        if ($svg === null) {
            throw new NotFoundHttpException(Yii::t('geo', 'Unknown continent.'));
        }

        $response = Yii::$app->response;
        $response->format = Response::FORMAT_RAW;
        $response->headers->set('Content-Type', 'image/svg+xml; charset=UTF-8');
        $response->headers->set('Cache-Control', 'public, max-age=2592000, immutable');
        $response->data = $svg;

        return $response;
    }
}
