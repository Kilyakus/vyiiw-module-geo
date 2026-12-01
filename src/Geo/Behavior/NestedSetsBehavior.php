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

use yii\base\Behavior;
use yii\db\ActiveRecord;
use yii\db\Expression;

/**
 * Nested sets без внешних зависимостей.
 *
 * Оригинал тянул `kilyakus\nestedsets\NestedSetsBehavior`, за которым стоял
 * отдельный пакет `kilyakus/yii2-nestedsets`. Мы повторяем контракт
 * `creocoder/yii2-nestedsets` (makeRoot, appendTo, prependTo, insertBefore,
 * insertAfter, deleteWithChildren, parents, children, leaves), чтобы код
 * приложения не пришлось переписывать, но без самого пакета.
 *
 * Поля в таблице: `lft`, `rgt`, `depth` и `treeAttribute` (по умолчанию `tree`).
 *
 * Все операции, которые меняют структуру, выполняются в транзакции владельца
 * модели. Если транзакции нет — поведение откроет свою.
 */
class NestedSetsBehavior extends Behavior
{
    /** @var string колонка левого ключа узла */
    public $leftAttribute = 'lft';
    /** @var string колонка правого ключа узла */
    public $rightAttribute = 'rgt';
    /** @var string колонка глубины */
    public $depthAttribute = 'depth';
    /** @var string|null колонка номера дерева; null — одно дерево на таблицу */
    public $treeAttribute = 'tree';

    /**
     * {@inheritdoc}
     */
    public function events()
    {
        return [
            ActiveRecord::EVENT_BEFORE_INSERT => 'beforeInsert',
        ];
    }

    /**
     * Корень дерева.
     *
     * @return bool
     * @throws \yii\db\Exception
     */
    public function makeRoot()
    {
        /** @var ActiveRecord $owner */
        $owner = $this->owner;
        $db = $owner::getDb();
        $transaction = $db->beginTransaction();

        try {
            $tree = $this->nextTreeId();
            $this->setAttribute($this->treeAttribute, $tree);
            $this->setAttribute($this->leftAttribute, 1);
            $this->setAttribute($this->rightAttribute, 2);
            $this->setAttribute($this->depthAttribute, 0);

            $result = $owner->insert(false);

            $transaction->commit();

            return (bool) $result;
        } catch (\Throwable $e) {
            $transaction->rollBack();
            throw $e;
        }
    }

    /**
     * Присоединить узел последним ребёнком к $parent.
     *
     * @param ActiveRecord $parent
     *
     * @return bool
     * @throws \yii\db\Exception
     */
    public function appendTo($parent)
    {
        return $this->insertInto($parent, false);
    }

    /**
     * Присоединить узел первым ребёнком к $parent.
     *
     * @param ActiveRecord $parent
     *
     * @return bool
     * @throws \yii\db\Exception
     */
    public function prependTo($parent)
    {
        return $this->insertInto($parent, true);
    }

    /**
     * Вставить узел перед $node (на том же уровне).
     *
     * @param ActiveRecord $node
     *
     * @return bool
     * @throws \yii\db\Exception
     */
    public function insertBefore($node)
    {
        return $this->insertSibling($node, true);
    }

    /**
     * Вставить узел после $node (на том же уровне).
     *
     * @param ActiveRecord $node
     *
     * @return bool
     * @throws \yii\db\Exception
     */
    public function insertAfter($node)
    {
        return $this->insertSibling($node, false);
    }

    /**
     * Все родители узла, от корня к непосредственному родителю.
     *
     * @return \yii\db\ActiveQuery
     */
    public function parents()
    {
        $owner = $this->owner;
        $table = $owner::tableName();

        return $owner::find()
            ->andWhere(['<', $this->leftAttribute, $this->getAttribute($this->leftAttribute)])
            ->andWhere(['>', $this->rightAttribute, $this->getAttribute($this->rightAttribute)])
            ->andWhere($this->treeCondition($owner))
            ->orderBy([$this->leftAttribute => SORT_ASC]);
    }

    /**
     * Непосредственные дети.
     *
     * @return \yii\db\ActiveQuery
     */
    public function children()
    {
        $owner = $this->owner;

        return $owner::find()
            ->andWhere(['>', $this->leftAttribute, $this->getAttribute($this->leftAttribute)])
            ->andWhere(['<', $this->rightAttribute, $this->getAttribute($this->rightAttribute)])
            ->andWhere([$this->depthAttribute => (int) $this->getAttribute($this->depthAttribute) + 1])
            ->andWhere($this->treeCondition($owner))
            ->orderBy([$this->leftAttribute => SORT_ASC]);
    }

    /**
     * Все потомки.
     *
     * @return \yii\db\ActiveQuery
     */
    public function descendants()
    {
        $owner = $this->owner;

        return $owner::find()
            ->andWhere(['>', $this->leftAttribute, $this->getAttribute($this->leftAttribute)])
            ->andWhere(['<', $this->rightAttribute, $this->getAttribute($this->rightAttribute)])
            ->andWhere($this->treeCondition($owner))
            ->orderBy([$this->leftAttribute => SORT_ASC]);
    }

    /**
     * Листья поддерева.
     *
     * @return \yii\db\ActiveQuery
     */
    public function leaves()
    {
        return $this->descendants()->andWhere(new Expression($this->rightAttribute . ' - ' . $this->leftAttribute . ' = 1'));
    }

    /**
     * Удалить узел вместе с потомками.
     *
     * @return int число удалённых строк
     * @throws \yii\db\Exception
     */
    public function deleteWithChildren()
    {
        /** @var ActiveRecord $owner */
        $owner = $this->owner;
        $db = $owner::getDb();
        $transaction = $db->beginTransaction();

        try {
            $left = (int) $this->getAttribute($this->leftAttribute);
            $right = (int) $this->getAttribute($this->rightAttribute);
            $width = $right - $left + 1;

            $condition = [
                'and',
                ['>=', $this->leftAttribute, $left],
                ['<=', $this->rightAttribute, $right],
                $this->treeCondition($owner),
            ];

            $deleted = $owner::deleteAll($condition);

            // сдвигаем оставшиеся узлы влево
            $owner::updateAllCounters(
                [$this->leftAttribute => -$width],
                ['and', ['>', $this->leftAttribute, $right], $this->treeCondition($owner)]
            );
            $owner::updateAllCounters(
                [$this->rightAttribute => -$width],
                ['and', ['>', $this->rightAttribute, $right], $this->treeCondition($owner)]
            );

            $transaction->commit();

            return $deleted;
        } catch (\Throwable $e) {
            $transaction->rollBack();
            throw $e;
        }
    }

    /**
     * Перед вставкой без явного места в дереве — сделать корнем.
     *
     * @param \yii\base\ModelEvent $event
     */
    public function beforeInsert($event)
    {
        $owner = $this->owner;

        if ($this->getAttribute($this->leftAttribute) === null) {
            $tree = $this->getAttribute($this->treeAttribute) ?: $this->nextTreeId();
            $this->setAttribute($this->treeAttribute, $tree);
            $this->setAttribute($this->leftAttribute, 1);
            $this->setAttribute($this->rightAttribute, 2);
            $this->setAttribute($this->depthAttribute, 0);
        }
    }

    /**
     * Вставка узла внутрь $parent.
     *
     * @param ActiveRecord $parent
     * @param bool         $prepend
     *
     * @return bool
     * @throws \yii\db\Exception
     */
    protected function insertInto($parent, $prepend)
    {
        /** @var ActiveRecord $owner */
        $owner = $this->owner;
        $db = $owner::getDb();
        $transaction = $db->beginTransaction();

        try {
            $parentLeft = (int) $parent->getAttribute($this->leftAttribute);
            $parentRight = (int) $parent->getAttribute($this->rightAttribute);
            $parentDepth = (int) $parent->getAttribute($this->depthAttribute);

            // освобождаем место под новый узел
            $this->shift($parent, $parentLeft + 1, +2);

            $left = $prepend ? $parentLeft + 1 : $parentRight;

            $this->setAttribute($this->leftAttribute, $left);
            $this->setAttribute($this->rightAttribute, $left + 1);
            $this->setAttribute($this->depthAttribute, $parentDepth + 1);

            if ($this->treeAttribute !== null) {
                $this->setAttribute($this->treeAttribute, $parent->getAttribute($this->treeAttribute));
            }

            $result = $owner->insert(false);

            $transaction->commit();

            return (bool) $result;
        } catch (\Throwable $e) {
            $transaction->rollBack();
            throw $e;
        }
    }

    /**
     * Вставка узла рядом с $node.
     *
     * @param ActiveRecord $node
     * @param bool         $before
     *
     * @return bool
     * @throws \yii\db\Exception
     */
    protected function insertSibling($node, $before)
    {
        /** @var ActiveRecord $owner */
        $owner = $this->owner;
        $db = $owner::getDb();
        $transaction = $db->beginTransaction();

        try {
            $nodeLeft = (int) $node->getAttribute($this->leftAttribute);
            $nodeRight = (int) $node->getAttribute($this->rightAttribute);

            $this->shift($node, $nodeLeft, +2);

            $left = $before ? $nodeLeft : $nodeRight + 2;

            $this->setAttribute($this->leftAttribute, $left);
            $this->setAttribute($this->rightAttribute, $left + 1);
            $this->setAttribute($this->depthAttribute, (int) $node->getAttribute($this->depthAttribute));

            if ($this->treeAttribute !== null) {
                $this->setAttribute($this->treeAttribute, $node->getAttribute($this->treeAttribute));
            }

            $result = $owner->insert(false);

            $transaction->commit();

            return (bool) $result;
        } catch (\Throwable $e) {
            $transaction->rollBack();
            throw $e;
        }
    }

    /**
     * Сдвинуть ключи дерева, освобождая место под узел.
     *
     * @param ActiveRecord $node  узел, в дереве которого работаем
     * @param int          $from  начиная с какого ключа сдвигать
     * @param int          $delta на сколько
     */
    protected function shift($node, $from, $delta)
    {
        $owner = $this->owner;

        $owner::updateAllCounters(
            [$this->leftAttribute => $delta],
            ['and', ['>=', $this->leftAttribute, $from], $this->treeCondition($node)]
        );
        $owner::updateAllCounters(
            [$this->rightAttribute => $delta],
            ['and', ['>=', $this->rightAttribute, $from], $this->treeCondition($node)]
        );
    }

    /**
     * Условие «то же дерево».
     *
     * @param ActiveRecord $node
     *
     * @return array
     */
    protected function treeCondition($node)
    {
        if ($this->treeAttribute === null) {
            return [];
        }

        return [$this->treeAttribute => $node->getAttribute($this->treeAttribute)];
    }

    /**
     * Следующий номер дерева.
     *
     * @return int
     */
    protected function nextTreeId()
    {
        $owner = $this->owner;

        if ($this->treeAttribute === null) {
            return 1;
        }

        $max = (int) $owner::find()->max($this->treeAttribute);

        return $max + 1;
    }

    /**
     * @param string $name
     *
     * @return mixed
     */
    protected function getAttribute($name)
    {
        return $name === null ? null : $this->owner->getAttribute($name);
    }

    /**
     * @param string $name
     * @param mixed  $value
     */
    protected function setAttribute($name, $value)
    {
        if ($name !== null) {
            $this->owner->setAttribute($name, $value);
        }
    }
}
