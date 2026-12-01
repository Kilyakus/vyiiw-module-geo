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
        this.lockSync = true;

        // Запись из OpenStreetMap: id нет, каскад заполнять нечем.
        // Ставим точку, показываем адрес в строке поиска и уходим —
        // иначе setValue() упал бы на пустом id.
        if (item.source === 'osm' || item.id === null || item.id === undefined) {
            if (item.latitude !== null && item.latitude !== undefined) {
                this.setPosition(item.latitude, item.longitude);
                if (this.map) {
                    this.map.setCenter(item.latitude, item.longitude, 15);
                }
            }

            this.quickInput.value = item.text;
            this.lockSync = false;
            this.refreshLabels();
            this.notify();

            return;
        }

        // Страна и регион приходят вместе с городом: иначе после выбора
        // подсказки каскад оставался бы с пустыми верхними уровнями,
        // и форма сохранила бы город без страны.
        if (item.ancestors && item.ancestors.length) {
            item.ancestors.forEach(function (ancestor) {
                this.setValue(ancestor.level, ancestor.id, ancestor.text);
            }, this);
        }

        this.setValue(level, item.id, item.text);

        // выбор уровня сбрасывает всё, что ниже него
        var index = this.levels.indexOf(level);
        for (var i = index + 1; i < this.levels.length; i++) {
            this.setValue(this.levels[i], '', '');
        }

        if (level === 'country') {
            this.loadOptions('region', { country: item.id });
            this.loadOptions('city', { country: item.id });
        } else if (level === 'region') {
            this.loadOptions('region', { country: this.selected.country || '' });
            this.loadOptions('city', { region: item.id, country: this.selected.country || '' });
        } else if (level === 'city') {
            this.loadOptions('country', {});
            this.loadOptions('region', { country: this.selected.country || '' });
            this.loadOptions('street', { city: item.id });
        } else if (level === 'street') {
            this.loadOptions('city', { region: this.selected.region || '', country: this.selected.country || '' });
            this.loadOptions('house', { street: item.id });
        }

        // Координаты выбранного места пишем через setPosition, а не дёргаем
        // карту напрямую: иначе маркер вставал, а <input name="...latitude">
        // оставался пустым, и форма сохранялась без точки на карте.
        if (item.latitude !== null && item.latitude !== undefined) {
            this.setPosition(item.latitude, item.longitude);
            if (this.map) {
                this.map.setCenter(item.latitude, item.longitude, level === 'house' ? 17 : (level === 'street' ? 15 : 11));
            }
        }

        this.quickInput.value = this.composeLabel();
        this.lockSync = false;
        this.refreshLabels();
        this.notify();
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
    };

    GeoAddressInput.prototype.loadOptions = function (level, context) {
        var self = this;
        var field = this.fields[level];
        if (!field) return;

        var params = { q: '', limit: 500 };
        assign(params, context);

        fetch(this.options.suggestUrl + '/' + level + '?' + encode(params), {
            headers: { 'Accept': 'application/json' },
            credentials: 'same-origin'
        }).then(function (response) {
            return response.json();
        }).then(function (data) {
            self.renderOptions(level, (data && data.results) || []);
        }).catch(function () {
            self.renderOptions(level, []);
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
        }
    };

    /* ---------------------------- каскад ---------------------------- */

    GeoAddressInput.prototype.cascadeChanged = function (level) {
        if (this.lockSync) return;

        var field = this.fields[level];
        if (!field || !field.input) return;

        var value = field.input.value;
        var text = '';

        if (field.input.tagName === 'SELECT' && field.input.selectedIndex >= 0) {
            text = field.input.options[field.input.selectedIndex].text;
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

        if (level === 'city' && value) {
            var option = field.input.options[field.input.selectedIndex];
            var lat = option ? option.getAttribute('data-lat') : null;
            var lng = option ? option.getAttribute('data-lng') : null;

            if (lat && lng && this.map) {
                this.map.setCenter(parseFloat(lat), parseFloat(lng), 11);
                this.map.setMarker(parseFloat(lat), parseFloat(lng));
            }
        }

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
        if (this.selected.street) return 'house';
        if (this.selected.city) return 'street';
        if (this.selected.region) return 'city';

        return 'city';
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

            if (data.city) {
                // город есть в нашей базе — подставляем его в каскад,
                // чтобы форма знала city_id
                self.setValue('city', data.city.id, data.city.text);

                if (data.city.region) {
                    self.loadOptions('region', {});
                }

                self.quickInput.value = self.composeLabel();
                self.refreshLabels();
                self.notify();

                if (hint) {
                    hint.textContent = data.city.text +
                        (data.city.distance !== undefined ? ' · ' + data.city.distance + ' km' : '');
                }

                return;
            }

            // города нет — показываем адрес из OpenStreetMap как подсказку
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

    GeoAddressInput.prototype.locateByCoordinates = function (lat, lng) {
        var self = this;

        fetch(this.options.nearbyUrl + '?' + encode({ lat: lat, lng: lng }), {
            headers: { 'Accept': 'application/json' },
            credentials: 'same-origin'
        }).then(function (response) {
            return response.json();
        }).then(function (data) {
            if (!data || !data.result) return;

            // Подсказываем город, но не перебиваем уже выбранный:
            // пользователь мог поставить точку на границе.
            var status = self.element.querySelector('[data-role="position-hint"]');
            if (status) {
                status.textContent = data.result.text;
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

        ['country', 'region', 'city', 'street', 'house'].forEach(function (level) {
            var field = this.fields[level];
            if (!field || !field.list) return;
            var text = field.list.textContent;
            if (text) parts.push(text);
        }, this);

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
