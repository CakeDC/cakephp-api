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

namespace CakeDC\Api\Routing;

use Cake\Routing\RouteBuilder;
use Cake\Utility\Inflector;
use Closure;
use Override;

/**
 * Route builder of the API services.
 *
 * `RouteBuilder::resources()` reads only `method`, `path` and `action` from a `map`
 * entry. Here a `map` entry can also carry the route options of that one route:
 *
 * - `patterns` - regular expressions of the route placeholders,
 * - `pass` - the placeholders passed to the action, instead of `['id']`,
 * - `name` - the route name,
 * - any other key - a route default.
 *
 * Resources whose `map` entries have none of these are connected by
 * `RouteBuilder::resources()` unchanged.
 */
class ApiRouteBuilder extends RouteBuilder
{
    /**
     * Keys of a `map` entry read by `RouteBuilder::resources()`.
     *
     * @var list<string>
     */
    protected const array RESOURCE_KEYS = ['method', 'path', 'action'];

    /**
     * Keys of a `map` entry that are route options rather than route defaults.
     *
     * @var list<string>
     */
    protected const array ROUTE_OPTION_KEYS = ['patterns', 'pass', 'name'];

    /**
     * Generate REST resource routes for the given controller(s).
     *
     * When a `map` entry carries route options, every route of the resource is
     * connected on its own, in the order `RouteBuilder::resources()` connects them.
     *
     * @param string $name A controller name to connect resource routes for.
     * @param \Closure|array $options Options to use when generating REST routes, or a callback.
     * @param \Closure|null $callback An optional callback to be executed in a nested scope.
     * @return $this
     */
    #[Override]
    public function resources(string $name, Closure|array $options = [], ?Closure $callback = null)
    {
        if (!is_array($options) || !$this->hasRouteOptions((array)($options['map'] ?? []))) {
            return parent::resources($name, $options, $callback);
        }

        $options += [
            'connectOptions' => [],
            'inflect' => 'dasherize',
            'only' => [],
            'path' => null,
        ];
        $resourceMap = array_merge(static::$_resourceMap, $options['map']);
        $only = (array)$options['only'];
        if ($only === []) {
            $only = array_keys($resourceMap);
        }

        foreach (array_keys($resourceMap) as $alias) {
            if (in_array($alias, $only, true)) {
                $this->connectResource($name, (string)$alias, $options);
            }
        }

        if ($callback instanceof Closure) {
            $path = $options['path'];
            if (empty($path)) {
                $method = $options['inflect'];
                $path = Inflector::$method($name);
            }
            $idName = Inflector::singularize(Inflector::underscore($name)) . '_id';
            $this->scope('/' . $path . '/{' . $idName . '}', [], $callback);
        }

        return $this;
    }

    /**
     * Check whether any `map` entry carries route options.
     *
     * @param array $map Resource map.
     * @return bool
     */
    protected function hasRouteOptions(array $map): bool
    {
        foreach ($map as $entry) {
            if (array_diff_key((array)$entry, array_flip(static::RESOURCE_KEYS)) !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * Connect one route of a resource with the route options of its `map` entry.
     *
     * @param string $name A controller name to connect resource routes for.
     * @param string $alias Resource map key.
     * @param array $options Resource options.
     * @return void
     */
    protected function connectResource(string $name, string $alias, array $options): void
    {
        $entry = (array)($options['map'][$alias] ?? []);
        $resource = ['only' => [$alias], 'map' => []] + $options;
        if (isset($options['map'][$alias])) {
            $resource['map'] = [$alias => array_intersect_key($entry, array_flip(static::RESOURCE_KEYS))];
        }

        $connectOptions = (array)($entry['patterns'] ?? []);
        if (isset($entry['pass'])) {
            $connectOptions['pass'] = (array)$entry['pass'];
        }
        if (isset($entry['name'])) {
            $connectOptions['_name'] = $entry['name'];
        }
        $resource['connectOptions'] = $connectOptions + $options['connectOptions'];

        $defaults = array_diff_key($entry, array_flip([...static::RESOURCE_KEYS, ...static::ROUTE_OPTION_KEYS]));
        if ($defaults === []) {
            parent::resources($name, $resource);

            return;
        }

        $this->scope('/', $defaults, function (RouteBuilder $routes) use ($name, $resource): void {
            $routes->resources($name, $resource);
        });
    }
}
