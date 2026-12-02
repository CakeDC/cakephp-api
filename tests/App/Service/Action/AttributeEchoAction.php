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

namespace CakeDC\Api\Test\App\Service\Action;

use CakeDC\Api\Service\Action\Action;

/**
 * Base for attribute routing test actions: reports which action class ran,
 * under which action name and HTTP method, and the matched route params.
 */
abstract class AttributeEchoAction extends Action
{
    /**
     * Route params reported back to the client.
     *
     * @var list<string>
     */
    protected const array ROUTE_KEYS = ['id', 'code', 'tier', 'origin', 'flag', 'pass', '_name'];

    /**
     * @inheritDoc
     */
    public function validates(): bool
    {
        return true;
    }

    /**
     * @inheritDoc
     */
    public function execute(): mixed
    {
        $route = (array)$this->getRoute();

        return [
            'class' => static::class,
            'action' => $this->getName(),
            'method' => $this->getService()->getRequest()->getMethod(),
            'route' => array_intersect_key($route, array_flip(static::ROUTE_KEYS)),
        ];
    }
}
