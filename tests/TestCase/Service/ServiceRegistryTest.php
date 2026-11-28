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

namespace CakeDC\Api\Test\TestCase\Service\Action;

use CakeDC\Api\Service\Locator\ServiceLocator;
use CakeDC\Api\Service\Service;
use CakeDC\Api\Service\ServiceRegistry;
use CakeDC\Api\Test\ConfigTrait;
use CakeDC\Api\TestSuite\TestCase;
use ReflectionProperty;

class ServiceRegistryTest extends TestCase
{
    use ConfigTrait;

    public $request;

    public $response;

    /**
     * setUp method
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
    }

    /**
     * tearDown method
     *
     * @return void
     */
    protected function tearDown(): void
    {
        ServiceRegistry::getServiceLocator()->clear();
        parent::tearDown();
    }

    /**
     * Test load value method
     *
     * @return void
     */
    public function testLoad(): void
    {
        $this->_initializeRequest([
            'params' => [
                'service' => 'authors',
            ],
        ]);
        $service = $this->request->getParam('service');
        $options = [
            'version' => null,
            'service' => $service,
            'request' => $this->request,
            'response' => $this->response,
            'baseUrl' => '/authors',
        ];
        $Service = ServiceRegistry::getServiceLocator()->get($service, $options);
        $this->assertTrue($Service instanceof Service);
        $this->assertEquals('authors', $Service->getName());
    }

    /**
     * Test load value method
     *
     * @return void
     */
    public function testLoadNested(): void
    {
        $this->_initializeRequest([
            'params' => [
                'service' => 'authors',
                'pass' => [
                    '1',
                    'articles',
                ],
            ],
        ]);
        $service = 'authors';
        $options = [
            'version' => null,
            'service' => $service,
            'request' => $this->request,
            'response' => $this->response,
            'baseUrl' => '/authors/1/articles',
        ];
        $Service = ServiceRegistry::getServiceLocator()->get($service, $options);
        $this->assertTrue($Service instanceof Service);
        $this->assertTextEquals('/authors/1/articles', $Service->getBaseUrl());
    }

    /**
     * A locator set on the registry is returned until another one is set.
     *
     * @return void
     */
    public function testSetServiceLocator(): void
    {
        $original = ServiceRegistry::getServiceLocator();
        $locator = new ServiceLocator();
        try {
            ServiceRegistry::setServiceLocator($locator);
            $this->assertSame($locator, ServiceRegistry::getServiceLocator());
        } finally {
            ServiceRegistry::setServiceLocator($original);
        }
        $this->assertSame($original, ServiceRegistry::getServiceLocator());
    }

    /**
     * Without a locator, the default locator class is created once and then reused.
     *
     * @return void
     */
    public function testDefaultLocatorIsCreatedLazily(): void
    {
        $original = ServiceRegistry::getServiceLocator();
        $property = new ReflectionProperty(ServiceRegistry::class, 'locator');
        try {
            $property->setValue(null, null);
            $locator = ServiceRegistry::getServiceLocator();
            $this->assertInstanceOf(ServiceLocator::class, $locator);
            $this->assertNotSame($original, $locator);
            $this->assertSame($locator, ServiceRegistry::getServiceLocator());
        } finally {
            ServiceRegistry::setServiceLocator($original);
        }
    }
}
