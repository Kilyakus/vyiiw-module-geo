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
use vyiiw\geo\Helper\GeoUrl;
use vyiiw\geo\Model\Alias;
use vyiiw\geo\Model\Country;
use vyiiw\geo\Search\ContinentSearch;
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
 *  - список: GridView, как у остальных справочников, — код, иконка,
 *    название, переводы, число стран;
 *  - карточка: иконка, название, границы, страны континента;
 *  - форма: только переводы.
 *
 * @see Continents
 * @see \vyiiw\geo\Helper\ContinentIcon
 */
class ContinentController extends BaseController
{
    /** @var float запас кадра вокруг крайних точек, градусы */
    private const MARGIN = 2.0;

    /**
     * @var float допуск по долготе, градусы
     *
     * Острова Тихого океана отстоят от материка на несколько градусов,
     * и пускать их в кадр стоит: Фиджи и Тонга — полноценные страны
     * Океании.
     */
    private const REACH_LNG = 6.0;

    /**
     * @var float допуск по широте, градусы
     *
     * Здесь допуск жёстче, и причина не в географии, а в Меркаторе: у
     * 80-й параллели масштаб в 5.6 раза крупнее экваториального, один
     * Шпицберген отнимает целый уровень зума у всей Европы. Он
     * остаётся точкой за кадром — до него можно доехать.
     */
    private const REACH_LAT = 2.5;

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
        $searchModel = new ContinentSearch();

        return $this->render('index', [
            'searchModel' => $searchModel,
            'dataProvider' => $searchModel->search(Yii::$app->request->queryParams),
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

        $markers = $this->countryMarkers($countries);

        return $this->render('view', [
            'code' => $code,
            'name' => Continents::list()[$code],
            'translations' => $this->translationsOf($code),
            'countries' => $countries,
            'bounds' => $this->expandBounds(Continents::bounds($code), $markers),
            'markers' => $markers,
        ]);
    }

    /**
     * Точки стран для карты континента.
     *
     * Только страны с координатами: у записи без координат маркер встал
     * бы в океан у нулевого меридиана, и это выглядело бы как ошибка
     * карты, а не как отсутствие данных.
     *
     * @param Country[] $countries
     *
     * @return array<int, array<string, mixed>>
     */
    protected function countryMarkers(array $countries)
    {
        $markers = [];

        foreach ($countries as $country) {
            if (!is_numeric($country->latitude) || !is_numeric($country->longitude)) {
                continue;
            }

            $markers[] = [
                'lat' => (float) $country->latitude,
                'lng' => (float) $country->longitude,
                'label' => $country->getDisplayName(),
                'flag' => $country->code,
                'url' => GeoUrl::to(['country/view', 'id' => $country->id]),
            ];
        }

        return $markers;
    }

    /**
     * Расширить рамку континента так, чтобы влезли точки у его краёв.
     *
     * Статическая рамка задаёт материк, а страны каталога иногда чуть
     * выходят за неё: Шпицберген на 78° с.ш., Азорские острова на
     * −25° з.д., Сейшелы на 55° в.д. Без расширения маркеры этих стран
     * оказывались за кадром, и карта врала: страна в списке есть, на
     * карте нет.
     *
     * Но расширять под **все** точки нельзя: Алеуты (−170° з.д.)
     * числятся за Северной Америкой, и честный кадр по ним сжимает
     * материк до пятна. Поэтому берём только то, что рядом с рамкой:
     * не дальше [[REACH]] градусов за её край. Дальние выбросы остаются
     * за кадром — до них можно доехать перетаскиванием.
     *
     * Запас [[MARGIN]] градусов: точка на самом краю пряталась бы под
     * обрезкой.
     *
     * @param array|null $bounds `[юг, запад, север, восток]`
     * @param array      $markers
     *
     * @return array|null
     */
    protected function expandBounds($bounds, array $markers)
    {
        if ($bounds === null || $markers === []) {
            return $bounds;
        }

        [$south, $west, $north, $east] = $bounds;

        $shiftedPoints = [];

        foreach ($markers as $marker) {
            $lat = (float) $marker['lat'];
            $lng = (float) $marker['lng'];

            // точка считается своей, если она не дальше REACH от рамки;
            // долгота сравнивается с учётом перехода через 180°
            if ($lat < $south - self::REACH_LAT || $lat > $north + self::REACH_LAT) {
                continue;
            }

            if (!$this->nearLongitude($lng, $west, $east)) {
                continue;
            }

            $south = min($south, $lat);
            $north = max($north, $lat);
            $shiftedPoints[] = $lng;
        }

        /*
         * Океания живёт по обе стороны 180-го меридиана: Самоа на
         * −172°, Фиджи на +178°. Наивная рамка дала бы от −176 до 180 —
         * то есть почти весь мир, и в кадре оказался бы глобус.
         *
         * Поэтому считаем «сдвинутую» долготу: кандидаты lng, lng+360,
         * lng−360, и берём ту, что ближе всех к середине рамки. Для
         * Океании западные точки уедут в 180..190, восточные останутся
         * 170..180 — размах сжимается до 20°, а не 350°.
         */
        $center = ($west + $east) / 2;
        $shifted = [];

        foreach ($shiftedPoints as $lng) {
            $best = $lng;

            foreach ([$lng + 360, $lng - 360] as $candidate) {
                if (abs($candidate - $center) < abs($best - $center)) {
                    $best = $candidate;
                }
            }

            $shifted[] = $best;
        }

        if ($shifted !== []) {
            $west = min(array_merge([$west], $shifted));
            $east = max(array_merge([$east], $shifted));
        }

        // за полюс не выходим: севернее 85° Меркатор бесполезен
        return [
            max(-85.0, $south - self::MARGIN),
            $west - self::MARGIN,
            min(85.0, $north + self::MARGIN),
            $east + self::MARGIN,
        ];
    }

    /**
     * Близка ли долгота к рамке с учётом перехода через 180°.
     *
     * @param float $lng
     * @param float $west
     * @param float $east
     *
     * @return bool
     */
    protected function nearLongitude($lng, $west, $east)
    {
        foreach ([$lng, $lng + 360, $lng - 360] as $candidate) {
            if ($candidate >= $west - self::REACH_LNG && $candidate <= $east + self::REACH_LNG) {
                return true;
            }
        }

        return false;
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
