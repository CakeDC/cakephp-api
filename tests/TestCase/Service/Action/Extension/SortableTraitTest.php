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

namespace CakeDC\Api\Test\TestCase\Service\Action\Extension;

use Cake\Log\Log;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\TableRegistry;
use CakeDC\Api\Service\Action\CrudAction;
use CakeDC\Api\Service\Action\Extension\SortExtension;
use CakeDC\Api\TestSuite\TestCase;
use ErrorException;

class SortableTraitTest extends TestCase
{
    protected array $fixtures = [
        'plugin.CakeDC/Api.Users',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Log::setConfig('sortable_test', ['className' => 'Array', 'scopes' => ['api'], 'levels' => ['debug']]);
    }

    protected function tearDown(): void
    {
        Log::drop('sortable_test');
        parent::tearDown();
    }

    public function testWithoutTableEmptySortableFieldsRejectsEverything(): void
    {
        // an action that is not a CrudAction has no table columns to fall back to
        $harness = new SortableHarness();
        $this->assertNull($harness->sortField(null, 'first_name'));
        $this->assertNull($harness->sortField(null, 'Authors.id'));
    }

    public function testWithoutTableOnlyListedFieldsAreAccepted(): void
    {
        $harness = new SortableHarness(['sortableFields' => ['first_name', 'Authors.id']]);
        $this->assertSame('first_name', $harness->sortField(null, 'first_name'));
        $this->assertSame('Authors.id', $harness->sortField(null, 'Authors.id'));
        $this->assertNull($harness->sortField(null, 'last_name'));
        $this->assertNull($harness->sortField(null, '(CASE WHEN 1=1 THEN first_name END)'));
    }

    public function testNonStringFieldIsRejected(): void
    {
        // `?sort[]=x` gives an array, and a JSON list or numeric key gives an int
        $harness = new SortableHarness(['sortableFields' => ['first_name', '0']]);
        $this->assertNull($harness->sortField(null, ['first_name']));
        $this->assertNull($harness->sortField(null, 0));
        $this->assertNull($harness->sortField(null, null));
    }

    public function testIgnoredSortIsLoggedAsOneJsonLine(): void
    {
        $harness = new SortableHarness();
        $harness->logIgnoredSort([$harness->ignoredSortField("last_name\ninjected"), $harness->ignoredSortField('bogus')]);

        $logs = Log::engine('sortable_test')->read();
        $this->assertCount(1, $logs);
        // JSON keeps the request's newline out of the log line
        $this->assertStringContainsString('ignored sort field "last_name\\ninjected", sort field "bogus".', $logs[0]);
        $this->assertStringNotContainsString("\ninjected", $logs[0]);
        $this->assertStringContainsString('sortableFields', $logs[0]);
    }

    public function testLongIgnoredListIsCapped(): void
    {
        $harness = new SortableHarness();
        $harness->logIgnoredSort(array_map(fn(int $i): string => $harness->ignoredSortField('f' . $i), range(1, 15)));

        $logs = Log::engine('sortable_test')->read();
        $this->assertCount(1, $logs);
        $this->assertStringContainsString('sort field "f10", 5 more.', $logs[0]);
        $this->assertStringNotContainsString('"f11"', $logs[0]);
    }

    public function testTenIgnoredEntriesAreAllListed(): void
    {
        // the list is cut only when it has more than ten entries
        $harness = new SortableHarness();
        $harness->logIgnoredSort(array_map(fn(int $i): string => $harness->ignoredSortField('f' . $i), range(1, 10)));

        $logs = Log::engine('sortable_test')->read();
        $this->assertCount(1, $logs);
        $this->assertStringContainsString('sort field "f9", sort field "f10".', $logs[0]);
        $this->assertStringNotContainsString(' more', $logs[0]);
    }

    public function testLogValueKeepsSlashesAndReplacesBytesThatAreNotUtf8(): void
    {
        $harness = new SortableHarness();
        $this->assertSame('"Authors/last_name"', $harness->logValue('Authors/last_name'));
        // a value that is not UTF-8 is still logged, with the bad byte replaced
        $this->assertSame('"a\\ufffdb"', $harness->logValue("a\xffb"));
        $this->assertSame('["title"]', $harness->logValue(['title']));
    }

    public function testLogValueIsCutAfterTwoHundredCharacters(): void
    {
        $harness = new SortableHarness();
        // 198 letters and the two quotes of the JSON string are exactly 200 characters: not cut
        $this->assertSame('"' . str_repeat('a', 198) . '"', $harness->logValue(str_repeat('a', 198)));
        // one character more: the first 200 characters and three dots
        $this->assertSame('"' . str_repeat('a', 199) . '...', $harness->logValue(str_repeat('a', 199)));
        $this->assertSame('"' . str_repeat('a', 199) . '...', $harness->logValue(str_repeat('a', 250)));
    }

    public function testOrderWithoutAnOrderSettingLeavesTheQueryAlone(): void
    {
        // the harness has no `order` setting at all, as an extension of an application may not
        $harness = new SortableHarness();
        $query = TableRegistry::getTableLocator()->get('CakeDC/Users.Users')->find();

        // a PHP warning, such as a loop over a missing setting, fails the test
        set_error_handler(static function (int $code, string $message): never {
            throw new ErrorException($message, 0, $code);
        });
        try {
            $harness->order($query, [], null);
        } finally {
            restore_error_handler();
        }
        $this->assertNull($query->clause('order'));

        $harness->order($query, ['Users.username' => 'desc'], null);
        $this->assertNotNull($query->clause('order'));
    }

    public function testHelpersCanBeUsedByASubclassOfAnExtension(): void
    {
        // the helpers are protected: an extension of an application that extends Sort builds on them
        $extension = new class extends SortExtension {
            /**
             * No registry is needed for this check.
             */
            public function __construct()
            {
            }

            public function describe(SelectQuery $query): string
            {
                $this->order($query, ['Users.username' => 'asc'], null);
                $this->logIgnoredSort([$this->ignoredSortField('bogus')]);

                return $this->logValue('bogus');
            }
        };
        $query = TableRegistry::getTableLocator()->get('CakeDC/Users.Users')->find();

        $this->assertSame('"bogus"', $extension->describe($query));
        $this->assertNotNull($query->clause('order'));
        $logs = Log::engine('sortable_test')->read();
        $this->assertCount(1, $logs);
        $this->assertStringContainsString('ignored sort field "bogus".', $logs[0]);
    }

    public function testNothingIgnoredIsNotLogged(): void
    {
        $harness = new SortableHarness(['sortableFields' => ['first_name']]);
        $harness->logIgnoredSort([]);
        // resolving a field never logs; the extensions log once per request
        $harness->sortField(null, 'bogus');

        $this->assertSame([], Log::engine('sortable_test')->read());
    }

    /**
     * A CrudAction whose table is the users plugin table, whose entity hides
     * the password and token columns.
     *
     * @return \CakeDC\Api\Service\Action\CrudAction
     */
    protected function usersAction(): CrudAction
    {
        $action = $this->createStub(CrudAction::class);
        $action->method('getTable')->willReturn(TableRegistry::getTableLocator()->get('CakeDC/Users.Users'));

        return $action;
    }

    public function testHiddenColumnIsNotSortableByDefault(): void
    {
        $harness = new SortableHarness();
        $this->assertNull($harness->sortField($this->usersAction(), 'password'));
        $this->assertNull($harness->sortField($this->usersAction(), 'Users.password'));
        $this->assertNull($harness->sortField($this->usersAction(), 'token'));
        $this->assertSame('Users.username', $harness->sortField($this->usersAction(), 'username'));
    }

    public function testHiddenColumnCanBeAllowedExplicitly(): void
    {
        $harness = new SortableHarness(['sortableFields' => ['password']]);
        $this->assertSame('Users.password', $harness->sortField($this->usersAction(), 'password'));
    }
}
