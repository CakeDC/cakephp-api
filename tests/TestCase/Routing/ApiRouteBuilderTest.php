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

namespace CakeDC\Api\Test\TestCase\Routing;

use Cake\Routing\RouteBuilder;
use Cake\Routing\RouteCollection;
use CakeDC\Api\Routing\ApiRouteBuilder;
use CakeDC\Api\Routing\ApiRouter;
use CakeDC\Api\TestSuite\TestCase;

/**
 * Checks the per-route options of `ApiRouteBuilder::resources()` map entries.
 */
class ApiRouteBuilderTest extends TestCase
{
    /**
     * Connects the resource routes and returns them in connection order.
     *
     * @param class-string<\Cake\Routing\RouteBuilder> $className Route builder class.
     * @param array $options Resource options.
     * @param bool $nested Whether to connect a nested resource.
     * @return list<array{string, array, array}>
     */
    protected function connect(string $className, array $options, bool $nested = false): array
    {
        $collection = new RouteCollection();
        $builder = new $className($collection, '/', ['scoped' => 'yes']);
        $callback = $nested ? function (RouteBuilder $routes): void {
            $routes->resources('Comments');
        } : null;
        $builder->resources('Articles', $options, $callback);

        $routes = [];
        foreach ($collection->routes() as $route) {
            $routes[] = [$route->template, $route->defaults, $route->options];
        }

        return $routes;
    }

    public function testApiRouterCreatesApiRouteBuilder(): void
    {
        ApiRouter::reload();

        $this->assertInstanceOf(ApiRouteBuilder::class, ApiRouter::createRouteBuilder('/'));
    }

    public function testMapWithoutRouteOptionsConnectsLikeRouteBuilder(): void
    {
        $options = [
            'map' => [
                'featured' => ['method' => 'GET', 'path' => 'featured', 'action' => 'featured'],
                'view' => ['method' => 'GET', 'path' => '{id}', 'action' => 'show'],
            ],
            'connectOptions' => ['id' => '[0-9]+'],
        ];

        $this->assertSame(
            $this->connect(RouteBuilder::class, $options, true),
            $this->connect(ApiRouteBuilder::class, $options, true),
        );
    }

    public function testRouteOptionsAreApplied(): void
    {
        $routes = $this->connect(ApiRouteBuilder::class, [
            'only' => ['lookup'],
            'map' => [
                'lookup' => [
                    'method' => ['GET'],
                    'path' => 'lookup/{code}',
                    'action' => 'lookup',
                    'flag' => 'on',
                    'patterns' => ['code' => '[0-9]+'],
                    'pass' => ['code'],
                    'name' => 'articlesLookup',
                ],
            ],
            'connectOptions' => ['code' => '[a-z]+', 'other' => '[a-z]+'],
        ]);

        $this->assertCount(1, $routes);
        [$template, $defaults, $options] = $routes[0];
        $this->assertSame('/articles/lookup/{code}', $template);
        $this->assertSame('lookup', $defaults['action']);
        $this->assertSame('on', $defaults['flag']);
        $this->assertSame('yes', $defaults['scoped']);
        $this->assertSame('[0-9]+', $options['code']);
        $this->assertSame('[a-z]+', $options['other']);
        $this->assertSame(['code'], $options['pass']);
        $this->assertSame('articlesLookup', $options['_name']);
    }

    public function testRouteOrderOnlyAndNestingAreKept(): void
    {
        $plain = [
            'only' => ['index', 'view', 'first', 'second', 'third'],
            'map' => [
                'first' => ['method' => 'GET', 'path' => 'first/{code}', 'action' => 'first'],
                'view' => ['method' => 'GET', 'path' => '{id}', 'action' => 'view'],
                'second' => ['method' => 'GET', 'path' => 'second', 'action' => 'second'],
                'third' => ['method' => 'GET', 'path' => '{code}/third', 'action' => 'third'],
                'skipped' => ['method' => 'GET', 'path' => 'skipped', 'action' => 'skipped'],
            ],
        ];
        $custom = $plain;
        $custom['map']['first']['patterns'] = ['code' => '[0-9]+'];
        $custom['map']['view']['pass'] = [];

        $expected = array_map(
            fn(array $route): string => $route[0],
            $this->connect(RouteBuilder::class, $plain, true),
        );
        $routes = $this->connect(ApiRouteBuilder::class, $custom, true);

        $this->assertSame($expected, array_map(fn(array $route): string => $route[0], $routes));
        // in parse order: longest static path first, then connection order
        $this->assertSame([
            '/articles/second',
            '/articles/first/{code}',
            '/articles/{id}',
            '/articles/{code}/third',
            '/articles/{article_id}/comments',
            '/articles/{article_id}/comments',
            '/articles/{article_id}/comments/{id}',
            '/articles/{article_id}/comments/{id}',
            '/articles/{article_id}/comments/{id}',
            '/articles',
        ], $expected);
        $this->assertSame('[0-9]+', $routes[1][2]['code']);
        $this->assertSame([], $routes[2][2]['pass']);
        $this->assertSame(['id'], $routes[3][2]['pass']);
    }
}
