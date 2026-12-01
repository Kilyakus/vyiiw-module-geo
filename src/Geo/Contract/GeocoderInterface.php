<?php

/*
 * This file is part of the kilyakus/vyiiw-module-geo project.
 *
 * (c) Kilyakus <https://github.com/Kilyakus>
 *
 * For the full copyright and license information, please view
 * the LICENSE.md file that was distributed with this source code.
 */

namespace vyiiw\geo\Contract;

use vyiiw\geo\Dto\GeocodeResult;

/**
 * Геокодер: превращает строку адреса в структуру и наоборот.
 *
 * Единственное место в модуле, которое ходит во внешний мир. Всё остальное
 * (контроллеры, виджеты, автодополнение) работает с этим интерфейсом и
 * локальной БД.
 *
 * Реализация по умолчанию — [[\vyiiw\geo\Service\Geocoder\NominatimGeocoder]].
 * Приложение может подставить свою (Яндекс, Google, локальные данные),
 * зарегистрировав её в контейнере до бутстрапа модуля.
 */
interface GeocoderInterface
{
    /**
     * Доступен ли сервис вообще (включён в конфиге).
     *
     * @return bool
     */
    public function isEnabled();

    /**
     * Прямое геокодирование: строка → список совпадений.
     *
     * Метод никогда не бросает исключений наружу: при сетевой ошибке
     * возвращает пустой массив и пишет предупреждение в лог. Вызывающий
     * код обязан работать с пустым результатом.
     *
     * @param string $query   «Екатеринбург, Ленина 1» или «56.8389, 60.6057»
     * @param array  $options дополнительные параметры: limit, country, language
     *
     * @return GeocodeResult[]
     */
    public function geocode($query, array $options = []);

    /**
     * Обратное геокодирование: координаты → ближайший адрес.
     *
     * @param float $latitude
     * @param float $longitude
     * @param array $options
     *
     * @return GeocodeResult|null
     */
    public function reverse($latitude, $longitude, array $options = []);
}
