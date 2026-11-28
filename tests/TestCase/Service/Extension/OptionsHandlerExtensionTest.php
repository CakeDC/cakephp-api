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

namespace CakeDC\Api\Test\TestCase\Service\Extension;

use Cake\Event\Event;
use Cake\Http\ServerRequest;
use CakeDC\Api\Service\Action\Result;
use CakeDC\Api\Service\Extension\OptionsHandlerExtension;
use CakeDC\Api\Service\ExtensionRegistry;
use CakeDC\Api\Service\FallbackService;
use CakeDC\Api\TestSuite\TestCase;

class OptionsHandlerExtensionTest extends TestCase
{
    /**
     * Builds the articles service for a request with the given method and origin.
     *
     * @param string $method HTTP method.
     * @return \CakeDC\Api\Service\FallbackService
     */
    protected function service(string $method): FallbackService
    {
        $request = new ServerRequest([
            'url' => '/articles',
            'environment' => [
                'REQUEST_METHOD' => $method,
                'HTTP_ORIGIN' => 'http://foobar.com',
            ],
        ]);

        return new FallbackService(['service' => 'articles', 'request' => $request]);
    }

    /**
     * Calls the listener directly, outside the event manager.
     *
     * @param \CakeDC\Api\Service\FallbackService $service Service.
     * @param bool $force Force flag of the event.
     * @return \Cake\Event\Event
     */
    protected function dispatch(FallbackService $service, bool $force = false): Event
    {
        $extension = new OptionsHandlerExtension(new ExtensionRegistry($service));
        $event = new Event('Service.beforeDispatch', $service, ['service' => $service, 'force' => $force]);
        $extension->onDispatch($event);

        return $event;
    }

    public function testImplementedEvents(): void
    {
        $extension = new OptionsHandlerExtension(new ExtensionRegistry());

        $this->assertSame(['Service.beforeDispatch' => 'onDispatch'], $extension->implementedEvents());
    }

    public function testOptionsRequestSetsEventResult(): void
    {
        $service = $this->service('OPTIONS');

        $event = $this->dispatch($service);

        // the result is set on the event, as returning it from a listener is deprecated since CakePHP 5.2
        $this->assertInstanceOf(Result::class, $event->getResult());
        $this->assertSame($service->getResult(), $event->getResult());
        $this->assertNull($event->getResult()->getData());
        $this->assertSame(200, $event->getResult()->getCode());
        $this->assertSame('*', $service->getResponse()->getHeaderLine('Access-Control-Allow-Origin'));
    }

    public function testOtherRequestIsIgnored(): void
    {
        $service = $this->service('GET');

        $event = $this->dispatch($service);

        $this->assertNull($event->getResult());
        $this->assertFalse($service->getResponse()->hasHeader('Access-Control-Allow-Origin'));
    }

    public function testForceAddsCorsHeadersToOtherRequest(): void
    {
        $service = $this->service('GET');

        $event = $this->dispatch($service, true);

        $this->assertInstanceOf(Result::class, $event->getResult());
        $this->assertSame('*', $service->getResponse()->getHeaderLine('Access-Control-Allow-Origin'));
    }
}
