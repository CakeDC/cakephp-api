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

namespace CakeDC\Api\Test\TestCase\Service\Action\Collection;

use Cake\ORM\TableRegistry;
use CakeDC\Api\Exception\ValidationException;
use CakeDC\Api\Service\Action\Collection\AddEditAction;
use CakeDC\Api\Service\FallbackService;
use CakeDC\Api\Service\ServiceRegistry;
use CakeDC\Api\Test\App\Model\Table\ArticlesTable;
use CakeDC\Api\Test\ConfigTrait;
use CakeDC\Api\TestSuite\TestCase;

class AddEditActionTest extends TestCase
{
    use ConfigTrait;

    /**
     * @var mixed|\CakeDC\Api\Service\Service
     */
    public $Service;

    public $request;

    public $response;

    public ?AddEditAction $Action = null;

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
     * @return void
     */
    public function testExecuteSuccess(): void
    {
        $ArticlesTable = TableRegistry::getTableLocator()->get('Articles');
        $initialCount = $ArticlesTable->find()->count();
        $this->_initializeAction([
            ['title' => 'Article1'],
            ['title' => 'Article2'],
        ]);

        $this->Action->execute();
        $finalCount = $ArticlesTable->find()->count();
        $this->assertEquals(2, $finalCount - $initialCount, 'We should have added 2 new articles');
    }

    /**
     * @return void
     */
    public function testValidationPostNotArray(): void
    {
        $this->expectException(ValidationException::class);
        $this->_initializeAction(
            ['title' => 'Article1'],
        );
        $this->Action->execute();
    }

    /**
     * @return void
     */
    public function testValidationPostEmpty(): void
    {
        $this->expectException(ValidationException::class);
        $this->_initializeAction();
        $this->Action->execute();
    }

    /**
     * @return void
     */
    public function testValidationPostString(): void
    {
        $this->expectException(ValidationException::class);
        $this->_initializeAction(['something' => 'value']);
        $this->Action->execute();
    }

    /**
     * @return void
     */
    public function testExecuteValidationEntityNotValid(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Validation on Articles failed');
        $ArticlesTable = TableRegistry::getTableLocator()->get('Articles');
        $initialCount = $ArticlesTable->find()->count();
        $this->_initializeAction([
            ['title' => 'Article1'],
            ['title' => ''],
        ]);

        $this->Action->execute();
        $finalCount = $ArticlesTable->find()->count();
        $this->assertEquals(2, $finalCount - $initialCount, 'We should have added 2 new articles');
    }

    /**
     * @return void
     */
    public function testValidatesEntity(): void
    {
        $this->_initializeAction([
            ['title' => 'Article1'],
            ['title' => 'Article2'],
        ]);

        $this->assertTrue($this->Action->validates());
    }

    /**
     * @return void
     */
    public function testValidatesEntityNotValid(): void
    {
        $this->_initializeAction([
            ['title' => 'Article1'],
            ['title' => ''],
        ]);

        try {
            $this->Action->validates();
            $this->fail('ValidationException was expected');
        } catch (ValidationException $validationException) {
            $this->assertSame([
                // note the index here is important, first entity (0) is valid
                1 => [
                    'title' => [
                        '_empty' => 'This field cannot be left empty',
                    ],
                ],
            ], $validationException->getValidationErrors());
        }
    }

    public function testIntegrationArticlesCollection(): void
    {
        $ArticlesTable = TableRegistry::getTableLocator()->get('Articles');
        $initialCount = $ArticlesTable->find()->count();
        $post = [
            ['title' => 'Article1'],
            ['title' => 'Article2'],
        ];

        $this->_initializeRequest([
            'params' => [
                'service' => 'articlesCollection',
            ],
            'post' => $post,
        ], 'POST');
        $options = [
            'version' => null,
            'service' => null,
            'request' => $this->request,
            'response' => $this->response,
            'baseUrl' => '/articles-collection/collection/add',
        ];
        $Service = ServiceRegistry::getServiceLocator()->get($this->request->getParam('service'), $options);
        $this->assertTrue($Service instanceof FallbackService);
        $this->assertEquals('articles_collection', $Service->getName());

        $action = $Service->buildAction();
        $action->Auth->allow('*');

        $action->setTable($ArticlesTable);
        $action->process();

        $finalCount = $ArticlesTable->find()->count();
        $this->assertEquals(2, $finalCount - $initialCount, 'We should have added 3 new articles');
    }

    /**
     * With a primary key given as a list every key field is accessible, so existing records are edited.
     *
     * @return void
     */
    public function testExecuteWithPrimaryKeyList(): void
    {
        $table = TableRegistry::getTableLocator()->get('ArticlesKeyList', ['className' => ArticlesTable::class]);
        $table->setPrimaryKey(['id']);
        $this->assertSame(['id'], $table->getPrimaryKey());
        $initialCount = $table->find()->count();
        $this->_initializeAction([
            ['id' => 1, 'title' => 'First Article edited'],
            ['title' => 'Article3'],
        ]);
        $this->Action->setTable($table);

        $this->Action->execute();

        $this->assertSame(1, $table->find()->count() - $initialCount);
        $this->assertSame('First Article edited', $table->get(1)->get('title'));
    }

    protected function _initializeAction($post = []): void
    {
        $this->_initializeRequest([
            'params' => [
                'service' => 'articlesCollection',
            ],
            'post' => $post,
        ], 'POST');
        $options = [
            'version' => null,
            'service' => null,
            'request' => $this->request,
            'response' => $this->response,
            'baseUrl' => '/articles-collection/collection/add',
        ];
        $this->Service = ServiceRegistry::getServiceLocator()->get($this->request->getParam('service'), $options);

        $this->Action = new AddEditAction([
            'service' => $this->Service,
        ]);
        $this->Action->setTable(TableRegistry::getTableLocator()->get('Articles'));
    }
}
