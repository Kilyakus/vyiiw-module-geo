<?php

/*
 * Запасной шаблон админской зоны модуля.
 *
 * Используется, только если в конфиге не задан Module::$adminLayout.
 * В проекте VYiiW CMS туда подставляется шаблон панели
 * (@vendor/kilyakus/vyiiw/views/layouts/base.php), и этот файл не нужен.
 *
 * Что здесь важно:
 *   • это ПОЛНОЦЕННЫЙ документ (beginPage/head/beginBody) — так требует
 *     механизм $this->layout в Yii;
 *   • оформление — Bootstrap 5 из ассетов Yii, а не самодельный CSS:
 *     поэтому страница выглядит одинаково и внутри CMS, и отдельно;
 *   • карточку с заголовком и вкладками рисует не этот файл, а
 *     shared/_admin_layout.php, который шаблоны подключают через
 *     beginContent(). Здесь — только оболочка.
 *
 * Переопределить рамку можно в конфиге:
 *
 *     'geo' => [
 *         'class' => \vyiiw\geo\Module::class,
 *         'adminLayout' => '@app/views/layouts/admin.php',
 *     ],
 *
 * @var yii\web\View $this
 * @var string $content
 */

use yii\bootstrap5\BootstrapAsset;
use yii\helpers\Html;

BootstrapAsset::register($this);
?>

<?php $this->beginPage() ?>
<!DOCTYPE html>
<html lang="<?= Yii::$app->language ?>">
<head>
    <meta charset="<?= Yii::$app->charset ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?= Html::csrfMetaTags() ?>
    <title><?= Html::encode($this->title !== null ? $this->title : Yii::t('geo', 'Geography')) ?></title>
    <?php $this->head() ?>
</head>
<?php $this->beginBody() ?>
<body class="bg-body-tertiary">
<div class="container-fluid py-4">
    <?= $content ?>
</div>
<?php $this->endBody() ?>
</body>
</html>
<?php $this->endPage() ?>
