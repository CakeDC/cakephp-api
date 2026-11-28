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

namespace CakeDC\Api\Test\TestCase\Service\Renderer;

use Cake\Core\Configure;
use Cake\Http\Response;
use CakeDC\Api\Exception\UnauthenticatedException;
use CakeDC\Api\Exception\ValidationException;
use CakeDC\Api\Service\Action\Result;
use CakeDC\Api\Service\FallbackService;
use CakeDC\Api\Service\Renderer\JsonRenderer;
use CakeDC\Api\Test\ConfigTrait;
use CakeDC\Api\TestSuite\TestCase;
use Exception;
use RuntimeException;

class JsonRendererTest extends TestCase
{
    use ConfigTrait;

    public $Action;

    public $request;

    public ?FallbackService $Service = null;

    /**
     * setUp method
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->_initializeRequest();
    }

    /**
     * tearDown method
     *
     * @return void
     */
    protected function tearDown(): void
    {
        unset($this->Action);
        parent::tearDown();
    }

    /**
     * Test initialize
     *
     * @return void
     */
    public function testRendererInitializeByClassName(): void
    {
        $response = $this->createStub(Response::class);

        $this->_initializeRequest([], 'GET', ['response' => $response]);
        $serviceOptions = [
            'version' => null,
            'request' => $this->request,
            'response' => $response,
            'rendererClass' => 'CakeDC/Api.Json',
        ];
        $this->Service = new FallbackService($serviceOptions);
        $renderer = $this->Service->getRenderer();
        $this->assertTrue($renderer instanceof JsonRenderer);
    }

    /**
     * Test render response
     *
     * @return void
     */
    public function testRendererSuccess(): void
    {
        Configure::write('debug', false);
        $response = $this
            ->getMockBuilder(Response::class)
            ->onlyMethods(['withStatus', 'withType', 'withStringBody'])
            ->getMock();

        $this->_initializeRequest([], 'GET', ['response' => $response]);
        $serviceOptions = [
            'version' => null,
            'request' => $this->request,
            'response' => $response,
            'rendererClass' => 'CakeDC/Api.Json',
        ];
        $this->Service = new FallbackService($serviceOptions);

        $result = new Result();
        $statusCode = 200;
        $result->setCode($statusCode);
        $data = ['id' => 1, 'name' => 'alex'];
        $result->setData($data);
        $renderer = $this->Service->getRenderer();

        $response->expects($this->once())
                 ->method('withStatus')
                 ->with($statusCode)
                 ->willReturn($response);
        $response->expects($this->once())
                 ->method('withStringBody')
                ->with('{"id":1,"name":"alex"}')
                ->willReturn($response);
        $response->expects($this->once())
                 ->method('withType')
                 ->with('application/json')
                ->willReturn($response);

        $renderer->response($result);
    }

    /**
     * Test render error
     *
     * @return void
     */
    public function testRendererError(): void
    {
        $response = $this
            ->getMockBuilder(Response::class)
            ->onlyMethods(['withStatus', 'withType', 'withStringBody'])
            ->getMock();

        $this->_initializeRequest([], 'GET', ['response' => $response]);
        $serviceOptions = [
            'version' => null,
            'request' => $this->request,
            'response' => $response,
            'rendererClass' => 'CakeDC/Api.Json',
        ];
        $this->Service = new FallbackService($serviceOptions);

        Configure::write('debug', false);
        $error = new UnauthenticatedException();
        $renderer = $this->Service->getRenderer();

        $response->expects($this->once())
            ->method('withStringBody')
            ->with('{"error":{"code":401,"message":"Unauthenticated"}}')
            ->willReturn($response);
        $response->expects($this->once())
            ->method('withType')
            ->with('application/json')
            ->willReturn($response);

        $renderer->error($error);
    }

    /**
     * Renders an exception with a real response and returns the decoded body.
     *
     * @param \Exception $exception Exception to render.
     * @param bool $debug Debug mode.
     * @param int $status Response status before rendering.
     * @return array
     */
    protected function renderError(Exception $exception, bool $debug, int $status = 200): array
    {
        $debugBefore = Configure::read('debug');
        Configure::write('debug', $debug);
        try {
            $this->_initializeRequest([], 'GET', ['response' => (new Response())->withStatus($status)]);
            $this->Service = new FallbackService([
                'request' => $this->request,
                'response' => $this->response,
                'rendererClass' => 'CakeDC/Api.Json',
            ]);
            $this->Service->getRenderer()->error($exception);
            $response = $this->Service->getResponse();
            $this->assertSame('application/json', $response->getType());

            return json_decode((string)$response->getBody(), true);
        } finally {
            Configure::write('debug', $debugBefore);
        }
    }

    /**
     * An exception without a code reports the current response status.
     *
     * @return void
     */
    public function testRendererErrorWithoutCodeUsesResponseStatus(): void
    {
        $body = $this->renderError(new RuntimeException('Teapot'), false, 418);
        $this->assertSame(['error' => ['code' => 418, 'message' => 'Teapot']], $body);
    }

    /**
     * In debug mode the message names the location and a trace is added.
     *
     * @return void
     */
    public function testRendererErrorDebugAddsTrace(): void
    {
        $exception = new RuntimeException('Broken', 500);
        $body = $this->renderError($exception, true);
        $this->assertSame(500, $body['error']['code']);
        $this->assertSame(
            'Broken on line ' . $exception->getLine() . ' in ' . $exception->getFile(),
            $body['error']['message'],
        );
        $this->assertIsArray($body['error']['trace']);
        $this->assertNotEmpty($body['error']['trace']);
        $this->assertArrayNotHasKey('args', $body['error']['trace'][0]);
    }

    /**
     * Validation errors are listed under the "validation" key.
     *
     * @return void
     */
    public function testRendererErrorValidationErrors(): void
    {
        $errors = ['title' => ['_empty' => 'This field cannot be left empty']];
        $body = $this->renderError(new ValidationException('Validation failed', 422, null, $errors), false);
        $this->assertSame([
            'error' => [
                'code' => 422,
                'message' => 'Validation failed',
                'validation' => $errors,
            ],
        ], $body);
    }
}
