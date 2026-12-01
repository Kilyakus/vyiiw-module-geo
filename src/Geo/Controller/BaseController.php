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

use vyiiw\geo\Module;
use Yii;
use yii\filters\AccessControl;
use yii\filters\VerbFilter;
use yii\web\Controller;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;

/**
 * Общая база всех контроллеров модуля.
 *
 * Что заменяет из оригинала:
 *  - `AController::actionIndex()` с тремя десятками `if ($action === '...')`
 *    и ручным `json_encode` — здесь обычные действия Yii, одно на маршрут;
 *  - проверка прав, размазанная по `beforeAction` в каждом методе, —
 *    здесь одно место и `AccessControl`;
 *  - `Yii::$app->response->format = Response::FORMAT_JSON` в каждом
 *    действии — здесь [[json()]].
 */
abstract class BaseController extends Controller
{
    /**
     * Шаблон по умолчанию. Переопределяется настройкой
     * [[\vyiiw\geo\Module::$adminLayout]] и общим `layout` из конфига
     * приложения — см. [[resolveLayout()]].
     *
     * @var string
     */
    public $layout = '@vyiiw/geo/resources/views/layouts/admin';

    /**
     * {@inheritdoc}
     */
    public function init()
    {
        parent::init();

        // `Module::getViewPath()` возвращает абсолютный путь, а
        // `setViewPath()` того же модуля перезаписывает свойство —
        // повторный вызов `getViewPath()` внутри `getViewPath()`
        // контроллера превращал его в пустую строку, и Yii падал с
        // «The directory does not exist». Настройка не нужна вовсе:
        // `Module::getViewPath()` и так возвращает нужный путь.

        $this->layout = $this->resolveLayout();
    }

    /**
     * Какой шаблон брать для админских страниц.
     *
     * Приоритет:
     *  1. `layout`, заданный контроллеру явно в `controllerMap`
     *     (наследие Yii: свойство не равно значению по умолчанию);
     *  2. [[\vyiiw\geo\Module::$adminLayout]] из конфига модуля;
     *  3. шаблон модуля из поставки.
     *
     * Так модуль можно встроить в чужую админку (`@vendor/kilyakus/vyiiw/
     * views/layouts/base.php`), не переопределяя контроллеры.
     *
     * @return string
     */
    protected function resolveLayout()
    {
        $default = '@vyiiw/geo/resources/views/layouts/admin';

        // Родительский класс объявил `$layout = null`; сюда значение
        // попадает только если его задали снаружи или в init() модуля.
        if ($this->layout !== null && $this->layout !== $default) {
            return $this->layout;
        }

        if ($this->module instanceof \vyiiw\geo\Module && $this->module->adminLayout) {
            return $this->module->adminLayout;
        }

        return $default;
    }

    /**
     * {@inheritdoc}
     */
    public function behaviors()
    {
        return [
            'access' => [
                'class' => AccessControl::class,
                'rules' => [
                    [
                        'allow' => true,
                        'roles' => ['@'],
                        'matchCallback' => function ($rule, $action) {
                            return $this->canManage();
                        },
                    ],
                ],
                'denyCallback' => function () {
                    throw new ForbiddenHttpException(Yii::t('geo', 'You are not allowed to manage the geography module.'));
                },
            ],
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => [
                    'delete' => ['POST'],
                    'upload' => ['POST'],
                ],
            ],
        ];
    }

    /**
     * Можно ли текущему пользователю управлять справочниками.
     *
     * Порядок проверки:
     *  1. список [[Module::$administrators]] — логины или роли;
     *  2. право администратора из модуля `user`, если он подключён;
     *  3. в консоли и в тестах — разрешено (проверки прав там нет).
     *
     * @return bool
     */
    protected function canManage()
    {
        if (!(Yii::$app instanceof \yii\web\Application)) {
            return true;
        }

        $user = Yii::$app->get('user', false);

        if ($user === null || $user->getIsGuest()) {
            return false;
        }

        $module = $this->getGeoModule();

        if ($module !== null && !empty($module->administrators)) {
            $identity = $user->getIdentity();

            foreach ($module->administrators as $allowed) {
                if ($identity !== null && $identity->getId() == $allowed) {
                    return true;
                }

                if ($identity !== null && isset($identity->username) && $identity->username === $allowed) {
                    return true;
                }

                if ($user->can($allowed)) {
                    return true;
                }
            }

            return false;
        }

        // наследование от модуля user
        $userModule = Yii::$app->getModule('user');

        if ($userModule !== null && !empty($userModule->administratorPermissionName)) {
            return $user->can($userModule->administratorPermissionName);
        }

        return true;
    }

    /**
     * @return Module|null
     */
    protected function getGeoModule()
    {
        $module = $this->module;

        while ($module !== null) {
            if ($module instanceof Module) {
                return $module;
            }

            $module = $module->module;
        }

        return null;
    }

    /**
     * Каталог шаблонов контроллера: `admin/country` и т. п.
     *
     * @return string
     */
    protected function viewPath()
    {
        return 'admin/' . $this->id;
    }

    /**
     * Каталог шаблонов контроллера.
     *
     * `Controller::getViewPath()` по умолчанию берёт
     * `Module::getViewPath() . '/' . $id`, а у нас контроллеры лежат в
     * `Controller\admin`, и шаблоны — в `views/admin/<id>`. Переопределяем
     * метод, а не передаём абсолютный путь в `render()`: `render()`
     * склеивает `getViewPath() . '/' . $view`, и абсолютный путь дал бы
     * `views/<абсолютный путь>`.
     *
     * @return string
     */
    public function getViewPath()
    {
        $module = $this->getGeoModule();

        if ($module === null) {
            return parent::getViewPath();
        }

        return $module->getViewPath() . '/' . $this->viewPath();
    }



    /**
     * JSON-ответ.
     *
     * @param array $data
     * @param int   $statusCode
     *
     * @return array
     */
    protected function json(array $data, $statusCode = 200)
    {
        $response = Yii::$app->response;
        $response->format = \yii\web\Response::FORMAT_JSON;
        $response->statusCode = $statusCode;

        return $data;
    }

    /**
     * Найти модель или бросить 404.
     *
     * @param string $class
     * @param int|string $id
     *
     * @return \yii\db\ActiveRecord
     * @throws NotFoundHttpException
     */
    protected function findModel($class, $id)
    {
        $model = $class::findOne($id);

        if ($model === null) {
            throw new NotFoundHttpException(Yii::t('geo', 'The requested record does not exist.'));
        }

        return $model;
    }
}
