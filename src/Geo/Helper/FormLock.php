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

use Yii;

/**
 * Какие поля формы редактировать нельзя.
 *
 * ---------------------------------------------------------------------------
 * Зачем блокировать
 * ---------------------------------------------------------------------------
 * Справочник наполняется из OpenStreetMap, и часть колонок — не данные, а
 * ключи, по которым импорт узнаёт запись:
 *
 *  - `code` страны — ISO-код. Импорт ищет страну по нему, а не по
 *    названию. Меняя код руками, администратор отвязывает запись от
 *    источника: следующий клик по карте заведёт страну заново, потому что
 *    по новому коду её нет, — и в списке появится дубликат;
 *  - `latitude`/`longitude` у страны, региона, города и улицы — центр
 *    объекта из OSM. Импорт ищет запись по названию и не трогает
 *    координаты, но правка ломает привязку карты и «карту объекта»;
 *  - родитель (`country_id`, `region_id`, `city_id`, `street_id`) —
 *    структура дерева. Перенос города в другую страну через форму
 *    оставляет за ним улицы и дома с прежними адресами;
 *  - `type` — что за объект: населённый пункт, село, район, улица. Это
 *    значение пришло из OSM и определяет, где запись окажется в дереве.
 *    Правка руками ничего не переносит, но расходится с источником;
 *  - `sort_order` — ручной порядок вывода, нужен только справочнику.
 *    У импортированных записей он всегда 0, и правка отдельных записей
 *    создаёт порядок, который потом не воспроизводится.
 *
 * ---------------------------------------------------------------------------
 * Что разрешено
 * ---------------------------------------------------------------------------
 *  - **дом**: координаты правятся руками — точка дома и есть предмет
 *    ручной правки, сервис её не знает точнее владельца;
 *  - **новые записи**: пока запись не создана, выбирать родителя и код
 *    нужно. Блокировка включается после сохранения;
 *  - **всё остальное**: переводы, синонимы, тип, индекс, население,
 *    телефон, валюта, активность, порядок сортировки.
 *
 * Правила задаются здесь, а не в шаблонах: у каждого уровня своя форма,
 * и пять копий одного условия рано или поздно разъедутся.
 *
 * @see \vyiiw\geo\Controller\CrudTrait::populate()
 */
final class FormLock
{
    /**
     * @var array<string, string[]> служебные поля по уровням
     */
    private const LOCKED = [
        /*
         * Страна — предустановленный объект, как континент: код, название,
         * континент, координаты и часовой пояс задаёт каталог
         * ([[\vyiiw\geo\Data\Countries]]). Телефон и валюту править
         * можно — они меняются в мире; активность и порядок — решения
         * администратора.
         */
        'country' => ['code', 'name', 'continent', 'latitude', 'longitude', 'timezone'],
        // координаты центра объекта приходят из OSM
        'region' => ['latitude', 'longitude', 'parent_id', 'type', 'sort_order'],
        'city' => ['latitude', 'longitude', 'population', 'type', 'sort_order'],
        'street' => ['latitude', 'longitude', 'city_id', 'type'],
        'house' => ['street_id'],
    ];

    /**
     * Заблокировано ли поле.
     *
     * @param string $level уровень формы: country, region, city, street, house
     * @param string $field имя атрибута модели
     * @param bool   $isNew запись ещё не сохранена
     *
     * @return bool
     */
    public static function isLocked($level, $field, $isNew)
    {
        // новую запись собирают из пустого места: все поля доступны
        if ($isNew) {
            return false;
        }

        return in_array($field, self::LOCKED[$level] ?? [], true);
    }

    /**
     * Все служебные поля уровня.
     *
     * @param string $level
     *
     * @return string[]
     */
    public static function lockedFields($level)
    {
        return self::LOCKED[$level] ?? [];
    }

    /**
     * Подсказка к заблокированному полю.
     *
     * Показывается рядом с полем, чтобы администратор понимал не только
     * «нельзя», но и почему, и что делать вместо этого.
     *
     * @param string $field
     * @param string $level
     *
     * @return string|null
     */
    public static function reason($field, $level = null)
    {
        switch ($field) {
            case 'code':
                return Yii::t('geo', 'The code links the record to OpenStreetMap and cannot be changed after saving.');
            case 'name':
                return Yii::t('geo', 'The English name is set by the country catalog and cannot be changed here.');
            case 'continent':
                return Yii::t('geo', 'The continent is set by the country catalog and cannot be changed here.');
            case 'timezone':
                return Yii::t('geo', 'The time zone is set by the country catalog and cannot be changed here.');
            case 'latitude':
            case 'longitude':
                return $level === 'house'
                    ? null
                    : Yii::t('geo', 'Coordinates come from OpenStreetMap and are not edited by hand.');
            case 'country_id':
            case 'region_id':
            case 'city_id':
            case 'street_id':
            case 'parent_id':
                return Yii::t('geo', 'The parent is fixed after saving: it defines the address tree.');
            case 'population':
                return Yii::t('geo', 'Population is filled from OpenStreetMap.');
            case 'type':
                return Yii::t('geo', 'The type comes from OpenStreetMap: it decides where the record sits in the tree.');
            case 'sort_order':
                return Yii::t('geo', 'The sort order is set automatically: imported records keep zero.');
        }

        return null;
    }

    /**
     * Атрибуты ввода для поля: `disabled` плюс подсказка.
     *
     * `disabled` в HTML означает, что значение **не приходит** в POST.
     * Для этих полей это и нужно: `populate()` оставит прежнее значение
     * в модели, и импорт его не перезапишет.
     *
     * @param string   $level
     * @param string   $field
     * @param bool     $isNew
     * @param string[] $attributes дополнительные атрибуты поля
     *
     * @return array<string, mixed>
     */
    public static function attributes($level, $field, $isNew, array $attributes = [])
    {
        if (!self::isLocked($level, $field, $isNew)) {
            return $attributes;
        }

        $attributes['disabled'] = true;
        $attributes['class'] = trim(($attributes['class'] ?? 'form-control') . ' bg-body-secondary');

        $reason = self::reason($field, $level);

        if ($reason !== null) {
            $attributes['title'] = $reason;
        }

        return $attributes;
    }
}
