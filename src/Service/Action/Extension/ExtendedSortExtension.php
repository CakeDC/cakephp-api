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
use JsonException;

class ExtendedSortExtension extends Extension implements EventListenerInterface
{
    use SortableTrait;

    /**
     * Default settings
     *
     * - `order`: default order. It is applied after the request sort as a tie-breaker, or alone when the request has no valid sort entry.
     * - `sortableFields`: allowed sort fields. When empty, only action table columns the entity does not hide are allowed.
     *
     * @var array
     */
    protected array $_defaultConfig = [
        'sortField' => 'sort',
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

        $sort = [];
        $sortField = $this->getConfig('sortField');
        if (!empty($data[$sortField]) && is_string($data[$sortField])) {
            try {
                $sort = json_decode($data[$sortField], true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                $this->logIgnoredSort([sprintf('invalid sort JSON %s', $this->logValue($data[$sortField]))], false);
                $sort = [];
            }
        }

        $order = [];
        $ignored = [];
        foreach (is_array($sort) ? $sort : [] as $field => $direction) {
            $sortField = $this->sortField($action, $field);
            if ($sortField !== null) {
                $order[$sortField] = $this->sortDirection($direction);
            } elseif (is_int($field)) {
                $ignored[] = sprintf(
                    'list entry %s (use the object form {"field": "asc"})',
                    $this->logValue($direction),
                );
            } else {
                $ignored[] = $this->ignoredSortField($field);
            }
        }
        $this->logIgnoredSort($ignored);
        $this->order($query, $order, $action);

        $event->setResult($query);
    }
}
