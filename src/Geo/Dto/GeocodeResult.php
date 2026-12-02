<?php

/*
 * This file is part of the kilyakus/vyiiw-module-geo project.
 *
 * (c) Kilyakus <https://github.com/Kilyakus>
 *
 * For the full copyright and license information, please view
 * the LICENSE.md file that was distributed with this source code.
 */

namespace vyiiw\geo\Dto;

/**
 * Разобранный адрес от геокодера.
 *
 * Плоская структура без вложенных массивов: в оригинале результат был
 * массивом `address_components` с ключами `translations`, `types`,
 * `long_name`, `short_name`, и каждый потребитель лез в него по-своему —
 * отсюда `$part['translations']['ru'] ? ... : (...)` в каждом методе.
 *
 * @property string|null $countryCode ISO alpha-2
 * @property string|null $country
 * @property string|null $region
 * @property string|null $city
 * @property string|null $district    район города
 * @property string|null $street
 * @property string|null $house
 * @property string|null $postalCode
 * @property float|null  $latitude
 * @property float|null  $longitude
 * @property string|null $displayName строка адреса как её вернул сервис
 * @property array       $raw         исходный ответ — для отладки и импорта
 */
final class GeocodeResult
{
    /** @var string|null */
    public $countryCode;
    /** @var string|null */
    public $country;
    /** @var string|null */
    public $region;
    /** @var string|null */
    public $city;
    /** @var string|null */
    public $district;
    /** @var string|null */
    public $street;
    /** @var string|null */
    public $house;
    /** @var string|null */
    public $postalCode;
    /** @var float|null */
    public $latitude;
    /** @var float|null */
    public $longitude;
    /** @var string|null */
    public $displayName;

    /**
     * Границы объекта: `[южная широта, западная долгота, северная, восточная]`.
     *
     * Nominatim отдаёт их в `boundingbox` строковым массивом на каждый
     * ответ. Нужны, чтобы карта в форме показала объект целиком: маркер
     * в центре Африки не рассказывает, где её края.
     *
     * @var array{0: float, 1: float, 2: float, 3: float}|null
     */
    public $boundingBox;
    /**
     * Названия объекта на других языках: `['ru' => 'Екатеринбург', 'en' => 'Yekaterinburg']`.
     *
     * Старый модуль доставал их из XML-выгрузки OSM по каждому объекту
     * (`Handle::xml2array()` + теги `name:ru`, `name:en`). Это лишний
     * запрос на каждый уровень адреса — здесь они приходят в том же
     * ответе через `namedetails=1`.
     *
     * @var array<string, string>
     */
    public $translations = [];

    /**
     * Синонимы названия: `[синоним => язык|null]`.
     *
     * Заполняется из `namedetails` OSM: `alt_name`, `old_name`,
     * `official_name`, `int_name`, `name:*`. Основное название записи
     * сюда не попадает.
     *
     * @var array<string, string|null>
     */
    public $aliases = [];

    /** @var array */
    public $raw = [];

    /**
     * Собрать из массива (например, разобранного ответа Nominatim).
     *
     * @param array $data
     *
     * @return self
     */
    public static function fromArray(array $data)
    {
        $result = new self();

        foreach ([
            'countryCode', 'country', 'region', 'city', 'district',
            'street', 'house', 'postalCode', 'displayName',
        ] as $property) {
            if (isset($data[$property]) && $data[$property] !== '') {
                $result->{$property} = (string) $data[$property];
            }
        }

        if (isset($data['latitude']) && $data['latitude'] !== '') {
            $result->latitude = (float) $data['latitude'];
        }

        if (isset($data['longitude']) && $data['longitude'] !== '') {
            $result->longitude = (float) $data['longitude'];
        }

        if (isset($data['boundingBox']) && is_array($data['boundingBox']) && count($data['boundingBox']) === 4) {
            $result->boundingBox = array_map('floatval', array_values($data['boundingBox']));
        }

        if (isset($data['aliases']) && is_array($data['aliases'])) {
            foreach ($data['aliases'] as $alias => $language) {
                if ($alias !== '') {
                    $result->aliases[(string) $alias] = $language !== null ? (string) $language : null;
                }
            }
        }

        if (isset($data['translations']) && is_array($data['translations'])) {
            foreach ($data['translations'] as $language => $value) {
                if ($value !== null && $value !== '') {
                    $result->translations[(string) $language] = (string) $value;
                }
            }
        }

        $result->raw = isset($data['raw']) && is_array($data['raw']) ? $data['raw'] : $data;

        return $result;
    }

    /**
     * Есть ли хоть какая-то привязка к местности.
     *
     * @return bool
     */
    public function isResolvable()
    {
        return $this->countryCode !== null
            || $this->country !== null
            || ($this->latitude !== null && $this->longitude !== null);
    }

    /**
     * Строка адреса для показа.
     *
     * @return string
     */
    public function toDisplayString()
    {
        if ($this->displayName !== null) {
            return $this->displayName;
        }

        return implode(', ', array_filter([
            $this->country,
            $this->region,
            $this->city,
            $this->district,
            $this->street,
            $this->house,
        ], static function ($value) {
            return $value !== null && $value !== '';
        }));
    }

    /**
     * Привести к массиву — для JSON-ответов API.
     *
     * @return array
     */
    public function toArray()
    {
        return [
            'countryCode' => $this->countryCode,
            'country' => $this->country,
            'region' => $this->region,
            'city' => $this->city,
            'district' => $this->district,
            'street' => $this->street,
            'house' => $this->house,
            'postalCode' => $this->postalCode,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'displayName' => $this->toDisplayString(),
        ];
    }
}
