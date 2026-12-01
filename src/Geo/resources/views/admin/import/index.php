<?php

/*
 * Импорт адресов.
 *
 * Разметка переведена на Bootstrap 5 (row/col/card/form-control/btn),
 * JavaScript остался прежним — он не зависит от оформления.
 *
 * @var yii\web\View $this
 * @var bool $geocoderEnabled
 */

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
        <?= Yii::t('geo', 'The geocoder is disabled. Set {setting} to true in the module configuration.', [
            'setting' => '<code>geocoderEnabled</code>',
        ]) ?>
    </div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header">
                <h5 class="card-title m-0"><?= Yii::t('geo', 'One address') ?></h5>
            </div>
            <div class="card-body">
                <div class="mb-3">
                    <label for="import-address" class="form-label"><?= Yii::t('geo', 'Address') ?></label>
                    <input type="text" class="form-control" id="import-address"
                           placeholder="<?= Html::encode(Yii::t('geo', 'Yekaterinburg, Lenina 1')) ?>">
                </div>

                <button type="button" class="btn btn-primary" id="import-one"
                        <?= $geocoderEnabled ? '' : 'disabled' ?>>
                    <?= Yii::t('geo', 'Find and save') ?>
                </button>

                <div id="import-one-result" class="mt-3 small"></div>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header">
                <h5 class="card-title m-0"><?= Yii::t('geo', 'CSV file') ?></h5>
            </div>
            <div class="card-body">
                <p class="text-muted small">
                    <?= Yii::t('geo', 'One address per line. The first column is used, separated by a comma or semicolon.') ?>
                </p>

                <div class="mb-3">
                    <input type="file" class="form-control" id="import-file" accept=".csv,.txt"
                           <?= $geocoderEnabled ? '' : 'disabled' ?>>
                </div>

                <button type="button" class="btn btn-primary" id="import-upload"
                        <?= $geocoderEnabled ? '' : 'disabled' ?>>
                    <?= Yii::t('geo', 'Upload and import') ?>
                </button>

                <div id="import-file-result" class="mt-3 small"></div>
            </div>
        </div>
    </div>
</div>

<?php
$urls = Json::encode([
    'one' => Url::to(['/geo/admin/import/osm']),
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

    document.getElementById('import-one').addEventListener('click', function () {
        var box = document.getElementById('import-one-result');
        var address = document.getElementById('import-address').value.trim();

        if (!address) return;

        box.textContent = '…';

        var body = new URLSearchParams();
        body.append('address', address);
        body.append(YiiCsrfName(), csrf);

        fetch(urls.one, {method: 'POST', body: body, credentials: 'same-origin'})
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data.error) {
                    box.innerHTML = '<span class="text-danger">' + esc(data.error) + '</span>';
                    return;
                }

                box.innerHTML = data.results.map(function (row) {
                    var created = row.created.length
                        ? '<span class="text-success">+' + row.created.length + ' ' + esc(row.created.join(', ')) + '</span>'
                        : '<span class="text-muted">already in the database</span>';

                    return '<div class="py-2 border-bottom">' + esc(row.display) + '<br>' + created + '</div>';
                }).join('');
            })
            .catch(function () { box.textContent = 'Request failed'; });
    });

    document.getElementById('import-upload').addEventListener('click', function () {
        var box = document.getElementById('import-file-result');
        var input = document.getElementById('import-file');

        if (!input.files.length) return;

        var form = new FormData();
        form.append('file', input.files[0]);
        form.append(YiiCsrfName(), csrf);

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

    function YiiCsrfName() {
        var meta = document.querySelector('meta[name="csrf-param"]');
        return meta ? meta.getAttribute('content') : '_csrf';
    }
})();
JS;

$this->registerJs($js);
?>

<?php $this->endContent() ?>
