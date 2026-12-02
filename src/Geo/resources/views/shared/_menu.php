<?php

/*
 * Навигация админской зоны модуля географии.
 *
 * Аналог shared/_menu.php у модуля user: Nav с nav-tabs, активный пункт
 * подсвечивается через 'active'.
 *
 * Контроллер берётся из контекста рендера, а не из $this->context->id:
 * внутри beginContent() контекст может быть родительским шаблоном,
 * поэтому надёжнее спросить у Yii::$app->controller.
 *
 * @var yii\web\View $this
 */

use vyiiw\geo\Helper\GeoUrl;
use yii\bootstrap5\Nav;

$controller = Yii::$app->controller;

// id админских контроллеров модуля выглядит как 'admin/region',
// а в меню нужен короткий 'region'
$current = $controller !== null ? (string) $controller->id : '';
$current = preg_replace('#^admin/#', '', $current);

// id контроллера у нас — 'country', 'region', ... (класс в Controller\admin)
$items = [
    [
        'label' => Yii::t('geo', 'Continents'),
        'url' => GeoUrl::to(['continent/index']),
        'active' => $current === 'continent',
    ],
    [
        'label' => Yii::t('geo', 'Countries'),
        'url' => GeoUrl::to(['country/index']),
        'active' => $current === 'country',
    ],
    [
        'label' => Yii::t('geo', 'Regions'),
        'url' => GeoUrl::to(['region/index']),
        'active' => $current === 'region',
    ],
    [
        'label' => Yii::t('geo', 'Cities'),
        'url' => GeoUrl::to(['city/index']),
        'active' => $current === 'city',
    ],
    [
        'label' => Yii::t('geo', 'Streets'),
        'url' => GeoUrl::to(['street/index']),
        'active' => $current === 'street',
    ],
    [
        'label' => Yii::t('geo', 'Houses'),
        'url' => GeoUrl::to(['house/index']),
        'active' => $current === 'house',
    ],
    // Было две страницы — «Import» и «Lookup». Теперь одна: ввод адреса
    // ищет по базе, лупа дотягивает OpenStreetMap, сохранить можно там же.
    // Старый маршрут /admin/geo/import оставлен как алиас (см. ImportController).
    [
        'label' => Yii::t('geo', 'Lookup'),
        'url' => GeoUrl::to(['lookup/index']),
        'active' => $current === 'lookup' || $current === 'import',
    ],
];

// «Создать» — выпадающим пунктом, как у user: не занимает место в строке
if ($current !== 'import' && $current !== 'lookup') {
    $items[] = [
        'label' => Yii::t('geo', 'Create'),
        'items' => [
            ['label' => Yii::t('geo', 'New country'), 'url' => GeoUrl::to(['country/create'])],
            ['label' => Yii::t('geo', 'New region'), 'url' => GeoUrl::to(['region/create'])],
            ['label' => Yii::t('geo', 'New city'), 'url' => GeoUrl::to(['city/create'])],
            ['label' => Yii::t('geo', 'New street'), 'url' => GeoUrl::to(['street/create'])],
            ['label' => Yii::t('geo', 'New house'), 'url' => GeoUrl::to(['house/create'])],
        ],
    ];
}
?>

<?= Nav::widget([
    'options' => ['class' => 'nav-tabs', 'style' => 'margin-bottom: 15px'],
    'items' => $items,
]) ?>
