<?php
declare(strict_types=1);

/**
 * Copyright 2016 - 2026, Cake Development Corporation (https://cakedc.com)
 *
 * Licensed under The MIT License
 * Redistributions of files must retain the above copyright notice.
 *
 * @copyright Copyright 2016 - 2026, Cake Development Corporation (https://cakedc.com)
 * @license MIT License (https://www.opensource.org/licenses/mit-license.php)
 */

namespace CakeDC\Api\Service\Action\Extension;

use Cake\Event\Event;
use Cake\Event\EventListenerInterface;

/**
 * Class NestedExtension
 *
 * @package CakeDC\Api\Service\Action\Extension
 */
class NestedExtension extends Extension implements EventListenerInterface
{
    /**
     * Returns a list of events this object is implementing. When the class is registered
     * in an event manager, each individual method will be associated with the respective event.
     *
     * @return array
     */
    public function implementedEvents(): array
    {
        return [
            'Action.Crud.onFindEntities' => 'findEntities',
            'Action.Crud.onFindEntity' => 'findEntity',
            'Action.Crud.onPatchEntity' => 'patchEntity',
        ];
    }

    /**
     * On find entities.
     *
     * @param \Cake\Event\Event $event An Event instance
     * @return void
     */
    public function findEntities(Event $event): void
    {
        /** @var \CakeDC\Api\Service\Action\CrudAction $action */
        $action = $event->getSubject();
        /** @var \Cake\ORM\Query\SelectQuery $query */
        $query = $event->getData('query');
        $foreignKey = $action->getParentId();
        $field = $action->getParentIdName();
        if ($field !== null) {
            $query->where([$field => $foreignKey]);
        }
        if ($event->getResult()) {
            $query = $event->getResult();
        }

        $event->setResult($query);
    }

    /**
     * On find entity.
     *
     * @param \Cake\Event\Event $event An Event instance
     * @return void
     */
    public function findEntity(Event $event): void
    {
        /** @var \CakeDC\Api\Service\Action\CrudAction $action */
        $action = $event->getSubject();
        /** @var \Cake\ORM\Query\SelectQuery $query */
        $query = $event->getData('query');
        $foreignKey = $action->getParentId();
        $field = $action->getParentIdName();
        if ($field !== null) {
            $query->where([$field => $foreignKey]);
        }
        if ($event->getResult()) {
            $query = $event->getResult();
        }

        $event->setResult($query);
    }

    /**
     * On patch entity.
     *
     * @param \Cake\Event\Event $event An Event instance
     * @return void
     */
    public function patchEntity(Event $event): void
    {
        /** @var \CakeDC\Api\Service\Action\CrudAction $action */
        $action = $event->getSubject();

        /** @var \Cake\ORM\Entity $entity */
        $entity = $event->getData('entity');

        if ($event->getResult()) {
            $entity = $event->getResult();
        }
        $foreignKey = $action->getParentId();
        $field = $action->getParentIdName();

        if ($field !== null) {
            $entity->set($field, $foreignKey);
        }

        $event->setResult($entity);
    }
}
