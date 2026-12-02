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
namespace CakeDC\Api\Service;

use CakeDC\Api\Service\Locator\LocatorInterface;
use CakeDC\Api\Service\Locator\ServiceLocator;

class ServiceRegistry
{
    /**
     * LocatorInterface implementation instance.
     */
    protected static ?LocatorInterface $locator = null;

    /**
     * Default LocatorInterface implementation class.
     */
    protected static string $defaultLocatorClass = ServiceLocator::class;

    /**
     * Returns a singleton instance of LocatorInterface implementation.
     *
     * @return \CakeDC\Api\Service\Locator\LocatorInterface
     */
    public static function getServiceLocator(): LocatorInterface
    {
        if (!static::$locator instanceof LocatorInterface) {
            static::$locator = new static::$defaultLocatorClass();
        }

        return static::$locator;
    }

    /**
     * Sets singleton instance of LocatorInterface implementation.
     *
     * @param \CakeDC\Api\Service\Locator\LocatorInterface $serviceLocator Instance of a locator to use.
     * @return void
     */
    public static function setServiceLocator(LocatorInterface $serviceLocator): void
    {
        static::$locator = $serviceLocator;
    }
}
