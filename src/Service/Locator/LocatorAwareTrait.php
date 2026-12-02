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

namespace CakeDC\Api\Service\Locator;

use CakeDC\Api\Service\ServiceRegistry;

/**
 * Contains method for setting and accessing LocatorInterface instance
 */
trait LocatorAwareTrait
{
    /**
     * Service locator instance
     *
     * @var \CakeDC\Api\Service\Locator\LocatorInterface
     */
    protected $serviceLocator;

    /**
     * Sets the service locator.
     *
     * @param \CakeDC\Api\Service\Locator\LocatorInterface $serviceLocator LocatorInterface instance.
     * @return self
     */
    public function setServiceLocator(LocatorInterface $serviceLocator): self
    {
        $this->serviceLocator = $serviceLocator;

        return $this;
    }

    /**
     * Gets the service locator, by default the one of ServiceRegistry.
     *
     * @return \CakeDC\Api\Service\Locator\LocatorInterface
     */
    public function getServiceLocator(): LocatorInterface
    {
        if (!$this->serviceLocator) {
            $this->serviceLocator = ServiceRegistry::getServiceLocator();
        }

        return $this->serviceLocator;
    }
}
