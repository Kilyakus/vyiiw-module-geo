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

            /*
             * В норме `name` — уже английское название, и транслит не
             * нужен. Он остаётся страховкой для записей, где в `name`
             * лежит не латиница: справочник, заведённый до перехода на
             * английскую системную колонку, или запись, пришедшую из
             * старой базы.
             *
             * Язык у транслита не проставляем: `language = 'en'` в
             * `geo_alias` означает перевод на английский, а транслит —
             * это синоним, а не перевод.
             */
            if (!Transliterator::isLatin($name)) {
                $latin = trim(Transliterator::toLatin($name));

                if ($latin !== '' && $latin !== $name) {
                    Alias::sync($this->entity, (int) $owner->id, [$latin], null, Alias::SOURCE_AUTO);
                }
            }
        } catch (\Throwable $e) {
            Yii::warning($e->getMessage(), __METHOD__);
        }
    }
}
