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
use vyiiw\geo\Helper\AliasParser;
use vyiiw\geo\Helper\FormLock;
use vyiiw\geo\Model\Alias;
use vyiiw\geo\Model\Country;
use vyiiw\geo\Model\Region;
use vyiiw\geo\Search\CountrySearch;
use vyiiw\geo\Widget\TranslationInput;
use Yii;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * Страны в админке.
 *
 * ---------------------------------------------------------------------------
 * Почему страна — предустановленный объект
 * ---------------------------------------------------------------------------
 * Континенты заданы кодом ([[\vyiiw\geo\Data\Continents]]) и не правятся
 * вовсе. Страны устроены похоже, но мягче: сам справочник (код ISO,
 * английское название, континент, координаты, часовой пояс) приходит из
 * [[\vyiiw\geo\Data\Countries]], а таблица `geo_country` хранит то, что
 * относится к конкретной установке:
 *
 *  - **переводы** названия (`geo_alias`, `source = 'name'`);
 *  - **синонимы** — «РФ», «Раша»;
 *  - **активность** — скрыть страну из подсказок, не теряя данные;
 *  - **порядок** — ручная сортировка в списках.
 *
 * Правка каталога через форму дала бы стране два источника истины: код
 * сказал бы «North Macedonia», база — «Macedonia», и следующая миграция
 * затёрла бы правку молча. Поэтому [[actionCreate]] и [[actionDelete]]
 * здесь **нет**: `create` нельзя, потому что каталог — 249 записей ISO, и
 * 250-я страна в нём не появится миграцией; `delete` нельзя, потому что
 * каскад снёс бы регионы, города и улицы, а следующая миграция вернула бы
 * страну пустой. Ссылки на несуществующие действия дают 404 — это и есть
 * задуманное поведение.
 *
 * ---------------------------------------------------------------------------
 * Что правится
 * ---------------------------------------------------------------------------
 *  - телефон и валюта — меняются в мире (переход на евро, смена префикса),
 *    и ждать обновления каталога ради этого неразумно;
 *  - активность и порядок сортировки;
 *  - переводы (вкладки языков) и синонимы.
 *
 * Всё остальное — `code`, `name`, `continent`, `latitude`, `longitude`,
 * `timezone` — блокируется и на сервере тоже: разметка — про удобство,
 * проверка в [[restoreFixed()]] — про целостность.
 *
 * @see FormLock::lockedFields()
 * @see \vyiiw\geo\Data\Countries::fixedFields()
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

    /**
     * Изменение страны.
     *
     * Переопределяет [[CrudTrait::actionUpdate()]] по двум причинам:
     *
     *  1. сохраняются только разрешённые поля, а остальные возвращаются к
     *     значениям каталога — даже если запрос собран руками;
     *  2. переводы сохраняются через [[TranslationInput]] — окно, где
     *     EN-вкладка пишет в `name`, здесь **не** используется: `name`
     *     системное, и писать в него нельзя. Вкладка EN показывается
     *     только для чтения, остальные языки пишутся в `geo_alias`.
     *
     * @param int $id
     *
     * @return string|Response
     */
    public function actionUpdate($id)
    {
        $model = $this->findModel(Country::class, $id);

        if (Yii::$app->request->isPost) {
            $model->load(Yii::$app->request->post());

            $this->restoreFixed($model);

            if ($model->save()) {
                $this->saveAliases($model);
                $this->saveTranslations($model);

                Yii::$app->session->setFlash('success', Yii::t('geo', 'Changes saved.'));

                return $this->redirectAfterSave($model);
            }
        }

        return $this->render('update', [
            'model' => $model,
        ]);
    }

    /**
     * Вернуть значения полей каталога.
     *
     * После сохранения страна не меняет код, название, континент,
     * координаты и часовой пояс. Поля в форме заблокированы, но `disabled`
     * — это про браузер: запрос можно собрать руками, и тогда форма
     * перезаписала бы каталог. Проверка здесь, потому что шаблон отвечает
     * за удобство, а этот метод — за целостность.
     *
     * @param Country $model
     *
     * @return void
     */
    protected function restoreFixed($model)
    {
        if ($model->getIsNewRecord()) {
            return;
        }

        $old = $model->getOldAttributes();

        foreach (FormLock::lockedFields('country') as $field) {
            if (!$model->hasAttribute($field)) {
                continue;
            }

            $model->setAttribute($field, $old[$field] ?? null);
        }

        // телефон и валюта правятся руками, но только до разумных
        // пределов: колонки объявлены как varchar(8) и varchar(3)
        $model->phone_code = $model->phone_code !== null
            ? mb_substr(trim((string) $model->phone_code), 0, 8)
            : null;
        $model->currency = $model->currency !== null
            ? mb_substr(strtoupper(trim((string) $model->currency)), 0, 3)
            : null;
    }

    /**
     * Сохранить переводы названия.
     *
     * Отличие от общего [[CrudTrait::saveTranslations()]]: вкладка
     * системного языка (`en`) не пишет в колонку `name`. У обычного
     * справочника она пишет — там `name` и есть то, что правит
     * администратор; у страны `name` задан каталогом.
     *
     * @param Country $model
     *
     * @return void
     */
    protected function saveTranslations($model)
    {
        $entity = Country::aliasEntity();

        if ($entity === null) {
            return;
        }

        TranslationInput::save($model, $entity, ['lockBase' => true]);
    }

    /**
     * Создание недоступно.
     *
     * @return never
     *
     * @throws NotFoundHttpException
     */
    public function actionCreate()
    {
        throw new NotFoundHttpException(Yii::t('geo', 'Countries are a fixed catalog: new entries come with the package update.'));
    }

    /**
     * Удаление недоступно.
     *
     * @param int $id
     *
     * @return never
     *
     * @throws NotFoundHttpException
     */
    public function actionDelete($id)
    {
        throw new NotFoundHttpException(Yii::t('geo', 'Countries are a fixed catalog and cannot be deleted.'));
    }
}
