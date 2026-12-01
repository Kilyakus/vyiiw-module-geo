<?php

/*
 * Шаблон админской страницы модуля.
 *
 * Работает без зависимости от конкретной темы админки: если приложение
 * передало своё содержимое через `$this->blocks` — используется оно.
 *
 * @var yii\web\View $this
 * @var string $content
 */

use yii\helpers\Html;

$module = Yii::$app->getModule('geo');
$flashes = Yii::$app->session->getAllFlashes();

$this->registerCss(<<<'CSS'
.geo-admin { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif; color: #1f2937; }
.geo-admin a { color: #2563eb; text-decoration: none; }
.geo-admin a:hover { text-decoration: underline; }
.geo-admin__head { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; margin: 0 0 18px; }
.geo-admin__title { margin: 0; font-size: 22px; font-weight: 650; }
.geo-admin__nav { display: flex; flex-wrap: wrap; gap: 4px; margin: 0 0 18px; padding: 4px; background: #f3f4f6; border-radius: 10px; }
.geo-admin__nav a { padding: 7px 13px; font-size: 14px; color: #374151; border-radius: 7px; }
.geo-admin__nav a.is-active { background: #fff; color: #111827; box-shadow: 0 1px 3px rgba(15,23,42,.12); }
.geo-admin__card { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 18px; }
.geo-flash { padding: 10px 14px; margin: 0 0 14px; border-radius: 9px; font-size: 14px; }
.geo-flash--success { background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; }
.geo-flash--error { background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; }
.geo-table { width: 100%; border-collapse: collapse; font-size: 14px; }
.geo-table th, .geo-table td { padding: 9px 10px; text-align: left; border-bottom: 1px solid #eef0f3; }
.geo-table th { font-size: 12px; font-weight: 600; text-transform: uppercase; letter-spacing: .03em; color: #6b7280; }
.geo-table tbody tr:hover { background: #fafbfc; }
.geo-form-row { margin: 0 0 14px; }
.geo-form-row > label { display: block; margin: 0 0 5px; font-size: 13px; font-weight: 600; }
.geo-form-row input[type=text], .geo-form-row input[type=number], .geo-form-row select, .geo-form-row textarea {
    width: 100%; max-width: 460px; padding: 9px 11px; font-size: 14px;
    border: 1px solid #d7dbe0; border-radius: 8px; outline: none;
}
.geo-form-row input:focus, .geo-form-row select:focus, .geo-form-row textarea:focus { border-color: #2563eb; box-shadow: 0 0 0 3px rgba(37,99,235,.15); }
.geo-form-actions { display: flex; gap: 8px; margin-top: 18px; }
.geo-btn { display: inline-flex; align-items: center; padding: 9px 15px; font-size: 14px; border-radius: 8px; border: 1px solid #d7dbe0; background: #f6f7f9; color: #1f2937; cursor: pointer; }
.geo-btn:hover { background: #eef0f3; text-decoration: none; }
.geo-btn--primary { background: #2563eb; border-color: #2563eb; color: #fff; }
.geo-btn--primary:hover { background: #1d4fd7; }
.geo-btn--danger { color: #b91c1c; }
CSS
);
?>
<?php
$links = [
    'countries' => ['admin/geo/countries', Yii::t('geo', 'Countries')],
    'regions' => ['admin/geo/regions', Yii::t('geo', 'Regions')],
    'cities' => ['admin/geo/cities', Yii::t('geo', 'Cities')],
    'streets' => ['admin/geo/streets', Yii::t('geo', 'Streets')],
    'houses' => ['admin/geo/houses', Yii::t('geo', 'Houses')],
    'import' => ['admin/geo/import', Yii::t('geo', 'Import')],
    'lookup' => ['admin/geo/lookup', Yii::t('geo', 'Lookup')],
];
?>
<?php $this->beginPage() ?>
<!DOCTYPE html>
<html lang="<?= Yii::$app->language ?>">
<head>
    <meta charset="<?= Yii::$app->charset ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= Html::encode($this->title !== null ? $this->title : Yii::t('geo', 'Geography')) ?></title>
    <?= Html::csrfMetaTags() ?>
    <?php $this->head() ?>
</head>
<?php $this->beginBody() ?>
<body>
<div class="geo-admin" style="max-width:1100px;margin:0 auto;padding:24px 18px">
    <nav class="geo-admin__nav">
        <?php foreach ($links as $key => $link): ?>
            <?php
            $current = trim((string) Yii::$app->request->getPathInfo(), '/');
            $active = strpos($current, 'admin/geo/' . $key) === 0;
            ?>
            <a href="<?= Html::encode(\yii\helpers\Url::to([$link[0]])) ?>" class="<?= $active ? 'is-active' : '' ?>">
                <?= Html::encode($link[1]) ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <?php foreach ($flashes as $type => $messages): ?>
        <?php foreach ((array) $messages as $message): ?>
            <div class="geo-flash geo-flash--<?= $type === 'error' ? 'error' : 'success' ?>"><?= Html::encode($message) ?></div>
        <?php endforeach; ?>
    <?php endforeach; ?>

    <?= $content ?>
</div>
<?php $this->endBody() ?>
</body>
</html>
<?php $this->endPage() ?>
