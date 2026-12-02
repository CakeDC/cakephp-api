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

use ArrayAccess;
use Cake\Core\Configure;
use Cake\Utility\Hash;
use Cake\Utility\Inflector;
use CakeDC\Api\Service\Locator\ServiceLocator;

class ConfigReader
{
    /**
     * Builds service options.
     *
     * @param string $serviceName Service name.
     * @param string|null $version Version number.
     * @return array
     */
    public function serviceOptions(string $serviceName, ?string $version = null): array
    {
        $defaults = $this->checkServiceOptions('default.options');
        if (Configure::read('Api.useVersioning') && $version) {
            $versionDefaults = $this->checkServiceOptions($version . '.default.options');
            $options = $this->checkServiceOptions(sprintf('%s.%s.options', $version, $serviceName));
            $options = $this->mergeWithDefaults($options, $versionDefaults, true);
            if ($this->readsUnversionedOptions($serviceName, $version)) {
                // the keys under the version override the unversioned ones
                $unversioned = $this->checkServiceOptions($serviceName . '.options');
                $options = $this->mergeWithDefaults($options, $unversioned, true);
            }
        } else {
            $options = $this->checkServiceOptions($serviceName . '.options');
        }

        return $this->mergeWithDefaults($options, $defaults, true);
    }

    /**
     * Builds action options.
     *
     * @param string $serviceName A Service name.
     * @param string $actionName An Action name.
     * @param string|null $version Version number.
     * @return array
     */
    public function actionOptions(string $serviceName, string $actionName, ?string $version = null): array
    {
        $actionName = Inflector::camelize($actionName);
        $defaults = $this->checkServiceOptions('default.Action.default');
        $defaultByName = $this->checkServiceOptions('default.Action.' . $actionName);
        if (Configure::read('Api.useVersioning') && $version) {
            $versionDefaults = $this->checkServiceOptions($version . '.default.Action.default');
            $versionDefaultsByName = $this->checkServiceOptions(sprintf('%s.default.Action.%s', $version, $actionName));

            $byServiceDefault = $this->checkServiceOptions(sprintf('%s.%s.Action.default', $version, $serviceName));
            $byServiceOptions = $this->checkServiceOptions(
                sprintf('%s.%s.Action.%s', $version, $serviceName, $actionName),
            );

            $options = $this->mergeWithDefaults($byServiceOptions, $byServiceDefault);
            $options = $this->mergeWithDefaults($options, $versionDefaultsByName);
            $options = $this->mergeWithDefaults($options, $versionDefaults);
            if ($this->readsUnversionedOptions($serviceName, $version)) {
                // the keys under the version override the unversioned ones
                $unversioned = $this->mergeWithDefaults(
                    $this->checkServiceOptions(sprintf('%s.Action.%s', $serviceName, $actionName)),
                    $this->checkServiceOptions($serviceName . '.Action.default'),
                );
                $options = $this->mergeWithDefaults($unversioned, $options);
            }
        } else {
            $byServiceDefault = $this->checkServiceOptions($serviceName . '.Action.default');
            $byServiceOptions = $this->checkServiceOptions(sprintf('%s.Action.%s', $serviceName, $actionName));

            $options = $this->mergeWithDefaults($byServiceOptions, $byServiceDefault);
        }

        $options = $this->mergeWithDefaults($defaultByName, $options);

        return $this->mergeWithDefaults($defaults, $options);
    }

    /**
     * Whether a service of the version also reads the unversioned `Api.Service.<service>` keys.
     *
     * Two kinds of version do. The default version, which serves URLs without a version, so that
     * options an application set before it had versions keep applying to those URLs. And a version
     * without a service class of its own: the unversioned class serves it, and its options, such as
     * an extension that scopes the query, must not be skipped by asking for another version.
     *
     * @param string $serviceName Service name.
     * @param string $version Version with its prefix, such as `v1`.
     * @return bool
     */
    protected function readsUnversionedOptions(string $serviceName, string $version): bool
    {
        if ($this->isDefaultVersion($version)) {
            return true;
        }
        $locator = ServiceRegistry::getServiceLocator();

        // another locator decides on its own which class serves a version
        return $locator instanceof ServiceLocator && !$locator->hasVersionedClass($serviceName, $version);
    }

    /**
     * Whether the version is `Api.defaultVersion`, the one that serves URLs without a version.
     *
     * @param string $version Version with its prefix, such as `v1`.
     * @return bool
     */
    protected function isDefaultVersion(string $version): bool
    {
        $default = (string)Configure::read('Api.defaultVersion');

        return $default !== '' && $version === (Configure::read('Api.versionPrefix') ?: 'v') . $default;
    }

    /**
     * Check options existence by prefix.
     *
     * @param string $prefix Path prefix.
     * @return \ArrayAccess|array
     */
    protected function checkServiceOptions(string $prefix): ArrayAccess|array
    {
        $data = Configure::read('Api.Service');
        if (is_array($data) && Hash::check($data, $prefix)) {
            return Hash::extract($data, $prefix);
        }

        return [];
    }

    /**
     * Merge with defaults
     *
     * @param array $options An options.
     * @param array $defaults Default options.
     * @param bool $overwrite Overwrite flag.
     * @return array
     */
    protected function mergeWithDefaults(array $options, array $defaults, bool $overwrite = false): array
    {
        if ($overwrite) {
            foreach ($options as $key => $value) {
                if ($value !== null) {
                    unset($defaults[$key]);
                }
            }
        }

        return Hash::merge($options, $defaults);
    }
}
