<?php

/*
 * This file is part of the kilyakus/vyiiw-module-geo project.
 *
 * (c) Kilyakus <https://github.com/Kilyakus>
 *
 * For the full copyright and license information, please view
 * the LICENSE.md file that was distributed with this source code.
 */

namespace vyiiw\geo\Widget;

use yii\web\AssetBundle;

/**
 * Ресурсы виджета: один CSS и один JS модуля, без сторонних библиотек.
 *
 * Для сравнения: старый виджет каталога подключал Leaflet и jQuery-UI
 * Select2 с CDN, то есть требовал интернет у посетителя, загружал
 * ~400 КБ и падал, если CDN недоступен. Здесь — два своих файла,
 * карта рисуется вручную тайлами.
 */
class GeoAsset extends AssetBundle
{
    /**
     * {@inheritdoc}
     */
    public $sourcePath = __DIR__ . '/../resources/assets';

    /**
     * {@inheritdoc}
     */
    public $css = [
        'css/geo.css',
    ];

    /**
     * {@inheritdoc}
     */
    public $js = [
        'js/geo-address-input.js',
    ];

    /**
     * {@inheritdoc}
     */
    public $depends = [];
}
