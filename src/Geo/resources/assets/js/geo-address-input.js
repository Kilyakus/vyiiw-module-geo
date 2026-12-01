/**
 * Виджет ввода адреса.
 *
 * Один компонент на два режима одной формы:
 *   1. строка быстрого ввода — пользователь печатает «Екатеринбург, Ленина 1»,
 *      список подсказок приходит с нашего сервера;
 *   2. каскад — страна → регион → город → улица → дом, каждый следующий
 *      список зависит от предыдущего.
 *
 * Режимы синхронизированы: выбор в каскаде заполняет строку быстрого ввода,
 * выбор подсказки в строке заполняет каскад. Оба пишут в одни и те же
 * скрытые поля формы, поэтому на сервер уходит один и тот же набор id.
 *
 * Карта: если задан `mapOptions`, рисуется OpenStreetMap-карта с маркером;
 * перетаскивание маркера уточняет координаты и, если координаты попали
 * в другой город, предлагает сменить город.
 *
 * Никаких зависимостей — ни jQuery, ни Leaflet, ни Select2. Карта —
 * обычные тайлы растра через <img> и пересчёт координат в пиксели.
 * Поэтому виджет работает и там, где на странице нет jQuery.
 */
(function (window, document) {
    'use strict';

    var DEFAULTS = {
        suggestUrl: '/geo/suggest',
        resolveUrl: '/geo/resolve',
        nearbyUrl: '/geo/nearby',
        reverseUrl: '/geo/reverse',
        searchUrl: '/geo/suggest/deep',
        minLength: 2,
        delay: 250,
        limit: 20,
        map: null,
        language: 'ru',
        messages: {
            empty: 'Ничего не найдено',
            loading: 'Поиск…',
            deepLoading: 'Ищем в базе и OpenStreetMap…',
            deepEmptyNoOsm: 'В базе ничего нет. Глубокий поиск выключен: геокодер не настроен.',
            error: 'Ошибка запроса',
            locate: 'Определить местоположение',
            clear: 'Очистить',
            sourceLocal: 'база',
            sourceOsm: 'OSM'
        }
    };

    function assign(target) {
        for (var i = 1; i < arguments.length; i++) {
            var source = arguments[i];
            if (!source) continue;
            for (var key in source) {
                if (Object.prototype.hasOwnProperty.call(source, key)) {
                    target[key] = source[key];
                }
            }
        }
        return target;
    }

    function el(tag, className, parent) {
        var node = document.createElement(tag);
        if (className) node.className = className;
        if (parent) parent.appendChild(node);
        return node;
    }

    /* Куки для памяти карты: в старом виджете это были _gmP/_gmZ. */
    function readCookie(name) {
        var parts = ('; ' + document.cookie).split('; ' + name + '=');

        return parts.length === 2 ? decodeURIComponent(parts[1].split(';')[0]) : '';
    }

    function writeCookie(name, value) {
        // сутки, как и в старом виджете; path=/ обязателен для админки
        document.cookie = name + '=' + encodeURIComponent(value)
            + '; path=/; max-age=86400; SameSite=Lax';
    }

    function debounce(fn, delay) {
        var timer = null;
        return function () {
            var args = arguments, ctx = this;
            clearTimeout(timer);
            timer = setTimeout(function () { fn.apply(ctx, args); }, delay);
        };
    }

    function encode(params) {
        var parts = [];
        for (var key in params) {
            if (params[key] === null || params[key] === undefined || params[key] === '') continue;
            parts.push(encodeURIComponent(key) + '=' + encodeURIComponent(params[key]));
        }
        return parts.join('&');
    }

    /* ---------------------------------------------------------------- */
    /*  Карта без библиотек: проекция Меркатора, тайлы, маркер           */
    /* ---------------------------------------------------------------- */

    function MapView(container, options) {
        this.options = assign({
            center: [56.8389, 60.6057],
            zoom: 12,
            tileUrl: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
            attribution: '© OpenStreetMap',
            onPick: null
        }, options || {});

        this.center = this.options.center.slice();
        this.zoom = this.options.zoom;
        this.container = container;
        // класс добавляем, а не заменяем: разметку рисует виджет, и в ней
        // уже могут быть утилиты Bootstrap (border, rounded)
        this.container.classList.add('geo-map');
        this.layers = el('div', 'position-absolute top-0 start-0 w-100 h-100', this.container);
        this.marker = null;
        this.position = null;

        this.build();
        this.bind();

        // карта открывается там, где её оставили (как _gmP/_gmZ раньше)
        if (this.options.remember) {
            var savedCenter = readCookie('_geoMapP');
            var savedZoom = readCookie('_geoMapZ');

            if (savedCenter) {
                var parts = savedCenter.split(',');
                if (parts.length === 2 && !isNaN(parseFloat(parts[0])) && !isNaN(parseFloat(parts[1]))) {
                    this.center = [parseFloat(parts[0]), parseFloat(parts[1])];
                }
            }

            if (savedZoom && !isNaN(parseInt(savedZoom, 10))) {
                this.zoom = Math.max(2, Math.min(19, parseInt(savedZoom, 10)));
            }
        }

        this.render();
    }

    MapView.prototype.build = function () {
        var self = this;

        this.attribution = el('div', 'position-absolute bottom-0 end-0 m-1 px-1 rounded bg-body-secondary small text-body-secondary user-select-none', this.container);
        this.attribution.textContent = this.options.attribution;

        var zoomBox = el('div', 'position-absolute top-0 end-0 m-2 d-flex flex-column btn-group-vertical', this.container);
        var plus = el('button', 'btn btn-sm btn-light border', zoomBox);
        plus.type = 'button';
        plus.innerHTML = '+';
        plus.setAttribute('aria-label', 'Zoom in');
        var minus = el('button', 'btn btn-sm btn-light border', zoomBox);
        minus.type = 'button';
        minus.innerHTML = '−';
        minus.setAttribute('aria-label', 'Zoom out');

        plus.addEventListener('click', function () { self.setZoom(self.zoom + 1); });
        minus.addEventListener('click', function () { self.setZoom(self.zoom - 1); });

        this.markerLayer = el('div', 'geo-map-marker position-absolute', this.container);
        this.markerLayer.style.display = 'none';
    };

    MapView.prototype.bind = function () {
        var self = this;
        var drag = null;

        this.container.addEventListener('mousedown', function (event) {
            if (event.target.closest && event.target.closest('button')) return;
            drag = { x: event.clientX, y: event.clientY, moved: false };
            self.container.classList.add('is-dragging');
        });

        document.addEventListener('mousemove', function (event) {
            if (!drag) return;
            var dx = event.clientX - drag.x;
            var dy = event.clientY - drag.y;
            if (Math.abs(dx) + Math.abs(dy) > 3) drag.moved = true;
            if (!drag.moved) return;
            self.panBy(dx, dy);
            drag.x = event.clientX;
            drag.y = event.clientY;
        });

        document.addEventListener('mouseup', function (event) {
            if (!drag) return;
            var wasDrag = drag.moved;
            self.container.classList.remove('is-dragging');
            drag = null;
            if (!wasDrag) self.pickAt(event);
        });

        this.container.addEventListener('wheel', function (event) {
            event.preventDefault();
            self.setZoom(self.zoom + (event.deltaY < 0 ? 1 : -1));
        }, { passive: false });

        var touchStart = null;

        this.container.addEventListener('touchstart', function (event) {
            if (event.touches.length === 1) {
                touchStart = { x: event.touches[0].clientX, y: event.touches[0].clientY, moved: false, t: Date.now() };
            }
        }, { passive: true });

        this.container.addEventListener('touchmove', function (event) {
            if (!touchStart || event.touches.length !== 1) return;
            var dx = event.touches[0].clientX - touchStart.x;
            var dy = event.touches[0].clientY - touchStart.y;
            if (Math.abs(dx) + Math.abs(dy) > 4) touchStart.moved = true;
            if (touchStart.moved) {
                self.panBy(dx, dy);
                touchStart.x = event.touches[0].clientX;
                touchStart.y = event.touches[0].clientY;
            }
        }, { passive: true });

        this.container.addEventListener('touchend', function (event) {
            if (!touchStart) return;
            if (!touchStart.moved && Date.now() - touchStart.t < 400) {
                var touch = event.changedTouches[0];
                self.pickAt({ clientX: touch.clientX, clientY: touch.clientY });
            }
            touchStart = null;
        });
    };

    MapView.prototype.size = function () {
        return { width: this.container.clientWidth, height: this.container.clientHeight };
    };

    MapView.prototype.project = function (lat, lng, zoom) {
        var scale = 256 * Math.pow(2, zoom);
        var x = (lng + 180) / 360 * scale;
        var sinLat = Math.sin(lat * Math.PI / 180);
        var y = (0.5 - Math.log((1 + sinLat) / (1 - sinLat)) / (4 * Math.PI)) * scale;
        return { x: x, y: y };
    };

    MapView.prototype.unproject = function (x, y, zoom) {
        var scale = 256 * Math.pow(2, zoom);
        var lng = x / scale * 360 - 180;
        var n = Math.PI - 2 * Math.PI * y / scale;
        var lat = 180 / Math.PI * Math.atan(0.5 * (Math.exp(n) - Math.exp(-n)));
        return { lat: lat, lng: lng };
    };

    MapView.prototype.render = function () {
        var size = this.size();
        if (!size.width || !size.height) return;

        var centerPoint = this.project(this.center[0], this.center[1], this.zoom);
        var originX = centerPoint.x - size.width / 2;
        var originY = centerPoint.y - size.height / 2;

        this.layers.innerHTML = '';

        var tileSize = 256;
        var minX = Math.floor(originX / tileSize);
        var maxX = Math.floor((originX + size.width) / tileSize);
        var minY = Math.floor(originY / tileSize);
        var maxY = Math.floor((originY + size.height) / tileSize);
        var maxTile = Math.pow(2, this.zoom);

        for (var tx = minX; tx <= maxX; tx++) {
            for (var ty = minY; ty <= maxY; ty++) {
                if (ty < 0 || ty >= maxTile) continue;

                var wrappedX = ((tx % maxTile) + maxTile) % maxTile;
                var img = document.createElement('img');
                img.className = 'geo-map-tile position-absolute';
                img.alt = '';
                img.draggable = false;
                img.src = this.options.tileUrl
                    .replace('{z}', this.zoom)
                    .replace('{x}', wrappedX)
                    .replace('{y}', ty);
                img.style.left = (tx * tileSize - originX) + 'px';
                img.style.top = (ty * tileSize - originY) + 'px';
                this.layers.appendChild(img);
            }
        }

        this.placeMarker();
    };

    MapView.prototype.placeMarker = function () {
        if (!this.position) {
            this.markerLayer.style.display = 'none';
            return;
        }

        var size = this.size();
        var centerPoint = this.project(this.center[0], this.center[1], this.zoom);
        var point = this.project(this.position[0], this.position[1], this.zoom);

        this.markerLayer.style.display = 'block';
        this.markerLayer.style.left = (size.width / 2 + point.x - centerPoint.x) + 'px';
        this.markerLayer.style.top = (size.height / 2 + point.y - centerPoint.y) + 'px';
    };

    MapView.prototype.panBy = function (dx, dy) {
        var size = this.size();
        var centerPoint = this.project(this.center[0], this.center[1], this.zoom);
        var next = this.unproject(centerPoint.x - dx, centerPoint.y - dy, this.zoom);
        this.center = [next.lat, next.lng];
        void size;
        this.render();
        this.rememberView();
    };

    MapView.prototype.setZoom = function (zoom) {
        this.zoom = Math.max(2, Math.min(19, zoom));
        this.render();
        this.rememberView();
    };

    MapView.prototype.setCenter = function (lat, lng, zoom) {
        this.center = [parseFloat(lat), parseFloat(lng)];
        if (zoom) this.zoom = Math.max(2, Math.min(19, zoom));
        this.render();
        this.rememberView();
    };

    /**
     * Запомнить текущее положение карты.
     *
     * Вызывается только из действий пользователя, а не из render():
     * иначе восстановление перезаписывало бы сохранённое значение тем,
     * что прочитали в конструкторе.
     */
    MapView.prototype.rememberView = function () {
        if (!this.options.remember) return;

        writeCookie('_geoMapP', this.center[0] + ',' + this.center[1]);
        writeCookie('_geoMapZ', String(this.zoom));
    };

    /**
     * Показать соседние объекты вокруг точки (как nearbyCities в старом
     * виджете). Основной маркер остаётся синим, соседние — серые и меньше.
     *
     * @param {Array} items [{latitude, longitude, text}]
     */
    MapView.prototype.setNeighbours = function (items) {
        var self = this;

        this.clearNeighbours();

        if (!items || !items.length) return;

        if (!this.neighbourLayer) {
            this.neighbourLayer = el('div', 'position-absolute top-0 start-0 w-100 h-100', this.container);
        }

        this.neighbours = [];

        items.forEach(function (item) {
            if (item.latitude === null || item.longitude === null) return;

            var dot = el('div', 'geo-map-neighbour position-absolute', self.neighbourLayer);
            dot.title = item.text || '';

            var entry = { el: dot, lat: parseFloat(item.latitude), lng: parseFloat(item.longitude) };
            self.neighbours.push(entry);
        });

        this.placeNeighbours();
    };

    MapView.prototype.clearNeighbours = function () {
        if (this.neighbourLayer) {
            this.neighbourLayer.innerHTML = '';
        }

        this.neighbours = [];
    };

    MapView.prototype.placeNeighbours = function () {
        if (!this.neighbours || !this.neighbours.length) return;

        var size = this.size();
        var centerPoint = this.project(this.center[0], this.center[1], this.zoom);

        this.neighbours.forEach(function (item) {
            var point = this.project(item.lat, item.lng, this.zoom);

            item.el.style.left = (size.width / 2 + point.x - centerPoint.x) + 'px';
            item.el.style.top = (size.height / 2 + point.y - centerPoint.y) + 'px';
        }, this);
    };

    MapView.prototype.setMarker = function (lat, lng) {
        if (lat === null || lng === null || lat === undefined || lng === undefined) {
            this.position = null;
        } else {
            this.position = [parseFloat(lat), parseFloat(lng)];
        }
        this.placeMarker();
    };

    MapView.prototype.pickAt = function (event) {
        var rect = this.container.getBoundingClientRect();
        var size = this.size();
        var x = event.clientX - rect.left;
        var y = event.clientY - rect.top;

        if (x < 0 || y < 0 || x > size.width || y > size.height) return;

        var centerPoint = this.project(this.center[0], this.center[1], this.zoom);
        var point = this.unproject(centerPoint.x + (x - size.width / 2), centerPoint.y + (y - size.height / 2), this.zoom);

        this.setMarker(point.lat, point.lng);

        if (typeof this.options.onPick === 'function') {
            this.options.onPick(point.lat, point.lng);
        }
    };

    MapView.prototype.invalidate = function () {
        this.render();
    };

    /* ---------------------------------------------------------------- */
    /*  Виджет                                                           */
    /* ---------------------------------------------------------------- */

    function GeoAddressInput(element, options) {
        this.element = element;
        this.options = assign({}, DEFAULTS, options || {});

        this.levels = (this.options.levels || ['country', 'region', 'city', 'street', 'house']).slice();
        this.selected = {};
        this.fields = {};
        this.suggests = {};
        this.map = null;
        this.lockSync = false;
        this.suggestBox = null;

        this.init();
    }

    GeoAddressInput.prototype.init = function () {
        var self = this;

        this.quick = this.element.querySelector('[data-role="quick"]');
        this.quickInput = this.element.querySelector('[data-role="quick-input"]');
        this.cascade = this.element.querySelector('[data-role="cascade"]');
        this.buttonDeep = this.element.querySelector('[data-role="deep"]');
        this.buttonLocate = this.element.querySelector('[data-role="locate"]');
        this.buttonClear = this.element.querySelector('[data-role="clear"]');
        this.mapBox = this.element.querySelector('[data-role="map"]');

        // Улица/дом, пришедшие из OSM по обратному поиску: записи ещё нет
        // в справочнике, поэтому в select её может не быть.
        this.editing = {};

        this.element.querySelectorAll('[data-role="field"]').forEach(function (node) {
            var level = node.getAttribute('data-level');
            var input = node.querySelector('input, select');

            self.fields[level] = {
                wrap: node,
                input: input,
                list: node.querySelector('[data-role="list"]')
            };

            if (input && input.tagName === 'SELECT') {
                input.addEventListener('change', function () {
                    self.cascadeChanged(level);
                });
            }
        });

        this.quickInput.addEventListener('input', debounce(function () {
            self.searchQuick();
        }, this.options.delay));

        this.quickInput.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') {
                event.preventDefault();
                // Enter — сознательное действие, как и лупа: ищем глубже
                self.searchDeep();
            }
            if (event.key === 'Escape') {
                self.hideSuggest();
            }
        });

        this.quickInput.addEventListener('focus', function () {
            if (self.quickInput.value.length >= self.options.minLength) {
                self.searchQuick();
            }
        });

        document.addEventListener('click', function (event) {
            if (!self.suggestBox) return;
            if (self.suggestBox.contains(event.target) || self.quickInput.contains(event.target)) return;
            self.hideSuggest();
        });

        if (this.buttonDeep) {
            this.buttonDeep.addEventListener('click', function () {
                self.searchDeep();
            });
        }

        if (this.buttonLocate) {
            this.buttonLocate.addEventListener('click', function () {
                self.locate();
            });
        }

        if (this.buttonClear) {
            this.buttonClear.addEventListener('click', function () {
                self.clear();
            });
        }

        var current = this.element.getAttribute('data-position');
        if (current) {
            var parts = current.split(',');
            if (parts.length === 2) {
                this.setPosition(parseFloat(parts[0]), parseFloat(parts[1]), false);
            }
        }

        if (this.mapBox && this.options.map) {
            this.map = new MapView(this.mapBox, assign({}, this.options.map, {
                remember: !!this.options.rememberMapView,
                onPick: function (lat, lng) {
                    self.setPosition(lat, lng, true);
                }
            }));

            window.addEventListener('resize', function () {
                if (self.map) self.map.invalidate();
            });
        }

        // Начальные значения каскада: если форма правит существующую
        // запись, каждый уровень уже выбран.
        for (var i = 0; i < this.levels.length; i++) {
            var level = this.levels[i];
            var field = this.fields[level];
            if (!field || !field.input) continue;

            var value = field.input.value;
            if (value) {
                this.selected[level] = parseInt(value, 10) || value;
            }
        }

        this.refreshLabels();
    };

    /* -------------------------- строка ввода ------------------------ */

    GeoAddressInput.prototype.searchQuick = function () {
        var self = this;
        var query = this.quickInput.value.trim();

        if (query.length < this.options.minLength) {
            this.hideSuggest();
            return;
        }

        // уровень подсказки угадывается по контексту: чем больше уровней
        // уже выбрано, тем глубже поиск
        var level = 'city';
        if (this.selected.street) level = 'house';
        else if (this.selected.city) level = 'street';
        else if (this.selected.region) level = 'city';
        else if (query.indexOf(',') === -1) level = 'city';
        else level = 'city';

        var params = { q: query, level: level, limit: this.options.limit };

        if (this.selected.country) params.country = this.selected.country;
        if (this.selected.region) params.region = this.selected.region;
        if (this.selected.city) params.city = this.selected.city;
        if (this.selected.street) params.street = this.selected.street;

        this.showSuggest(this.options.messages.loading, []);

        fetch(this.options.suggestUrl + '/' + level + '?' + encode(params), {
            headers: { 'Accept': 'application/json' },
            credentials: 'same-origin'
        }).then(function (response) {
            return response.json();
        }).then(function (data) {
            var results = (data && data.results) || [];
            if (!results.length) {
                self.showSuggest(self.options.messages.empty, []);
                return;
            }
            self.showSuggest(null, results, level);
        }).catch(function () {
            self.showSuggest(self.options.messages.error, []);
        });
    };

    GeoAddressInput.prototype.showSuggest = function (message, results, level, deep) {
        var self = this;

        if (!this.suggestBox) {
            this.suggestBox = el('div', 'list-group position-absolute start-0 end-0 shadow-sm overflow-auto');
            this.suggestBox.style.top = 'calc(100% + 4px)';
            this.suggestBox.style.zIndex = '1050';
            this.suggestBox.style.maxHeight = '320px';
            this.quick.appendChild(this.suggestBox);
        }

        this.suggestBox.innerHTML = '';

        if (message) {
            var hint = el('div', 'list-group-item text-body-secondary small', this.suggestBox);
            hint.textContent = message;
        }

        results.forEach(function (item) {
            var row = el('button', 'list-group-item list-group-item-action d-flex justify-content-between align-items-baseline gap-3 text-start', self.suggestBox);
            row.type = 'button';

            var label = el('span', '', row);
            label.textContent = item.text;

            var meta = el('span', 'small text-body-secondary flex-shrink-0 d-inline-flex align-items-center gap-2', row);

            if (item.hint) {
                var extra = el('span', '', meta);
                extra.textContent = item.hint;
            }

            // откуда пришла запись: сразу видно, что из OSM её ещё нет в базе
            if (deep && item.source) {
                var badge = el('span', 'badge', meta);
                badge.className = 'badge ' + (item.source === 'osm'
                    ? 'text-bg-warning'
                    : 'text-bg-success');
                badge.textContent = item.source === 'osm'
                    ? self.options.messages.sourceOsm
                    : self.options.messages.sourceLocal;
            }

            row.addEventListener('mousedown', function (event) {
                event.preventDefault();
                self.choose(level, item);
                self.hideSuggest();
            });
        });

        this.suggestBox.style.display = 'block';
    };

    GeoAddressInput.prototype.hideSuggest = function () {
        if (this.suggestBox) {
            this.suggestBox.style.display = 'none';
        }
    };

    GeoAddressInput.prototype.choose = function (level, item) {
        var self = this;

        this.lockSync = true;

        // Начинаем с пустых полей: всё, что стоит в каскаде сейчас,
        // относится к прошлому выбору. Раньше здесь оставались пункты
        // '__osm' от предыдущей подсказки, и дом «залипал».
        this.resetFields(false);

        // Из подсказки берём всё, что она знает: страну и регион
        // (ancestors), сам выбранный уровень и — если ответ пришёл
        // из deep-поиска — улицу с домом.
        var places = {};

        (item.ancestors || []).forEach(function (ancestor) {
            places[ancestor.level] = {id: ancestor.id, text: ancestor.text};
        });

        if (item.id !== null && item.id !== undefined) {
            places[level] = {id: item.id, text: item.label || item.text};
        }

        (item.parts || []).forEach(function (part) {
            if (part && part.level) {
                places[part.level] = part;
            }
        });

        // Что пришло из OSM, а не из справочника, — запоминаем отдельно:
        // таких значений нет среди option, и select их не покажет, пока
        // мы не добавим их сами. (editing уже обнулён в resetFields.)
        Object.keys(places).forEach(function (name) {
            if (places[name].id === null || places[name].id === undefined) {
                self.editing[name] = places[name];
            }
        });

        // Ниже выбранного уровня прежние значения неверны — но только
        // если их не принесла сама подсказка. Здесь и был баг: выбираешь
        // дом из результата поиска, приходит полная цепочка, а этот
        // блок срезал улицу и дом, потому что они «ниже уровня» (у
        // поиска уровень определялся как city). В поле оставалось «—»,
        // хотя адрес в строке был верный.
        var index = this.levels.indexOf(level);

        if (index !== -1) {
            for (var i = index + 1; i < this.levels.length; i++) {
                var child = this.levels[i];

                if (!places[child]) {
                    delete this.editing[child];
                }
            }
        }

        this.lockSync = false;

        // Заполняем каскад по порядку: сначала списки, потом значения.
        // Раньше здесь параллельно уходили loadOptions() на несколько
        // уровней — они перерисовывали селект уже после setValue и
        // стирали выбор: адрес оставался в строке, а в поле стоял «—».
        this.fillCascade(places, level, function () {
            var point = item.latitude !== null && item.latitude !== undefined
                ? [item.latitude, item.longitude]
                : self.pointOfSelected(level);

            if (point) {
                self.setPosition(point[0], point[1]);

                if (self.map) {
                    self.map.setCenter(point[0], point[1], self.zoomFor(level));
                }
            }

            self.quickInput.value = self.composeLabel();
            self.refreshLabels();
            self.notify();
        });
    };

    /**
     * Заполнить каскад значениями по порядку уровней.
     *
     * Для каждого уровня сначала загружается список (с контекстом
     * родителя), затем ставится значение. Значения бывают двух видов:
     * из справочника (есть id) и из OSM (id нет) — вторые добавляются
     * в селект отдельным пунктом.
     *
     * @param {object}   places {level: {id, text, latitude, longitude}}
     * @param {string}   level  выбранный уровень — по нему грузятся дети
     * @param {Function} done
     */
    GeoAddressInput.prototype.fillCascade = function (places, level, done) {
        var self = this;

        // Порядок строгий: каждый уровень грузит свой список уже с
        // известным родителем. Значение ставим сразу после загрузки —
        // loadOptions() перерисовывает select и иначе сбросит выбор.
        // Идём по всем уровням, которые есть в places. Обрезать по
        // выбранному уровню нельзя: подсказка из поиска приносит всю
        // цепочку (страна…дом), а её уровень может быть определён как
        // city — и улица с домом снова терялись.
        var chain = this.levels.filter(function (name) {
            return !!places[name];
        });

        if (chain.length === 0) {
            chain = this.levels.slice();
        }

        var context = {};

        var run = function (i) {
            if (i >= chain.length) {
                self.updateEnabled();
                done();
                return;
            }

            var name = chain[i];
            var place = places[name];

            // Ничего не пришло на этот уровень: список оставляем как есть,
            // чтобы в нём были варианты, и идём дальше.
            if (!place) {
                context[name] = self.realId(self.selected[name]) ? self.selected[name] : '';
                run(i + 1);

                return;
            }

            var params = {};

            if (name === 'region' && self.realId(context.country)) {
                params.country = context.country;
            } else if (name === 'city') {
                if (self.realId(context.region)) params.region = context.region;
                else if (self.realId(context.country)) params.country = context.country;
            } else if (name === 'street' && self.realId(context.city)) {
                params.city = context.city;
            } else if (name === 'house' && self.realId(context.street)) {
                params.street = context.street;
            }

            var apply = function () {
                if (self.realId(place.id)) {
                    self.setValue(name, place.id, self.labelOfPlace(place));
                    context[name] = place.id;
                } else {
                    // запись есть только в OSM: в списке её нет, добавляем
                    self.putPlace(name, place);
                    context[name] = '';
                }

                run(i + 1);
            };

            // Без родителя запрос бессмыслен — но список всё равно нужен,
            // если родитель сам из OSM (улица без заведённого города).
            self.loadOptions(name, params, apply);
        };

        run(0);
    };

    /**
     * Координаты выбранного в каскаде места.
     *
     * @param {string} level
     *
     * @return {array|null}
     */
    /**
     * Настоящий id из справочника, а не временное значение OSM.
     *
     * @param {*} value
     *
     * @return {boolean}
     */
    GeoAddressInput.prototype.realId = function (value) {
        return value !== undefined && value !== null && value !== '' && value !== '__osm' && !isNaN(Number(value));
    };

    GeoAddressInput.prototype.pointOfSelected = function (level) {
        var field = this.fields[level];

        if (field && field.input && field.input.tagName === 'SELECT') {
            var option = field.input.options[field.input.selectedIndex];

            if (option) {
                var lat = option.getAttribute('data-lat');
                var lng = option.getAttribute('data-lng');

                if (lat !== null && lng !== null && lat !== '' && lng !== '') {
                    return [parseFloat(lat), parseFloat(lng)];
                }
            }
        }

        return null;
    };

    /**
     * Подвинуть карту к выбранному уровню.
     *
     * Глубина зума зависит от уровня: страна — обзор, город — район,
     * улица — кварталы, дом — точка.
     *
     * @param {string} level
     */
    /**
     * Включить уровни, для которых уже есть контекст.
     *
     * Сервер отдаёт street/house как disabled, пока не выбран город/улица.
     * После выбора в каскаде или клика по карте значение появляется уже в
     * браузере, а флаг disabled остаётся — селект нельзя выбрать. Раньше
     * этого не замечали: тесты шли через подсказки, а не через селекты.
     */
    GeoAddressInput.prototype.updateEnabled = function () {
        var self = this;

        var ready = {
            // улица и дом могли прийти из OSM без города — тогда значение
            // есть, но city_id нет; выключать селект в этом случае нельзя
            street: !!this.selected.city || !!(this.editing && this.editing.street),
            house: !!this.selected.street || !!(this.editing && this.editing.house)
        };

        Object.keys(this.fields).forEach(function (level) {
            var field = self.fields[level];

            if (!field.input || field.input.tagName !== 'SELECT') return;

            if (level === 'street') {
                field.input.disabled = !ready.street;
            } else if (level === 'house') {
                field.input.disabled = !ready.house;
            } else {
                field.input.disabled = false;
            }
        });
    };

    GeoAddressInput.prototype.moveToSelected = function (level) {
        if (!this.map) return;

        var point = this.coordsOfSelected(level);

        if (!point) return;

        this.setPosition(point.lat, point.lng);
        this.map.setCenter(point.lat, point.lng, this.zoomFor(level));
    };

    /**
     * Координаты выбранного варианта уровня.
     *
     * @param {string} level
     *
     * @return {object|null} {lat, lng}
     */
    GeoAddressInput.prototype.coordsOfSelected = function (level) {
        var field = this.fields[level];

        if (!field || !field.input || field.input.tagName !== 'SELECT') return null;

        var option = field.input.options[field.input.selectedIndex];

        if (!option) return null;

        var lat = option.getAttribute('data-lat');
        var lng = option.getAttribute('data-lng');

        if (lat === null || lng === null || lat === '' || lng === '') return null;

        var latNum = parseFloat(lat);
        var lngNum = parseFloat(lng);

        if (isNaN(latNum) || isNaN(lngNum)) return null;

        return { lat: latNum, lng: lngNum };
    };

    /**
     * Зум для уровня.
     *
     * @param {string} level
     *
     * @return {number}
     */
    GeoAddressInput.prototype.zoomFor = function (level) {
        switch (level) {
            case 'country': return 4;
            case 'region': return 7;
            case 'city': return 11;
            case 'street': return 15;
            case 'house': return 17;
        }

        return 11;
    };

    /**
     * Чистая подпись варианта, без подсказки в скобках.
     *
     * В селекте видно «Свердловская область (Россия)» — так проще искать
     * глазами. В строку адреса скобки попадать не должны, поэтому берём
     * data-label, а у вариантов, отрисованных сервером, отрезаем хвост.
     *
     * @param {HTMLOptionElement} option
     *
     * @return {string}
     */
    GeoAddressInput.prototype.labelOfOption = function (option) {
        if (!option) return '';

        var label = option.getAttribute('data-label');

        if (label !== null) return label;

        return option.text.replace(/\s*\([^()]*\)\s*$/, '');
    };

    /**
     * Обнулить поля каскада перед заполнением.
     *
     * Зачем: при выборе подсказки в селектах оставались пункты от
     * прошлого выбора — в том числе добавленный вручную пункт '__osm'
     * с текстом «157». putPlace() видел, что значение '__osm' уже есть,
     * не обновлял подпись, и в поле продолжало висеть старое значение,
     * хотя выбран был дом 25. Проще каждый раз начинать с чистого
     * списка, чем отслеживать, что там осталось.
     *
     * @param {boolean} keepOptions false — пересоздать и сами списки
     */
    GeoAddressInput.prototype.resetFields = function (keepOptions) {
        var self = this;

        this.selected = {};
        this.editing = {};

        this.levels.forEach(function (name) {
            var field = self.fields[name];
            if (!field || !field.input) return;

            if (field.input.tagName === 'SELECT') {
                if (!keepOptions) {
                    // Оставляем только пустой пункт: всё, что было в списке,
                    // относилось к прошлому адресу.
                    field.input.innerHTML = '';

                    var empty = document.createElement('option');
                    empty.value = '';
                    empty.textContent = '—';
                    field.input.appendChild(empty);
                }

                field.input.value = '';
            } else {
                field.input.value = '';
            }

            if (field.list) {
                field.list.textContent = '';
            }
        });

        this.updateEnabled();
    };

    GeoAddressInput.prototype.setValue = function (level, id, text) {
        var field = this.fields[level];
        if (!field) return;

        if (id === '' || id === null) {
            delete this.selected[level];
        } else {
            this.selected[level] = id;
        }

        if (field.input) {
            if (field.input.tagName === 'SELECT') {
                field.input.value = id === '' ? '' : String(id);
            } else {
                field.input.value = id === '' ? '' : String(id);
            }
        }

        if (field.list) {
            field.list.textContent = text || '';
        }

        this.updateEnabled();
    };

    GeoAddressInput.prototype.loadOptions = function (level, context, done) {
        var self = this;
        var field = this.fields[level];
        if (!field) return;

        var params = { q: '', limit: 500 };
        assign(params, context);

        var finish = function (results) {
            self.renderOptions(level, results);

            if (typeof done === 'function') {
                done(results);
            }
        };

        fetch(this.options.suggestUrl + '/' + level + '?' + encode(params), {
            headers: { 'Accept': 'application/json' },
            credentials: 'same-origin'
        }).then(function (response) {
            return response.json();
        }).then(function (data) {
            finish((data && data.results) || []);
        }).catch(function () {
            finish([]);
        });
    };

    GeoAddressInput.prototype.renderOptions = function (level, results) {
        var field = this.fields[level];
        if (!field || !field.input || field.input.tagName !== 'SELECT') return;

        var select = field.input;
        var current = this.selected[level];

        select.innerHTML = '';

        var empty = document.createElement('option');
        empty.value = '';
        empty.textContent = '—';
        select.appendChild(empty);

        results.forEach(function (item) {
            var option = document.createElement('option');
            option.value = item.id;
            option.textContent = item.hint ? item.text + ' (' + item.hint + ')' : item.text;
            // подпись без подсказки: из неё собирается строка адреса
            option.setAttribute('data-label', item.text);

            if (item.latitude !== null && item.latitude !== undefined) {
                option.setAttribute('data-lat', item.latitude);
            }
            if (item.longitude !== null && item.longitude !== undefined) {
                option.setAttribute('data-lng', item.longitude);
            }

            select.appendChild(option);
        });

        if (current) {
            select.value = String(current);

            // Значения могло не оказаться в новом списке (выше сменился
            // родитель) — тогда браузер оставит пустой пункт, но в
            // selected остался бы старый id, и следующий loadOptions
            // снова подставил бы его. Чистим состояние под реальность.
            if (select.value !== String(current)) {
                delete this.selected[level];

                if (this.fields[level].list) {
                    this.fields[level].list.textContent = '';
                }
            }
        } else {
            select.value = '';
        }

        // Пункт '__osm' относится к прежнему адресу: список перерисован
        // с нуля, и если значение не вернулось, editing больше не нужен.
        if (this.editing[level] && select.value !== '__osm') {
            delete this.editing[level];
        }

        this.updateEnabled();
    };

    /* ---------------------------- каскад ---------------------------- */

    GeoAddressInput.prototype.cascadeChanged = function (level) {
        if (this.lockSync) return;

        var field = this.fields[level];
        if (!field || !field.input) return;

        var value = field.input.value;
        var text = '';

        if (field.input.tagName === 'SELECT' && field.input.selectedIndex >= 0) {
            text = this.labelOfOption(field.input.options[field.input.selectedIndex]);
        }

        this.setValue(level, value, text);

        var index = this.levels.indexOf(level);
        for (var i = index + 1; i < this.levels.length; i++) {
            this.setValue(this.levels[i], '', '');
        }

        if (level === 'country' && value) {
            this.loadOptions('region', { country: value });
            this.loadOptions('city', { country: value });
        } else if (level === 'region' && value) {
            this.loadOptions('city', { region: value, country: this.selected.country || '' });
        } else if (level === 'city' && value) {
            this.loadOptions('street', { city: value });
        } else if (level === 'street' && value) {
            this.loadOptions('house', { street: value });
        }

        this.quickInput.value = this.composeLabel();
        this.refreshLabels();

        // Смена любого уровня двигает карту к выбранному.
        // Координаты берём из data-lat/data-lng самого option — их ставит
        // виджет при отрисовке и loadOptions() при догрузке. Раньше это
        // работало только для города и только если в атрибутах были данные.
        this.moveToSelected(level);

        this.notify();
    };

    /* -------------------------- разбор строки ----------------------- */

    /**
     * Глубокий поиск: своя база + OpenStreetMap.
     *
     * Обычный ввод ищет только в базе модуля — быстро и без интернета.
     * Лупа и Enter означают «в базе мало, посмотри шире»: тот же запрос
     * уходит в /geo/suggest/deep, где к локальным результатам добавляются
     * найденные в OSM. Внешние записи приходят без id — по ним ставится
     * маркер и заполняется строка адреса, но выбрать их как запись базы
     * нельзя.
     */
    GeoAddressInput.prototype.searchDeep = function () {
        var self = this;
        var query = this.quickInput.value.trim();

        if (query.length < this.options.minLength) {
            this.hideSuggest();
            return;
        }

        var params = { q: query, level: this.guessLevel(), limit: this.options.limit };

        if (this.selected.country) params.country = this.selected.country;
        if (this.selected.region) params.region = this.selected.region;
        if (this.selected.city) params.city = this.selected.city;

        var url = this.options.searchUrl || (this.options.suggestUrl + '/deep');

        this.showSuggest(this.options.messages.deepLoading, []);

        fetch(url + '?' + encode(params), {
            headers: { 'Accept': 'application/json' },
            credentials: 'same-origin'
        }).then(function (response) {
            return response.json();
        }).then(function (data) {
            var results = (data && data.results) || [];

            if (!results.length) {
                self.showSuggest(
                    data && data.externalAvailable === false
                        ? self.options.messages.deepEmptyNoOsm
                        : self.options.messages.empty,
                    []
                );
                return;
            }

            self.showSuggest(null, results, self.guessLevel(), true);
        }).catch(function () {
            self.showSuggest(self.options.messages.error, []);
        });
    };

    /**
     * Уровень поиска по текущему состоянию каскада.
     *
     * @return string
     */
    GeoAddressInput.prototype.guessLevel = function () {
        // Улица и дом могли прийти из OSM, когда в базе их ещё нет:
        // в selected их не будет, но адрес уже заполнен — иначе поиск
        // продолжал бы искать дома вместо улиц.
        var hasStreet = !!this.selected.street || !!(this.editing && this.editing.street);
        var hasHouse = !!this.selected.house || !!(this.editing && this.editing.house);

        if (hasStreet) return 'house';
        if (this.selected.city) return 'street';
        if (this.selected.region) return 'city';

        return 'city';
    };

    /**
     * Заполнить каскад по городу из ответа /geo/suggest/nearby.
     *
     * Ответ даёт город и его id, но не даёт готового списка стран и
     * регионов — их надо догрузить, иначе select останется со значением,
     * которого нет среди option, и браузер его сбросит.
     *
     * @param {object} city {id, text, country_id, region_id, country, region}
     */
    GeoAddressInput.prototype.selectCity = function (city) {
        var self = this;

        if (!city || !city.id) return;

        this.lockSync = true;
        this.setValue('city', city.id, city.text);

        var finish = function () {
            self.lockSync = false;
            self.quickInput.value = self.composeLabel();
            self.refreshLabels();
            self.notify();
            self.loadOptions('street', { city: city.id });
        };

        if (!city.country_id) {
            finish();
            return;
        }

        this.loadOptions('country', {}, function () {
            self.setValue('country', city.country_id, city.country || self.textOfOption('country', city.country_id));

            if (!city.region_id) {
                finish();
                return;
            }

            self.loadOptions('region', { country: city.country_id }, function () {
                self.setValue('region', city.region_id, city.region || self.textOfOption('region', city.region_id));
                finish();
            });
        });
    };

    /**
     * Подпись варианта по его значению.
     *
     * @param {string} level
     * @param {number} id
     *
     * @return {string}
     */
    GeoAddressInput.prototype.textOfOption = function (level, id) {
        var field = this.fields[level];

        if (!field || !field.input) return '';

        for (var i = 0; i < field.input.options.length; i++) {
            if (String(field.input.options[i].value) === String(id)) {
                return field.input.options[i].text;
            }
        }

        return '';
    };

    GeoAddressInput.prototype.resolveQuick = function () {
        var self = this;
        var address = this.quickInput.value.trim();

        if (!address) return;

        this.showSuggest(this.options.messages.loading, []);

        fetch(this.options.resolveUrl + '?' + encode({ address: address }), {
            headers: { 'Accept': 'application/json' },
            credentials: 'same-origin'
        }).then(function (response) {
            return response.json();
        }).then(function (data) {
            self.hideSuggest();

            if (!data || (!data.city && !data.street)) {
                self.showSuggest(self.options.messages.empty, []);
                return;
            }

            self.lockSync = true;

            ['country', 'region', 'city', 'street', 'house'].forEach(function (level) {
                if (data[level]) {
                    self.setValue(level, data[level].id, data[level].text);
                }
            });

            self.lockSync = false;

            if (data.city) {
                self.loadOptions('street', { city: data.city.id });
            }
            if (data.street) {
                self.loadOptions('house', { street: data.street.id });
            }

            self.refreshLabels();
            self.notify();
            self.locateBySelected();
        }).catch(function () {
            self.showSuggest(self.options.messages.error, []);
        });
    };

    /* ---------------------------- карта ----------------------------- */

    GeoAddressInput.prototype.setPosition = function (lat, lng, userPick) {
        var self = this;

        this.element.setAttribute('data-position', lat + ',' + lng);

        var latInput = this.element.querySelector('[data-role="latitude"]');
        var lngInput = this.element.querySelector('[data-role="longitude"]');
        var label = this.element.querySelector('[data-role="position-label"]');
        var wrap = label ? label.parentNode : null;

        var rounded = (Math.round(lat * 1e7) / 1e7) + ', ' + (Math.round(lng * 1e7) / 1e7);

        if (latInput) latInput.value = (Math.round(lat * 1e7) / 1e7);
        if (lngInput) lngInput.value = (Math.round(lng * 1e7) / 1e7);

        if (label) label.textContent = rounded;
        if (wrap) wrap.hidden = false;

        if (this.map) {
            this.map.setMarker(lat, lng);
            if (userPick) this.map.setCenter(lat, lng, this.map.zoom);
        }

        if (userPick) {
            this.locateByCoordinates(lat, lng);
            this.reverseGeocode(lat, lng);
        }
    };

    /**
     * Клик по карте: спрашиваем, что это за место, и заполняем строку
     * адреса. Раньше при клике появлялись только координаты — приходилось
     * вручную искать тот же адрес в подсказках.
     */
    GeoAddressInput.prototype.reverseGeocode = function (lat, lng) {
        var self = this;

        if (!this.options.reverseUrl) return;

        fetch(this.options.reverseUrl + '?' + encode({ lat: lat, lng: lng }), {
            headers: { 'Accept': 'application/json' },
            credentials: 'same-origin'
        }).then(function (response) {
            return response.json();
        }).then(function (data) {
            if (!data) return;

            var hint = self.element.querySelector('[data-role="position-hint"]');

            // Город может быть null (его нет в справочнике), но улица и дом
            // из OSM всё равно приходят — их тоже надо показать.
            if (data.city || data.street || data.house) {
                self.applyReverse(data);
                return;
            }

            if (data.address) {
                var label = data.address.displayName || '';

                if (label !== '') {
                    self.quickInput.value = label;
                }

                if (hint) {
                    hint.textContent = label;
                }
            } else if (hint) {
                hint.textContent = '';
            }
        }).catch(function () {});
    };

    /**
     * Заполнить каскад по ответу /geo/suggest/reverse.
     *
     * Ответ приходит цепочкой: город из своей базы плюс улица и дом —
     * либо найденные в базе (есть id), либо из OpenStreetMap (id = null,
     * запись ещё не заведена).
     *
     * @param {object} data
     */
    GeoAddressInput.prototype.applyReverse = function (data) {
        var self = this;
        var levels = ['country', 'region', 'city', 'street', 'house'];

        this.lockSync = true;

        // Тот же принцип, что и при выборе подсказки: сначала обнуляем
        // каскад, потом расставляем то, что пришло из ответа. Иначе при
        // повторном клике по карте в списках оставались пункты от
        // предыдущей точки.
        this.resetFields(false);

        // Что пришло из ответа. Запись с id уже есть в справочнике —
        // её надо выбрать среди option. Запись без id пришла из OSM —
        // такой в списке нет, её придётся добавить самим.
        levels.forEach(function (level) {
            if (data[level]) {
                self.editing[level] = data[level];
            }
        });

        // place передаём явно: список перерисовывается до восстановления
        // значения, и renderOptions() успевает удалить editing[level] —
        // чтение из this.editing здесь возвращало undefined, и уровень
        // оставался пустым.
        // снимок ответа: renderOptions() при перерисовке чистит editing,
        // а значения нам нужны до конца прохода
        var snapshot = {};

        levels.forEach(function (name) {
            if (self.editing[name]) {
                snapshot[name] = self.editing[name];
            }
        });

        var restore = function (level, place) {
            if (!place) return;

            if (self.realId(place.id)) {
                self.setValue(level, place.id, self.labelOfPlace(place));
            } else {
                self.putPlace(level, place);
            }
        };

        var finish = function () {
            levels.forEach(function (name) {
                restore(name, snapshot[name]);
            });

            self.updateEnabled();
            self.refreshLabels();
            self.quickInput.value = self.composeLabel();
            self.lockSync = false;
            self.notify();
        };

        /*
         * Списки грузим строго сверху вниз, как в fillCascade: у каждого
         * следующего уровня контекст — id выбранного выше. Раньше страна
         * и регион грузились параллельно, и регион запрашивался с пустым
         * country; после очистки полей (resetFields) это давало «—» в
         * стране и пропавшую улицу.
         */
        var context = {};

        var run = function (i) {
            if (i >= levels.length) {
                finish();
                return;
            }

            var name = levels[i];
            var place = self.editing[name];

            var params = {};

            if (name === 'region' && self.realId(context.country)) {
                params.country = context.country;
            } else if (name === 'city') {
                if (self.realId(context.region)) params.region = context.region;
                else if (self.realId(context.country)) params.country = context.country;
            } else if (name === 'street' && self.realId(context.city)) {
                params.city = context.city;
            } else if (name === 'house' && self.realId(context.street)) {
                params.street = context.street;
            }

            self.loadOptions(name, params, function () {
                // значение ставим сразу после перерисовки списка:
                // loadOptions() затирает выбор, если ставить раньше
                restore(name, place);
                context[name] = self.selected[name];

                run(i + 1);
            });
        };

        run(0);
    };

    /**
     * Значение для select: id из базы или временный ключ для записи из OSM.
     *
     * У найденной в OSM улицы id ещё нет, но select должен показать её
     * название. Временный ключ держится только в браузере и помечается в
     * data-* — при сохранении он всё равно не уйдёт как id из базы.
     *
     * @param {string} level
     * @param {object} place {id, text}
     *
     * @return {string|number}
     */
    GeoAddressInput.prototype.putPlace = function (level, place) {
        var field = this.fields[level];

        if (!field || !field.input || field.input.tagName !== 'SELECT' || !place) return;

        var select = field.input;
        var text = this.labelOfPlace(place);
        var value = place.id ? String(place.id) : '__osm';

        // Запись из OSM в справочнике ещё не заведена: значения нет среди
        // option, и браузер молча сбросил бы выбор. Добавляем его сами —
        // значение '__osm' дальше в id из базы не попадёт.
        var existing = null;

        for (var i = 0; i < select.options.length; i++) {
            if (select.options[i].value === value) {
                existing = select.options[i];
                break;
            }
        }

        if (existing) {
            // Пункт уже есть, но подпись могла остаться от прошлого
            // адреса: при повторном выборе в '__osm' лежал старый номер
            // дома, и поле выглядело «залипшим». Текст и координаты
            // обновляем всегда.
            existing.textContent = text;
            existing.setAttribute('data-label', text);
            existing.setAttribute('data-source', place.source || 'osm');

            if (place.latitude !== null && place.latitude !== undefined) {
                existing.setAttribute('data-lat', place.latitude);
            } else {
                existing.removeAttribute('data-lat');
            }
            if (place.longitude !== null && place.longitude !== undefined) {
                existing.setAttribute('data-lng', place.longitude);
            } else {
                existing.removeAttribute('data-lng');
            }
        } else {
            var option = document.createElement('option');
            option.value = value;
            option.textContent = text;
            option.setAttribute('data-label', text);
            option.setAttribute('data-source', place.source || 'osm');

            if (place.latitude !== null && place.latitude !== undefined) {
                option.setAttribute('data-lat', place.latitude);
            }
            if (place.longitude !== null && place.longitude !== undefined) {
                option.setAttribute('data-lng', place.longitude);
            }

            select.appendChild(option);
        }

        select.value = value;
        this.setValue(level, value, text);
        this.updateEnabled();
    };

    /**
     * Подпись места из ответа reverse.
     *
     * @param {object} place
     *
     * @return {string}
     */
    GeoAddressInput.prototype.labelOfPlace = function (place) {
        if (!place) return '';

        var text = place.text || '';

        // у дома подпись — номер, у улицы — название без хвоста «(город)»
        return String(text).replace(/\s*\([^()]*\)\s*$/, '');
    };

    GeoAddressInput.prototype.locateByCoordinates = function (lat, lng) {
        var self = this;

        fetch(this.options.nearbyUrl + '?' + encode({ lat: lat, lng: lng }), {
            headers: { 'Accept': 'application/json' },
            credentials: 'same-origin'
        }).then(function (response) {
            return response.json();
        }).then(function (data) {
            if (!data || !data.result) return;

            var status = self.element.querySelector('[data-role="position-hint"]');
            if (status) {
                status.textContent = data.result.text;
            }

            // Клик по карте заполняет селекты тем, что нашлось рядом.
            // Раньше каскад оставался пустым: координаты были, а адреса нет.
            if (data.result.id) {
                self.selectCity(data.result);
            }
        }).catch(function () {});
    };

    GeoAddressInput.prototype.locateBySelected = function () {
        var city = this.fields.city;
        if (!city || !city.input || !city.input.value) return;

        var index = city.input.selectedIndex;
        if (index < 0) return;

        var node = city.input.options[index];
        var lat = node.getAttribute('data-lat');
        var lng = node.getAttribute('data-lng');

        if (lat && lng && this.map) {
            this.map.setCenter(parseFloat(lat), parseFloat(lng), 11);
            this.map.setMarker(parseFloat(lat), parseFloat(lng));
        }
    };

    GeoAddressInput.prototype.locate = function () {
        var self = this;

        if (!navigator.geolocation) return;

        navigator.geolocation.getCurrentPosition(function (position) {
            self.setPosition(position.coords.latitude, position.coords.longitude, true);
            if (self.map) self.map.setCenter(position.coords.latitude, position.coords.longitude, 14);
        });
    };

    /* --------------------------- служебное -------------------------- */

    GeoAddressInput.prototype.composeLabel = function () {
        var parts = [];
        var self = this;

        ['country', 'region', 'city', 'street', 'house'].forEach(function (level) {
            var field = self.fields[level];

            if (!field || !field.list) return;

            var text = field.list.textContent;

            // Улица и дом могли прийти из OSM: в селекте их ещё нет, но в
            // строке адреса они должны быть. Берём подпись из ответа —
            // она всегда короче текста option (у дома это номер, а не
            // «Екатеринбург, улица Ленина, 1»).
            if (self.editing && self.editing[level]) {
                text = self.labelOfPlace(self.editing[level]);
            }

            if (text) parts.push(text);
        });

        return parts.join(', ');
    };

    GeoAddressInput.prototype.refreshLabels = function () {
        var self = this;

        this.levels.forEach(function (level) {
            var field = self.fields[level];
            if (!field) return;

            var value = self.selected[level];
            if (!value) return;

            if (field.input && field.input.tagName === 'SELECT') {
                field.input.value = String(value);
            }
        });
    };

    GeoAddressInput.prototype.notify = function () {
        var event = document.createEvent('CustomEvent');
        event.initCustomEvent('geo:change', true, true, {
            selected: this.selected,
            label: this.composeLabel()
        });
        this.element.dispatchEvent(event);
    };

    GeoAddressInput.prototype.clear = function () {
        var self = this;

        this.levels.forEach(function (level) {
            self.setValue(level, '', '');
            var field = self.fields[level];
            if (field && field.input && field.input.tagName === 'SELECT') {
                field.input.value = '';
            }
        });

        // без этого после клика по карте «Очистить» оставляло уровень
        // поиска на доме: улицы и дома в selected уже нет, а editing — да
        this.editing = {};

        this.quickInput.value = '';
        this.hideSuggest();
        this.element.removeAttribute('data-position');

        var latInput = this.element.querySelector('[data-role="latitude"]');
        var lngInput = this.element.querySelector('[data-role="longitude"]');
        if (latInput) latInput.value = '';
        if (lngInput) lngInput.value = '';

        var label = this.element.querySelector('[data-role="position-label"]');
        if (label) {
            label.textContent = '';
            if (label.parentNode) label.parentNode.hidden = true;
        }

        if (this.map) this.map.setMarker(null, null);

        this.notify();
    };

    GeoAddressInput.prototype.setSelected = function (values) {
        for (var level in values) {
            if (!Object.prototype.hasOwnProperty.call(values, level)) continue;
            this.setValue(level, values[level].id, values[level].text);
        }
        this.quickInput.value = this.composeLabel();
        this.notify();
    };

    /* ---------------------------- запуск ---------------------------- */

    function boot() {
        var nodes = document.querySelectorAll('[data-geo-address-input]');

        Array.prototype.forEach.call(nodes, function (node) {
            if (node.__geoAddressInput) return;

            var config = {};
            var raw = node.getAttribute('data-config');

            if (raw) {
                try {
                    config = JSON.parse(raw);
                } catch (e) {
                    config = {};
                }
            }

            node.__geoAddressInput = new GeoAddressInput(node, config);
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }

    window.GeoAddressInput = GeoAddressInput;
    window.GeoAddressMap = MapView;
})(window, document);
