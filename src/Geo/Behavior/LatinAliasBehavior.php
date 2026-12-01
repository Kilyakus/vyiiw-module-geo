<?php

/*
 * This file is part of the kilyakus/vyiiw-module-geo project.
 *
 * (c) Kilyakus <https://github.com/Kilyakus>
 *
 * For the full copyright and license information, please view
 * the LICENSE.md file that was distributed with this source code.
 */

namespace vyiiw\geo\Behavior;

use vyiiw\geo\Helper\Transliterator;
use vyiiw\geo\Model\Alias;
use vyiiw\geo\Model\GeoModel;
use Yii;
use yii\base\Behavior;
use yii\db\ActiveRecord;

/**
 * Латиноязычный синоним, который заводится сам.
 *
 * Проблема из старого модуля: каждое название предполагалось хранить
 * дважды, `name_ru` и `name_en`, и поиск шёл по обоим полям. На практике
 * `name_en` у российских городов оставался пустым — «Екатеринбург» никто
 * не переводит руками, — и человек с английской раскладкой не находил
 * ничего.
 *
 * Здесь латиница не хранится отдельной колонкой: она пишется в общую
 * таблицу синонимов (`geo_alias`), которая уже есть и уже ищется
 * `LocalityResolver`. Одна строка на запись, уникальный индекс
 * `(entity, entity_id, name_normalized)` не даёт дублей.
 *
 * Что это даёт на практике:
 *
 *   - «Ekaterinburg»   → Екатеринбург
 *   - «Nizhnevartovsk» → Нижневартовск
 *   - «Sportivnaya»    → Спортивная улица
 *
 * Подключается самими моделями (`GeoModel::behaviors()`), поэтому
 * работает и для записей, заведённых руками в админке, и для импорта из
 * OSM — код, который их создаёт, ничего знать об этом не должен.
 */
class LatinAliasBehavior extends Behavior
{
    /** @var string какой сущности принадлежит запись (country, city, …) */
    public $entity;

    /** @var string атрибут с названием */
    public $nameAttribute = 'name';

    /**
     * {@inheritdoc}
     */
    public function events()
    {
        return [
            ActiveRecord::EVENT_AFTER_INSERT => 'writeAlias',
            ActiveRecord::EVENT_AFTER_UPDATE => 'writeAlias',
        ];
    }

    /**
     * Записать латинскую форму названия как синоним.
     *
     * Ошибки записи не пробрасываются: не сохранился синоним — это
     * неприятно, но адрес из-за этого терять нельзя.
     */
    public function writeAlias()
    {
        try {
            /** @var GeoModel $owner */
            $owner = $this->owner;

            $name = trim((string) $owner->getAttribute($this->nameAttribute));

            if ($name === '' || $this->entity === null || $owner->id === null) {
                return;
            }

            $names = [];

            // русское название в латинице — то, что человек наберёт
            // в английской раскладке: «Nizhnevartovsk»
            if (!Transliterator::isLatin($name)) {
                $latin = Transliterator::toLatin($name);

                // перевод названия уже есть — транслит только шумит:
                // «Yekaterinburg» переведён вручную, а «ekaterinburg»
                // рядом с ним в поиске ничего не добавляет
                if (!isset(Alias::nameTranslations($this->entity, (int) $owner->id)['en'])) {
                    $names[] = $latin;
                }
            }

            if ($names !== []) {
                Alias::sync($this->entity, (int) $owner->id, array_unique($names), 'en', Alias::SOURCE_AUTO);
            }
        } catch (\Throwable $e) {
            Yii::warning($e->getMessage(), __METHOD__);
        }
    }
}
