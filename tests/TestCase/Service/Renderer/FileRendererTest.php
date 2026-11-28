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
use Cake\Http\Exception\NotFoundException;
use CakeDC\Api\Exception\UnauthenticatedException;
use CakeDC\Api\Exception\ValidationException;
use CakeDC\Api\Service\Action\Result;
use CakeDC\Api\Service\FallbackService;
use CakeDC\Api\Service\Renderer\FileRenderer;
use CakeDC\Api\Test\ConfigTrait;
use CakeDC\Api\TestSuite\TestCase;
use Exception;

class FileRendererTest extends TestCase
{
    use ConfigTrait;

    public $request;

    protected ?FallbackService $Service = null;

    /**
     * Files created by the test, removed in tearDown.
     *
     * @var array<string>
     */
    protected array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->_initializeRequest();
        $this->Service = new FallbackService([
            'request' => $this->request,
            'rendererClass' => 'CakeDC/Api.File',
        ]);
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        unset($this->Service);
        parent::tearDown();
    }

    /**
     * Creates a file in TMP and returns its path.
     *
     * @param string $name File name.
     * @param string $content File content.
     * @return string
     */
    protected function createFile(string $name, string $content): string
    {
        $path = TMP . 'ext_file_renderer_' . $name;
        file_put_contents($path, $content);
        $this->files[] = $path;

        return $path;
    }

    /**
     * Builds a result for the given data and code.
     *
     * @param mixed $data Result data.
     * @param int $code Result code.
     * @return \CakeDC\Api\Service\Action\Result
     */
    protected function fileResult(mixed $data, int $code = 200): Result
    {
        $result = new Result();
        $result->setCode($code);
        $result->setData($data);

        return $result;
    }

    public function testRendererInitializeByClassName(): void
    {
        $this->assertInstanceOf(FileRenderer::class, $this->Service->getRenderer());
    }

    public function testResponseStreamsFile(): void
    {
        $path = $this->createFile('report.csv', "a,b\n1,2\n");

        $this->assertTrue($this->Service->getRenderer()->response($this->fileResult($path)));

        $response = $this->Service->getResponse();
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('text/csv', $response->getType());
        $this->assertSame('8', $response->getHeaderLine('Content-Length'));
        $this->assertSame('bytes', $response->getHeaderLine('Accept-Ranges'));
        $this->assertFalse($response->hasHeader('Content-Disposition'));
        $this->assertSame("a,b\n1,2\n", (string)$response->getBody());
        $this->assertSame(realpath($path), $response->getFile()?->getRealPath());
    }

    public function testResponseUsesResultCode(): void
    {
        $path = $this->createFile('partial.txt', 'partial');

        $this->Service->getRenderer()->response($this->fileResult($path, 202));

        $response = $this->Service->getResponse();
        $this->assertSame(202, $response->getStatusCode());
        $this->assertSame('text/plain', $response->getType());
        $this->assertSame('partial', (string)$response->getBody());
    }

    public function testResponseFileWithoutExtensionIsDownload(): void
    {
        $path = $this->createFile('noext', 'raw');

        $this->Service->getRenderer()->response($this->fileResult($path));

        $response = $this->Service->getResponse();
        $this->assertSame(
            'attachment; filename="' . basename($path) . '"',
            $response->getHeaderLine('Content-Disposition'),
        );
        $this->assertSame('binary', $response->getHeaderLine('Content-Transfer-Encoding'));
        $this->assertSame('raw', (string)$response->getBody());
    }

    public function testResponseMissingFile(): void
    {
        Configure::write('debug', false);
        $this->assertTrue($this->Service->getRenderer()->response($this->fileResult(TMP . 'ext_file_renderer_missing.txt')));

        $response = $this->Service->getResponse();
        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame(
            '{"error":{"code":404,"message":"The requested file was not found"}}',
            (string)$response->getBody(),
        );
    }

    public function testResponseRejectsPathTraversal(): void
    {
        $this->assertTrue($this->Service->getRenderer()->response($this->fileResult(TMP . '../composer.json')));

        $response = $this->Service->getResponse();
        $this->assertSame(404, $response->getStatusCode());
        $this->assertStringContainsString('The requested file contains `..` and will not be read.', (string)$response->getBody());
        $this->assertStringNotContainsString('"name"', (string)$response->getBody());
    }

    public function testError(): void
    {
        Configure::write('debug', false);
        $response = $this->Service->getResponse()->withStatus(401);
        $this->Service->setResponse($response);

        $this->Service->getRenderer()->error(new UnauthenticatedException());

        $response = $this->Service->getResponse();
        // the status is set by Service::respond(), the renderer keeps it
        $this->assertSame(401, $response->getStatusCode());
        $this->assertSame('application/json', $response->getType());
        $this->assertSame(
            '{"error":{"code":401,"message":"Unauthenticated"}}',
            (string)$response->getBody(),
        );
    }

    public function testErrorValidation(): void
    {
        Configure::write('debug', false);
        $errors = ['title' => ['_empty' => 'Required']];

        $this->Service->getRenderer()->error(new ValidationException('Validation failed', 0, null, $errors));

        $this->assertSame(
            ['error' => ['code' => 422, 'message' => 'Validation failed', 'validation' => $errors]],
            json_decode((string)$this->Service->getResponse()->getBody(), true),
        );
    }

    public function testErrorDebug(): void
    {
        Configure::write('debug', true);
        $exception = new Exception('Boom', 500);

        $this->Service->getRenderer()->error($exception);

        $body = (string)$this->Service->getResponse()->getBody();
        // pretty printed in debug mode
        $this->assertStringContainsString("\n", $body);
        $data = json_decode($body, true);
        $this->assertSame(500, $data['error']['code']);
        $this->assertSame(
            'Boom on line ' . $exception->getLine() . ' in ' . __FILE__,
            $data['error']['message'],
        );
        $this->assertSame(__FUNCTION__, $data['error']['trace'][0]['function']);
        $this->assertArrayNotHasKey('args', $data['error']['trace'][0]);
    }

    public function testRespondStreamsFileThroughService(): void
    {
        $path = $this->createFile('service.txt', 'via service');

        $response = $this->Service->respond($this->fileResult($path));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('via service', (string)$response->getBody());
    }

    public function testRespondRendersExceptionAsJson(): void
    {
        Configure::write('debug', false);
        $result = $this->fileResult(null, 404);
        $result->setException(new NotFoundException('Missing'));

        $response = $this->Service->respond($result);

        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame('application/json', $response->getType());
        $this->assertSame('{"error":{"code":404,"message":"Missing"}}', (string)$response->getBody());
    }
}
