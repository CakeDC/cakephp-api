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

use ArrayIterator;
use Cake\Event\EventInterface;
use Cake\Event\EventManager;
use Cake\Http\ServerRequest;
use Cake\ORM\Entity;
use Cake\ORM\ResultSet;
use CakeDC\Api\Exception\ValidationException;
use CakeDC\Api\Service\Action\Action;
use CakeDC\Api\Service\Action\DummyAction;
use CakeDC\Api\Service\Action\Extension\CorsExtension;
use CakeDC\Api\Service\Action\ExtensionRegistry;
use CakeDC\Api\Service\FallbackService;
use CakeDC\Api\Service\ServiceRegistry;
use CakeDC\Api\Test\ConfigTrait;
use CakeDC\Api\Test\TestCase\Transformer\TestTransformer;
use CakeDC\Api\TestSuite\TestCase;
use CakeDC\Api\Transformer\TransformerInterface;
use Exception;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use stdClass;

class ActionTest extends TestCase
{
    use ConfigTrait;

    public $Service;

    public $request;

    public $response;

    /**
     * @var AddAction
     */
    public $Action;

    /**
     * setUp method
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
    }

    /**
     * tearDown method
     *
     * @return void
     */
    protected function tearDown(): void
    {
        ServiceRegistry::getServiceLocator()->clear();
        unset($this->Service, $this->Action, $this->request);
        parent::tearDown();
    }

    /**
     * Test action calling.
     *
     * @return void
     */
    public function testActionCallOnProcess(): void
    {
        $this->_initializeRequest([
            'params' => [
                'service' => 'articles',
                'pass' => [
                    'tag',
                    '1',
                ],
            ],
            'post' => [
                'tag_id' => 1,
            ],
        ], 'PUT');
        $service = $this->request->getParam('service');
        $options = [
            'version' => null,
            'service' => $service,
            'request' => $this->request,
            'response' => $this->response,
            'baseUrl' => '/articles/tag/1',
        ];
        $Service = ServiceRegistry::getServiceLocator()->get($service, $options);
        $action = $Service->buildAction();
        $result = $action->process();
        $this->assertEquals(true, $result);
    }

    /**
     * Calls the protected Action::transform() on a plain action.
     */
    private function callTransform(mixed $data, string $transformerClass): array
    {
        $service = new FallbackService([
            'service' => 'articles',
            'request' => new ServerRequest(),
        ]);
        $action = new DummyAction(['service' => $service, 'name' => 'dummy']);

        return (new ReflectionMethod($action, 'transform'))->invoke($action, $data, $transformerClass);
    }

    /**
     * An unknown transformer class is rejected.
     */
    public function testTransformMissingClass(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Transformer class App\\Transformer\\MissingTransformer does not exist');
        $this->callTransform(['id' => 1], 'App\\Transformer\\MissingTransformer');
    }

    /**
     * A class that does not implement TransformerInterface is rejected.
     */
    public function testTransformClassNotImplementingInterface(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(sprintf(
            'Transformer class %s must implement %s',
            stdClass::class,
            TransformerInterface::class,
        ));
        $this->callTransform(['id' => 1], stdClass::class);
    }

    /**
     * A single entity is transformed as one item.
     */
    public function testTransformEntity(): void
    {
        $result = $this->callTransform(new Entity(['id' => 3, 'title' => 'x']), TestTransformer::class);
        $this->assertSame(['id' => 3], $result);
    }

    /**
     * An associative array (e.g. a JOIN row) is transformed as one item.
     */
    public function testTransformAssociativeArray(): void
    {
        $result = $this->callTransform(['id' => 4, 'title' => 'x'], TestTransformer::class);
        $this->assertSame(['id' => 4], $result);
    }

    /**
     * A list array is transformed item by item.
     */
    public function testTransformListArray(): void
    {
        $result = $this->callTransform([['id' => 1], new Entity(['id' => 2])], TestTransformer::class);
        $this->assertSame([['id' => 1], ['id' => 2]], $result);
    }

    /**
     * An empty list is an empty collection, not a single empty item.
     */
    public function testTransformEmptyArray(): void
    {
        $this->assertSame([], $this->callTransform([], TestTransformer::class));
    }

    /**
     * A ResultSet is transformed item by item.
     */
    public function testTransformResultSet(): void
    {
        $resultSet = new ResultSet([new Entity(['id' => 5]), new Entity(['id' => 6])]);
        $result = $this->callTransform($resultSet, TestTransformer::class);
        $this->assertSame([['id' => 5], ['id' => 6]], $result);
    }

    /**
     * Any other iterable is transformed item by item.
     */
    public function testTransformIterable(): void
    {
        $iterator = new ArrayIterator([new Entity(['id' => 7]), ['id' => 8]]);
        $result = $this->callTransform($iterator, TestTransformer::class);
        $this->assertSame([['id' => 7], ['id' => 8]], $result);
    }

    /**
     * Paginated results keep the pagination metadata and only the data items are transformed.
     */
    public function testTransformPaginatedResult(): void
    {
        $pagination = ['page' => 1, 'limit' => 2, 'count' => 10];
        $data = [
            'data' => [new Entity(['id' => 1, 'title' => 'a']), new Entity(['id' => 2, 'title' => 'b'])],
            'pagination' => $pagination,
        ];
        $result = $this->callTransform($data, TestTransformer::class);
        $this->assertSame([
            'data' => [['id' => 1], ['id' => 2]],
            'pagination' => $pagination,
        ], $result);
    }

    /**
     * Builds a service for a GET request with the given query.
     */
    private function getService(array $query = []): FallbackService
    {
        return new FallbackService([
            'service' => 'articles',
            'request' => new ServerRequest(['query' => $query, 'environment' => ['REQUEST_METHOD' => 'GET']]),
        ]);
    }

    /**
     * Records the names of the events the action dispatches.
     *
     * @param \CakeDC\Api\Service\Action\Action $action Action.
     * @param array<string> $names Event names.
     * @param array<string> $dispatched Receives the dispatched names.
     * @return void
     */
    private function recordEvents(Action $action, array $names, array &$dispatched): void
    {
        foreach ($names as $name) {
            $action->getEventManager()->on($name, function () use ($name, &$dispatched): void {
                $dispatched[] = $name;
            });
        }
    }

    /**
     * An event manager given in the config is used by the action.
     */
    public function testEventManagerFromConfig(): void
    {
        $eventManager = new EventManager();
        $action = new DummyAction(['service' => $this->getService(), 'eventManager' => $eventManager]);
        $this->assertSame($eventManager, $action->getEventManager());
    }

    /**
     * @return array<string, array{string, array<string>}>
     */
    public static function stoppedEventProvider(): array
    {
        return [
            'beforeProcess' => ['Action.beforeProcess', []],
            'onAuth' => ['Action.onAuth', []],
            'beforeValidate' => ['Action.beforeValidate', ['Action.beforeValidateStopped']],
            'beforeExecute' => ['Action.beforeExecute', ['Action.beforeExecuteStopped']],
        ];
    }

    /**
     * A listener that stops a life cycle event ends the processing with the event result.
     */
    #[DataProvider('stoppedEventProvider')]
    public function testProcessStoppedByEvent(string $eventName, array $expectedStoppedEvents): void
    {
        $action = new class (['service' => $this->getService(), 'name' => 'stopped']) extends Action {
            public bool $executed = false;

            public function execute(): mixed
            {
                $this->executed = true;

                return 'executed';
            }
        };
        $action->getEventManager()->on($eventName, ['priority' => 1], function (EventInterface $event): void {
            $event->stopPropagation();
            $event->setResult('stopped');
        });
        $dispatched = [];
        $this->recordEvents(
            $action,
            ['Action.beforeValidateStopped', 'Action.beforeExecuteStopped', 'Action.afterProcess'],
            $dispatched,
        );

        $this->assertSame('stopped', $action->process());
        $this->assertFalse($action->executed);
        $this->assertSame($expectedStoppedEvents, $dispatched);
    }

    /**
     * A failed validation dispatches validationFailed and throws.
     */
    public function testProcessValidationFailed(): void
    {
        $action = new class (['service' => $this->getService(), 'name' => 'invalid']) extends Action {
            public function validates(): bool
            {
                return false;
            }

            public function execute(): mixed
            {
                throw new Exception('execute should not be called');
            }
        };
        $dispatched = [];
        $this->recordEvents($action, ['Action.validationFailed'], $dispatched);

        try {
            $action->process();
            $this->fail('ValidationException was expected');
        } catch (ValidationException $validationException) {
            $this->assertSame('Validation failed', $validationException->getMessage());
            $this->assertSame([], $validationException->getValidationErrors());
        }
        $this->assertSame(['Action.validationFailed'], $dispatched);
    }

    /**
     * Builds an action whose action() method receives the request params as arguments.
     */
    private function paramsAction(array $query): Action
    {
        return new class (['service' => $this->getService($query), 'name' => 'params']) extends Action {
            public function execute(): mixed
            {
                throw new Exception('execute should not be called');
            }

            public function action(int $id, string $mode = 'full', ?string $tag = null): array
            {
                return ['id' => $id, 'mode' => $mode, 'tag' => $tag];
            }
        };
    }

    /**
     * Numeric params are cast, and missing or empty optional params use the default value.
     */
    public function testProcessPassesParamsToActionMethod(): void
    {
        $action = $this->paramsAction(['id' => '5', 'mode' => '']);
        $this->assertSame(['id' => 5, 'mode' => 'full', 'tag' => null], $action->process());

        $action = $this->paramsAction(['id' => '6', 'mode' => 'short', 'tag' => 'news']);
        $this->assertSame(['id' => 6, 'mode' => 'short', 'tag' => 'news'], $action->process());
    }

    /**
     * A missing required param of the action() method is a 409 error.
     */
    public function testProcessMissingRequiredActionParam(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Missing required param: id');
        $this->expectExceptionCode(409);
        $this->paramsAction(['mode' => 'short'])->process();
    }

    /**
     * Life cycle callbacks defined on the action are registered as listeners.
     */
    public function testLifeCycleCallbacksAreImplementedEvents(): void
    {
        $action = new class (['service' => $this->getService(), 'name' => 'callbacks']) extends Action {
            public array $calls = [];

            public function beforeProcess(EventInterface $event): void
            {
                $this->calls[] = 'beforeProcess';
            }

            public function afterProcess(EventInterface $event): void
            {
                $this->calls[] = 'afterProcess:' . $event->getData('result');
            }

            public function execute(): mixed
            {
                $this->calls[] = 'execute';

                return 'done';
            }
        };
        $this->assertSame(
            ['Action.beforeProcess' => 'beforeProcess', 'Action.afterProcess' => 'afterProcess'],
            $action->implementedEvents(),
        );
        $this->assertSame('done', $action->process());
        $this->assertSame(['beforeProcess', 'execute', 'afterProcess:done'], $action->calls);
    }

    /**
     * An extension registry can replace the one built by the constructor.
     */
    public function testSetExtensionsReplacesRegistry(): void
    {
        $action = new DummyAction(['service' => $this->getService()]);
        $this->assertInstanceOf(ExtensionRegistry::class, $action->getExtensions());
        $registry = new ExtensionRegistry($action);
        $this->assertSame($action, $action->setExtensions($registry));
        $this->assertSame($registry, $action->getExtensions());
    }

    /**
     * Setting no registry keeps the registry the action already has.
     */
    public function testSetExtensionsWithoutRegistryKeepsTheCurrentOne(): void
    {
        $action = new DummyAction(['service' => $this->getService()]);
        $registry = $action->getExtensions();
        $this->assertSame($action, $action->setExtensions());
        $this->assertSame($registry, $action->getExtensions());
    }

    /**
     * An extension configured as false is not loaded.
     */
    public function testDisabledExtensionIsNotLoaded(): void
    {
        $action = new DummyAction([
            'service' => $this->getService(),
            'Extension' => ['CakeDC/Api.Cors' => false],
        ]);
        $this->assertSame([], $action->extensions);
        $this->assertSame([], $action->getExtensions()->loaded());
    }

    /**
     * An attachable extension is also set as an action property named after it.
     */
    public function testAttachableExtensionIsSetOnAction(): void
    {
        $action = new class ([
            'service' => $this->getService(),
            'Extension' => ['CakeDC/Api.Cors' => ['attachable' => true]],
        ]) extends DummyAction {
            public ?CorsExtension $Cors = null;
        };
        $this->assertInstanceOf(CorsExtension::class, $action->Cors);
        $this->assertSame($action->getExtensions()->get('Cors'), $action->Cors);
    }

    /**
     * A stock action takes an attachable extension without a dynamic property deprecation.
     */
    public function testAttachableExtensionOnAStockAction(): void
    {
        $deprecations = [];
        set_error_handler(function (int $level, string $message) use (&$deprecations): bool {
            $deprecations[] = $message;

            return true;
        }, E_DEPRECATED);
        try {
            $action = new DummyAction([
                'service' => $this->getService(),
                'Extension' => ['CakeDC/Api.Cors' => ['attachable' => true]],
            ]);
        } finally {
            restore_error_handler();
        }

        $this->assertSame([], $deprecations);
        $this->assertSame($action->getExtensions()->get('Cors'), $action->Cors);
    }
}
