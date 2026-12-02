/*
 * Карта формы редактирования записи справочника.
 *
 * Отдельный файл, а не часть geo-address-input.js: тому нужен каскад
 * адреса и подсказки, а форме страны, региона или дома — только карта с
 * рамкой объекта и (иногда) маркер, который можно двигать.
 *
 * Движок тот же, что у виджета адреса: тайлы OSM, проекция Меркатора,
 * перетаскивание, зум. Ноль внешних библиотек.
 */
(function () {
    'use strict';

    var TILE_URL = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';
    var TILE_SIZE = 256;
    /* сколько пикселей отступа оставить между объектом и краем карты */
    var PADDING = 24;

    /* --------------------------- проекция --------------------------- */

    function project(lat, lng, zoom) {
        var size = TILE_SIZE * Math.pow(2, zoom);
        var x = (lng + 180) / 360 * size;
        var sin = Math.sin(lat * Math.PI / 180);
        var y = (0.5 - Math.log((1 + sin) / (1 - sin)) / (4 * Math.PI)) * size;

        return { x: x, y: y };
    }

    function unproject(x, y, zoom) {
        var size = TILE_SIZE * Math.pow(2, zoom);
        var lng = x / size * 360 - 180;
        var n = Math.PI - 2 * Math.PI * y / size;

        return {
            lat: 180 / Math.PI * Math.atan(0.5 * (Math.exp(n) - Math.exp(-n))),
            lng: lng
        };
    }

    /* ---------------------------- карта ----------------------------- */

    function FormMap(options) {
        this.options = options;
        this.container = document.getElementById(options.canvas);

        if (!this.container) {
            return;
        }

        this.layers = document.createElement('div');
        this.layers.className = 'position-absolute top-0 start-0 w-100 h-100';
        this.container.appendChild(this.layers);

        this.marker = null;
        this.position = null;
        this.drag = null;

        /*
         * Точки стран с флагами. Разметку собирает сервер (Widget\GeoMap),
         * скрипту остаётся расставить узлы по координатам — так подсказки
         * и флаги видны даже без JS.
         */
        this.pins = this.container.querySelectorAll('.geo-map-pin');

        this.buildControls();
        this.bind();

        this.fit();
        this.render();
    }

    /** Подобрать кадр так, чтобы объект целиком попал в границы. */
    FormMap.prototype.fit = function () {
        var size = { w: this.container.clientWidth, h: this.container.clientHeight };
        var bounds = this.options.bounds;

        if (bounds) {
            var south = bounds[0], west = bounds[1], north = bounds[2], east = bounds[3];

            /*
             * Антимеридиан. У России и ещё десятка стран OSM отдаёт рамку
             * от -180 до 180: объект «перешагивает» меридиан, и кадр по
             * такой рамке показал бы планету целиком.
             *
             * Какую половину оставить — решаем по координатам самой
             * записи: у России маркер стоит на 97°E, значит страна
             * восточнее нуля, и кадр берётся от -10° до 180°. Для
             * Аляски с маркером на -150° — наоборот, западная половина.
             *
             * Показать страну без узкой окраины за меридианом полезнее,
             * чем показать мир вместо страны.
             */
            /*
             * Океания: рамка может прийти «через 180°», с east > 180
             * (Самоа −172° переносится в +188°). Тогда кадр считаем в
             * тех же сдвинутых координатах, а центральный меридиан
             * потом возвращаем в −180..180.
             */
            var shifted = east > 180;

            if (!shifted && east - west > 340 && east > 0 && west < 0) {
                var anchor = this.options.marker || this.options.center || [0, 0];

                if (anchor[1] < 0) {
                    west = -180;
                    east = 0;
                } else {
                    west = Math.min(0, Math.max(west, -10));
                    east = 180;
                }
            }

            var min = project(south, west, 0);
            var max = project(north, east, 0);

            var worldX = Math.abs(max.x - min.x);
            var worldY = Math.abs(max.y - min.y);

            if (worldX > 0 && worldY > 0) {
                var scaleX = (size.w - PADDING * 2) / worldX;
                var scaleY = (size.h - PADDING * 2) / worldY;
                var scale = Math.min(scaleX, scaleY);

                /*
                 * Масштаб 1 = нулевой зум, каждый уровень удваивает.
                 *
                 * Берём floor, а не округление: при 2.58 нужен зум 2 —
                 * объект займёт примерно 2^0.58 от кадра, то есть весь
                 * поместится. Округление до 3 обрезало бы края.
                 */
                var zoom = Math.floor(Math.log(scale) / Math.LN2);
                this.zoom = Math.max(1, Math.min(18, zoom));

                var center = unproject((min.x + max.x) / 2, (min.y + max.y) / 2, 0);
                var centerLng = center.lng;

                // сдвинутый кадр: возвращаем долготу в −180..180
                if (shifted) {
                    while (centerLng > 180) { centerLng -= 360; }
                    while (centerLng < -180) { centerLng += 360; }
                }

                this.center = [center.lat, centerLng];

                /*
                 * Если после floor объект занимает меньше 60% кадра,
                 * поднимаем зум до следующего целого: между 2.58 и 3
                 * объект по-прежнему влезает в 380px, но на экране
                 * выглядит крупнее. Это работает только когда масштаб
                 * по обеим осям достаточен.
                 */
                var nextZoom = this.zoom + 1;

                if (nextZoom <= 18 &&
                    worldX * Math.pow(2, nextZoom) <= size.w - PADDING * 2 &&
                    worldY * Math.pow(2, nextZoom) <= size.h - PADDING * 2) {
                    this.zoom = nextZoom;
                }

                return;
            }
        }

        this.center = this.options.center || [20, 0];
        this.zoom = this.options.zoom !== null && this.options.zoom !== undefined ? this.options.zoom : 4;

        if (this.options.marker) {
            this.position = this.options.marker.slice();
        }
    };

    FormMap.prototype.buildControls = function () {
        var self = this;

        var zoomBox = document.createElement('div');
        zoomBox.className = 'position-absolute top-0 end-0 m-2 d-flex flex-column btn-group-vertical';

        var plus = document.createElement('button');
        plus.type = 'button';
        plus.className = 'btn btn-sm btn-light border';
        plus.innerHTML = '+';
        plus.setAttribute('aria-label', 'Zoom in');
        plus.addEventListener('click', function () { self.setZoom(self.zoom + 1); });

        var minus = document.createElement('button');
        minus.type = 'button';
        minus.className = 'btn btn-sm btn-light border';
        minus.innerHTML = '−';
        minus.setAttribute('aria-label', 'Zoom out');
        minus.addEventListener('click', function () { self.setZoom(self.zoom - 1); });

        zoomBox.appendChild(plus);
        zoomBox.appendChild(minus);
        this.container.appendChild(zoomBox);

        var attribution = document.createElement('div');
        attribution.className = 'position-absolute bottom-0 end-0 m-1 px-1 rounded bg-body-secondary small text-body-secondary user-select-none';
        attribution.textContent = '© OpenStreetMap';
        this.container.appendChild(attribution);

        this.markerLayer = document.createElement('div');
        this.markerLayer.className = 'geo-map-marker position-absolute';
        this.markerLayer.style.display = 'none';
        this.container.appendChild(this.markerLayer);
    };

    FormMap.prototype.bind = function () {
        var self = this;
        var drag = null;

        this.container.addEventListener('mousedown', function (event) {
            if (event.target.closest && event.target.closest('button')) {
                return;
            }

            drag = { x: event.clientX, y: event.clientY, moved: false };
            self.container.classList.add('is-dragging');
            event.preventDefault();
        });

        document.addEventListener('mousemove', function (event) {
            if (!drag) {
                return;
            }

            var dx = event.clientX - drag.x;
            var dy = event.clientY - drag.y;

            if (Math.abs(dx) > 2 || Math.abs(dy) > 2) {
                drag.moved = true;
            }

            self.panBy(dx, dy);
            drag.x = event.clientX;
            drag.y = event.clientY;
        });

        document.addEventListener('mouseup', function () {
            if (!drag) {
                return;
            }

            self.container.classList.remove('is-dragging');
            drag = null;
        });

        this.container.addEventListener('wheel', function (event) {
            event.preventDefault();
            self.setZoom(self.zoom + (event.deltaY < 0 ? 1 : -1));
        }, { passive: false });

        /*
         * Клик по карте двигает маркер — только там, где координаты
         * действительно правятся (дом). У страны, региона, города и
         * улицы и координаты из OSM, и клик ничего не должен менять.
         */
        if (this.options.editable) {
            this.container.addEventListener('click', function (event) {
                if (event.target.closest && event.target.closest('button')) {
                    return;
                }

                if (self.pickMoved) {
                    self.pickMoved = false;
                    return;
                }

                var rect = self.container.getBoundingClientRect();
                var point = self.pointAt(event.clientX - rect.left, event.clientY - rect.top);

                self.setPoint(point.lat, point.lng);
            });
        }

        var clear = document.querySelector('[data-role="geo-map-clear"]');

        if (clear && this.options.editable) {
            clear.addEventListener('click', function () {
                self.setPoint(null, null);
            });
        }
    };

    FormMap.prototype.pointAt = function (x, y) {
        var origin = project(this.center[0], this.center[1], this.zoom);

        return unproject(origin.x + x - this.container.clientWidth / 2,
            origin.y + y - this.container.clientHeight / 2, this.zoom);
    };

    FormMap.prototype.panBy = function (dx, dy) {
        var origin = project(this.center[0], this.center[1], this.zoom);
        var center = unproject(origin.x - dx, origin.y - dy, this.zoom);

        this.center = [center.lat, center.lng];
        this.pickMoved = true;
        this.render();
    };

    FormMap.prototype.setZoom = function (zoom) {
        this.zoom = Math.max(1, Math.min(19, zoom));
        this.render();
    };

    FormMap.prototype.setPoint = function (lat, lng) {
        if (lat === null || lng === null) {
            this.position = null;
            this.markerLayer.style.display = 'none';
            this.writeInputs('', '');
            return;
        }

        this.position = [lat, lng];
        this.writeInputs(lat, lng);
        this.render();
    };

    FormMap.prototype.writeInputs = function (lat, lng) {
        if (!this.options.editable) {
            return;
        }

        var latInput = document.getElementById(this.options.latitude);
        var lngInput = document.getElementById(this.options.longitude);

        if (latInput) {
            latInput.value = lat === '' ? '' : Math.round(lat * 1e7) / 1e7;
        }

        if (lngInput) {
            lngInput.value = lng === '' ? '' : Math.round(lng * 1e7) / 1e7;
        }
    };

    FormMap.prototype.render = function () {
        if (!this.container) {
            return;
        }

        var width = this.container.clientWidth;
        var height = this.container.clientHeight;
        var origin = project(this.center[0], this.center[1], this.zoom);
        var left = origin.x - width / 2;
        var top = origin.y - height / 2;

        var minX = Math.floor(left / TILE_SIZE);
        var maxX = Math.floor((left + width) / TILE_SIZE);
        var minY = Math.floor(top / TILE_SIZE);
        var maxY = Math.floor((top + height) / TILE_SIZE);

        var max = Math.pow(2, this.zoom);
        var seen = {};

        for (var tx = minX; tx <= maxX; tx++) {
            for (var ty = minY; ty <= maxY; ty++) {
                if (ty < 0 || ty >= max) {
                    continue;
                }

                var wrapped = ((tx % max) + max) % max;
                var key = this.zoom + '/' + wrapped + '/' + ty;

                if (seen[key]) {
                    continue;
                }

                seen[key] = true;

                var img = document.createElement('img');
                img.className = 'geo-map-tile position-absolute user-select-none';
                img.alt = '';
                img.style.left = (tx * TILE_SIZE - left) + 'px';
                img.style.top = (ty * TILE_SIZE - top) + 'px';
                img.src = TILE_URL
                    .replace('{z}', this.zoom)
                    .replace('{x}', wrapped)
                    .replace('{y}', ty);

                this.layers.appendChild(img);
            }
        }

        // старые тайлы убираем после вставки новых, иначе карта мигает
        while (this.layers.childNodes.length > Object.keys(seen).length) {
            this.layers.removeChild(this.layers.firstChild);
        }

        if (this.position) {
            var point = project(this.position[0], this.position[1], this.zoom);

            this.markerLayer.style.display = '';
            this.markerLayer.style.left = (point.x - left) + 'px';
            this.markerLayer.style.top = (point.y - top) + 'px';
        }

        this.renderPins(left, top);
    };

    /**
     * Расставить точки стран по кадру.
     *
     * Маркеры за пределами кадра не прячем через display: узел остаётся в
     * разметке (и в поиске по странице), просто уезжает за край — так же
     * ведёт себя настоящая карта. Видимость считаем только для z-index:
     * южные маркеры рисуются поверх северных, иначе флажок с юга
     * перекрывается соседом сверху.
     */
    FormMap.prototype.renderPins = function (left, top) {
        if (!this.pins.length) {
            return;
        }

        var height = this.container.clientHeight;
        var placed = [];

        for (var i = 0; i < this.pins.length; i++) {
            var pin = this.pins[i];
            var lat = parseFloat(pin.getAttribute('data-lat'));
            var lng = parseFloat(pin.getAttribute('data-lng'));

            if (!isFinite(lat) || !isFinite(lng)) {
                continue;
            }

            var point = project(lat, this.wrapLng(lng), this.zoom);
            var x = point.x - left;
            var y = point.y - top;

            /*
             * Расталкивание. У Европы полсотни столиц на 900 px кадра —
             * маркеры слипаются в пятно, и флаг не разобрать. Сдвигаем
             * не больше чем на полмаркера по спирали и только если
             * место занято. Точка остаётся в пределах своего «пятачка»,
             * поэтому ложной географии не появляется.
             */
            var settled = this.settle(x, y, placed);

            placed.push(settled);

            pin.style.left = settled.x + 'px';
            pin.style.top = settled.y + 'px';
            pin.style.zIndex = Math.round(Math.max(0, Math.min(1000, height + settled.y)));
        }
    };

    /**
     * Долгота в окне ±180° вокруг центра кадра.
     *
     * Океания живёт по обе стороны 180-го меридиана: Самоа на −172°,
     * Фиджи на +178°. При сдвинутом кадре (center 180+) западные точки
     * нужно переносить на +360, иначе они уезжают за левый край.
     *
     * @param {number} lng
     *
     * @return {number}
     */
    FormMap.prototype.wrapLng = function (lng) {
        var center = this.center ? this.center[1] : 0;

        while (lng - center > 180) { lng -= 360; }
        while (center - lng > 180) { lng += 360; }

        return lng;
    };

    /**
     * Отодвинуть маркер от занятых мест.
     *
     * Спираль Архимеда: восемь шагов по кругу, радиус растёт. Полный
     * перебор занятых точек тут дешевле любой умной структуры — их
     * меньше сотни.
     *
     * @param {number} x
     * @param {number} y
     * @param {Array}  taken уже расставленные
     *
     * @return {{x: number, y: number}}
     */
    FormMap.prototype.settle = function (x, y, taken) {
        /*
         * Тело метки — 32 px («капля» с остриём 42 px). Дистанцию берём
         * по телам: 26 px хватает, чтобы кружки не сливались, но метки
         * не разлетались по всей карте. Остриё при этом может заходить
         * на соседний кружок — это нормально, оно тонкое.
         */
        var MIN = 26;
        var STEP = 7;      // шаг спирали
        var LIMIT = 44;    // дальше не отодвигаем: это уже другая точка

        function clash(px, py) {
            for (var i = 0; i < taken.length; i++) {
                var dx = taken[i].x - px;
                var dy = taken[i].y - py;

                if (dx * dx + dy * dy < MIN * MIN) {
                    return true;
                }
            }

            return false;
        }

        if (!clash(x, y)) {
            return { x: x, y: y };
        }

        for (var radius = STEP; radius <= LIMIT; radius += STEP) {
            var steps = 4 + radius;

            for (var k = 0; k < steps; k++) {
                var angle = (2 * Math.PI * k) / steps;
                var px = x + radius * Math.cos(angle);
                var py = y + radius * Math.sin(angle);

                if (!clash(px, py)) {
                    return { x: px, y: py };
                }
            }
        }

        return { x: x, y: y };
    };

    FormMap.prototype.invalidate = function () {
        this.render();
    };

    /* --------------------------- запуск ---------------------------- */

    function boot() {
        var list = window.geoFormMaps || [];

        list.forEach(function (options) {
            var map = new FormMap(options);

            window.addEventListener('resize', function () {
                map.invalidate();
            });
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
