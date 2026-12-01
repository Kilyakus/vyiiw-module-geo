<?php

/*
 * Сообщения-вспышки модуля.
 *
 * Аналог `shared/_alert.php` у user. Раньше гео рисовал свои
 * `.geo-flash` с инлайновыми стилями; теперь — обычные alert'ы Bootstrap 5,
 * поэтому они выглядят как сообщения в остальной админке.
 *
 * @var yii\web\View $this
 */

use yii\bootstrap5\Alert;
use yii\helpers\Html;

// соответствие ключей сессии классам Bootstrap (как в base.php админки)
$types = [
    'error' => 'danger',
    'danger' => 'danger',
    'success' => 'success',
    'info' => 'info',
    'warning' => 'warning',
];

foreach (Yii::$app->session->getAllFlashes() as $key => $messages) {
    $class = isset($types[$key]) ? $types[$key] : 'secondary';

    foreach ((array) $messages as $message) {
        if ($message === null || $message === '') {
            continue;
        }

        echo Alert::widget([
            'options' => ['class' => 'alert-' . $class],
            'body' => $message,
            'closeButton' => ['label' => Html::tag('span', '&times;', ['aria-hidden' => 'true'])],
        ]);
    }
}
