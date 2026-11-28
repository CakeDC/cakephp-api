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

namespace CakeDC\Api\Test\TestCase\Middleware;

use Authentication\Authenticator\UnauthenticatedException;
use Cake\Core\Configure;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use CakeDC\Api\Middleware\ParseApiRequestMiddleware;
use CakeDC\Api\Service\FallbackService;
use CakeDC\Api\Service\Locator\LocatorInterface;
use CakeDC\Api\Service\Service;
use CakeDC\Api\Service\ServiceRegistry;
use CakeDC\Api\Test\App\Service\v1\ArticlesService;
use CakeDC\Api\Test\ConfigTrait;
use CakeDC\Api\TestSuite\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use RuntimeException;

/**
 * Unit tests for the API request parsing middleware.
 */
class ParseApiRequestMiddlewareTest extends TestCase
{
    use ConfigTrait;

    /**
     * Locator replaced by a test, restored in tearDown.
     */
    protected ?LocatorInterface $originalLocator = null;

    protected function setUp(): void
    {
        parent::setUp();
        Configure::delete('Api.prefix');
        Configure::write('Api.useVersioning', false);
    }

    protected function tearDown(): void
    {
        if ($this->originalLocator instanceof LocatorInterface) {
            ServiceRegistry::setServiceLocator($this->originalLocator);
            $this->originalLocator = null;
        }
        ServiceRegistry::getServiceLocator()->clear();
        Configure::delete('Api.prefix');
        Configure::delete('Api.useVersioning');
        parent::tearDown();
    }

    protected function captureHandler(&$capturedService): RequestHandlerInterface
    {
        return new class ($capturedService) implements RequestHandlerInterface {
            public function __construct(public mixed &$service)
            {
            }

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $this->service = $request->getAttribute('service');
                $response = new Response();
                $response = $response->withStringBody('HANDLER');

                return $response;
            }
        };
    }

    public function testNonApiPathDelegatesToHandler(): void
    {
        $middleware = new ParseApiRequestMiddleware();
        $handler = new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Response();
            }
        };
        $request = new ServerRequest(['url' => '/non-api/path']);
        $response = $middleware->process($request, $handler);
        $this->assertInstanceOf(Response::class, $response);
    }

    public function testApiPathAttachesServiceToHandler(): void
    {
        $captured = null;
        $handler = $this->captureHandler($captured);
        $middleware = new ParseApiRequestMiddleware();
        $request = new ServerRequest(['url' => '/api/articles']);
        $response = $middleware->process($request, $handler);
        $this->assertInstanceOf(Service::class, $captured);
        $this->assertSame('articles', $captured->getName());
        $this->assertSame('HANDLER', (string)$response->getBody());
    }

    public function testCustomPrefix(): void
    {
        Configure::write('Api.prefix', 'rest');
        $captured = null;
        $handler = $this->captureHandler($captured);
        $middleware = new ParseApiRequestMiddleware();
        $request = new ServerRequest(['url' => '/rest/articles']);
        $response = $middleware->process($request, $handler);
        $this->assertInstanceOf(Service::class, $captured);
        $this->assertSame('HANDLER', (string)$response->getBody());
    }

    public function testUnknownServiceReturnsResponse(): void
    {
        $handler = new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                throw new RuntimeException('handler should not be called');
            }
        };
        $middleware = new ParseApiRequestMiddleware();
        $request = new ServerRequest(['url' => '/api/nonexistent']);
        $response = $middleware->process($request, $handler);
        $this->assertInstanceOf(Response::class, $response);
    }

    public function testActionBuildErrorRespondsDirectly(): void
    {
        // DELETE is not mapped on the collection route → action build fails with
        // a route-not-found error → dispatchPrepareAction returns a Result →
        // middleware responds directly (JSend: HTTP 200, code in the body)
        $handler = new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                throw new RuntimeException('handler should not be called');
            }
        };
        $middleware = new ParseApiRequestMiddleware();
        $request = new ServerRequest([
            'url' => '/api/articles',
            'environment' => ['REQUEST_METHOD' => 'DELETE'],
        ]);
        $response = $middleware->process($request, $handler);
        $this->assertInstanceOf(Response::class, $response);
        $decoded = json_decode((string)$response->getBody(), true);
        $this->assertSame('error', $decoded['status']);
        $this->assertSame(404, $decoded['code']);
    }

    public function testVersionedServiceResolved(): void
    {
        Configure::write('Api.useVersioning', true);
        $captured = null;
        $handler = $this->captureHandler($captured);
        $middleware = new ParseApiRequestMiddleware();
        $request = new ServerRequest(['url' => '/api/v1/articles']);
        $response = $middleware->process($request, $handler);
        $this->assertInstanceOf(ArticlesService::class, $captured);
        $this->assertSame('articles', $captured->getName());
        $this->assertSame('HANDLER', (string)$response->getBody());
    }

    /**
     * Handler that fails the test when the middleware delegates to it.
     */
    protected function failingHandler(): RequestHandlerInterface
    {
        return new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                throw new RuntimeException('handler should not be called');
            }
        };
    }

    /**
     * Replaces the service locator with a stub whose get() is the given callback.
     *
     * @param callable $get Callback receiving the service alias and options.
     * @return void
     */
    protected function stubLocator(callable $get): void
    {
        $this->originalLocator = ServiceRegistry::getServiceLocator();
        $locator = $this->createStub(LocatorInterface::class);
        $locator->method('get')->willReturnCallback($get);
        ServiceRegistry::setServiceLocator($locator);
    }

    public function testUnversionedPathResolvedWhenVersioningIsEnabled(): void
    {
        Configure::write('Api.useVersioning', true);
        $captured = null;
        $handler = $this->captureHandler($captured);
        $middleware = new ParseApiRequestMiddleware();
        $request = new ServerRequest(['url' => '/api/articles']);
        $response = $middleware->process($request, $handler);
        $this->assertInstanceOf(Service::class, $captured);
        $this->assertNotInstanceOf(ArticlesService::class, $captured);
        $this->assertSame('articles', $captured->getName());
        $this->assertNull($captured->getVersion());
        $this->assertSame('HANDLER', (string)$response->getBody());
    }

    public function testUnauthenticatedExceptionWhilePreparingIsRenderedAs401(): void
    {
        $request = new ServerRequest(['url' => '/api/articles']);
        $exception = new UnauthenticatedException('Token expired');
        $service = $this->getMockBuilder(FallbackService::class)
            ->setConstructorArgs([['service' => 'articles', 'request' => $request]])
            ->onlyMethods(['dispatchPrepareAction'])
            ->getMock();
        $service->expects($this->once())->method('dispatchPrepareAction')->willThrowException($exception);
        $this->stubLocator(fn(): Service => $service);

        $response = (new ParseApiRequestMiddleware())->process($request, $this->failingHandler());

        $this->assertSame(401, $service->getResult()->getCode());
        $this->assertSame($exception, $service->getResult()->getException());
        $decoded = json_decode((string)$response->getBody(), true);
        $this->assertSame('error', $decoded['status']);
        $this->assertSame(401, $decoded['code']);
        $this->assertStringStartsWith('Token expired', $decoded['message']);
    }

    /**
     * An authentication failure before a service exists cannot be rendered by a service, so an
     * empty 400 is returned.
     */
    public function testUnauthenticatedBeforeServiceIsBuiltReturnsEmpty400(): void
    {
        $this->stubLocator(function (): never {
            throw new UnauthenticatedException();
        });

        $request = new ServerRequest(['url' => '/api/articles']);
        $response = (new ParseApiRequestMiddleware())->process($request, $this->failingHandler());

        $this->assertInstanceOf(Response::class, $response);
        $this->assertSame(400, $response->getStatusCode());
        $this->assertSame('', (string)$response->getBody());
    }

    /**
     * Any other failure before a service exists is passed on with its message, so that the
     * application logs it: a service that cannot be built is a fault of the code, not of the request.
     */
    public function testFailureBeforeServiceIsBuiltIsPassedOn(): void
    {
        $exception = new RuntimeException('Cannot build service');
        $this->stubLocator(function () use ($exception): never {
            throw $exception;
        });
        $request = new ServerRequest(['url' => '/api/articles']);

        $this->expectExceptionObject($exception);
        (new ParseApiRequestMiddleware())->process($request, $this->failingHandler());
    }
}
