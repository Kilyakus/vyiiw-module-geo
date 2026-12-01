<?php

/*
 * Импорт адресов.
 *
 * @var yii\web\View $this
 * @var bool $geocoderEnabled
 */

use yii\helpers\Html;
use yii\helpers\Json;
use yii\helpers\Url;

$this->title = Yii::t('geo', 'Import');
$csrf = Yii::$app->request->getCsrfToken();
?>
<h1 class="geo-admin__title" style="margin:0 0 6px"><?= Html::encode($this->title) ?></h1>

<?php if (!$geocoderEnabled): ?>
    <div class="geo-flash geo-flash--error" style="margin-bottom:16px">
        <?= Yii::t('geo', 'The geocoder is disabled. Set {setting} to true in the module configuration.', [
            'setting' => '<code>geocoderEnabled</code>',
        ]) ?>
    </div>
<?php endif; ?>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:18px" class="geo-import">
    <div class="geo-admin__card">
        <h2 style="margin:0 0 12px;font-size:16px"><?= Yii::t('geo', 'One address') ?></h2>
        <div class="geo-form-row">
            <label for="import-address"><?= Yii::t('geo', 'Address') ?></label>
            <input type="text" id="import-address" placeholder="<?= Html::encode(Yii::t('geo', 'Yekaterinburg, Lenina 1')) ?>">
        </div>
        <button type="button" class="geo-btn geo-btn--primary" id="import-one" <?= $geocoderEnabled ? '' : 'disabled' ?>>
            <?= Yii::t('geo', 'Find and save') ?>
        </button>
        <div id="import-one-result" style="margin-top:12px;font-size:14px"></div>
    </div>

    <div class="geo-admin__card">
        <h2 style="margin:0 0 12px;font-size:16px"><?= Yii::t('geo', 'CSV file') ?></h2>
        <p style="margin:0 0 12px;font-size:13px;color:#6b7280">
            <?= Yii::t('geo', 'One address per line. The first column is used, separated by a comma or semicolon.') ?>
        </p>
        <div class="geo-form-row">
            <input type="file" id="import-file" accept=".csv,.txt" <?= $geocoderEnabled ? '' : 'disabled' ?>>
        </div>
        <button type="button" class="geo-btn geo-btn--primary" id="import-upload" <?= $geocoderEnabled ? '' : 'disabled' ?>>
            <?= Yii::t('geo', 'Upload and import') ?>
        </button>
        <div id="import-file-result" style="margin-top:12px;font-size:14px"></div>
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
                    box.innerHTML = '<span style="color:#b91c1c">' + esc(data.error) + '</span>';
                    return;
                }

                box.innerHTML = data.results.map(function (row) {
                    var created = row.created.length
                        ? '<span style="color:#065f46">+' + row.created.length + ' ' + esc(row.created.join(', ')) + '</span>'
                        : '<span style="color:#6b7280">already in the database</span>';

                    return '<div style="padding:6px 0;border-bottom:1px solid #eef0f3">' + esc(row.display) + '<br>' + created + '</div>';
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
                    box.innerHTML = '<span style="color:#b91c1c">' + esc(data.error) + '</span>';
                    return;
                }

                var stats = data.stats;

                box.innerHTML = '<div><strong>' + stats.imported + '</strong> / ' + stats.lines + ' lines processed</div>' +
                    '<div style="color:#065f46">' + stats.created + ' new records</div>' +
                    (stats.errors.length
                        ? '<div style="margin-top:8px;color:#b91c1c">' + stats.errors.map(function (e) {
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
