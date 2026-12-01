<?php

/*
 * Импорт адресов.
 *
 * Две половины:
 *   1) слева — единое поле адреса с подсказками и картой
 *      (виджет GeoAddressInput): начал печатать → выбрал вариант →
 *      маркер встал, карта подвинулась; кликнул по карте → появились
 *      координаты и подсказка, что это за место;
 *   2) справа — пакетная загрузка CSV.
 *
 * Раньше здесь был просто input и кнопка «Find and save», а карты не было
 * вообще — приходилось угадывать координаты вслепую.
 *
 * @var yii\web\View $this
 * @var bool $geocoderEnabled
 */

use vyiiw\geo\Widget\GeoAddressInput;
use yii\helpers\Html;
use yii\helpers\Json;
use yii\helpers\Url;

$this->title = Yii::t('geo', 'Import');
$this->params['breadcrumbs'][] = $this->title;

$csrf = Yii::$app->request->getCsrfToken();
?>

<?php $this->beginContent(__DIR__ . '/../../shared/_admin_layout.php') ?>

<?php if (!$geocoderEnabled): ?>
    <div class="alert alert-warning">
        <?= Yii::t('geo', 'The geocoder is disabled. Addresses will only be matched against the local database. Set {setting} to true in the module configuration to look up unknown addresses in OpenStreetMap.', [
            'setting' => '<code>geocoderEnabled</code>',
        ]) ?>
    </div>
<?php endif; ?>

<div class="row g-3">

    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header">
                <h5 class="card-title m-0"><?= Yii::t('geo', 'One address') ?></h5>
            </div>
            <div class="card-body">

                <p class="text-muted small mb-3">
                    <?= Yii::t('geo', 'Type an address and pick a suggestion — the map will move to it. Or click the map first: the address will be looked up for those coordinates.') ?>
                </p>

                <?= GeoAddressInput::widget([
                    'namePrefix' => 'geo-import',
                    'attribute' => null,
                    'showMap' => true,
                    // виджет внутри узкой колонки: карта идёт над полями,
                    // иначе вторая колонка налезала на селекты Region/City
                    'mapLayout' => 'stacked',
                    'map' => [
                        'zoom' => 12,
                        'height' => 320,
                    ],
                    // в импорте все пять уровней на виду: администратор
                    // обычно приходит сюда, чтобы завести недостающий город
                    'levels' => ['country', 'region', 'city', 'street', 'house'],
                ]) ?>

                <div class="d-flex align-items-center gap-2 mt-3">
                    <button type="button" class="btn btn-primary" id="import-save" <?= $geocoderEnabled ? '' : '' ?>>
                        <?= Yii::t('geo', 'Save this address') ?>
                    </button>
                    <span class="text-muted small">
                        <?= Yii::t('geo', 'Coordinates are taken from the map marker.') ?>
                    </span>
                </div>

                <div id="import-save-result" class="mt-3 small"></div>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header">
                <h5 class="card-title m-0"><?= Yii::t('geo', 'CSV file') ?></h5>
            </div>
            <div class="card-body">
                <p class="text-muted small">
                    <?= Yii::t('geo', 'One address per line. Each line is matched against the local database first; unknown addresses go to OpenStreetMap when the geocoder is enabled. If the file has semicolon-separated columns, the first one is treated as the address.') ?>
                </p>

                <div class="mb-3">
                    <input type="file" class="form-control" id="import-file" accept=".csv,.txt">
                </div>

                <button type="button" class="btn btn-primary" id="import-upload">
                    <?= Yii::t('geo', 'Upload and import') ?>
                </button>

                <div id="import-file-result" class="mt-3 small"></div>

                <hr class="my-4">

                <h6 class="text-uppercase text-muted small mb-2"><?= Yii::t('geo', 'One address') ?> · OSM</h6>
                <p class="text-muted small mb-2">
                    <?= Yii::t('geo', 'Look the typed address up in OpenStreetMap without touching the database.') ?>
                </p>
                <input type="text" class="form-control mb-2" id="import-osm-address"
                       placeholder="<?= Html::encode(Yii::t('geo', 'Yekaterinburg, Lenina 1')) ?>"
                       <?= $geocoderEnabled ? '' : 'disabled' ?>>
                <button type="button" class="btn btn-outline-secondary" id="import-osm"
                        <?= $geocoderEnabled ? '' : 'disabled' ?>>
                    <?= Yii::t('geo', 'Find in OpenStreetMap') ?>
                </button>
                <div id="import-osm-result" class="mt-3 small"></div>
            </div>
        </div>
    </div>

</div>

<?php
$urls = Json::encode([
    'osm' => Url::to(['/geo/admin/import/osm']),
    'upload' => Url::to(['/geo/admin/import/upload']),
]);

$js = <<<JS
(function () {
    var urls = {$urls};
    var csrf = '{$csrf}';

    function esc(value) {
        return String(value === null || value === undefined ? '' : value)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

    function csrfName() {
        var meta = document.querySelector('meta[name="csrf-param"]');
        return meta ? meta.getAttribute('content') : '_csrf';
    }

    /* --- сохранение одной адресной формы виджета --- */
    document.getElementById('import-save').addEventListener('click', function () {
        var box = document.getElementById('import-save-result');
        var form = document.querySelector('[data-geo-address-input]');

        if (!form) return;

        var data = new URLSearchParams();

        form.querySelectorAll('select[name], input[type=hidden][name]').forEach(function (node) {
            if (node.value !== '') data.append(node.name, node.value);
        });

        var quick = form.querySelector('[data-role="quick-input"]');
        if (quick && quick.value) data.append('address', quick.value);

        data.append(csrfName(), csrf);
        box.textContent = '…';

        fetch(urls.osm, {method: 'POST', body: data, credentials: 'same-origin'})
            .then(function (r) { return r.json(); })
            .then(function (response) {
                if (response.error) {
                    box.innerHTML = '<span class="text-danger">' + esc(response.error) + '</span>';
                    return;
                }

                var results = response.results || [];

                if (!results.length) {
                    box.innerHTML = '<span class="text-muted">Nothing was saved.</span>';
                    return;
                }

                box.innerHTML = results.map(function (row) {
                    var created = row.created && row.created.length
                        ? '<span class="text-success">+' + row.created.length + ' ' + esc(row.created.join(', ')) + '</span>'
                        : '<span class="text-muted">already in the database</span>';

                    return '<div class="py-2 border-bottom">' + esc(row.display) + '<br>' + created + '</div>';
                }).join('');
            })
            .catch(function () { box.textContent = 'Request failed'; });
    });

    /* --- OSM-поиск по строке, без записи в БД --- */
    document.getElementById('import-osm').addEventListener('click', function () {
        var box = document.getElementById('import-osm-result');
        var input = document.getElementById('import-osm-address');
        var address = input.value.trim();

        if (!address) return;

        box.textContent = '…';

        var body = new URLSearchParams();
        body.append('address', address);
        body.append('save', '0');
        body.append(csrfName(), csrf);

        fetch(urls.osm, {method: 'POST', body: body, credentials: 'same-origin'})
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data.error) {
                    box.innerHTML = '<span class="text-danger">' + esc(data.error) + '</span>';
                    return;
                }

                var rows = data.results || [];

                if (!rows.length) {
                    box.innerHTML = '<span class="text-muted">Nothing found in OpenStreetMap.</span>';
                    return;
                }

                box.innerHTML = rows.map(function (row) {
                    return '<div class="py-2 border-bottom">' + esc(row.display) + '</div>';
                }).join('');
            })
            .catch(function () { box.textContent = 'Request failed'; });
    });

    /* --- CSV --- */
    document.getElementById('import-upload').addEventListener('click', function () {
        var box = document.getElementById('import-file-result');
        var input = document.getElementById('import-file');

        if (!input.files.length) return;

        var form = new FormData();
        form.append('file', input.files[0]);
        form.append(csrfName(), csrf);

        box.textContent = '…';

        fetch(urls.upload, {method: 'POST', body: form, credentials: 'same-origin'})
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data.error) {
                    box.innerHTML = '<span class="text-danger">' + esc(data.error) + '</span>';
                    return;
                }

                var stats = data.stats;

                box.innerHTML = '<div><strong>' + stats.imported + '</strong> / ' + stats.lines + ' lines processed</div>' +
                    '<div class="text-success">' + stats.created + ' new records</div>' +
                    (stats.errors.length
                        ? '<div class="mt-2 text-danger">' + stats.errors.map(function (e) {
                            return 'line ' + e.line + ': ' + esc(e.address);
                        }).join('<br>') + '</div>'
                        : '');
            })
            .catch(function () { box.textContent = 'Request failed'; });
    });
})();
JS;

$this->registerJs($js);
?>

<?php $this->endContent() ?>
