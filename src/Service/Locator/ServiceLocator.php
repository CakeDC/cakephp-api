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

use Cake\Core\App;
use Cake\Core\Configure;
use Cake\Utility\Inflector;
use CakeDC\Api\Service\Service;
use RuntimeException;

/**
 * Provides a default registry/factory for Service objects.
 */
class ServiceLocator implements LocatorInterface
{
    /**
     * Configuration for aliases.
     */
    protected array $config = [];

    /**
     * Instances that belong to the registry.
     */
    protected array $instances = [];

    /**
     * Contains a list of Method objects that were created out of the
     * built-in Method class. The list is indexed by method names
     */
    protected array $fallbacked = [];

    /**
     * Contains a list of options that were passed to get() method.
     */
    protected array $options = [];

    /**
     * Stores a list of options to be used when instantiating an object
     * with a matching alias.
     *
     * @param array|string $alias Name of the alias or array to completely overwrite current config.
     * @param array|null $options list of options for the alias
     * @return \CakeDC\Api\Service\Locator\LocatorInterface
     * @throws \RuntimeException When you attempt to configure an existing table instance.
     */
    public function setConfig($alias, ?array $options = null): LocatorInterface
    {
        if (!is_string($alias)) {
            $this->config = $alias;

            return $this;
        }

        if (isset($this->instances[$alias])) {
            throw new RuntimeException(sprintf(
                'You cannot configure "%s", service has already been constructed.',
                $alias,
            ));
        }

        $this->config[$alias] = $options;

        return $this;
    }

    /**
     * Returns configuration for an alias or the full configuration array for all aliases.
     *
     * @param string|null $alias Alias to get config for, null for complete config.
     * @return array The config data.
     */
    public function getConfig(?string $alias = null): array
    {
        if ($alias === null) {
            return $this->config;
        }

        return $this->config[$alias] ?? [];
    }

    /**
     * Get a method instance from the registry.
     *
     * Methods are only created once until the registry is flushed.
     * This means that aliases must be unique across your application.
     * This is important because method associations are resolved at runtime
     * and cyclic references need to be handled correctly.
     *
     * The options that can be passed are the same as in `Method::__construct()`, but the
     * key `className` is also recognized.
     *
     * If $options does not contain `className` CakePHP will attempt to construct the
     * class name based on the alias. If this class does not exist,
     * then the default `CakeDC\OracleDriver\ORM\Method` class will be used. By setting the `className`
     * option you can define the specific class to use. This className can
     * use a plugin short class reference.
     *
     * If you use a `$name` that uses plugin syntax only the name part will be used as
     * key in the registry. This means that if two plugins, or a plugin and app provide
     * the same alias, the registry will only store the first instance.
     *
     * If no `method` option is passed, the method name will be the underscored version
     * of the provided $alias.
     *
     * If no `connection` option is passed the method's defaultConnectionName() method
     * will be called to get the default connection name to use.
     *
     * @param string $alias The alias name you want to get.
     * @param array $options The options you want to build the method with.
     *   If a method has already been loaded the options will be ignored.
     * @return \CakeDC\Api\Service\Service
     * @throws \RuntimeException When you try to configure an alias that already exists.
     */
    public function get(string $alias, array $options = []): Service
    {
        $alias = Inflector::camelize($alias);

        if (isset($this->instances[$alias]) && empty($options['refresh'])) {
            if ($options !== [] && !$this->compareOptions($alias, $options)) {
                throw new RuntimeException(sprintf(
                    'You cannot configure "%s", it already exists in the registry.',
                    $alias,
                ));
            }

            return $this->instances[$alias];
        }

        $this->options[$alias] = $options;
        [, $classAlias] = pluginSplit($alias);
        $options = ['alias' => $classAlias] + $options;

        if (isset($this->config[$alias])) {
            $options += $this->config[$alias];
        }

        if (empty($options['className'])) {
            $options['className'] = Inflector::camelize($alias);
        }

        $lookupMode = Configure::read('Api.lookupMode', 'underscore');
        $className = $this->lookupClassName($alias, $options);
        if (!$className && Configure::read('Api.useVersioning')) {
            // a version without its own class is served by the unversioned class, not the fallback
            $className = $this->lookupClassName($alias, ['unversioned' => true] + $options);
        }
        if ($className) {
            if ($lookupMode === 'dasherize') {
                $options['className'] = Inflector::camelize(Inflector::underscore($className));
                $options['service'] = Inflector::dasherize($alias);
            } else {
                $options['className'] = $className;
                $options['service'] = Inflector::underscore($alias);
            }
        } else {
            $fallbackClass = Configure::read('Api.ServiceFallback');
            if ($fallbackClass) {
                $options['className'] = $fallbackClass;

                if ($lookupMode === 'dasherize') {
                    $options['service'] = Inflector::dasherize($alias);
                } else {
                    $options['service'] = Inflector::underscore($alias);
                }
            }
        }

        $this->instances[$alias] = $this->create($options);

        return $this->instances[$alias];
    }

    /**
     * Whether the service has a class of its own for the version, such as `Service/v2/ArticlesService`.
     *
     * Without one, get() serves the version with the unversioned class, or with the fallback service.
     *
     * @param string $alias The service name.
     * @param string $version The version with its prefix, such as `v2`.
     * @return bool
     */
    public function hasVersionedClass(string $alias, string $version): bool
    {
        if (!Configure::read('Api.useVersioning')) {
            return false;
        }
        $alias = Inflector::camelize($alias);
        $options = ['version' => $version] + ($this->config[$alias] ?? []);
        if (empty($options['className'])) {
            $options['className'] = $alias;
        }

        return $this->lookupClassName($alias, $options) !== null;
    }

    /**
     * Finds the service class in the application, then in the lookup plugins.
     *
     * @param string $alias The alias name you want to get.
     * @param array $options Method options array.
     * @return string|null
     */
    protected function lookupClassName(string $alias, array $options): ?string
    {
        $className = $this->getClassName($alias, $options);
        if ($className || str_contains($options['className'], '.')) {
            return $className;
        }
        $lookupMode = Configure::read('Api.lookupMode', 'underscore');
        foreach (Configure::read('Api.serviceLookupPlugins') ?? ['CakeDC/Api'] as $candidate) {
            if ($lookupMode === 'dasherize') {
                $options['className'] = Inflector::camelize(Inflector::underscore($options['className']));
            }

            $options['className'] = $candidate . '.' . $options['className'];
            $className = $this->getClassName($alias, $options);
            if ($className) {
                return $className;
            }
        }

        return null;
    }

    /**
     * Gets the method class name.
     *
     * @param string $alias The alias name you want to get.
     * @param array $options Method options array.
     * @return string
     */
    protected function getClassName(string $alias, array $options = []): ?string
    {
        $version = '';
        if (Configure::read('Api.useVersioning') && empty($options['unversioned'])) {
            $versionPrefix = Configure::read('Api.versionPrefix');
            if (empty($versionPrefix)) {
                $versionPrefix = 'v';
            }
            $defaultVersion = (string)Configure::read('Api.defaultVersion');
            if (empty($options['version']) && $defaultVersion !== '') {
                $options['version'] = $versionPrefix . $defaultVersion;
            }
            if (!empty($options['version'])) {
                $version = '/' . $options['version'];
            }
        }
        if (empty($options['className'])) {
            $options['className'] = Inflector::camelize($alias);
        }

        return App::className($options['className'], 'Service' . $version, 'Service');
    }

    /**
     * Wrapper for creating method instances
     *
     * @param array $options The alias to check for.
     * @return \CakeDC\Api\Service\Service
     */
    protected function create(array $options): Service
    {
        return new $options['className']($options);
    }

    /**
     * @inheritDoc
     */
    public function exists(string $alias): bool
    {
        return isset($this->instances[$alias]);
    }

    /**
     * @inheritDoc
     */
    public function set(string $alias, Service $object): Service
    {
        return $this->instances[$alias] = $object;
    }

    /**
     * @inheritDoc
     */
    public function clear(): void
    {
        $this->instances = [];
        $this->config = [];
        $this->fallbacked = [];
    }

    /**
     * Returns the list of methods that were created by this registry that could
     * not be instantiated from a specific subclass. This method is useful for
     * debugging common mistakes when setting up associations or created new method
     * classes.
     *
     * @return array
     */
    public function genericInstances(): array
    {
        return $this->fallbacked;
    }

    /**
     * @inheritDoc
     */
    public function remove(string $alias): void
    {
        unset(
            $this->instances[$alias],
            $this->config[$alias],
            $this->fallbacked[$alias],
        );
    }

    /**
     * Compare services options.
     *
     * @param string $alias Service alias.
     * @param array $options Options.
     * @return bool
     */
    protected function compareOptions(string $alias, array $options): bool
    {
        $currentOptions = $this->options[$alias];
        unset($currentOptions['controller']);
        unset($options['controller']);

        return $currentOptions == $options;
    }
}
