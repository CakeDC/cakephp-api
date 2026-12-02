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

namespace CakeDC\Api\Test\TestCase\Model;

use Cake\Database\Connection;
use Cake\Database\Driver\Sqlite;
use Cake\Datasource\ConnectionManager;
use CakeDC\Api\TestSuite\TestCase;
use Migrations\Migrations;

/**
 * The tests build their tables from tests/schema.php, applications from the plugin migrations.
 * This keeps the two in step, so a test cannot pass against a column the migrations do not create.
 */
class MigrationsSchemaTest extends TestCase
{
    protected const CONNECTION = 'test_api_migrations';

    protected function setUp(): void
    {
        parent::setUp();
        ConnectionManager::setConfig(self::CONNECTION, [
            'className' => Connection::class,
            'driver' => Sqlite::class,
            'database' => ':memory:',
        ]);
    }

    protected function tearDown(): void
    {
        ConnectionManager::drop(self::CONNECTION);
        parent::tearDown();
    }

    /**
     * Returns the tables of tests/schema.php, keyed by table name.
     *
     * @return array<string, array<string, mixed>>
     */
    protected function testSchema(): array
    {
        $tables = [];
        foreach (include dirname(__DIR__, 2) . DS . 'schema.php' as $table) {
            $tables[$table['table']] = $table;
        }

        return $tables;
    }

    public function testMigrationsMatchTheTestSchema(): void
    {
        $migrations = new Migrations(['connection' => self::CONNECTION, 'plugin' => 'CakeDC/Api']);
        $this->assertTrue($migrations->migrate());

        $collection = ConnectionManager::get(self::CONNECTION)->getSchemaCollection();
        $expected = $this->testSchema();
        foreach (['jwt_refresh_tokens', 'auth_store'] as $tableName) {
            $this->assertArrayHasKey($tableName, $expected, $tableName . ' is missing from tests/schema.php');
            $migrated = $collection->describe($tableName);
            $columns = $expected[$tableName]['columns'];

            $this->assertEqualsCanonicalizing(array_keys($columns), $migrated->columns(), $tableName . ' columns');
            $this->assertSame(
                $expected[$tableName]['constraints']['primary']['columns'],
                $migrated->getPrimaryKey(),
                $tableName . ' primary key',
            );
            foreach ($columns as $name => $column) {
                $actual = $migrated->getColumn($name);
                $this->assertNotNull($actual, $tableName . '.' . $name);
                $this->assertSame($column['type'], $actual['type'], $tableName . '.' . $name . ' type');
                $this->assertSame($column['null'], $actual['null'], $tableName . '.' . $name . ' null');
                if ($column['type'] === 'string') {
                    $this->assertSame($column['length'], $actual['length'], $tableName . '.' . $name . ' length');
                }
            }
        }
    }
}
