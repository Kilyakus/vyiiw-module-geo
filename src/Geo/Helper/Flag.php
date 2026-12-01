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
 * SVG-флаги стран.
 *
 * В поставке лежит 249 файлов `resources/flags/{code}.svg` — по одному на
 * каждую страну из [[\vyiiw\geo\Data\Countries]]. Имя файла совпадает с
 * ISO-кодом в нижнем регистре, отдельной колонки в базе не нужно: флаг
 * всегда определяется по `geo_country.code`.
 *
 * ---------------------------------------------------------------------------
 * Два способа отрисовать
 * ---------------------------------------------------------------------------
 * **Инлайн** (по умолчанию) — SVG вставляется в HTML целиком. Плюс: никаких
 * дополнительных запросов, флаг красится вместе со страницей, работает без
 * JS и в печати. Минус: вес. Один флаг — около 6 КБ, страница списка на
 * 50 стран — около 300 КБ.
 *
 * **Ссылкой** (`inline = false`) — `<img src="/geo/flag/ru">`. Тот же SVG
 * отдаёт [[\vyiiw\geo\Controller\FlagController]], файл кешируется
 * браузером на месяц (`immutable`): повторные загрузки бесплатны. Нужен,
 * когда флагов на странице много или когда они идут в письмо/экспорт, где
 * инлайн-разметка нежелательна.
 *
 * Порог переключения — [[INLINE_LIMIT]]: если вызывающий код не сказал
 * явно, режим выбирается по количеству флагов на странице (параметр
 * `total`).
 *
 * ---------------------------------------------------------------------------
 * Безопасность
 * ---------------------------------------------------------------------------
 * Код приходит из базы и из URL, поэтому перед обращением к файлу он
 * проверяется регулярным выражением `/^[a-z]{2}$/`: иначе `../` в коде
 * страны превратился бы в чтение любого файла на диске.
 *
 * ---------------------------------------------------------------------------
 * Кеш
 * ---------------------------------------------------------------------------
 * Содержимое файлов кешируется в памяти процесса: файлы мелкие, но их
 * читают на каждой строке списка, а `file_get_contents` на 50 файлов за
 * запрос — это 50 системных вызовов там, где хватает одного на файл за
 * жизнь процесса.
 */
final class Flag
{
    /**
     * @var int больше этого числа флагов на странице — ссылки вместо инлайна
     *
     * Значение согласовано с [[\vyiiw\geo\Module::$pageSize]] (50): одна
     * страница списка стран рисует ровно 50 флагов, и инлайн для неё — это
     * ~300 КБ HTML. Порог ниже 50 молча переключил бы список на `<img>`,
     * хотя он как раз и есть главный потребитель флагов.
     */
    public const INLINE_LIMIT = 60;

    /** @var array<string, string> кеш содержимого файлов на процесс */
    private static $cache = [];

    /**
     * Путь к каталогу флагов.
     *
     * @return string
     */
    public static function path()
    {
        return dirname(__DIR__) . '/resources/flags';
    }

    /**
     * Есть ли флаг для страны.
     *
     * @param string|null $code ISO 3166-1 alpha-2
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
     * Готовый HTML: инлайн SVG или ссылка на опубликованный файл.
     *
     * @param string|null $code  ISO-код страны
     * @param array       $options `class`, `width`, `height`, `title`, `alt`,
     *                             `inline` (bool|null — решает вызывающий),
     *                             `total` (сколько флагов на странице)
     *
     * @return string
     */
    public static function html($code, array $options = [])
    {
        $class = $options['class'] ?? 'geo-flag';
        $width = (int) ($options['width'] ?? 24);
        $height = (int) ($options['height'] ?? 18);
        $title = $options['title'] ?? ($options['alt'] ?? null);

        $inline = $options['inline'] ?? null;

        if ($inline === null) {
            $total = (int) ($options['total'] ?? 1);
            $inline = $total <= self::INLINE_LIMIT;
        }

        $svg = self::svg($code);

        if ($svg === null) {
            // страна без флага (или код пустой): рисуем нейтральную заглушку,
            // чтобы строки списка не прыгали по высоте
            return \yii\helpers\Html::tag('span', '', [
                'class' => $class . ' geo-flag-empty',
                'style' => "display:inline-block;width:{$width}px;height:{$height}px",
                'title' => $title,
            ]);
        }

        if ($inline) {
            return self::inlineSvg($svg, $class, $width, $height, $title);
        }

        return \yii\helpers\Html::img(self::url($code), [
            'class' => $class,
            'width' => $width,
            'height' => $height,
            'alt' => $title ?? '',
            'title' => $title,
            'loading' => 'lazy',
        ]);
    }

    /**
     * Ссылка на SVG через [[\vyiiw\geo\Controller\FlagController]].
     *
     * `AssetManager::publish()` скопировал бы в `assets/` весь каталог —
     * 249 файлов и 2,3 МБ — при первом же обращении, даже если странице
     * нужен один флаг. Контроллер отдаёт ровно запрошенный файл и ничего
     * не пишет на диск.
     *
     * @param string|null $code
     *
     * @return string пустая строка, если флага нет
     */
    public static function url($code)
    {
        if (self::file($code) === null) {
            return '';
        }

        return \yii\helpers\Url::to(['/geo/flag/render', 'code' => strtolower((string) $code)]);
    }

    /**
     * Инлайн-SVG с размерами и подписью.
     *
     * Размеры задаются атрибутами `width`/`height`, а не стилями: так
     * картинка не «прыгает» до загрузки CSS.
     *
     * @param string      $svg
     * @param string      $class
     * @param int         $width
     * @param int         $height
     * @param string|null $title
     *
     * @return string
     */
    protected static function inlineSvg($svg, $class, $width, $height, $title)
    {
        $attributes = sprintf(
            'class="%s" width="%d" height="%d" role="img"%s',
            htmlspecialchars($class, ENT_QUOTES, 'UTF-8'),
            $width,
            $height,
            $title !== null
                ? ' aria-label="' . htmlspecialchars((string) $title, ENT_QUOTES, 'UTF-8') . '"'
                : ' aria-hidden="true"'
        );

        // <svg ...> → <svg ... class="…" width="…" height="…">
        $svg = preg_replace('/<svg\b/', '<svg ' . $attributes, $svg, 1);

        return $svg;
    }

    /**
     * Путь к файлу флага, если он есть.
     *
     * @param string|null $code
     *
     * @return string|null
     */
    protected static function file($code)
    {
        $code = strtolower(trim((string) $code));

        // только две латинские буквы: код приходит из базы и из URL, и
        // «../» в нём превратился бы в чтение любого файла на диске
        if (!preg_match('/^[a-z]{2}$/', $code)) {
            return null;
        }

        $file = self::path() . '/' . $code . '.svg';

        return is_file($file) ? $file : null;
    }
}
