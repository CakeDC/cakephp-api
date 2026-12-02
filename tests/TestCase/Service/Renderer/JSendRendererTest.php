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
use Cake\Http\ServerRequest;
use CakeDC\Api\Exception\UnauthenticatedException;
use CakeDC\Api\Service\Action\Result;
use CakeDC\Api\Service\FallbackService;
use CakeDC\Api\Service\Renderer\JSendRenderer;
use CakeDC\Api\Test\ConfigTrait;
use CakeDC\Api\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class JSendRendererTest extends TestCase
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
            'rendererClass' => 'CakeDC/Api.JSend',
        ];
        $this->Service = new FallbackService($serviceOptions);
        $renderer = $this->Service->getRenderer();
        $this->assertTrue($renderer instanceof JSendRenderer);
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
            'rendererClass' => 'CakeDC/Api.JSend',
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
            ->with('{"status":"success","data":{"id":1,"name":"alex"}}')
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
            'rendererClass' => 'CakeDC/Api.JSend',
        ];
        $this->Service = new FallbackService($serviceOptions);

        Configure::write('debug', false);
        $error = new UnauthenticatedException();
        $renderer = $this->Service->getRenderer();

        $response->expects($this->once())
            ->method('withStringBody')
            ->with('{"status":"error","message":"Unauthenticated","code":401,"data":null}')
            ->willReturn($response);
        $response->expects($this->once())
            ->method('withStatus')
            ->willReturn($response);
        $response->expects($this->once())
            ->method('withType')
            ->with('application/json')
            ->willReturn($response);

        $renderer->error($error);
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function acceptProvider(): array
    {
        return [
            'application/json' => ['application/json', true],
            'text/json' => ['text/json', true],
            'text/javascript' => ['text/javascript', true],
            'html only' => ['text/html', false],
            'xml only' => ['application/xml', false],
        ];
    }

    /**
     * The renderer accepts requests asking for JSON or JavaScript.
     */
    #[DataProvider('acceptProvider')]
    public function testAccept(string $accept, bool $expected): void
    {
        $request = new ServerRequest(['environment' => ['HTTP_ACCEPT' => $accept, 'REQUEST_METHOD' => 'GET']]);
        $service = new FallbackService([
            'service' => 'articles',
            'request' => $request,
            'rendererClass' => 'CakeDC/Api.JSend',
        ]);
        $renderer = $service->getRenderer();
        $this->assertInstanceOf(JSendRenderer::class, $renderer);
        $this->assertSame($expected, $renderer->accept());
    }
}
