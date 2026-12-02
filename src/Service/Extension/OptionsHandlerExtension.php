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

use Cake\Event\EventInterface;
use Cake\Event\EventListenerInterface;
use CakeDC\Api\Service\Action\DummyAction;
use CakeDC\Api\Service\Action\Result;

/**
 * Class CorsExtension
 *
 * @package CakeDC\Api\Service\Extension
 */
class OptionsHandlerExtension extends Extension implements EventListenerInterface
{
    /**
     * Events supported by this extension.
     *
     * @return array
     */
    public function implementedEvents(): array
    {
        return [
            'Service.beforeDispatch' => 'onDispatch',
        ];
    }

    /**
     * Cors process before dispatch.
     *
     * The result is set on the event; the method itself always returns null.
     *
     * @param \Cake\Event\EventInterface $event An Event instance
     * @return \CakeDC\Api\Service\Action\Result|null
     * @throws \Exception
     */
    public function onDispatch(EventInterface $event): ?Result
    {
        /** @var \CakeDC\Api\Service\Service $service */
        $service = $event->getData('service');
        /** @var \Cake\Http\ServerRequest $request */
        $request = $service->getRequest();
        $force = $event->getData('force');

        if ($request->is('options') || $force === true) {
            $action = new DummyAction([
                'name' => 'options',
                'service' => $service,
                'route' => null,
                'Extension' => [
                    'CakeDC/Api.Cors',
                ],
            ]);
            $result = $service->getResult();
            $result->setData($action->process());
            $event->setResult($result);
        }

        return null;
    }
}
