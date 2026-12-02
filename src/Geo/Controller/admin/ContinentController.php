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
use vyiiw\geo\Data\Continents;
use vyiiw\geo\Model\Alias;
use vyiiw\geo\Model\Country;
use Yii;

/**
 * Континенты в админке.
 *
 * ---------------------------------------------------------------------------
 * Почему нет модели и таблицы
 * ---------------------------------------------------------------------------
 * Континентов ровно семь, они не появляются и не исчезают: список задан в
 * [[Continents]] и используется миграцией, формой страны и фильтрами.
 * Отдельная таблица дала бы миграцию, внешний ключ и обязанность держать
 * её в синхроне со справочником ради семи неизменных строк.
 *
 * Снаружи раздел выглядит как обычный справочник: список, карточка,
 * форма. Единственное, что действительно нужно править, — переводы
 * названий: «Африка», «Африке», локальные написания. Они лежат там же,
 * где переводы стран: `geo_alias`, `entity = 'continent'`,
 * `entity_id` — код континента (`AF`).
 *
 * ---------------------------------------------------------------------------
 * Разделы страницы
 * ---------------------------------------------------------------------------
 *  - список: карточки с иконкой материка и числом стран;
 *  - карточка: иконка, название, границы, страны континента;
 *  - форма: только переводы.
 *
 * @see Continents
 * @see \vyiiw\geo\Helper\ContinentIcon
 */
class ContinentController extends BaseController
{
    /**
     * Каталог шаблонов контроллера.
     *
     * База возвращает `admin/` + id контроллера, а id у этого класса —
     * `admin/continent`, то есть получилось бы `admin/admin/continent`.
     *
     * @return string
     */
    protected function viewPath()
    {
        return 'admin/continent';
    }

    /**
     * Список континентов.
     *
     * Число стран считается одним запросом на весь список, а не по
     * континенту: на странице семь карточек, и семь `COUNT(*)` — это семь
     * лишних обращений к базе.
     *
     * @return string
     */
    public function actionIndex()
    {
        /*
         * `indexBy()->column()` здесь не годится: `column()` возвращает
         * первый столбец и теряет ключи группировки. Собираем вручную —
         * запись одна, строк не больше семи.
         */
        $rows = (new \yii\db\Query())
            ->select(['continent', 'total' => 'COUNT(*)'])
            ->from($this->db()->quoteTableName(Country::tableName()))
            ->where(['not', ['continent' => null]])
            ->groupBy('continent')
            ->all($this->db());

        $counts = [];

        foreach ($rows as $row) {
            $counts[strtoupper((string) $row['continent'])] = (int) $row['total'];
        }

        $translations = $this->allTranslations();

        $items = [];

        foreach (Continents::list() as $code => $label) {
            $items[] = [
                'code' => $code,
                'name' => $label,
                'translations' => $translations[$code] ?? [],
                'countries' => (int) ($counts[$code] ?? 0),
            ];
        }

        return $this->render('index', [
            'items' => $items,
        ]);
    }

    /**
     * Карточка континента.
     *
     * @param string $code
     *
     * @return string
     */
    public function actionView($code)
    {
        $code = $this->normalizeCode($code);

        $countries = Country::find()
            ->where(['continent' => $code])
            ->orderBy(['name' => SORT_ASC])
            ->all();

        return $this->render('view', [
            'code' => $code,
            'name' => Continents::list()[$code],
            'translations' => $this->translationsOf($code),
            'countries' => $countries,
            'bounds' => Continents::bounds($code),
        ]);
    }

    /**
     * Форма переводов.
     *
     * Название на английском — часть справочника, а не данных: оно не
     * правится, чтобы список континентов не разошёлся с миграцией и
     * фильтрами.
     *
     * @param string $code
     *
     * @return string|\yii\web\Response
     */
    public function actionUpdate($code)
    {
        $code = $this->normalizeCode($code);
        $name = Continents::list()[$code];

        if (Yii::$app->request->isPost) {
            $posted = Yii::$app->request->post('translations', []);
            $base = $this->baseLanguage();

            Alias::replaceNameTranslations(
                'continent',
                Alias::continentEntityId($code),
                is_array($posted) ? $posted : [],
                $base
            );

            Yii::$app->session->setFlash('success', Yii::t('geo', 'Changes saved.'));

            return $this->redirect(['view', 'code' => $code]);
        }

        return $this->render('update', [
            'code' => $code,
            'name' => $name,
            'translations' => $this->translationsOf($code),
        ]);
    }

    /**
     * Проверить код континента и вернуть его в верхнем регистре.
     *
     * @param string $code
     *
     * @return string
     *
     * @throws \yii\web\NotFoundHttpException
     */
    protected function normalizeCode($code)
    {
        $code = strtoupper(trim((string) $code));

        if (!in_array($code, Continents::codes(), true)) {
            throw new \yii\web\NotFoundHttpException(Yii::t('geo', 'Unknown continent.'));
        }

        return $code;
    }

    /**
     * Переводы одного континента.
     *
     * @param string $code
     *
     * @return array<string, string>
     */
    protected function translationsOf($code)
    {
        return Alias::nameTranslations('continent', Alias::continentEntityId($code));
    }

    /**
     * Переводы всех континентов одним запросом.
     *
     * @return array<string, array<string, string>>
     */
    protected function allTranslations()
    {
        $rows = Alias::find()
            ->andWhere(['entity' => 'continent', 'source' => Alias::SOURCE_NAME])
            ->all();

        $out = [];

        foreach ($rows as $row) {
            $code = Alias::continentCodeOf($row->entity_id);

            if ($code === null || $row->language === null || $row->language === '') {
                continue;
            }

            $out[$code][(string) $row->language] = (string) $row->name;
        }

        return $out;
    }

    /**
     * Язык системной колонки — на нём название континента не переводится.
     *
     * @return string
     */
    protected function baseLanguage()
    {
        $module = Yii::$app->getModule('geo');

        return $module !== null && method_exists($module, 'dataLanguage')
            ? $module->dataLanguage()
            : 'en';
    }

    /**
     * @return \yii\db\Connection
     */
    protected function db()
    {
        $module = Yii::$app->getModule('geo');

        if ($module !== null && method_exists($module, 'getDb')) {
            return $module->getDb();
        }

        return Yii::$app->db;
    }
}
