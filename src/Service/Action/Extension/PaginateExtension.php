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

use Cake\Event\EventInterface;
use Cake\Event\EventListenerInterface;
use CakeDC\Api\Service\Action\Action;

/**
 * Class PaginateExtension
 *
 * @package CakeDC\Api\Service\Action\Extension
 */
class PaginateExtension extends Extension implements EventListenerInterface
{
    protected array $_defaultConfig = [
        'defaultLimit' => 20,
        'limitField' => 'limit',
        'pageField' => 'page',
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
            'Action.Crud.afterFindEntities' => 'afterFind',
        ];
    }

    /**
     * Find entities
     *
     * @param \Cake\Event\EventInterface $event An Event instance
     * @return void
     */
    public function findEntities(EventInterface $event): void
    {
        /** @var \CakeDC\Api\Service\Action\Action $action */
        $action = $event->getSubject();
        $query = $event->getData('query');
        if ($event->getResult()) {
            $query = $event->getResult();
        }
        $query->limit($this->limit($action));
        $query->page($this->page($action));

        $event->setResult($query);
    }

    /**
     * Returns current page.
     *
     * @param \CakeDC\Api\Service\Action\Action $action An Action instance
     * @return int
     */
    protected function page(Action $action): int
    {
        $data = $action->getData();
        $pageField = $this->getConfig('pageField');
        // Query::page() refuses a page below 1
        if (!empty($data[$pageField]) && is_numeric($data[$pageField]) && (int)$data[$pageField] >= 1) {
            return (int)$data[$pageField];
        }

        return 1;
    }

    /**
     * Returns current limit
     *
     * @param \CakeDC\Api\Service\Action\Action $action An Action instance
     * @return mixed
     */
    protected function limit(Action $action): mixed
    {
        $data = $action->getData();
        $limitField = $this->getConfig('limitField');
        $maxLimit = $action->getConfig($limitField);
        if (empty($maxLimit)) {
            $maxLimit = $this->getConfig('defaultLimit');
        }
        // a limit below 1 falls back to the maximum; a negative LIMIT is an SQL error or no limit at all
        $requested = empty($limitField) ? null : $data[$limitField] ?? null;
        if (is_numeric($requested) && (int)$requested >= 1) {
            return min((int)$requested, $maxLimit);
        }

        return $maxLimit;
    }

    /**
     * after find entities
     *
     * @param \Cake\Event\EventInterface $event An Event instance
     * @return void
     */
    public function afterFind(EventInterface $event): void
    {
        /** @var \CakeDC\Api\Service\Action\Action $action */
        $action = $event->getSubject();
        $query = $event->getData('query');
        $result = $action->getService()->getResult();
        $count = $query->count();
        $limit = $this->limit($action);
        $pagination = [
            'page' => $this->page($action),
            'limit' => $limit,
            'pages' => ceil($count / $limit),
            'count' => $count,
        ];
        $result->appendPayload('pagination', $pagination);
    }
}
