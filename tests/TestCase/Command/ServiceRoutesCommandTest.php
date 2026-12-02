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

namespace CakeDC\Api\Test\TestCase\Command;

use Cake\AttributeResolver\AttributeResolver;
use Cake\Command\Command;
use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\TestSuite\TestCase;
use CakeDC\Api\Command\ServiceRoutesCommand;
use CakeDC\Api\Service\ServiceRegistry;
use CakeDC\Api\Test\ConfigTrait;

class ServiceRoutesCommandTest extends TestCase
{
    use ConsoleIntegrationTestTrait;
    use ConfigTrait;

    /**
     * setUp method
     */
    protected function setUp(): void
    {
        $this->_publicAccess();
        parent::setUp();
    }

    /**
     * tearDown method
     */
    protected function tearDown(): void
    {
        parent::tearDown();
        ServiceRegistry::getServiceLocator()->clear();
        AttributeResolver::drop('default');
    }

    /**
     * Test help output
     */
    public function testServiceRoutesHelp(): void
    {
        $this->exec('service routes -h');
        $this->assertExitCode(Command::CODE_SUCCESS);
        $this->assertOutputContains('Display all routes in a service');
        $this->assertErrorEmpty();
    }

    /**
     * Test basic route listing
     */
    public function testServiceRoutesList(): void
    {
        $this->exec('service routes Articles');
        $this->assertExitCode(Command::CODE_SUCCESS);

        // Assert table header
        $this->assertOutputContainsRow($this->getHeaderRow());

        // Assert all routes
        foreach ($this->getArticleRoutes() as $route) {
            $this->assertOutputContainsRow($route);
        }
    }

    private function getHeaderRow(): array
    {
        return [
            '<info>Route name</info>',
            '<info>Method(s)</info>',
            '<info>URI template</info>',
            '<info>Service</info>',
            '<info>Action</info>',
            '<info>Plugin</info>',
        ];
    }

    /**
     * Test attribute-declared routes are printed by the command.
     */
    public function testServiceRoutesListsAttributeRoutes(): void
    {
        if (AttributeResolver::getConfig('default') !== null) {
            AttributeResolver::clear('default');
            AttributeResolver::drop('default');
        }
        AttributeResolver::setConfig('default', [
            'paths' => ['tests/App/Service/*.php', 'tests/App/Service/**/*.php'],
            'cache' => false,
        ]);

        $this->exec('service routes attributes');
        $this->assertExitCode(Command::CODE_SUCCESS);

        $this->assertOutputContainsRow($this->getHeaderRow());
        $this->assertOutputContainsRow([
            'attributes:featured',
            'GET',
            '/attributes/featured',
            'attributes',
            'featured',
            '',
        ]);
        $this->assertOutputContainsRow([
            'attributes:index',
            'GET',
            '/attributes',
            'attributes',
            'index',
            '',
        ]);

        // route with a {id} placeholder
        $this->assertOutputContainsRow([
            'attributes:item',
            'GET',
            '/attributes/item/{id}',
            'attributes',
            'item',
            '',
        ]);

        // add is excluded by ApiResource(only: ...) and must not be printed
        $this->assertOutputNotContains('attributes:add');
    }

    /**
     * Test the command name.
     */
    public function testDefaultName(): void
    {
        $this->assertSame('service routes', ServiceRoutesCommand::defaultName());
    }

    /**
     * Test the service argument is required.
     */
    public function testServiceArgumentRequired(): void
    {
        $this->exec('service routes');
        $this->assertExitCode(Command::CODE_ERROR);
        $this->assertErrorContains('Missing required argument');
    }

    /**
     * Test verbose mode adds a Defaults column with the sorted route defaults as JSON.
     */
    public function testServiceRoutesVerbose(): void
    {
        $this->exec('service routes core_collision -v');
        $this->assertExitCode(Command::CODE_SUCCESS);
        $this->assertOutputContainsRow([...$this->getHeaderRow(), '<info>Defaults</info>']);
        $this->assertOutputContainsRow([
            'core_collision:view',
            'GET',
            '/core-collision/{id}',
            'core_collision',
            'view',
            '',
            '{"_method":"GET","action":"view","controller":"core_collision","map":',
        ]);
    }

    /**
     * Test routes are listed in definition order by default and by name with --sort.
     */
    public function testServiceRoutesSort(): void
    {
        $this->exec('service routes core_collision');
        $this->assertExitCode(Command::CODE_SUCCESS);
        $this->assertSame(
            ['core_collision:view', 'core_collision:index', 'core_collision:listing'],
            $this->routeNames($this->mainTable()),
        );

        $this->exec('service routes core_collision --sort');
        $this->assertExitCode(Command::CODE_SUCCESS);
        $this->assertSame(
            ['core_collision:index', 'core_collision:listing', 'core_collision:view'],
            $this->routeNames($this->mainTable()),
        );

        $this->exec('service routes core_collision -s');
        $this->assertExitCode(Command::CODE_SUCCESS);
        $this->assertSame(
            ['core_collision:index', 'core_collision:listing', 'core_collision:view'],
            $this->routeNames($this->mainTable()),
        );
    }

    /**
     * Test colliding routes are reported in a second table with the same columns as the route list.
     */
    public function testServiceRoutesCollisions(): void
    {
        $this->exec('service routes core_collision');
        $this->assertExitCode(Command::CODE_SUCCESS);
        $this->assertErrorContains('The following possible route collisions were detected.');

        $collisions = $this->collisionTable();
        $this->assertMatchesRegularExpression($this->rowPattern($this->getHeaderRow()), $collisions);
        $this->assertSame(['core_collision:index', 'core_collision:listing'], $this->routeNames($collisions));
        $this->assertMatchesRegularExpression($this->rowPattern([
            'core_collision:index',
            'GET',
            '/core-collision',
            'core_collision',
            'index',
            '',
        ]), $collisions);
        $this->assertMatchesRegularExpression($this->rowPattern([
            'core_collision:listing',
            'GET',
            '/core-collision',
            'core_collision',
            'listing',
            '',
        ]), $collisions);
    }

    /**
     * Test the collision table keeps the base columns in verbose mode.
     */
    public function testServiceRoutesCollisionsVerbose(): void
    {
        $this->exec('service routes core_collision -v');
        $this->assertExitCode(Command::CODE_SUCCESS);

        $collisions = $this->collisionTable();
        $this->assertMatchesRegularExpression($this->rowPattern($this->getHeaderRow()), $collisions);
        $this->assertStringNotContainsString('Defaults', $collisions);
        $this->assertMatchesRegularExpression($this->rowPattern([
            'core_collision:listing',
            'GET',
            '/core-collision',
            'core_collision',
            'listing',
            '',
        ]), $collisions);
    }

    /**
     * Test no collision warning is printed for a service without colliding routes.
     */
    public function testServiceRoutesWithoutCollisions(): void
    {
        $this->exec('service routes articles');
        $this->assertExitCode(Command::CODE_SUCCESS);
        $this->assertErrorEmpty();
        $this->assertCount(2, explode('<info>Route name</info>', $this->_out->output()));
    }

    /**
     * Returns the first table of the output: the route list.
     */
    private function mainTable(): string
    {
        $parts = explode('<info>Route name</info>', $this->_out->output());

        return '| <info>Route name</info>' . $parts[1];
    }

    /**
     * Returns the second table of the output: the collision list.
     */
    private function collisionTable(): string
    {
        $this->assertErrorContains('The following possible route collisions were detected.');
        $parts = explode('<info>Route name</info>', $this->_out->output());
        $this->assertCount(3, $parts);

        return '| <info>Route name</info>' . $parts[2];
    }

    /**
     * Returns the route names listed in the first column of a table, in order.
     */
    private function routeNames(string $table): array
    {
        preg_match_all('/^\| (core_collision:\w+)\s+\|/m', $table, $matches);

        return $matches[1];
    }

    /**
     * Builds a pattern that matches a complete table row with exactly the given cells.
     */
    private function rowPattern(array $row): string
    {
        $cells = array_map(fn(string $cell): string => preg_quote($cell, '/'), $row);

        return '/^\|\s+' . implode('\s+\|\s+', $cells) . '\s+\|$/m';
    }

    private function getArticleRoutes(): array
    {
        return [
            [
                'articles:untag',
                'PUT, POST',
                '/articles/untag/{id}',
                'articles',
                'untag',
                '',
            ],
            [
                'articles:tag',
                'PUT, POST',
                '/articles/tag/{id}',
                'articles',
                'tag',
                '',
            ],
            [
                'articles:view',
                'GET',
                '/articles/{id}',
                'articles',
                'view',
                '',
            ],
            [
                'articles:edit',
                'PUT, PATCH',
                '/articles/{id}',
                'articles',
                'edit',
                '',
            ],
            [
                'articles:delete',
                'DELETE',
                '/articles/{id}',
                'articles',
                'delete',
                '',
            ],
            [
                'articles:describe',
                'OPTIONS',
                '/articles/{id}',
                'articles',
                'describe',
                '',
            ],
            [
                'articles:index',
                'GET',
                '/articles',
                'articles',
                'index',
                '',
            ],
            [
                'articles:add',
                'POST',
                '/articles',
                'articles',
                'add',
                '',
            ],
            [
                'articles:describe',
                'OPTIONS',
                '/articles',
                'articles',
                'describe',
                '',
            ],
        ];
    }
}
