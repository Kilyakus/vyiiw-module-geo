<?php

namespace app\install\modules;

/**
 * Модуль географии kilyakus/vyiiw-module-geo для шага 3 мастера установки.
 *
 * Скопируйте файл в app/install/modules/VYiiWGeoModule.php и добавьте класс
 * в 'modules' в app/config/install.php — без этой строки карточки не будет.
 *
 * ---------------------------------------------------------------------------
 * Совместимость с двумя ревизиями BaseModule
 * ---------------------------------------------------------------------------
 * Установщик существует в двух ревизиях, и обе встречаются в проектах:
 *
 *   A) старая — набор объявляет готовые имена в 'tables', приставку не умеет;
 *   B) новая — приоритет у 'tableNames' (логические ключи) + resolveTableName()
 *      + tablePrefixHint().
 *
 * Класс объявляет ОБА поля и переопределяет tablesStatus(). На ревизии A
 * базовый tablesStatus() взял бы 'tables', на ревизии B — 'tableNames';
 * переопределение возвращает одно и то же на обеих, поэтому файл можно
 * ставить на любой установщик и он не зависит от того, какая ревизия лежит
 * в app/install/modules/BaseModule.php.
 *
 * Гео-хелпер TableNameHelper появился не сразу, поэтому есть три уровня:
 *   1) хелпер пакета есть      -> имена под текущий конфиг (правильный путь);
 *   2) хелпера нет, есть модуль-> приставка из Module::$tablePrefix;
 *   3) нет и модуля            -> приставка из db->tablePrefix.
 * Уровни 2–3 — запасные: они дают те же имена, что вернул бы хелпер.
 *
 * ---------------------------------------------------------------------------
 * Имена таблиц
 * ---------------------------------------------------------------------------
 * Базовые имена: geo_country, geo_region, geo_city, geo_street, geo_house,
 * geo_place, geo_alias, geo_city_assign. Приставка берётся из конфига:
 *
 *   Module::$tablePrefix = null  -> db->tablePrefix   -> {{%geo_country}}
 *   Module::$tablePrefix = ''    -> приставки нет     -> {{geo_country}}
 *   Module::$tablePrefix = 'v_'  -> приставка модуля  -> {{v_geo_country}}
 *
 * ---------------------------------------------------------------------------
 * Порядок
 * ---------------------------------------------------------------------------
 * order = 30 — после пользователей (10) и чата (20). Жёсткой зависимости нет:
 * внешних ключей на таблицы user или chat модуль не создаёт. Свои связи
 * (country -> region -> city -> street -> house) замкнуты внутри набора 'core',
 * поэтому набор один и не дробится.
 */
class VYiiWGeoModule extends BaseModule
{
    /** @var array базовые имена таблиц модуля (без приставки) */
    const BASE_TABLES = [
        'country' => 'geo_country',
        'region' => 'geo_region',
        'city' => 'geo_city',
        'street' => 'geo_street',
        'house' => 'geo_house',
        'place' => 'geo_place',
        'alias' => 'geo_alias',
        'cityAssign' => 'geo_city_assign',
    ];

    public $id = 'vyiiw-geo';
    public $title = 'VYiiW Geography';
    public $description = 'Countries, regions, cities, streets and houses with local-first hybrid geocoding (kilyakus/vyiiw-module-geo).';
    public $package = 'kilyakus/vyiiw-module-geo';
    public $probeClass = 'vyiiw\geo\Module';
    public $docsUrl = 'https://github.com/Kilyakus/vyiiw-module-geo';
    public $order = 30;

    /** @var array кэш проверки таблиц (свой, т.к. $cache базового класса приватный) */
    private $geoTableCache = [];

    /**
     * {@inheritdoc}
     */
    public function migrationSets()
    {
        return [
            [
                // Все 8 таблиц модуля. Миграции лежат в namespace
                // vyiiw\geo\Migration (src/Geo/Migration), psr-4
                // "vyiiw\\geo\\" -> src/Geo/.
                'id' => 'core',
                'title' => 'Geography tables',
                'hint' => 'geo_country, geo_region, geo_city, geo_street, geo_house, geo_place, geo_alias, geo_city_assign — the module does not work without them',
                'namespaces' => ['vyiiw\geo\Migration'],

                // для ревизии A (старый BaseModule читает только 'tables')
                'tables' => [
                    '{{%geo_country}}',
                    '{{%geo_region}}',
                    '{{%geo_city}}',
                    '{{%geo_street}}',
                    '{{%geo_house}}',
                    '{{%geo_place}}',
                    '{{%geo_alias}}',
                    '{{%geo_city_assign}}',
                ],

                // для ревизии B (новый BaseModule предпочитает 'tableNames')
                'tableNames' => [
                    'country',
                    'region',
                    'city',
                    'street',
                    'house',
                    'place',
                    'alias',
                    'cityAssign',
                ],

                'required' => true,
                'default' => true,
            ],
        ];
    }

    // =========================================================================
    // Имена таблиц
    // =========================================================================

    /**
     * {@inheritdoc}
     *
     * Переопределено, чтобы работать на обеих ревизиях BaseModule:
     * в старой нет tableNamesOf()/resolveTableName(), в новой есть.
     * Здесь всегда считается одно и то же — из BASE_TABLES по приставке.
     *
     * @param array $set
     *
     * @return array
     */
    public function tablesStatus(array $set)
    {
        $key = 'tables_' . $set['id'];
        if (isset($this->geoTableCache[$key])) {
            return $this->geoTableCache[$key];
        }

        $status = [];
        foreach (array_keys(self::BASE_TABLES) as $logical) {
            $table = $this->resolveTableName($logical);
            $status[$table] = \app\install\MigrationRunner::tableExists($table);
        }

        return $this->geoTableCache[$key] = $status;
    }

    /**
     * {@inheritdoc}
     *
     * Сбросить кэш статусов после применения миграций в том же запросе.
     */
    public function resetCache()
    {
        $this->geoTableCache = [];

        parent::resetCache();
    }

    /**
     * Подсказка о действующей приставке таблиц — для интерфейса мастера.
     *
     * @return string
     */
    public function tablePrefixHint()
    {
        return GeoTableNames::describe();
    }

    /**
     * Умеет ли мастер показывать таблицы набора (нужен хелпер модуля).
     *
     * @return bool
     */
    public function resolvesTableNames()
    {
        return GeoTableNames::available();
    }

    /**
     * Логическое имя -> физическое имя в формате Yii.
     *
     * @param string $logical
     *
     * @return string
     */
    protected function resolveTableName($logical)
    {
        return GeoTableNames::resolve($logical);
    }

    /**
     * {@inheritdoc}
     *
     * Пакета нет на Packagist, поэтому нужен vcs-репозиторий в composer.json
     * (он уже прописан в проекте) и update вместо require.
     */
    public function installCommand()
    {
        return 'composer update ' . $this->package;
    }
}
