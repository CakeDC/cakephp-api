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

namespace CakeDC\Api\Service\Extension;

use Cake\Event\Event;
use Cake\Event\EventListenerInterface;
use CakeDC\Api\Service\Action\Collection\AddEditAction;
use CakeDC\Api\Service\Action\Collection\DeleteAction;
use CakeDC\Api\Service\Service;

class CollectionExtension extends Extension implements EventListenerInterface
{
    protected Service $service;

    /**
     * Returns a list of events this object is implementing. When the class is registered
     * in an event manager, each individual method will be associated with the respective event.
     *
     * @return array
     */
    public function implementedEvents(): array
    {
        return [
            'Service.beforeDispatch' => 'beforeProcess',
        ];
    }

    /**
     * before process
     *
     * @param \Cake\Event\Event $event An Event instance.
     * @return void
     */
    public function beforeProcess(Event $event): void
    {
        $this->service = $event->getData('service');
        $this->service->mapAction('bulkAdd', AddEditAction::class, [
            'method' => ['POST'],
            'mapCors' => true,
            'path' => 'bulk',
        ]);
        $this->service->mapAction('bulkEdit', AddEditAction::class, [
            'method' => ['PUT'],
            'mapCors' => true,
            'path' => 'bulk',
        ]);
        $this->service->mapAction('bulkDelete', DeleteAction::class, [
            'method' => ['DELETE'],
            'mapCors' => true,
            'path' => 'bulk',
        ]);
    }
}
