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

namespace CakeDC\Api\Test\TestCase\Middleware\UnauthorizedHandler;

use Authorization\Exception\ForbiddenException;
use Authorization\Exception\MissingIdentityException;
use Cake\Core\Configure;
use Cake\Http\ServerRequest;
use CakeDC\Api\Middleware\UnauthorizedHandler\ApiExceptionHandler;
use CakeDC\Api\Service\FallbackService;
use CakeDC\Api\TestSuite\TestCase;

/**
 * Unit tests for the handler the authorization middleware uses for API requests.
 */
class ApiExceptionHandlerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Configure::write('debug', false);
    }

    protected function tearDown(): void
    {
        Configure::write('debug', true);
        parent::tearDown();
    }

    /**
     * Builds a request carrying an articles service, as ParseApiRequestMiddleware leaves it.
     */
    protected function requestWithService(): ServerRequest
    {
        $request = new ServerRequest([
            'url' => '/api/articles',
            'environment' => ['REQUEST_METHOD' => 'GET'],
        ]);
        $service = new FallbackService(['service' => 'articles', 'request' => $request]);

        return $request->withAttribute('service', $service);
    }

    /**
     * An authorization failure other than "forbidden" is rendered by the service as a 401 with its message.
     */
    public function testNotForbiddenExceptionIsRenderedAsUnauthenticated(): void
    {
        $request = $this->requestWithService();
        $exception = new MissingIdentityException(['identity']);

        $response = (new ApiExceptionHandler())->handle($exception, $request);

        $service = $request->getAttribute('service');
        $this->assertSame(401, $service->getResult()->getCode());
        $this->assertSame($exception, $service->getResult()->getException());
        $body = json_decode((string)$response->getBody(), true);
        $this->assertSame('error', $body['status']);
        $this->assertSame('Identity is not present in `identity` request attribute.', $body['message']);
        $this->assertSame(403, $body['code']);
    }

    /**
     * A forbidden exception is replaced by a generic 403 message.
     */
    public function testForbiddenExceptionIsRenderedWithGenericMessage(): void
    {
        $request = $this->requestWithService();

        $response = (new ApiExceptionHandler())->handle(new ForbiddenException(), $request);

        $service = $request->getAttribute('service');
        $this->assertSame(403, $service->getResult()->getCode());
        $body = json_decode((string)$response->getBody(), true);
        $this->assertSame('Forbidden authorization request', $body['message']);
        $this->assertSame(403, $body['code']);
    }

    /**
     * Without a service on the request the exception is rethrown unchanged.
     */
    public function testExceptionIsRethrownWithoutService(): void
    {
        $exception = new ForbiddenException();
        $request = new ServerRequest(['url' => '/not-api']);

        try {
            (new ApiExceptionHandler())->handle($exception, $request);
            $this->fail('The exception was expected to be rethrown');
        } catch (ForbiddenException $forbiddenException) {
            $this->assertSame($exception, $forbiddenException);
        }
    }
}
