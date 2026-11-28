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

namespace CakeDC\Api\Test\TestCase\Service\Action\Auth;

use Cake\Http\Response;
use Cake\Http\ServerRequest;
use CakeDC\Api\Service\Action\Action;
use CakeDC\Api\Service\ServiceRegistry;

/**
 * Builds actions of the auth service for unit tests.
 */
trait AuthActionTrait
{
    /**
     * Builds an action of the auth service for a request with the given data and identity.
     *
     * @param string $name Action name, e.g. `login`.
     * @param array $data Request data (POST) or query (GET).
     * @param string $method HTTP method.
     * @param mixed $identity Value of the `identity` request attribute.
     * @param array<string, string> $headers Request headers.
     * @return \CakeDC\Api\Service\Action\Action
     */
    protected function authAction(
        string $name,
        array $data = [],
        string $method = 'POST',
        mixed $identity = null,
        array $headers = [],
    ): Action {
        $request = new ServerRequest([
            'url' => '/api/auth/' . $name,
            'params' => ['service' => 'auth', 'pass' => [$name]],
            'environment' => ['REQUEST_METHOD' => $method, 'HTTP_HOST' => 'localhost'],
            $method === 'GET' ? 'query' : 'post' => $data,
        ]);
        foreach ($headers as $header => $value) {
            $request = $request->withHeader($header, $value);
        }
        if ($identity !== null) {
            $request = $request->withAttribute('identity', $identity);
        }
        $service = ServiceRegistry::getServiceLocator()->get('auth', [
            'version' => null,
            'service' => 'auth',
            'request' => $request,
            'response' => new Response(),
            'baseUrl' => '/auth/' . $name,
            'refresh' => true,
        ]);

        return $service->buildAction();
    }
}
