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

namespace CakeDC\Api\Test\TestCase\Service;

use CakeDC\Api\Service\Locator\LocatorAwareTrait;
use CakeDC\Api\Service\Locator\LocatorInterface;
use CakeDC\Api\Service\ServiceRegistry;
use CakeDC\Api\TestSuite\TestCase;

/**
 * Application classes get the service locator through LocatorAwareTrait.
 */
class LocatorAwareTraitTest extends TestCase
{
    /**
     * @return object
     */
    protected function locatorAware(): object
    {
        return new class {
            use LocatorAwareTrait;
        };
    }

    public function testDefaultsToTheServiceRegistryLocator(): void
    {
        $this->assertSame(ServiceRegistry::getServiceLocator(), $this->locatorAware()->getServiceLocator());
    }

    public function testSetServiceLocatorReplacesItForThatObjectOnly(): void
    {
        $locator = $this->createStub(LocatorInterface::class);
        $object = $this->locatorAware();
        $other = $this->locatorAware();

        $this->assertSame($object, $object->setServiceLocator($locator));
        $this->assertSame($locator, $object->getServiceLocator());
        $this->assertSame(ServiceRegistry::getServiceLocator(), $other->getServiceLocator());
    }
}
