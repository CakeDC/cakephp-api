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
use CakeDC\Api\Service\Action\Result;
use CakeDC\Api\Service\FallbackService;
use CakeDC\Api\Service\Renderer\FlysystemRenderer;
use CakeDC\Api\Test\ConfigTrait;
use CakeDC\Api\TestSuite\TestCase;
use Exception;
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use League\Flysystem\UnableToCheckFileExistence;

class FlysystemRendererTest extends TestCase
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
            'rendererClass' => 'CakeDC/Api.Flysystem',
        ];
        $this->Service = new FallbackService($serviceOptions);
        $renderer = $this->Service->getRenderer();
        $this->assertTrue($renderer instanceof FlysystemRenderer);
    }

    /**
     * Test render response
     *
     * @return void
     */
    public function testRendererSuccess(): void
    {
        Configure::write('debug', false);
        Configure::write('Api.Flysystem.expire', '+1 day');

        $response = new Response();

        $this->_initializeRequest([], 'GET', ['response' => $response]);
        $serviceOptions = [
            'version' => null,
            'request' => $this->request,
            'response' => $response,
            'rendererClass' => 'CakeDC/Api.Flysystem',
        ];
        $this->Service = new FallbackService($serviceOptions);

        $result = new Result();
        $statusCode = 200;
        $result->setCode($statusCode);

        $path = '/my-file.zip';
        $filesystem = new Filesystem(new InMemoryFilesystemAdapter());
        $filesystem->write($path, 'content-for-download');

        $data = ['filesystem' => $filesystem, 'path' => $path, 'name' => 'download.zip'];
        $result->setData($data);
        $renderer = $this->Service->getRenderer();

        $renderer->response($result);

        $response = $this->Service->getResponse();
        $headers = $response->getHeaders();
        // older league/mime-type-detection versions report application/x-zip
        $this->assertEquals(
            [$filesystem->mimeType($path)],
            $headers['Content-Type'],
        );
        $this->assertStringContainsString('zip', $headers['Content-Type'][0]);
        $this->assertSame('content-for-download', (string)$response->getBody());
        $this->assertStringContainsString('download.zip', $response->getHeaderLine('Content-Disposition'));
        $this->assertArrayHasKey('Cache-Control', $headers);
        $this->assertArrayHasKey('Date', $headers);
        $this->assertArrayHasKey('Last-Modified', $headers);
        $this->assertArrayHasKey('Expires', $headers);
    }

    /**
     * Test render response
     *
     * @return void
     */
    public function testRendereFileNotFound(): void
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
            'rendererClass' => 'CakeDC/Api.Flysystem',
        ];
        $this->Service = new FallbackService($serviceOptions);

        $result = new Result();
        $statusCode = 200;
        $result->setCode($statusCode);

        $path = '/my-file-not-found.zip';

        $filesystem = new Filesystem(new InMemoryFilesystemAdapter());
        $data = ['filesystem' => $filesystem, 'path' => $path];
        $result->setData($data);
        $renderer = $this->Service->getRenderer();
        $response->expects($this->once())
            ->method('withStatus')
            ->with(404)
            ->willReturn($response);
        $response->expects($this->never())
            ->method('withType');
        $response->expects($this->never())
            ->method('withStringBody');

        $renderer->response($result);

        $headers = $this->Service->getResponse()->getHeaders();
        $this->assertEquals(
            ['text/html; charset=UTF-8'],
            $headers['Content-Type'],
        );
        $this->assertEmpty((string)$this->Service->getResponse()->getBody());
    }

    /**
     * Test unknown mime type falls back to application/octet-stream
     *
     * @return void
     */
    public function testRendererUnknownMimeType(): void
    {
        Configure::write('debug', false);

        $response = new Response();

        $this->_initializeRequest([], 'GET', ['response' => $response]);
        $serviceOptions = [
            'version' => null,
            'request' => $this->request,
            'response' => $response,
            'rendererClass' => 'CakeDC/Api.Flysystem',
        ];
        $this->Service = new FallbackService($serviceOptions);

        $result = new Result();
        $result->setCode(200);

        $path = '/no-extension';
        $filesystem = new Filesystem(new InMemoryFilesystemAdapter());
        $filesystem->write($path, '');

        $result->setData(['filesystem' => $filesystem, 'path' => $path]);

        $this->Service->getRenderer()->response($result);

        $this->assertSame('application/octet-stream', $this->Service->getResponse()->getHeaderLine('Content-Type'));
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
            'rendererClass' => 'CakeDC/Api.Flysystem',
        ];
        $this->Service = new FallbackService($serviceOptions);

        Configure::write('debug', false);
        $error = new UnauthenticatedException();
        $renderer = $this->Service->getRenderer();

        $response->expects($this->once())
            ->method('withStatus')
            ->with(401)
            ->willReturn($response);
        $response->expects($this->never())
            ->method('withType');
        $response->expects($this->never())
            ->method('withStringBody');

        $renderer->error($error);
    }

    /**
     * Test render error
     *
     * @return void
     */
    public function testRendererErrorEmptyExceptionCode(): void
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
            'rendererClass' => 'CakeDC/Api.Flysystem',
        ];
        $this->Service = new FallbackService($serviceOptions);

        Configure::write('debug', false);
        $error = new Exception();
        $renderer = $this->Service->getRenderer();

        $response->expects($this->once())
            ->method('withStatus')
            ->with(500)
            ->willReturn($response);
        $response->expects($this->never())
            ->method('withType');
        $response->expects($this->never())
            ->method('withStringBody');

        $renderer->error($error);
    }

    public function testPathTraversalIsNotFound(): void
    {
        $this->_initializeRequest([], 'GET');
        $this->Service = new FallbackService([
            'version' => null,
            'request' => $this->request,
            'rendererClass' => 'CakeDC/Api.Flysystem',
        ]);
        $result = new Result();
        $result->setData(['filesystem' => new Filesystem(new InMemoryFilesystemAdapter()), 'path' => '../outside.zip']);

        $this->Service->getRenderer()->response($result);

        $this->assertSame(404, $this->Service->getResponse()->getStatusCode());
    }

    public function testStorageErrorIsNotNotFound(): void
    {
        $this->_initializeRequest([], 'GET');
        $this->Service = new FallbackService([
            'version' => null,
            'request' => $this->request,
            'rendererClass' => 'CakeDC/Api.Flysystem',
        ]);
        $filesystem = $this->createStub(FilesystemOperator::class);
        $filesystem->method('fileExists')->willThrowException(UnableToCheckFileExistence::forLocation('file.zip'));
        $result = new Result();
        $result->setData(['filesystem' => $filesystem, 'path' => 'file.zip']);

        // an unreachable backend must not look like a missing file
        $this->expectException(UnableToCheckFileExistence::class);
        $this->Service->getRenderer()->response($result);
    }
}
