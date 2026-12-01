<?php

/*
 * Проверка адресов и координат.
 *
 * Раньше это были два независимых блока: строка адреса слева и карта
 * справа. Выбор подсказки двигал карту, но клик по карте не заполнял
 * адрес, а маркер ставился только по кнопке. Теперь оба сценария — одно
 * поле адреса с подсказками и картой (виджет GeoAddressInput):
 *
 *   • начал печатать → выбрал вариант → маркер встал, карта подвинулась,
 *     каскад заполнился, ниже показано, что именно нашлось в локальной БД;
 *   • кликнул по карте → координаты подставились, маркер встал, модуль
 *     сказал, какой это город (через /geo/admin/lookup/coords).
 *
 * @var yii\web\View $this
 * @var vyiiw\geo\Model\City|null $cityExample
 */

use vyiiw\geo\Widget\GeoAddressInput;
use yii\helpers\Html;
use yii\helpers\Json;
use yii\helpers\Url;

$this->title = Yii::t('geo', 'Lookup');
$this->params['breadcrumbs'][] = $this->title;

$position = $cityExample !== null && $cityExample->latitude !== null
    ? [(float) $cityExample->latitude, (float) $cityExample->longitude]
    : null;
?>

<?php $this->beginContent(__DIR__ . '/../../shared/_admin_layout.php') ?>

<p class="text-muted">
    <?= Yii::t('geo', 'Type an address to see what is already in the database, or click the map to find the nearest city.') ?>
</p>

<div class="row g-3">

    <div class="col-lg-8">
        <?= GeoAddressInput::widget([
            'namePrefix' => 'geo-lookup',
            'attribute' => null,
            'showMap' => true,
            'values' => $position !== null
                ? ['latitude' => $position[0], 'longitude' => $position[1]]
                : [],
            'map' => [
                'zoom' => 11,
                'height' => 340,
                'center' => $position !== null ? $position : [56.8389, 60.6057],
            ],
            'levels' => ['country', 'region', 'city', 'street', 'house'],
        ]) ?>
    </div>

    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header">
                <h5 class="card-title m-0"><?= Yii::t('geo', 'What is here') ?></h5>
            </div>
            <div class="card-body">
                <p class="text-muted small mb-3">
                    <?= Yii::t('geo', 'Click anywhere on the map — the module will report the nearest city and, if the geocoder is enabled, the address from OpenStreetMap.') ?>
                </p>

                <div class="mb-3">
                    <label class="form-label small text-muted text-uppercase" for="lookup-address">
                        <?= Yii::t('geo', 'Address') ?>
                    </label>
                    <div class="input-group">
                        <input type="text" class="form-control" id="lookup-address"
                               placeholder="<?= Html::encode(Yii::t('geo', 'Yekaterinburg, Lenina 1')) ?>">
                        <button type="button" class="btn btn-primary" id="lookup-search">
                            <?= Yii::t('geo', 'Find') ?>
                        </button>
                    </div>
                </div>

                <div id="lookup-result" class="small mb-3"></div>

                <hr class="my-3">

                <div class="input-group input-group-sm mb-2">
                    <?= Html::textInput('lookup-lat', $position !== null ? $position[0] : '', [
                        'id' => 'lookup-lat',
                        'class' => 'form-control',
                        'placeholder' => '56.8389',
                        'aria-label' => Yii::t('geo', 'Latitude'),
                    ]) ?>
                    <?= Html::textInput('lookup-lng', $position !== null ? $position[1] : '', [
                        'id' => 'lookup-lng',
                        'class' => 'form-control',
                        'placeholder' => '60.6057',
                        'aria-label' => Yii::t('geo', 'Longitude'),
                    ]) ?>
                    <?= Html::button(Yii::t('geo', 'Find city'), [
                        'type' => 'button',
                        'class' => 'btn btn-outline-secondary',
                        'id' => 'lookup-coords',
                    ]) ?>
                </div>

                <div id="lookup-cities" class="small"></div>
            </div>
        </div>
    </div>

</div>

<?php
$urls = Json::encode([
    'search' => Url::to(['/admin/geo/lookup/search']),
    'coords' => Url::to(['/admin/geo/lookup/coords']),
]);

$js = <<<JS
(function () {
    var urls = {$urls};

    function esc(value) {
        return String(value === null || value === undefined ? '' : value)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

    // Виджет инициализируется после DOMContentLoaded и складывает свой
    // экземпляр в node.__geoAddressInput (см. boot() в geo-address-input.js).
    // Внутри него карта живёт в .map.
    function whenMap(callback) {
        var tries = 0;

        (function poll() {
            var node = document.querySelector('[data-geo-address-input]');
            var input = node && node.__geoAddressInput;

            if (input && input.map) {
                callback(input.map, input);
                return;
            }

            if (++tries > 200) return; // ~10 секунд
            setTimeout(poll, 50);
        })();
    }

    function findCity(lat, lng) {
        var box = document.getElementById('lookup-cities');
        box.innerHTML = '…';

        fetch(urls.coords + '?lat=' + lat + '&lng=' + lng, {credentials: 'same-origin'})
            .then(function (r) { return r.json(); })
            .then(function (data) {
                var html = '';

                if (data.cities && data.cities.length) {
                    html += data.cities.map(function (city) {
                        return '<div class="py-2 border-bottom">' +
                            '<strong>' + esc(city.text) + '</strong> ' +
                            '<span class="text-muted">' + city.distance + ' km</span>' +
                            '<div class="small text-muted">' + esc(city.region) + ', ' + esc(city.country) + '</div>' +
                            '</div>';
                    }).join('');
                } else {
                    html += '<div class="text-muted mb-2"><em>' +
                        (data.externalAvailable
                            ? 'No cities within the radius in the local database.'
                            : 'No cities within the radius. The geocoder is disabled, so there is nothing else to ask.') +
                        '</em></div>';
                }

                if (data.external) {
                    html += '<div class="pt-2"><div class="small text-uppercase text-muted mb-1">OpenStreetMap</div>' +
                        '<strong>' + esc(data.external.displayName) + '</strong>' +
                        '<div class="small text-muted mt-1">' +
                        [data.external.country, data.external.region, data.external.city, data.external.street, data.external.house]
                            .filter(function (v) { return v; }).map(esc).join(' · ') +
                        '</div></div>';
                }

                box.innerHTML = html;
            })
            .catch(function () { box.textContent = 'Request failed'; });
    }

    // клик по карте: координаты уже подставлены виджетом (setPosition),
    // здесь только спрашиваем, что рядом
    whenMap(function (view) {
        // onPick виджета уже отработал (setPosition: координаты, маркер,
        // центр), здесь только спрашиваем, что рядом с точкой
        var original = view.options.onPick;

        view.options.onPick = function (lat, lng) {
            if (typeof original === 'function') original(lat, lng);

            document.getElementById('lookup-lat').value = lat.toFixed(7);
            document.getElementById('lookup-lng').value = lng.toFixed(7);

            findCity(lat, lng);
        };
    });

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

        whenMap(function (view) {
            view.setCenter(lat, lng, 12);
            view.setMarker(lat, lng);
        });

        findCity(lat, lng);
    });
})();
JS;

$this->registerJs($js);
?>

<?php $this->endContent() ?>
