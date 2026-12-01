<?php

/*
 * Общий каркас админских страниц модуля.
 *
 * Аналог `shared/admin_layout.php` у модуля user: шаблоны вызывают
 *
 *     $this->beginContent('@vyiiw/geo/resources/views/shared/_admin_layout');
 *     ... содержимое ...
 *     $this->endContent();
 *
 * и получают карточку Bootstrap 5 с заголовком, вкладками и местом под
 * содержимое. Никакого своего <!DOCTYPE html>, <head> и <body> здесь нет:
 * страницу целиком рисует шаблон приложения (base.php / main.php).
 *
 * Заголовок берётся из `$this->title`, вкладки — из shared/_menu.php.
 *
 * @var yii\web\View $this
 * @var string $content
 */

use yii\helpers\Html;

?>

<div class="card">
    <div class="card-header">
        <h3 class="m-0"><?= Html::encode($this->title) ?></h3>
    </div>
    <div class="card-body">
        <?= $this->render('@vyiiw/geo/resources/views/shared/_menu') ?>

        <?= $this->render('@vyiiw/geo/resources/views/shared/_flash') ?>

        <?= $content ?>
    </div>
</div>
