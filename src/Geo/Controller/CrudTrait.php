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

use vyiiw\geo\Helper\AliasParser;
use vyiiw\geo\Model\Alias;
use vyiiw\geo\Helper\FormLock;
use vyiiw\geo\Widget\TranslationInput;
use Yii;
use yii\web\Response;

/**
 * Одинаковые действия для справочников: список, просмотр, создание,
 * изменение, удаление.
 *
 * Пять почти одинаковых контроллеров в оригинале отличались копипастой
 * на 90%. Наследнику нужно определить три вещи:
 *
 *  - [[modelClass()]];
 *  - [[searchClass()]];
 *  - [[viewPath()]] — каталог шаблонов (`admin/country` и т. д.).
 */
trait CrudTrait
{
    /**
     * Класс модели.
     *
     * @return string
     */
    abstract protected function modelClass();

    /**
     * Класс поиска.
     *
     * @return string
     */
    abstract protected function searchClass();

    /**
     * Список.
     *
     * @return string
     */
    public function actionIndex()
    {
        $searchClass = $this->searchClass();
        $search = new $searchClass();
        $dataProvider = $search->search(Yii::$app->request->queryParams);

        // Списки показывают перевод на язык интерфейса с откатом на `name`.
        // Загружаем переводы одной пачкой: иначе каждая строка таблицы
        // делала бы свой запрос к `geo_alias`.
        $this->preloadDisplayNames($dataProvider);

        return $this->render('index', [
            'searchModel' => $search,
            'dataProvider' => $dataProvider,
        ]);
    }

    /**
     * Подгрузить переводы названий для страницы списка.
     *
     * @param \yii\data\ActiveDataProvider $dataProvider
     *
     * @return void
     */
    protected function preloadDisplayNames($dataProvider)
    {
        $models = $dataProvider->getModels();

        if ($models === []) {
            return;
        }

        $entity = $models[0]::aliasEntity();

        if ($entity === null) {
            return;
        }

        $ids = [];

        foreach ($models as $model) {
            if ($model->getPrimaryKey() !== null) {
                $ids[] = (int) $model->getPrimaryKey();
            }
        }

        \vyiiw\geo\Model\GeoModel::preloadNames($entity, $ids);
    }

    /**
     * Просмотр.
     *
     * @param int $id
     *
     * @return string
     */
    public function actionView($id)
    {
        return $this->render('view', [
            'model' => $this->findModel($this->modelClass(), $id),
        ]);
    }

    /**
     * Создание.
     *
     * @return string|Response
     */
    public function actionCreate()
    {
        $class = $this->modelClass();
        $model = new $class();

        if ($this->populate($model) && $model->save()) {
            $this->saveAliases($model);
            $this->saveTranslations($model);

            Yii::$app->session->setFlash('success', Yii::t('geo', 'Record created.'));

            return $this->redirectAfterSave($model);
        }

        return $this->render('update', [
            'model' => $model,
        ]);
    }

    /**
     * Изменение.
     *
     * @param int $id
     *
     * @return string|Response
     */
    public function actionUpdate($id)
    {
        $model = $this->findModel($this->modelClass(), $id);

        if ($this->populate($model) && $model->save()) {
            $this->saveAliases($model);
            $this->saveTranslations($model);

            Yii::$app->session->setFlash('success', Yii::t('geo', 'Changes saved.'));

            return $this->redirectAfterSave($model);
        }

        return $this->render('update', [
            'model' => $model,
        ]);
    }

    /**
     * Удаление.
     *
     * @param int $id
     *
     * @return Response
     */
    public function actionDelete($id)
    {
        $model = $this->findModel($this->modelClass(), $id);

        try {
            $model->delete();
            Yii::$app->session->setFlash('success', Yii::t('geo', 'Record deleted.'));
        } catch (\yii\db\IntegrityException $e) {
            // RESTRICT на внешних ключах: запись используют — не даём снести
            Yii::$app->session->setFlash('error', Yii::t('geo', 'Cannot delete: the record is in use.'));
        } catch (\Throwable $e) {
            Yii::$app->session->setFlash('error', $e->getMessage());
        }

        return $this->redirect(['index']);
    }

    /**
     * Загрузить данные формы в модель.
     *
     * @param \yii\db\ActiveRecord $model
     *
     * @return bool true, если был POST и модель приняла данные
     */
    protected function populate($model)
    {
        $request = Yii::$app->request;

        if (!$request->isPost) {
            return false;
        }

        $model->load($request->post());

        $this->restoreLocked($model);

        return true;
    }

    /**
     * Вернуть прежние значения служебных полей.
     *
     * В разметке такие поля помечены `disabled`, и браузер их в POST не
     * отправляет. Но запрос можно собрать руками — тогда форма
     * перезапишет код страны или координаты из OSM. Проверка здесь, а не
     * только в шаблоне, потому что шаблон — это про удобство, а это —
     * про целостность.
     *
     * @param \yii\db\ActiveRecord $model
     *
     * @return void
     */
    protected function restoreLocked($model)
    {
        if ($model->getIsNewRecord()) {
            return;
        }

        $level = $this->levelOf();

        if ($level === null) {
            return;
        }

        $old = $model->getOldAttributes();

        foreach (FormLock::lockedFields($level) as $field) {
            if (!$model->hasAttribute($field)) {
                continue;
            }

            $model->setAttribute($field, $old[$field] ?? null);
        }
    }

    /**
     * Уровень записи по имени контроллера.
     *
     * `admin/country` → `country`. Нужен, чтобы правила блокировки и
     * поиск карты не заводили по копии на каждый контроллер.
     *
     * @return string|null
     */
    protected function levelOf()
    {
        $id = (string) $this->id;
        $id = preg_replace('#^admin/#', '', $id);

        return in_array($id, ['country', 'region', 'city', 'street', 'house'], true) ? $id : null;
    }

    /**
     * Сохранить синонимы из поля «Синонимы».
     *
     * Поле приходит как `aliases` строкой через запятую. Заменяются
     * только ручные синонимы — те, что администратор видел в поле.
     * Автоматические (латиница) и импортированные из OSM остаются,
     * иначе одна правка города стирала бы поиск по латинице и по
     * `old_name`.
     *
     * Модель без сущности в `geo_alias` (дом) поле не обрабатывает.
     *
     * @param \yii\db\ActiveRecord $model
     *
     * @return void
     */
    protected function saveAliases($model)
    {
        $input = Yii::$app->request->post('aliases');

        // поля не было в форме — не трогаем вовсе, иначе `null` превратится
        // в пустой список и сотрёт всё, что было
        if ($input === null) {
            return;
        }

        if (!method_exists($model, 'aliasEntity')) {
            return;
        }

        $entity = $model::aliasEntity();

        if ($entity === null || $model->getPrimaryKey() === null) {
            return;
        }

        Alias::replace($entity, (int) $model->getPrimaryKey(), AliasParser::parse($input));
    }

    /**
     * Сохранить переводы названия из вкладок языков.
     *
     * Хранение — `geo_alias` со `source = 'name'`: отдельной таблицы
     * переводов в модуле нет. Пустая вкладка удаляет перевод языка.
     *
     * @param \yii\db\ActiveRecord $model
     *
     * @return void
     */
    protected function saveTranslations($model)
    {
        if (!method_exists($model, 'aliasEntity')) {
            return;
        }

        $entity = $model::aliasEntity();

        if ($entity === null) {
            return;
        }

        TranslationInput::save($model, $entity);
    }

    /**
     * Куда уйти после сохранения.
     *
     * Остаёмся на форме редактирования: администратор обычно правит
     * запись подряд, и возврат в список заставляет искать её заново.
     *
     * @param \yii\db\ActiveRecord $model
     *
     * @return Response
     */
    protected function redirectAfterSave($model)
    {
        return $this->redirect(['update', 'id' => $model->getPrimaryKey()]);
    }
}
