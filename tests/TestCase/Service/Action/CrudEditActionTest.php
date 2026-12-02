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

use Cake\Datasource\EntityInterface;
use Cake\Datasource\Exception\RecordNotFoundException;
use CakeDC\Api\Exception\ValidationException;
use CakeDC\Api\Service\Action\CrudEditAction;
use CakeDC\Api\Service\ServiceRegistry;
use CakeDC\Api\Test\ConfigTrait;
use CakeDC\Api\TestSuite\TestCase;

class CrudEditActionTest extends TestCase
{
    use ConfigTrait;

    /**
     * @var mixed|\CakeDC\Api\Service\Service
     */
    public $Service;

    public $request;

    public $response;

    public ?CrudEditAction $Action = null;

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
     * Test load value method
     *
     * @return void
     */
    public function testExecuteSuccess(): void
    {
        $this->_initializeAction(1, [
            'title' => 'New message',
        ]);

        $onFindEntity = false;
        $this->Action->getEventManager()->on('Action.Crud.onFindEntity', function () use (&$onFindEntity): void {
            $onFindEntity = true;
        });

        $result = $this->Action->execute();
        $this->assertTrue($result instanceof EntityInterface);
        $this->assertTrue($onFindEntity);
    }

    /**
     * Test load value method
     *
     * @return void
     */
    public function testExecuteValidationError(): void
    {
        $this->expectException(ValidationException::class);
        $this->_initializeAction(1, [
            'title' => '',
        ]);

        $result = $this->Action->execute();
        $this->assertTrue($result instanceof EntityInterface);
    }

    /**
     * Test load value method
     *
     * @return void
     */
    public function testExecuteNotFound(): void
    {
        $this->expectException(RecordNotFoundException::class);
        $this->_initializeAction(999, [
            'title' => 'New message',
        ]);
        $this->Action->execute();
    }

    /**
     * validates() rejects data that breaks the update validation rules.
     *
     * @return void
     */
    public function testValidatesFailure(): void
    {
        $this->_initializeAction(1, [
            'title' => '',
        ]);

        try {
            $this->Action->validates();
            $this->fail('ValidationException was expected');
        } catch (ValidationException $validationException) {
            $this->assertSame('Validation failed', $validationException->getMessage());
            $this->assertSame(
                ['title' => ['_empty' => 'This field cannot be left empty']],
                $validationException->getValidationErrors(),
            );
        }
    }

    /**
     * validates() accepts a partial update.
     *
     * @return void
     */
    public function testValidatesSuccess(): void
    {
        $this->_initializeAction(1, [
            'body' => 'Changed body',
        ]);

        $this->assertTrue($this->Action->validates());
    }

    protected function _initializeAction($id, $post = []): void
    {
        $this->_initializeRequest([
            'params' => [
                'service' => 'articles',
                'pass' => [
                    $id,
                ],
            ],
            'post' => $post,
        ], 'PUT');
        $options = [
            'version' => null,
            'service' => $this->request->getParam('service'),
            'request' => $this->request,
            'response' => $this->response,
            'baseUrl' => '/articles/' . $id,
        ];
        $this->Service = ServiceRegistry::getServiceLocator()->get($this->request->getParam('service'), $options);

        $this->Action = new CrudEditAction([
            'service' => $this->Service,
            'id' => $id,
        ]);
    }
}
