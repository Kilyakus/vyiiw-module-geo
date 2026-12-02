"""
Сборка SVG-иконок континентов из настоящих границ.

Источник — Natural Earth 1:110m admin_0_countries (public domain).
Континент = объединение стран с этим CONTINENT, упрощение Дугласа-Пекера,
проецирование и запись SVG path.

Меркатор здесь не подходит: Антарктида в нём раздувается до бесконечности.
Проецируем равнопромежуточно (x = λ, y = φ) — для иконки это верно: форма
узнаваема, полярные искажения не бросаются в глаза.

Запуск:
    curl -o ne_110m_admin_0_countries.geojson \
      https://raw.githubusercontent.com/nvkelso/natural-earth-vector/master/geojson/ne_110m_admin_0_countries.geojson
    python3 build_continent_icons.py
"""

import json
import math
import os

from shapely.geometry import shape, box
from shapely.ops import unary_union

HERE = os.path.dirname(os.path.abspath(__file__))

# Natural Earth 1:110m: скачать один раз, положить рядом или указать путь
SOURCE = os.environ.get('NE_COUNTRIES', os.path.join(HERE, 'ne_110m_admin_0_countries.geojson'))
OUT_DIR = os.path.join(HERE, '..', 'src', 'Geo', 'resources', 'continents')

# код → (имя в Natural Earth, окно кадра в градусах: lon0, lat0, lon1, lat1)
#
# Окна подобраны так, чтобы материк занимал почти весь квадрат, но в кадр
# не попадали чужие куски. У Африки отрезана Аравия, у Азии — вся западная
# Европа, у Северной Америки — Гавайи (они тянут кадр на 60° западнее).
# В Natural Earth Россия отнесена к Европе (так принято в ООН). Для
# иконки это неверно: Европа превращается в полосу через весь материк
# до Камчатки, а Азия остаётся с обрезанным севером. Поэтому Россия —
# в Азии, а из Европы исключена.
EXCLUDE = {
    'Europe': {'Russia'},
}

INCLUDE = {
    'Asia': {'Russia'},
}

CONTINENTS = {
    'EU': ('Europe',        (-25.0, 33.0, 45.0, 72.0)),
    'AS': ('Asia',          (25.0, -11.0, 180.0, 78.0)),
    'AF': ('Africa',        (-20.0, -36.0, 52.0, 38.0)),
    # без Алеутских островов: они тянут кадр на 180° и материк съезжает
    # вправо, теряя половину высоты
    'NA': ('North America', (-142.0, 6.0, -50.0, 84.0)),
    'SA': ('South America', (-83.0, -56.0, -33.0, 13.0)),
    'OC': ('Oceania',       (110.0, -48.0, 180.0, 0.0)),
    'AN': ('Antarctica',    (-180.0, -90.0, 180.0, -60.0)),
}

SIZE = 48.0        # стороны квадрата viewBox
MARGIN = 2.0       # отступ от края


def load(continent_name, window):
    """Геометрия континента: объединение всех его стран.

    Страна участвует целиком, но её зарубежные территории — нет: у
    Франции в наборе есть Французская Гвиана, у Норвегии — Шпицберген,
    у США — Гавайи. Такие куски лежат вне окна континента, и без
    фильтра они растягивают кадр: Европа съезжала в угол, потому что
    кадр считался от Гвианы до Урала.
    """

    with open(SOURCE, encoding='utf-8') as f:
        data = json.load(f)

    parts = []

    excluded = EXCLUDE.get(continent_name, set())
    included = INCLUDE.get(continent_name, set())

    lon0, lat0, lon1, lat1 = window

    for feature in data['features']:
        properties = feature['properties']
        admin = properties.get('ADMIN')

        if properties.get('CONTINENT') != continent_name and admin not in included:
            continue

        if admin in excluded:
            continue

        geometry = shape(feature['geometry'])

        if not geometry.is_valid:
            geometry = geometry.buffer(0)

        for part in getattr(geometry, 'geoms', [geometry]):
            if part.geom_type != 'Polygon' or part.is_empty:
                continue

            # точка внутри полигона: у Французской Гвианы она в Южной
            # Америке, у материковой Франции — в Европе
            point = part.representative_point()

            if not (lon0 <= point.x <= lon1 and lat0 <= point.y <= lat1):
                continue

            parts.append(part)

    if not parts:
        raise SystemExit('нет геометрии для ' + continent_name)

    parts.sort(key=lambda p: p.area, reverse=True)

    # Измельчённые острова не только не видны в иконке 48 px — они
    # растягивают кадр. Азорские острова отодвигали Европу от центра на
    # треть квадрата. Оставляем то, что больше 0.3% главного материка.
    biggest = parts[0].area

    parts = [p for p in parts if p.area >= biggest * 0.003]

    return unary_union(parts)


def project(lon, lat):
    """Равнопромежуточная проекция: x = λ, y = φ.

    Антарктида в ней — горизонтальная полоса. Это не ошибка: материк и
    есть кольцо вокруг полюса, а его полигоны в Natural Earth не замкнуты
    по 180-му меридиану. Полярная проекция рвёт их и заливает весь кадр.
    """

    return lon, lat


def to_path(geometry, window):
    """SVG path по геометрии континента, вписанной в квадрат."""

    lon0, lat0, lon1, lat1 = window

    # Упрощение. Иконка — 48 px: шаг между точками контура меньше
    # ~0.15 px не виден, но стоит байтов. Допуск берём от размера
    # континента, а не от константы: у Африки это 74°, у Антарктиды
    # 360° — одна константа сделала бы Антарктиду грязной, а Европу
    # гладкой.
    tolerance = max(lon1 - lon0, lat1 - lat0) / 420.0

    geometry = geometry.simplify(tolerance, preserve_topology=True)

    if geometry.is_empty:
        raise SystemExit('геометрия пуста: ' + str(window))

    # Кадр — по самой геометрии, а не по окну: окно лишь говорит, где
    # континент лежит. Обрезка по окну резала контуры прямыми краями —
    # у Европы срез шёл по 45° в.д., у Азии по 147°.
    gx0, gy0, gx1, gy1 = geometry.bounds

    x0, y0 = project(gx0, gy1)   # левый верхний
    x1, y1 = project(gx1, gy0)   # правый нижний

    width = x1 - x0
    height = y1 - y0

    scale = (SIZE - 2 * MARGIN) / max(width, height)

    # центрируем: свободное место делим поровну
    dx = MARGIN + ((SIZE - 2 * MARGIN) - width * scale) / 2
    dy = MARGIN + ((SIZE - 2 * MARGIN) - height * scale) / 2

    def move(lon, lat):
        x, y = project(lon, lat)

        return (dx + (x - x0) * scale, dy + (y - y0) * scale)

    polygons = list(getattr(geometry, 'geoms', [geometry]))
    polygons = [p for p in polygons if p.geom_type == 'Polygon']

    # мелкие острова в иконке 48 px — грязь: оставляем то, что видно
    polygons.sort(key=lambda p: p.area, reverse=True)

    if polygons:
        biggest = polygons[0].area
        polygons = [p for p in polygons if p.area >= biggest * 0.004]

    commands = []

    for polygon in polygons:
        for ring in [polygon.exterior] + list(polygon.interiors):
            points = list(ring.coords)

            if len(points) < 3:
                continue

            simplified = []

            for lon, lat in points:
                px, py = move(lon, lat)
                px = round(px, 2)
                py = round(py, 2)

                if simplified and simplified[-1] == (px, py):
                    continue

                simplified.append((px, py))

            if len(simplified) < 3:
                continue

            # замыкаем: последняя точка равна первой
            if simplified[0] != simplified[-1]:
                simplified.append(simplified[0])

            commands.append('M' + ' '.join('%g,%g' % p for p in simplified) + 'Z')

    return ''.join(commands)


def build_mark(continent_name):
    """Иконка-знак: картографический крест южного полюса."""

    svg = (
        '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48" '
        'width="48" height="48" role="img" aria-label="{label}">'
        '<path d="{path}" fill="currentColor"/>'
        '</svg>'
    ).format(label=continent_name, path=ANTARCTICA_MARK)

    target = os.path.join(OUT_DIR, 'AN.svg')

    with open(target, 'w', encoding='utf-8') as f:
        f.write(svg + '\n')

    return len(svg)


def build(code, continent_name, window):
    geometry = load(continent_name, window)

    path = to_path(geometry, window)

    svg = (
        '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {size} {size}" '
        'width="48" height="48" role="img" aria-label="{label}">'
        '<path d="{path}" fill="currentColor" fill-rule="evenodd" '
        'stroke="currentColor" stroke-width="0.6" stroke-linejoin="round"/>'
        '</svg>'
    ).format(size=int(SIZE), label=continent_name, path=path)

    os.makedirs(OUT_DIR, exist_ok=True)

    target = os.path.join(OUT_DIR, code + '.svg')

    with open(target, 'w', encoding='utf-8') as f:
        f.write(svg + '\n')

    return len(svg)


# Антарктида картой не читается: в Natural Earth её полигоны не замкнуты
# по 180-му меридиану, и любая проекция даёт либо полосу в два пикселя,
# либо заливку всего кадра. Картографический знак Антарктиды — латинский
# крест (южный полюс), и он узнаётся мгновенно в любом размере.
ANTARCTICA_MARK = (
    'M24,7 L27,7 L27,21 L41,21 L41,24 L27,24 L27,38 L24,38 L24,24 L10,24 '
    'L10,21 L24,21 Z'
)


if __name__ == '__main__':
    total = 0

    for code, (name, window) in CONTINENTS.items():
        if code == 'AN':
            size = build_mark(name)
        else:
            size = build(code, name, window)
        total += size
        print('%-3s %-14s %6d байт' % (code, name, size))

    print('всего: %d байт' % total)
