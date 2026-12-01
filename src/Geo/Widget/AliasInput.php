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

use vyiiw\geo\Model\Alias;
use Yii;
use yii\base\Widget;
use yii\helpers\Html;

/**
 * Поле «Синонимы» в карточке гео-записи.
 *
 * Три состояния в одной панели:
 *
 *  1. **Ручные** — textarea через запятую, как в старом модуле (там это
 *     было поле `relations` с TagsInput). Их администратор может
 *     добавлять и удалять, и именно они попадают в `Alias::replace()`.
 *  2. **Из OSM** — то, что принесли `alt_name`, `old_name`, `int_name`,
 *     `name:*` при импорте. Показаны отдельно и с пометкой языка: их не
 *     удаляют случайно, потому что вручную их никто не вводил.
 *  3. **Автоматические** — латинская форма названия, её пишет
 *     `LatinAliasBehavior` после сохранения. Только чтение.
 *
 * Разделение важно: если показать всё одной строкой, то при сохранении
 * формы администратор, убравший одну букву, снёс бы заодно и латиницу,
 * и импортированные из OSM варианты.
 *
 *     <?= AliasInput::widget([
 *         'entity' => Alias::ENTITY_CITY,
 *         'entityId' => $model->id,
 *         'name' => 'aliases',
 *     ]) ?>
 */
class AliasInput extends Widget
{
    /** @var string country | region | city | street */
    public $entity;

    /** @var int|null */
    public $entityId;

    /** @var string имя поля формы */
    public $name = 'aliases';

    /** @var string|null основное название записи, если известно */
    public $ownName;

    /**
     * @return bool
     */
    protected function isOwnName()
    {
        return $this->ownName !== null && trim((string) $this->ownName) !== '';
    }

    /**
     * Каталог шаблонов виджета.
     *
     * Как и у `GeoAddressInput`: `Widget::getViewPath()` по умолчанию ищет
     * `views` рядом с классом, а шаблоны модуля собраны в `resources/views`.
     *
     * @return string
     */
    public function getViewPath()
    {
        return dirname(__DIR__) . '/resources/views/widgets';
    }

    /**
     * {@inheritdoc}
     */
    public function run()
    {
        $manual = [];
        $fromOsm = [];
        $auto = [];

        if ($this->entityId !== null) {
            foreach (Alias::find()->forEntity($this->entity, (int) $this->entityId)->all() as $alias) {
                switch ($alias->source) {
                    case Alias::SOURCE_OSM:
                        $fromOsm[] = $alias;
                        break;

                    case Alias::SOURCE_AUTO:
                        $auto[] = $alias;
                        break;

                    // переводы названия живут в своих вкладках (TranslationInput),
                    // в списке синонимов им не место
                    case Alias::SOURCE_NAME:
                        break;

                    default:
                        $manual[] = $alias;
                }
            }
        }

        // синоним, совпадающий с основным названием, только засоряет
        // поле: поиск и так находит запись по `name`
        if ($this->isOwnName()) {
            $manual = array_values(array_filter($manual, function (Alias $alias) {
                return \vyiiw\geo\Model\GeoModel::normalize($alias->name)
                    !== \vyiiw\geo\Model\GeoModel::normalize((string) $this->ownName);
            }));
        }

        return $this->render('alias-input', [
            'name' => $this->name,
            'entity' => $this->entity,
            'entityId' => $this->entityId,
            'manual' => $manual,
            'fromOsm' => $fromOsm,
            'auto' => $auto,
            'total' => count($manual) + count($fromOsm) + count($auto),
        ]);
    }

    /**
     * Строка синонимов одного источника в виде «значение (язык)».
     *
     * @param Alias[] $aliases
     *
     * @return string[]
     */
    public static function lines(array $aliases)
    {
        $out = [];

        foreach ($aliases as $alias) {
            $out[] = $alias->language !== null
                ? $alias->name . ' (' . $alias->language . ')'
                : $alias->name;
        }

        return $out;
    }

    /**
     * Значение для textarea: только ручные, через запятую.
     *
     * @param Alias[] $aliases
     *
     * @return string
     */
    public static function manualValue(array $aliases)
    {
        return implode(', ', array_map(static function (Alias $alias) {
            return $alias->name;
        }, $aliases));
    }
}
