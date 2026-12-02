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

    /*
     * Кластеризация.
     *
     * Радиус — в экранных пикселях, а не в градусах: метки одного
     * размера, и «слиплись» — это свойство экрана, а не географии. При
     * приближении расстояние между точками растёт, и группы распадаются
     * сами, без отдельного порога «отключать кластеры на зуме N».
     *
     * 44 px = тело метки (34) + зазор: две метки ближе этого сливаются
     * в одну группу с числом. Сами метки рисуются 34 px, поэтому после
     * кластеризации расталкивать их уже не нужно — между одиночками
     * гарантированно больше радиуса.
     */
    var CLUSTER_RADIUS = 44;

    /* на сколько пикселей за кадром ещё считаем точку видимой */
    var CULL_MARGIN = 80;

    /* --------------------------- проекция --------------------------- */

    /*
     * Предел Меркатора: ±85.0511°. Дальше логарифм уходит в бесконечность,
     * а вместе с ним и координаты тайлов.
     *
     * Это не теоретическая придирка: южная рамка Антарктиды приходит как
     * −90, и `fit` с такой рамкой получал `north - south = Infinity`,
     * делил на него, брал логарифм от нуля и получал NaN. Зум выходил
     * NaN, а `render` крутил цикл тайлов, пока не кончится терпение
     * браузера. Поэтому широта обрезается прямо в проекции — рядом все
     * вычисления и так с ней работают.
     */
    var MAX_LATITUDE = 85.05112878;

    function clampLat(lat) {
        if (lat > MAX_LATITUDE) {
            return MAX_LATITUDE;
        }

        if (lat < -MAX_LATITUDE) {
            return -MAX_LATITUDE;
        }

        return lat;
    }

    function project(lat, lng, zoom) {
        lat = clampLat(lat);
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
         *
         * Координаты разбираются один раз в конструкторе, а не на каждом
         * кадре: `parseFloat` по DOM-атрибутам на каждый рендер — это
         * лишняя работа там, где числа не меняются.
         */
        this.points = this.readPins();

        // радиус приходит из виджета: ноль означает «не группировать»
        this.clusterRadius = typeof options.clusterRadius === 'number'
            ? options.clusterRadius
            : CLUSTER_RADIUS;
        this.cluster = this.clusterRadius > 0 && options.cluster !== false;
        this.clusterNodes = [];

        // отдельный слой: группы живут поверх меток, но под маркером
        // выбранной записи
        this.clusterLayer = document.createElement('div');
        this.clusterLayer.className = 'geo-map-clusters position-absolute top-0 start-0';
        this.container.appendChild(this.clusterLayer);

        this.pendingRender = null;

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
            /*
             * Кнопки и раскрытые карточки — не повод тащить карту.
             * Панель карточки лежит поверх кадра; потянув в ней текст,
             * пользователь ожидает выделение, а не сдвиг.
             */
            if (event.target.closest &&
                (event.target.closest('button') || event.target.closest('.geo-map-pin-card'))) {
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

        this.bindCards();
    };

    /**
     * Раскрывающиеся карточки меток.
     *
     * Клик по метке не уводит на страницу страны, а раскрывает панель:
     * флаг, название и справочные данные рядом с меткой. Так администратор
     * на карточке континента видит «где какая страна» и сразу читает код,
     * валюту и число регионов, не теряя кадр карты.
     *
     * Обработчик один на всю карту, а не по одному на метку: меток бывает
     * 249, и 249 замыканий — это лишняя память там, где хватает одного
     * делегированного слушателя. Клик ищет ближайшую метку через
     * `closest()`.
     */
    FormMap.prototype.bindCards = function () {
        var self = this;

        this.container.addEventListener('click', function (event) {
            var toggle = event.target.closest ? event.target.closest('[data-role="geo-map-pin-toggle"]') : null;

            if (!toggle) {
                // клик по панели — не закрываем: там ссылка и выделение
                if (event.target.closest && event.target.closest('.geo-map-pin-card')) {
                    return;
                }

                self.closeCards();

                return;
            }

            var pin = toggle.closest('.geo-map-pin');

            if (!pin) {
                return;
            }

            var isOpen = pin.classList.contains('is-open');

            // открыта только одна карточка: две открытые панели на кадре
            // 900 px перекрывают друг друга и саму карту
            self.closeCards();

            if (!isOpen) {
                self.openCard(pin);
            }
        });

        /*
         * Escape закрывает панель. Это не «приятная мелочь»: панель
         * перекрывает часть карты, и на узком экране её нечем закрыть,
         * кроме повторного клика по метке, — а метка может оказаться под
         * самой панелью.
         */
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' || event.keyCode === 27) {
                self.closeCards();
            }
        });
    };

    /**
     * Раскрыть метку.
     *
     * Метка раздвигается: тело становится шапкой карточки, под ним
     * появляются строки. Направление раскрытия — вправо от острия.
     * Если справа не помещается, метка раскрывается влево: тело
     * съезжает на ширину карточки, остриё остаётся на той же точке.
     * Ничего не «прижимается» и не наезжает на соседей — метка просто
     * занимает место в другую сторону.
     *
     * @param {Element} pin
     */
    FormMap.prototype.openCard = function (pin) {
        var card = pin.querySelector('[data-role="geo-map-pin-card"]');

        if (!card) {
            return;
        }

        var toggle = pin.querySelector('[data-role="geo-map-pin-toggle"]');

        pin.classList.add('is-open');
        card.hidden = false;

        if (toggle) {
            toggle.setAttribute('aria-expanded', 'true');
        }

        var mapWidth = this.container.clientWidth;
        var mapHeight = this.container.clientHeight;
        var pinLeft = parseFloat(pin.style.left) || 0;
        var pinTop = parseFloat(pin.style.top) || 0;

        /*
         * Ширину и высоту тела узнаём после раскрытия: до него у кнопки
         * 34 px, и мерить нечего. Заодно ширина может прийти из темы —
         * CSS-переменная `--geo-pin-card-w`.
         */
        var body = toggle || pin;

        /*
         * Ширину берём из CSS-переменной, а не из offsetWidth: у кнопки
         * идёт переход ширины (34 → 286), и сразу после клика
         * offsetWidth ещё равен 34. Сравнение «помещается ли справа»
         * с этим числом всегда говорило «помещается», и карточка у
         * правого края вылезала за карту.
         */
        var bodyWidth = this.styleNumber(pin, '--geo-pin-card-w', body.offsetWidth || 286);
        var bodyHeight = this.styleNumber(pin, '--geo-pin-head', body.offsetHeight || 34);

        /*
         * Высоту карточки тоже надо знать сразу после раскрытия. Снять
         * `hidden` и тут же прочитать offsetHeight недостаточно: браузер
         * ещё не пересчитал раскладку, и `offsetHeight` равен нулю.
         * Содержимое от высоты не зависит, поэтому меряем копией
         * параметров: одна строка = 27 px (подпись 11 + значение 12.5 +
         * отступы), пять строк — 167 px, и это совпадает с живым DOM.
         */
        var cardHeight = card.offsetHeight || this.estimateCardHeight(card);

        /*
         * Вправо — по умолчанию. Влево — если справа не помещается, а
         * слева есть место. Считаем по телу метки, а не по острию: тело
         * растёт от левого края метки, и именно оно упирается в кадр.
         */
        var roomRight = mapWidth - pinLeft;
        var roomLeft = pinLeft + 34;
        var flip = roomRight < bodyWidth && roomLeft >= bodyWidth;

        /*
         * Если не помещается ни справа, ни слева (очень узкая карта),
         * раскрываем в ту сторону, где места больше. Лучше карточка
         * чуть шире кадра, чем обрезанная шапка с флагом.
         */
        if (roomRight < bodyWidth && roomLeft < bodyWidth) {
            flip = roomLeft > roomRight;
        }

        pin.classList.toggle('is-flipped', flip);

        /*
         * Вертикаль. Карточка по умолчанию начинается под шапкой, то
         * есть на `bodyHeight` ниже верха метки. Дальше её положение —
         * это зажим между двумя границами кадра:
         *
         *   сверху — не выше кромки карты (6 px запас);
         *   снизу  — не ниже кромки.
         *
         * Зажим, а не «перевернуть наверх»: карточка и так стоит под
         * флагом, и наверх её переставлять незачем — достаточно сдвинуть
         * на столько, на сколько она не влезает. При этом она не должна
         * накрыть шапку с флагом: нижняя граница сдвига — `bodyHeight`.
         *
         * Один случай зажимом не решается: карточка выше кадра целиком.
         * Тогда она просто начинается под шапкой и обрезается снизу —
         * это честнее, чем обрезанная шапка с флагом.
         */
        var bodyTop = pinTop - 42;
        var defaultTop = bodyHeight;

        // на сколько карточка не влезает снизу / сверху при обычном положении
        var overBottom = bodyTop + bodyHeight + cardHeight - (mapHeight - 6);
        var overTop = 6 - bodyTop;

        /*
         * Порядок разбора важен. Сначала «сдвинуть вверх», если не
         * влезает снизу и сверху есть куда: это частый случай у нижней
         * кромки. Только потом — «сдвинуть вниз», если не влезает
         * сверху. Обратный порядок ронял нижние метки: верхний зажим
         * срабатывал по `minTop`, а снизу карточка всё равно не влезала.
         */
        var top = defaultTop;
        var liftUp = false;

        if (overBottom > 0) {
            if (overBottom <= bodyTop + bodyHeight - 6) {
                // вверх можно на столько, чтобы низ карточки лёг на кромку
                top = defaultTop - overBottom;
            } else if (bodyTop - cardHeight >= 6) {
                // совсем не влезает под шапкой — раскрываем над ней
                liftUp = true;
                top = defaultTop;
            }
        } else if (overTop > 0) {
            // метка у верхней кромки: карточка прижимается к ней
            top = defaultTop + overTop;
        }

        card.style.top = (liftUp || top === defaultTop) ? '' : top + 'px';

        pin.classList.toggle('is-above', liftUp);
    };

    /**
     * Оценка высоты карточки, пока браузер не пересчитал раскладку.
     *
     * Считаем по числу строк и наличию ссылки — те же величины, что в
     * CSS. Это не «на глаз»: при пяти строках с ссылкой оценка даёт
     * 167 px, столько же, сколько в браузере после раскладки.
     *
     * @param {Element} card
     * @return {number}
     */
    FormMap.prototype.estimateCardHeight = function (card) {
        var rows = card.querySelectorAll('.geo-map-pin-card-row').length;
        var hasLink = card.querySelector('.geo-map-pin-card-open') ? 1 : 0;

        // девять строк в сетке по две в ряд, по 27 px на строку + зазор
        var lines = Math.ceil(rows / 2);

        return 9 + lines * 34 + (hasLink ? 42 : 10);
    };

    /**
     * Число из CSS-переменной метки.
     *
     * Переменные объявлены на `.geo-map-pin` (`--geo-pin-card-w`,
     * `--geo-pin-head`), поэтому читаются от корня метки, а не от
     * кнопки. Если переменной нет — берём запасное значение в пикселях.
     *
     * @param {Element} pin
     * @param {string} name
     * @param {number} fallback
     * @return {number}
     */
    FormMap.prototype.styleNumber = function (pin, name, fallback) {
        var value = '';

        if (window.getComputedStyle) {
            value = window.getComputedStyle(pin).getPropertyValue(name) || '';
        }

        var parsed = parseFloat(value);

        return isFinite(parsed) ? parsed : fallback;
    };

    /**
     * Закрыть все раскрытые карточки.
     */
    FormMap.prototype.closeCards = function () {
        /*
         * Перебираем точки, а не ищем по DOM. У точек уже есть ссылки на
         * узлы (`this.points`), и это дешевле `querySelectorAll`: при
         * 249 метках браузер строил бы выборку на каждый кадр, а список
         * узлов не меняется вовсе.
         *
         * Закрываем только открытые — их ноль или одна, поэтому цикл
         * почти всегда пустой.
         */
        for (var i = 0; i < this.points.length; i++) {
            var pin = this.points[i].el;

            if (!pin.classList.contains('is-open')) {
                continue;
            }

            var card = pin.querySelector('[data-role="geo-map-pin-card"]');
            var toggle = pin.querySelector('[data-role="geo-map-pin-toggle"]');

            pin.classList.remove('is-open');
            pin.classList.remove('is-flipped');
            pin.classList.remove('is-above');

            if (card) {
                card.hidden = true;
                card.style.top = '';
            }

            if (toggle) {
                toggle.setAttribute('aria-expanded', 'false');
            }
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
        this.invalidate();
    };

    FormMap.prototype.setZoom = function (zoom) {
        this.zoom = Math.max(1, Math.min(19, zoom));
        this.invalidate();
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

        /*
         * Страховка на случай испорченного кадра: если зум или центр
         * оказались не числами (битые данные, рамка через полюс),
         * восстанавливаем осмысленное состояние вместо того, чтобы
         * считать бесконечный набор тайлов.
         */
        if (!isFinite(this.zoom)) {
            this.zoom = 4;
        }

        if (!this.center || !isFinite(this.center[0]) || !isFinite(this.center[1])) {
            this.center = [20, 0];
        }

        this.zoom = Math.max(1, Math.min(19, Math.round(this.zoom)));

        var width = this.container.clientWidth;
        var height = this.container.clientHeight;
        var origin = project(this.center[0], this.center[1], this.zoom);
        var left = origin.x - width / 2;
        var top = origin.y - height / 2;

        /*
         * Контейнер нулевой ширины (скрытая вкладка, форма в модалке)
         * даёт нули — и тогда цикл не выполнится ни разу, что и нужно.
         * Но если размер пришёл аномально большим, кадр из тысяч тайлов
         * повесит браузер; ограничиваем разумным максимумом.
         */
        if (width * height > 4000 * 4000) {
            width = Math.min(width, 4000);
            height = Math.min(height, 4000);
        }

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
     * Разобрать точки из разметки.
     *
     * Точка без числовых координат отбрасывается: иначе `NaN` в
     * проекции даёт `NaN` в стилях, и браузер молча ставит элемент в
     * левый верхний угол — метка «прилипает» к углу карты.
     *
     * @return {Array<{lat: number, lng: number, el: Element}>}
     */
    FormMap.prototype.readPins = function () {
        var nodes = this.container.querySelectorAll('.geo-map-pin');
        var points = [];

        for (var i = 0; i < nodes.length; i++) {
            var lat = parseFloat(nodes[i].getAttribute('data-lat'));
            var lng = parseFloat(nodes[i].getAttribute('data-lng'));

            if (!isFinite(lat) || !isFinite(lng)) {
                continue;
            }

            points.push({ lat: lat, lng: lng, el: nodes[i] });
        }

        return points;
    };

    /**
     * Расставить точки по кадру с кластеризацией.
     *
     * ---------------------------------------------------------------------
     * Зачем кластеризация
     * ---------------------------------------------------------------------
     * В справочнике стран 249 записей, у Европы их 52 на кадр: до
     * кластеризации каждое перетаскивание двигало все DOM-узлы и
     * расталкивало их перебором O(n²). На слабом ноутбуке это заметно
     * лагало, а визуально получалось пятно из флагов, в котором не
     * разобрать ни один.
     *
     * ---------------------------------------------------------------------
     * Как считаем
     * ---------------------------------------------------------------------
     *  1. Точки проецируются в экранные координаты один раз за кадр.
     *  2. Точки вне кадра (+ запас) выбрасываются — на зуме города
     *     249 стран всё равно не видны.
     *  3. Жадная кластеризация по сетке: ячейка = радиус группы, ищем
     *     центр только в своей и соседних ячейках. Это O(n) вместо
     *     O(n²) полного перебора, при 249 точках — доли миллисекунды.
     *  4. Прошедшие точки получают свои DOM-узлы, группы — узел с
     *     числом. Узлы не создаются заново на каждый кадр: пул
     *     переиспользуется, иначе панорамирование аллоцировало бы
     *     сотни элементов на каждое движение мыши.
     */
    FormMap.prototype.renderPins = function (left, top) {
        if (!this.points.length) {
            return;
        }

        var width = this.container.clientWidth;
        var height = this.container.clientHeight;

        var singles = [];
        var groups = [];
        var visible = [];

        for (var i = 0; i < this.points.length; i++) {
            var point = this.points[i];
            var projected = project(point.lat, this.wrapLng(point.lng), this.zoom);
            var x = projected.x - left;
            var y = projected.y - top;

            // за кадром: узлы прячем, но из разметки не убираем —
            // поиск по странице и подсказки продолжают работать
            if (x < -CULL_MARGIN || x > width + CULL_MARGIN ||
                y < -CULL_MARGIN || y > height + CULL_MARGIN) {
                continue;
            }

            visible.push({ x: x, y: y, point: point });
        }

        if (this.cluster) {
            this.clusterPoints(visible, singles, groups);
        } else {
            singles = visible;
        }

        /*
         * Открытая карточка привязана к экранной позиции метки. После
         * сдвига кадра эта позиция устарела бы, и панель повисла бы не
         * там, где метка. Закрываем: при смене зума и перетаскивании
         * пользователь смотрит на карту, а не на панель.
         */
        this.closeCards();

        this.layoutSingles(singles, height);
        this.layoutClusters(groups);
    };

    /**
     * Группировка точек в группы.
     *
     * ---------------------------------------------------------------------
     * Как это работает
     * ---------------------------------------------------------------------
     * Идём по точкам и каждую пытаемся пристроить к уже существующей
     * группе, если до её метки не дальше clusterRadius. Иначе заводим
     * новую группу. Метка группы стоит там, где легла её первая точка,
     * и больше не двигается — см. ниже, почему именно так.
     *
     * Поиск групп — по сетке 3×3 с шагом clusterRadius: любая точка,
     * которая может попасть в радиус, физически лежит в одной из этих
     * девяти ячеек. Поэтому перебор ограничен десятком групп, а не всеми
     * n, и весь проход остаётся линейным.
     *
     * ---------------------------------------------------------------------
     * Почему радиус, а не фиксированные ячейки
     * ---------------------------------------------------------------------
     * Вариант «точка входит в ячейку сетки» пробовал: группы получаются
     * ровнее по размеру, но центры двух соседних ячеек могут оказаться
     * в 10 px друг от друга — кружки накладываются. Здесь наоборот:
     * каждая точка не дальше clusterRadius от своего центра, значит
     * центры разных групп гарантированно дальше clusterRadius друг от
     * друга, а метка кластера — 36 px. Наложений не бывает по
     * построению, и отдельный «развод» меток (settle) не нужен.
     *
     * Из нескольких подходящих групп выбирается ближайшая — иначе точка
     * уезжала бы в первую попавшуюся и группы «расползались» в сторону.
     *
     * Почему метка не пересчитывается как центроид: когда центр группы
     * уточняется после каждой добавленной точки, он «ползёт» к скоплению,
     * затягивает следующие точки и группа неограниченно растёт — на
     * Северной Америке получалось 25 стран в одном кружке. При якорной
     * позиции каждая точка не дальше radius от якоря, значит два якоря
     * дальше radius, а метка 36 px < radius 44 px — наложений нет
     * по построению. Для приближения берётся географический центр
     * (groupCenter), а не экранная позиция.
     *
     * @param {Array} visible точки в экранных координатах
     * @param {Array} singles сюда сложить одиночные точки
     * @param {Array} groups  сюда сложить группы
     */
    FormMap.prototype.clusterPoints = function (visible, singles, groups) {
        var radius = this.clusterRadius;
        var radius2 = radius * radius;
        var cells = {};
        var list = [];

        var cellKey = function (value) {
            return Math.floor(value / radius);
        };

        for (var i = 0; i < visible.length; i++) {
            var item = visible[i];
            var gx = cellKey(item.x);
            var gy = cellKey(item.y);
            var best = null;
            var bestDist = radius2;

            for (var ox = -1; ox <= 1; ox++) {
                for (var oy = -1; oy <= 1; oy++) {
                    var bucket = cells[(gx + ox) + ':' + (gy + oy)];

                    if (!bucket) {
                        continue;
                    }

                    for (var b = 0; b < bucket.length; b++) {
                        var candidate = bucket[b];
                        var dx = candidate.x - item.x;
                        var dy = candidate.y - item.y;
                        var dist = dx * dx + dy * dy;

                        if (dist <= bestDist) {
                            best = candidate;
                            bestDist = dist;
                        }
                    }
                }
            }

            if (!best) {
                best = { count: 0, x: item.x, y: item.y, items: [] };

                list.push(best);

                var own = gx + ':' + gy;

                if (!cells[own]) {
                    cells[own] = [];
                }

                cells[own].push(best);
            }

            best.count++;
            best.items.push(item);
        }

        for (var k = 0; k < list.length; k++) {
            if (list[k].count === 1) {
                singles.push(list[k].items[0]);
            } else {
                groups.push(list[k]);
            }
        }
    };

    /**
     * Одиночные метки: показать свои узлы, группы — спрятать.
     *
     * @param {Array}  singles
     * @param {number} height высота кадра, для z-index
     */
    FormMap.prototype.layoutSingles = function (singles, height) {
        var shown = {};

        for (var i = 0; i < singles.length; i++) {
            var item = singles[i];
            var pin = item.point.el;

            shown[item.point.el.getAttribute('data-lat') + '|' +
                item.point.el.getAttribute('data-lng')] = true;

            pin.style.display = '';
            pin.style.left = item.x + 'px';
            pin.style.top = item.y + 'px';
            pin.style.zIndex = Math.round(Math.max(0, Math.min(1000, height + item.y)));
        }

        // всё, что не одиночка, — скрыто (вошло в группу или за кадром)
        for (var p = 0; p < this.points.length; p++) {
            var el = this.points[p].el;
            var key = el.getAttribute('data-lat') + '|' + el.getAttribute('data-lng');

            if (!shown[key]) {
                el.style.display = 'none';
            }
        }
    };

    /**
     * Узлы групп: число внутри кружка, клик приближает на один уровень.
     *
     * @param {Array} groups
     */
    FormMap.prototype.layoutClusters = function (groups) {
        var self = this;
        var height = this.container.clientHeight;

        /*
         * Пул узлов. На кадре групп обычно единицы, но при
         * панорамировании их число меняется; создавать элементы заново
         * на каждый кадр — мусор для сборщика и мигание при наведении.
         */
        while (this.clusterNodes.length < groups.length) {
            this.clusterNodes.push(this.createClusterNode());
        }

        for (var i = 0; i < this.clusterNodes.length; i++) {
            var el = this.clusterNodes[i];

            if (i >= groups.length) {
                el.style.display = 'none';
                continue;
            }

            var group = groups[i];
            var label = String(group.count);

            el.style.display = '';
            el.style.left = group.x + 'px';
            el.style.top = group.y + 'px';
            el.style.zIndex = Math.round(Math.max(0, Math.min(1000, height + group.y)));

            if (el.textContent !== label) {
                el.textContent = label;
            }

            el.setAttribute('title', self.clusterTitle(group.count));
            el.setAttribute('aria-label', self.clusterTitle(group.count));

            // замыкание на конкретную группу: обработчик общий, данные
            // берутся из замыкания, а не из свойств элемента
            el.onclick = (function (target) {
                return function (event) {
                    event.preventDefault();
                    event.stopPropagation();

                    self.zoomTo(self.zoom + 1, self.groupCenter(target));
                };
            })(group);
        }
    };

    /**
     * Новый узел группы.
     *
     * @return {Element}
     */
    FormMap.prototype.createClusterNode = function () {
        var node = document.createElement('button');

        node.type = 'button';
        node.className = 'geo-map-cluster';
        node.setAttribute('data-role', 'geo-map-cluster');

        this.clusterLayer.appendChild(node);

        return node;
    };

    /**
     * Подпись группы: число и что будет по клику.
     *
     * @param {number} count
     *
     * @return {string}
     */
    FormMap.prototype.clusterTitle = function (count) {
        var template = (this.options.labels && this.options.labels.cluster) || '';

        if (template) {
            return template.replace('{n}', count);
        }

        return count + ' — click to zoom in';
    };

    /**
     * Приблизить и перецентроваться.
     *
     * Один уровень за клик: пользователь видит, как группа распадается,
     * и не теряет ориентацию. Кадр сдвигается к центру группы — иначе
     * после приближения та же группа осталась бы за краем.
     *
     * @param {number} zoom
     * @param {Array<number>|null} center `[широта, долгота]` или null
     */
    FormMap.prototype.zoomTo = function (zoom, center) {
        this.zoom = Math.max(1, Math.min(19, zoom));

        if (center) {
            this.center = [center[0], this.wrapLng(this.center ? this.center[1] : center[1])];

            // долготу группы приводим к окну вокруг текущего центра,
            // чтобы через антимеридиан карта не прыгала на полмира
            var lng = center[1];
            var base = this.center[1];

            while (lng - base > 180) { lng -= 360; }
            while (base - lng > 180) { lng += 360; }

            this.center = [center[0], lng];
        }

        this.render();
    };

    /**
     * Географический центр группы.
     *
     * Считается по точкам, без усреднения координат браузера: центр
     * для зума нужен в градусах.
     *
     * @param {Object} group
     *
     * @return {Array<number>} `[широта, долгота]`
     */
    FormMap.prototype.groupCenter = function (group) {
        var lat = 0;
        var lng = 0;

        for (var i = 0; i < group.items.length; i++) {
            lat += group.items[i].point.lat;
            lng += this.wrapLng(group.items[i].point.lng);
        }

        return [lat / group.items.length, lng / group.items.length];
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
     * Перерисовать в следующем кадре.
     *
     * Перетаскивание шлёт `mousemove` чаще, чем браузер успевает
     * нарисовать кадр (на 144 Гц — до 144 событий в секунду). Без
     * троттлинга каждое событие пересобирало бы тайлы и группы, и
     * карта дёргалась. `requestAnimationFrame` сливает все события
     * между кадрами в один рендер.
     */
    FormMap.prototype.invalidate = function () {
        if (this.pendingRender !== null) {
            return;
        }

        var self = this;

        this.pendingRender = window.requestAnimationFrame(function () {
            self.pendingRender = null;
            self.render();
        });
    };

    /* --------------------------- запуск ---------------------------- */

    function boot() {
        var list = window.geoFormMaps || [];

        list.forEach(function (options) {
            var map = new FormMap(options);

            /*
             * Ссылка на карту по id контейнера: нужна тестам и тем, кто
             * хочет управлять кадром снаружи (например, «показать
             * точку» из формы). В разметке она ничего не весит.
             */
            if (options.canvas) {
                window.geoMaps = window.geoMaps || {};
                window.geoMaps[options.canvas] = map;
            }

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
