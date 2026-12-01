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
?>
<h1 class="geo-admin__title" style="margin:0 0 6px"><?= Html::encode($this->title) ?></h1>
<p style="margin:0 0 18px;color:#6b7280;font-size:14px">
    <?= Yii::t('geo', 'Type an address to see what is already in the database, or click the map to find the nearest city.') ?>
</p>

<div style="display:grid;grid-template-columns:minmax(300px,1fr) minmax(300px,1fr);gap:18px" class="geo-lookup">
    <div class="geo-admin__card">
        <div class="geo-form-row">
            <label for="lookup-address"><?= Yii::t('geo', 'Address') ?></label>
            <div style="display:flex;gap:8px">
                <input type="text" id="lookup-address" placeholder="<?= Html::encode(Yii::t('geo', 'Yekaterinburg, Lenina 1')) ?>" style="flex:1">
                <button type="button" class="geo-btn geo-btn--primary" id="lookup-search"><?= Yii::t('geo', 'Find') ?></button>
            </div>
        </div>

        <div id="lookup-result" style="font-size:14px"></div>
    </div>

    <div class="geo-admin__card">
        <div class="geo-form-row">
            <label><?= Yii::t('geo', 'Coordinates') ?></label>
            <div style="display:flex;gap:8px;align-items:center">
                <input type="text" id="lookup-lat" placeholder="56.8389" style="width:120px">
                <input type="text" id="lookup-lng" placeholder="60.6057" style="width:120px">
                <button type="button" class="geo-btn" id="lookup-coords"><?= Yii::t('geo', 'Find city') ?></button>
            </div>
        </div>

        <div class="geo-map" id="lookup-map" style="height:260px"></div>
        <div id="lookup-cities" style="margin-top:12px;font-size:14px"></div>
    </div>
</div>

<?php
$urls = Json::encode([
    'search' => Url::to(['/geo/admin/lookup/search']),
    'coords' => Url::to(['/geo/admin/lookup/coords']),
]);
$initial = $cityExample !== null && $cityExample->latitude !== null
    ? [(float) $cityExample->latitude, (float) $cityExample->longitude]
    : [56.8389, 60.6057];

$js = <<<JS
(function () {
    var urls = {$urls};
    var map = new window.GeoAddressMap(document.getElementById('lookup-map'), {
        center: {$initial[0]},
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
                    box.innerHTML = '<em>No cities within the radius.</em>';
                    return;
                }

                box.innerHTML = data.cities.map(function (city) {
                    return '<div style="padding:6px 0;border-bottom:1px solid #eef0f3">' +
                        '<strong>' + esc(city.text) + '</strong> ' +
                        '<span style="color:#6b7280">' + city.distance + ' km</span>' +
                        '<div style="font-size:12px;color:#9aa1ab">' + esc(city.region) + ', ' + esc(city.country) + '</div>' +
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
                    rows.push('<tr><th style="text-align:left;padding:5px 8px 5px 0;color:#6b7280;font-weight:600">' +
                        level + '</th><td style="padding:5px 0">' +
                        (item ? '<span style="color:#065f46">✓ ' + esc(item.text) + '</span>' : '<span style="color:#c0c5cc">—</span>') +
                        '</td></tr>');
                });

                box.innerHTML = '<table style="width:100%;border-collapse:collapse">' + rows.join('') + '</table>' +
                    (local.display ? '<p style="margin:10px 0 0;font-size:13px;color:#374151"><strong>Matched:</strong> ' + esc(local.display) + '</p>' : '');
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
