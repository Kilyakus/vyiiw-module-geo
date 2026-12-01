<?php

/*
 * Единый поиск адреса.
 *
 * Одна страница вместо прежних «Lookup» и «Import»: строка адреса с
 * подсказками, карта и панель «что здесь». Поведение по нажатиям:
 *
 *   • печатаете — через небольшую паузу поиск идёт только по своей базе
 *     (быстро, без интернета, ничего не пишется);
 *   • нажали лупу или Enter — тот же запрос уходит глубже: к локальным
 *     результатам добавляется OpenStreetMap. В подсказках видно, откуда
 *     запись: «база» или «OSM»;
 *   • клик по подсказке — карта едет к точке, маркер встаёт, каскад
 *     заполняется;
 *   • клик по карте — координаты в полях, маркер, обратный поиск адреса;
 *   • «Save this address» — сохраняет то, что выбрано, по id из виджета.
 *
 * @var yii\web\View $this
 * @var vyiiw\geo\Model\City|null $cityExample
 * @var bool $geocoderEnabled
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

$csrf = Yii::$app->request->getCsrfToken();
?>

<?php $this->beginContent(__DIR__ . '/../../shared/_admin_layout.php') ?>

<?php if (!$geocoderEnabled): ?>
    <div class="alert alert-warning">
        <?= Yii::t('geo', 'The geocoder is disabled: typing searches the local database only. Set {setting} to true in the module configuration to enable the deep search in OpenStreetMap.', [
            'setting' => '<code>geocoderEnabled</code>',
        ]) ?>
    </div>
<?php endif; ?>

<div class="row g-3">

    <?php /* поля слева, карта справа — как в макете администратора */ ?>
    <div class="col-12">
        <?= GeoAddressInput::widget([
            'namePrefix' => 'geo-lookup',
            'attribute' => null,
            'showMap' => true,
            // карта второй колонкой справа, как в макете
            'mapLayout' => 'side',
            'map' => [
                'zoom' => 15,
                // в режиме side карта тянется по высоте полей, это
                // минимальная высота — как блок полей в макете
                'height' => 420,
                'center' => $position !== null ? $position : [56.8389, 60.6057],
            ],
            // карта открывается там, где её оставили (как _gmP/_gmZ в старом виджете)
            'rememberMapView' => true,
            'values' => $position !== null
                ? ['latitude' => $position[0], 'longitude' => $position[1]]
                : [],
            'levels' => ['country', 'region', 'city', 'street', 'house'],
        ]) ?>

        <?php /* кнопка сразу под виджетом: в макете она прижата к полям слева */ ?>
        <div class="mt-3">
            <?= Html::button(Yii::t('geo', 'Save this address'), [
                'type' => 'button',
                'class' => 'btn btn-primary',
                'id' => 'lookup-save',
            ]) ?>
            <span class="text-body-secondary small ms-2">
                <?= Yii::t('geo', 'Coordinates are taken from the map marker.') ?>
            </span>
        </div>

        <div id="lookup-save-result" class="mt-3 small"></div>

        <div class="card mt-3">
            <div class="card-header">
                <h6 class="card-title m-0"><?= Yii::t('geo', 'Bulk import from a file') ?></h6>
            </div>
            <div class="card-body">
                <p class="text-body-secondary small mb-2">
                    <?= Yii::t('geo', 'One address per line. Each line is matched against the local database first; unknown addresses go to OpenStreetMap when the geocoder is enabled. If the file has semicolon-separated columns, the first one is treated as the address.') ?>
                </p>
                <div class="input-group">
                    <?= Html::fileInput('file', null, [
                        'id' => 'lookup-file',
                        'class' => 'form-control',
                        'accept' => '.csv,.txt',
                    ]) ?>
                    <?= Html::button(Yii::t('geo', 'Upload and import'), [
                        'type' => 'button',
                        'class' => 'btn btn-outline-primary',
                        'id' => 'lookup-upload',
                    ]) ?>
                </div>
                <div id="lookup-file-result" class="mt-2 small"></div>
            </div>
        </div>
        <div class="card mt-3">
            <div class="card-header">
                <h5 class="card-title m-0"><?= Yii::t('geo', 'What is here') ?></h5>
            </div>
            <div class="card-body">

                <div class="input-group input-group-sm mb-3">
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

                <div id="lookup-cities" class="small">
                    <p class="text-body-secondary mb-0">
                        <?= Yii::t('geo', 'Click anywhere on the map or enter coordinates — the module will report the nearest city.') ?>
                    </p>
                </div>
            </div>
        </div>
    </div>


</div>

<?php
$urls = Json::encode([
    'coords' => Url::to(['/admin/geo/lookup/coords']),
    'osm' => Url::to(['/admin/geo/import/osm']),
    'upload' => Url::to(['/admin/geo/import/upload']),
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

    function view() {
        var node = document.querySelector('[data-geo-address-input]');
        return node && node.__geoAddressInput ? node.__geoAddressInput : null;
    }

    /* что рядом с точкой */
    function findCity(lat, lng) {
        var box = document.getElementById('lookup-cities');
        box.innerHTML = '<span class="text-body-secondary">…</span>';

        fetch(urls.coords + '?lat=' + lat + '&lng=' + lng, {credentials: 'same-origin'})
            .then(function (r) { return r.json(); })
            .then(function (data) {
                var html = '';

                var v = view();

                if (v && v.map && v.map.setNeighbours) {
                    v.map.setNeighbours((data.cities || []).map(function (city) {
                        return {
                            latitude: city.latitude !== undefined ? city.latitude : null,
                            longitude: city.longitude !== undefined ? city.longitude : null,
                            text: city.text
                        };
                    }).filter(function (c) { return c.latitude !== null; }));
                }

                if (data.cities && data.cities.length) {
                    html += data.cities.map(function (city) {
                        return '<div class="py-2 border-bottom">' +
                            '<strong>' + esc(city.text) + '</strong> ' +
                            '<span class="text-body-secondary">' + city.distance + ' km</span>' +
                            '<div class="small text-body-secondary">' + esc(city.region) + ', ' + esc(city.country) + '</div>' +
                            '</div>';
                    }).join('');
                } else {
                    html += '<div class="text-body-secondary mb-2"><em>' +
                        (data.externalAvailable
                            ? 'No cities within the radius in the local database.'
                            : 'No cities within the radius. The geocoder is disabled, so there is nothing else to ask.') +
                        '</em></div>';
                }

                if (data.external) {
                    html += '<div class="pt-2"><div class="small text-uppercase text-body-secondary mb-1">OpenStreetMap</div>' +
                        '<strong>' + esc(data.external.displayName) + '</strong>' +
                        '<div class="small text-body-secondary mt-1">' +
                        [data.external.country, data.external.region, data.external.city, data.external.street, data.external.house]
                            .filter(function (v) { return v; }).map(esc).join(' · ') +
                        '</div></div>';
                }

                box.innerHTML = html;
            })
            .catch(function () { box.textContent = 'Request failed'; });
    }

    /* карта: клик по ней виджет обрабатывает сам, здесь — что рядом */
    function bindMap() {
        var v = view();

        if (!v || !v.map) {
            setTimeout(bindMap, 100);
            return;
        }

        /*
         * Координаты в блок «What is here» берём из состояния виджета:
         * клик по карте и выбор подсказки меняют позицию по-разному,
         * а событие geo:change накрывает оба случая. Раньше поля
         * обновлялись только при клике — после выбора подсказки там
         * оставались старые числа.
         */
        function sync(lat, lng) {
            if (typeof lat !== 'number' || typeof lng !== 'number') return;
            if (isNaN(lat) || isNaN(lng)) return;

            document.getElementById('lookup-lat').value = lat.toFixed(7);
            document.getElementById('lookup-lng').value = lng.toFixed(7);
        }

        v.element.addEventListener('geo:change', function () {
            var raw = v.element.getAttribute('data-position') || '';
            var bits = raw.split(',');
            var lat = parseFloat(bits[0]);
            var lng = parseFloat(bits[1]);

            if (!isNaN(lat) && !isNaN(lng)) {
                sync(lat, lng);
                findCity(lat, lng);
            } else {
                document.getElementById('lookup-lat').value = '';
                document.getElementById('lookup-lng').value = '';
            }
        });

        var original = v.map.options.onPick;

        v.map.options.onPick = function (lat, lng) {
            if (typeof original === 'function') original(lat, lng);
            sync(lat, lng);
        };
    }

    bindMap();

    /* координаты вручную */
    document.getElementById('lookup-coords').addEventListener('click', function () {
        var lat = parseFloat(document.getElementById('lookup-lat').value);
        var lng = parseFloat(document.getElementById('lookup-lng').value);

        if (isNaN(lat) || isNaN(lng)) return;

        var v = view();
        if (v && v.map) {
            v.map.setCenter(lat, lng, 12);
            v.map.setMarker(lat, lng);
        }
        if (v) {
            v.setPosition(lat, lng);
        }

        findCity(lat, lng);
    });

    /* пакетная загрузка CSV */
    document.getElementById('lookup-upload').addEventListener('click', function () {
        var input = document.getElementById('lookup-file');
        var box = document.getElementById('lookup-file-result');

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

    /* сохранение выбранного адреса — по id из виджета, без геокодера */
    document.getElementById('lookup-save').addEventListener('click', function () {
        var node = document.querySelector('[data-geo-address-input]');
        var box = document.getElementById('lookup-save-result');

        if (!node) return;

        var data = new URLSearchParams();
        var known = [];
        var unknown = false;

        node.querySelectorAll('select[name], input[type=hidden][name]').forEach(function (field) {
            if (field.value === '') return;

            // '__osm' — запись из OpenStreetMap, которой ещё нет в
            // справочнике. Её id не существует, поэтому как id она не
            // годится; сам адрес уходит строкой, и импорт создаст запись
            // вместе с родителями (AddressImporter идёт сверху вниз).
            if (field.value === '__osm') {
                unknown = true;
                return;
            }

            data.append(field.name, field.value);
            known.push(field.name);
        });

        var quick = node.querySelector('[data-role="quick-input"]');
        var address = quick && quick.value ? quick.value : '';

        // Часть цепочки отсутствует в базе: шлём только координаты и
        // строку адреса. Иначе сервер найдёт по id лишь верхушку и
        // сохранит неполный адрес («Россия» вместо дома) — импортёр же
        // разберёт строку и создаст недостающие записи сверху вниз.
        //
        // Если разбирать нечего (цепочка вся из базы), оставляем id —
        // так сохранение не зависит от работы геокодера.
        if (unknown && address) {
            known.forEach(function (name) {
                if (data.has(name)) data.delete(name);
            });
        }

        if (address) data.append('address', address);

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
                    box.innerHTML = '<span class="text-body-secondary">Nothing was saved.</span>';
                    return;
                }

                box.innerHTML = results.map(function (row) {
                    var created = row.created && row.created.length
                        ? '<span class="text-success">+' + row.created.length + ' ' + esc(row.created.join(', ')) + '</span>'
                        : '<span class="text-body-secondary">already in the database</span>';

                    return '<div class="py-2 border-bottom">' + esc(row.display) + '<br>' + created + '</div>';
                }).join('');
            })
            .catch(function () { box.textContent = 'Request failed'; });
    });
})();
JS;

$this->registerJs($js);
?>

<?php $this->endContent() ?>
