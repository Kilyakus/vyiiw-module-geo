<?php

/*
 * Проверка адресов и координат.
 *
 * @var yii\web\View $this
 * @var vyiiw\geo\Model\City|null $cityExample
 */

use vyiiw\geo\Widget\GeoAsset;
use yii\helpers\Html;
use yii\helpers\Json;
use yii\helpers\Url;

GeoAsset::register($this);

$this->title = Yii::t('geo', 'Lookup');
$this->params['breadcrumbs'][] = $this->title;
?>

<?php $this->beginContent(__DIR__ . '/../../shared/_admin_layout.php') ?>

<p class="text-muted">
    <?= Yii::t('geo', 'Type an address to see what is already in the database, or click the map to find the nearest city.') ?>
</p>

<div class="row g-3">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-body">
                <div class="mb-3">
                    <label for="lookup-address" class="form-label"><?= Yii::t('geo', 'Address') ?></label>
                    <div class="input-group">
                        <input type="text" class="form-control" id="lookup-address"
                               placeholder="<?= Html::encode(Yii::t('geo', 'Yekaterinburg, Lenina 1')) ?>">
                        <button type="button" class="btn btn-primary" id="lookup-search">
                            <?= Yii::t('geo', 'Find') ?>
                        </button>
                    </div>
                </div>

                <div id="lookup-result" class="small"></div>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label"><?= Yii::t('geo', 'Coordinates') ?></label>
                    <div class="d-flex gap-2 align-items-center flex-wrap">
                        <input type="text" class="form-control" style="max-width:120px" id="lookup-lat" placeholder="56.8389">
                        <input type="text" class="form-control" style="max-width:120px" id="lookup-lng" placeholder="60.6057">
                        <button type="button" class="btn btn-outline-secondary" id="lookup-coords">
                            <?= Yii::t('geo', 'Find city') ?>
                        </button>
                    </div>
                </div>

                <div class="geo-map border rounded" id="lookup-map" style="height:260px"></div>
                <div id="lookup-cities" class="mt-3 small"></div>
            </div>
        </div>
    </div>
</div>

<?php
$urls = Json::encode([
    'search' => Url::to(['/geo/admin/lookup/search']),
    'coords' => Url::to(['/geo/admin/lookup/coords']),
]);
// MapView ждёт center как пару [lat, lng] и сразу делает center.slice() —
// поэтому передаём массив, а не отдельные числа.
$initial = $cityExample !== null && $cityExample->latitude !== null
    ? [(float) $cityExample->latitude, (float) $cityExample->longitude]
    : [56.8389, 60.6057];

$center = Json::encode($initial);

$js = <<<JS
(function () {
    var urls = {$urls};
    var map = new window.GeoAddressMap(document.getElementById('lookup-map'), {
        center: {$center},
        zoom: 11,
        onPick: function (lat, lng) {
            document.getElementById('lookup-lat').value = lat.toFixed(7);
            document.getElementById('lookup-lng').value = lng.toFixed(7);
            findCity(lat, lng);
        }
    });

    function esc(value) {
        return String(value === null || value === undefined ? '' : value)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

    function findCity(lat, lng) {
        var box = document.getElementById('lookup-cities');
        box.innerHTML = '…';

        fetch(urls.coords + '?lat=' + lat + '&lng=' + lng, {credentials: 'same-origin'})
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (!data.cities || !data.cities.length) {
                    box.innerHTML = '<em class="text-muted">No cities within the radius.</em>';
                    return;
                }

                box.innerHTML = data.cities.map(function (city) {
                    return '<div class="py-2 border-bottom">' +
                        '<strong>' + esc(city.text) + '</strong> ' +
                        '<span class="text-muted">' + city.distance + ' km</span>' +
                        '<div class="small text-muted">' + esc(city.region) + ', ' + esc(city.country) + '</div>' +
                        '</div>';
                }).join('');
            })
            .catch(function () { box.textContent = 'Request failed'; });
    }

    document.getElementById('lookup-search').addEventListener('click', function () {
        var address = document.getElementById('lookup-address').value.trim();
        var box = document.getElementById('lookup-result');

        if (!address) return;
        box.innerHTML = '…';

        fetch(urls.search + '?address=' + encodeURIComponent(address), {credentials: 'same-origin'})
            .then(function (r) { return r.json(); })
            .then(function (data) {
                var local = data.local || {};
                var rows = [];

                ['country', 'region', 'city', 'street', 'house'].forEach(function (level) {
                    var item = local[level];
                    rows.push('<tr><th class="pe-3 py-1 text-muted fw-semibold text-start">' +
                        level + '</th><td class="py-1">' +
                        (item ? '<span class="text-success">✓ ' + esc(item.text) + '</span>' : '<span class="text-muted">—</span>') +
                        '</td></tr>');
                });

                box.innerHTML = '<table class="table table-sm mb-0">' + rows.join('') + '</table>' +
                    (local.display ? '<p class="mt-2 mb-0 small"><strong>Matched:</strong> ' + esc(local.display) + '</p>' : '');
            })
            .catch(function () { box.textContent = 'Request failed'; });
    });

    document.getElementById('lookup-coords').addEventListener('click', function () {
        var lat = parseFloat(document.getElementById('lookup-lat').value);
        var lng = parseFloat(document.getElementById('lookup-lng').value);

        if (isNaN(lat) || isNaN(lng)) return;

        map.setCenter(lat, lng, 12);
        map.setMarker(lat, lng);
        findCity(lat, lng);
    });
})();
JS;

$this->registerJs($js);
?>

<?php $this->endContent() ?>
