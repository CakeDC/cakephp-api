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
 * Class SortExtension
 *
 * @package CakeDC\Api\Service\Action\Extension
 */
class SortExtension extends Extension implements EventListenerInterface
{
    use SortableTrait;

    /**
     * Default settings
     *
     * - `order`: default order. It is applied after the request sort as a tie-breaker, or alone when the request has no valid sort field.
     * - `sortableFields`: allowed sort fields. When empty, only action table columns the entity does not hide are allowed.
     *
     * @var array
     */
    protected array $_defaultConfig = [
        'sortField' => 'sort',
        'directionField' => 'direction',
        'order' => [],
        'sortableFields' => [],
    ];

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
        ];
    }

    /**
     * find entities
     *
     * @param \Cake\Event\Event $event An Event instance
     * @return void
     */
    public function findEntities(Event $event): void
    {
        $action = $event->getSubject();
        $query = $event->getData('query');
        if ($event->getResult()) {
            $query = $event->getResult();
        }
        $data = $action->getData();

        $order = [];
        $requested = $data[$this->getConfig('sortField')] ?? null;
        $sort = $this->sortField($action, $requested);
        if ($sort !== null) {
            $order[$sort] = $this->sortDirection($data[$this->getConfig('directionField')] ?? null);
        } elseif ($requested !== null && $requested !== '') {
            $this->logIgnoredSort([$this->ignoredSortField($requested)]);
        }
        $this->order($query, $order, $action);

        $event->setResult($query);
    }
}
