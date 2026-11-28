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

namespace CakeDC\Api\Test\TestCase\Service\Action;

use Cake\Datasource\Exception\InvalidPrimaryKeyException;
use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\Event\EventInterface;
use Cake\Http\ServerRequest;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\ResultSet;
use Cake\ORM\TableRegistry;
use Cake\Validation\Validation;
use Cake\Validation\Validator;
use CakeDC\Api\Service\Action\CrudAction;
use CakeDC\Api\Service\Action\CrudDescribeAction;
use CakeDC\Api\Service\Action\CrudViewAction;
use CakeDC\Api\Service\FallbackService;
use CakeDC\Api\Service\ServiceRegistry;
use CakeDC\Api\Test\App\Model\Table\ArticlesTable;
use CakeDC\Api\Test\ConfigTrait;
use CakeDC\Api\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;

class CrudActionTest extends TestCase
{
    use ConfigTrait;

    protected function tearDown(): void
    {
        ServiceRegistry::getServiceLocator()->clear();
        parent::tearDown();
    }

    private function service(string $name = 'articles'): FallbackService
    {
        return new FallbackService([
            'service' => $name,
            'request' => new ServerRequest(['environment' => ['REQUEST_METHOD' => 'GET']]),
        ]);
    }

    /**
     * The id and its field name default to null and "id", and the table comes from the service.
     */
    public function testDefaults(): void
    {
        $action = new CrudViewAction(['service' => $this->service()]);
        $this->assertNull($action->getId());
        $this->assertSame('id', $action->getIdName());
        $this->assertSame('articles', $action->getTable()->getTable());
    }

    /**
     * The id and its field name can be configured.
     */
    public function testConfiguredIdAndIdName(): void
    {
        $action = new CrudViewAction([
            'service' => $this->service(),
            'id' => '7',
            'idName' => 'article_id',
        ]);
        $this->assertSame('7', $action->getId());
        $this->assertSame('article_id', $action->getIdName());
    }

    /**
     * The id is read from the routed request.
     */
    public function testIdFromRoute(): void
    {
        $this->_initializeRequest(['params' => ['service' => 'articles']]);
        $service = ServiceRegistry::getServiceLocator()->get('articles', [
            'service' => 'articles',
            'request' => $this->request,
            'response' => $this->response,
            'baseUrl' => '/articles/3',
        ]);
        $action = $service->buildAction();
        $this->assertInstanceOf(CrudViewAction::class, $action);
        $this->assertSame('3', $action->getId());
        $this->assertSame('id', $action->getIdName());
    }

    /**
     * A table instance can be given in the config instead of the service table.
     */
    public function testTableInstanceConfig(): void
    {
        $table = TableRegistry::getTableLocator()->get('Authors');
        $action = new CrudViewAction(['service' => $this->service(), 'table' => $table]);
        $this->assertSame($table, $action->getTable());
    }

    /**
     * A table name can be given in the config and is loaded from the table locator.
     */
    public function testTableNameConfig(): void
    {
        $action = new CrudViewAction(['service' => $this->service(), 'table' => 'Authors']);
        $this->assertSame(TableRegistry::getTableLocator()->get('Authors'), $action->getTable());
    }

    /**
     * Calls a protected method of the action.
     */
    private function invoke(CrudAction $action, string $method, mixed ...$args): mixed
    {
        return (new ReflectionMethod($action, $method))->invoke($action, ...$args);
    }

    /**
     * Builds a view action on an articles table with a custom finder, configured as the action finder.
     */
    private function actionWithFinder(): CrudViewAction
    {
        $table = new class (['alias' => 'Articles', 'table' => 'articles']) extends ArticlesTable {
            public function findFirstTwo(SelectQuery $query): SelectQuery
            {
                return $query->where(['Articles.id IN' => [1, 2]]);
            }
        };

        return new CrudViewAction(['service' => $this->service(), 'table' => $table, 'finder' => 'firstTwo']);
    }

    /**
     * The configured finder is applied to the list query.
     */
    public function testFinderAppliedToEntities(): void
    {
        $records = $this->invoke($this->actionWithFinder(), 'getEntities');
        $this->assertSame([1, 2], $records->extract('id')->toList());
    }

    /**
     * The configured finder is applied to the single record query.
     */
    public function testFinderAppliedToEntity(): void
    {
        $action = $this->actionWithFinder();
        $this->assertSame(2, $this->invoke($action, 'getEntity', 2)->get('id'));

        $this->expectException(RecordNotFoundException::class);
        $this->invoke($action, 'getEntity', 3);
    }

    /**
     * An afterFindEntities listener can replace the found records.
     */
    public function testAfterFindEntitiesResultReplacesRecords(): void
    {
        $action = new CrudViewAction(['service' => $this->service()]);
        $replacement = new ResultSet([]);
        $action->getEventManager()->on(
            'Action.Crud.afterFindEntities',
            function (EventInterface $event) use ($replacement): void {
                $this->assertGreaterThan(0, $event->getData('records')->count());
                $event->setResult($replacement);
            },
        );
        $this->assertSame($replacement, $this->invoke($action, 'getEntities'));
    }

    /**
     * An afterFindEntity listener can replace the found record.
     */
    public function testAfterFindEntityResultReplacesRecord(): void
    {
        $action = new CrudViewAction(['service' => $this->service()]);
        $action->getEventManager()->on('Action.Crud.afterFindEntity', function (EventInterface $event): void {
            $event->setResult(['id' => $event->getData('record')->get('id'), 'replaced' => true]);
        });
        $this->assertSame(['id' => 1, 'replaced' => true], $this->invoke($action, 'getEntity', 1));
    }

    /**
     * @return array<string, array{mixed, string}>
     */
    public static function invalidPrimaryKeyProvider(): array
    {
        return [
            'too many values' => [[1, 2], '[1, 2]'],
            'no value' => [null, '[NULL]'],
            'empty list' => [[], '[NULL]'],
        ];
    }

    /**
     * A primary key value that does not match the number of key columns is rejected.
     */
    #[DataProvider('invalidPrimaryKeyProvider')]
    public function testInvalidPrimaryKey(mixed $primaryKey, string $expected): void
    {
        $action = new CrudViewAction(['service' => $this->service()]);
        $this->expectException(InvalidPrimaryKeyException::class);
        $this->expectExceptionMessage('Record not found in table "articles" with primary key ' . $expected);
        $this->invoke($action, 'getEntity', $primaryKey);
    }

    /**
     * Callable validation rules are left out of the description and callable params are nulled.
     */
    public function testDescribeSkipsCallableValidationParts(): void
    {
        $table = TableRegistry::getTableLocator()->get('DescribeArticles', ['className' => ArticlesTable::class]);
        $validator = new Validator();
        $validator
            ->add('title', 'closureRule', ['rule' => fn($value): bool => true])
            // a pass list that happens to form a callable [class, method] pair
            ->add('title', 'callablePass', ['rule' => ['inList', Validation::class, 'notBlank']])
            ->add('body', 'callableParam', [
                'rule' => ['lengthBetween', fn(): int => 1, 10],
                'message' => 'Between 1 and 10',
            ]);
        $table->setValidator('default', $validator);

        $action = new CrudDescribeAction([
            'service' => $this->service(),
            'table' => $table,
            'route' => [
                'plugin' => null,
                'controller' => 'articles',
                'action' => 'describe',
                '_method' => 'OPTIONS',
                'pass' => [],
                'map' => [],
                '_matchedRoute' => '/articles',
            ],
        ]);
        $result = $action->execute();

        $this->assertSame(['callablePass'], array_keys($result['validators']['title']['rules']));
        $this->assertSame('inList', $result['validators']['title']['rules']['callablePass']['rule']);
        $this->assertNull($result['validators']['title']['rules']['callablePass']['params']);
        $this->assertSame([
            'message' => 'Between 1 and 10',
            'on' => null,
            'rule' => 'lengthBetween',
            'params' => [null, 10],
            'last' => false,
        ], $result['validators']['body']['rules']['callableParam']);
    }
}
