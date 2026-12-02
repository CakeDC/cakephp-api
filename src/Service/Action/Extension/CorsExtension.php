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
 * Class CorsExtension
 *
 * @package CakeDC\Api\Service\Action\Extension
 */
class CorsExtension extends Extension implements EventListenerInterface
{
    /**
     * Events supported by this extension.
     *
     * @return array
     */
    public function implementedEvents(): array
    {
        return [
            'Action.beforeProcess' => 'onAction',
        ];
    }

    /**
     * new entity
     *
     * @param \Cake\Event\Event $Event An Event instance
     * @return void
     */
    public function onAction(Event $Event): void
    {
        $action = $Event->getSubject();
        $request = $action->getService()->getRequest();
        $response = $action->getService()->getResponse();
        $defaultMethods = ['GET', 'POST', 'PUT', 'DELETE', 'OPTIONS', 'HEAD', 'PATCH'];
        $action->getService()->setResponse(
            $response->cors($request)
                 ->allowOrigin($this->getConfig('origin') ?: ['*'])
                 ->allowMethods($this->getConfig('methods') ?: $defaultMethods)
                 ->allowHeaders($this->getConfig('headers') ?: [
                     'X-CSRF-Token',
                     'Content-Type',
                     'Access-Control-Allow-Headers',
                     'Access-Control-Allow-Origin',
                     'Authorization',
                     'X-Requested-With',
                 ])
                 ->allowCredentials()
                 ->maxAge($this->getConfig('maxAge') ?: 300)
                 ->build(),
        );
    }
}
