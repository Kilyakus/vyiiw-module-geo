<?php

/*
 * This file is part of the kilyakus/vyiiw-module-geo project.
 *
 * (c) Kilyakus <https://github.com/Kilyakus>
 *
 * For the full copyright and license information, please view
 * the LICENSE.md file that was distributed with this source code.
 */

namespace vyiiw\geo\Helper;

/**
 * SVG-иконки континентов.
 *
 * Полный аналог [[Flag]] для материков: `resources/continents/{code}.svg`,
 * имя файла — код из [[\vyiiw\geo\Data\Continents]] в нижнем регистре.
 * Отдельной колонки в базе не нужно: иконка всегда определяется по коду.
 *
 * Материков семь, файлы по 0.2–6 КБ, поэтому инлайн — режим по умолчанию
 * без порога: иконка стоит в строке таблицы или в форме, а не в списке на
 * полсотни строк, как флаги.
 *
 * ---------------------------------------------------------------------------
 * Откуда силуэты
 * ---------------------------------------------------------------------------
 * Это настоящие границы, а не рисунок от руки. Источник — Natural Earth
 * 1:110m (public domain): страны с полем CONTINENT объединены в один
 * полигон, упрощены и спроецированы скриптом `tools/build_continent_icons.py`.
 * Россия отнесена к Азии, а не к Европе: в наборе она числится за Европой
 * по классификации ООН, и без переноса «Европа» — полоса через весь
 * материк до Камчатки. Зарубежные территории (Французская Гвиана, Гавайи,
 * Алеуты) отброшены по окну континента — иначе они растягивают кадр.
 *
 * Антарктида — исключение: её полигоны в наборе не замкнуты по 180-му
 * меридиану, и любая проекция даёт либо полосу в два пикселя, либо
 * заливку кадра. Вместо карты — картографический знак южного полюса:
 * латинский крест, он узнаётся в любом размере.
 *
 * Цвет — `currentColor`, поэтому значок подхватывает цвет текста и
 * работает в светлой и тёмной теме.
 *
 * @see \vyiiw\geo\Data\Continents
 */
final class ContinentIcon
{
    /** @var array<string, string> кеш содержимого файлов на процесс */
    private static $cache = [];

    /**
     * Путь к каталогу иконок.
     *
     * @return string
     */
    public static function path()
    {
        return dirname(__DIR__) . '/resources/continents';
    }

    /**
     * Есть ли иконка для континента.
     *
     * @param string|null $code
     *
     * @return bool
     */
    public static function exists($code)
    {
        return self::file($code) !== null;
    }

    /**
     * Содержимое SVG-файла.
     *
     * @param string|null $code
     *
     * @return string|null null — файла нет
     */
    public static function svg($code)
    {
        $file = self::file($code);

        if ($file === null) {
            return null;
        }

        if (!isset(self::$cache[$file])) {
            $svg = @file_get_contents($file);

            self::$cache[$file] = $svg === false ? null : $svg;
        }

        return self::$cache[$file];
    }

    /**
     * Готовый HTML: инлайн SVG или ссылка на файл.
     *
     * @param string|null $code    код континента (`EU`, `AS`, …)
     * @param array       $options `class`, `width`, `height`, `title`,
     *                             `inline` (bool, по умолчанию `true`)
     *
     * @return string
     */
    public static function html($code, array $options = [])
    {
        $class = $options['class'] ?? 'geo-continent-icon';
        $width = (int) ($options['width'] ?? 32);
        $height = (int) ($options['height'] ?? 32);
        $title = $options['title'] ?? null;

        $svg = self::svg($code);

        if ($svg === null) {
            // неизвестный код: пустая рамка того же размера, чтобы
            // карточки не прыгали по высоте
            return \yii\helpers\Html::tag('span', '', [
                'class' => $class . ' geo-continent-icon-empty',
                'style' => "display:inline-block;width:{$width}px;height:{$height}px",
                'title' => $title,
            ]);
        }

        if (($options['inline'] ?? true) === false) {
            return \yii\helpers\Html::img(self::url($code), [
                'class' => $class,
                'width' => $width,
                'height' => $height,
                'alt' => (string) $title,
                'title' => $title,
            ]);
        }

        $attributes = sprintf(
            'class="%s" width="%d" height="%d" role="img"%s',
            htmlspecialchars($class, ENT_QUOTES, 'UTF-8'),
            $width,
            $height,
            $title !== null
                ? ' aria-label="' . htmlspecialchars((string) $title, ENT_QUOTES, 'UTF-8') . '"'
                : ' aria-hidden="true"'
        );

        return preg_replace('/<svg\b/', '<svg ' . $attributes, $svg, 1);
    }

    /**
     * Ссылка на SVG через [[\vyiiw\geo\Controller\FlagController]].
     *
     * Отдельного контроллера у иконок нет: файлы мелкие и их семь, они
     * лежат отдельным каталогом и отдаются тем же действием, что флаги
     * (`/geo/flag/continent/EU`).
     *
     * @param string|null $code
     *
     * @return string пустая строка, если иконки нет
     */
    public static function url($code)
    {
        if (self::file($code) === null) {
            return '';
        }

        return \yii\helpers\Url::to(['/geo/flag/continent', 'code' => strtoupper((string) $code)]);
    }

    /**
     * Путь к файлу иконки, если он есть.
     *
     * @param string|null $code
     *
     * @return string|null
     */
    protected static function file($code)
    {
        // файлы называются кодами в верхнем регистре, как ISO alpha-2:
        // AF.svg, EU.svg. Регистр нормализуем здесь, чтобы вызывающий
        // мог передать `af` из URL.
        $code = strtoupper(trim((string) $code));

        // только две латинские буквы: код приходит из URL, и «../»
        // в нём превратился бы в чтение любого файла на диске
        if (!preg_match('/^[A-Z]{2}$/', $code)) {
            return null;
        }

        $file = self::path() . '/' . $code . '.svg';

        return is_file($file) ? $file : null;
    }
}
