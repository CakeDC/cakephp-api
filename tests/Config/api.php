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

use Authentication\Middleware\AuthenticationMiddleware;
use Authorization\Middleware\AuthorizationMiddleware;
use Authorization\Middleware\RequestAuthorizationMiddleware;
use Cake\Core\Configure;
use Cake\Http\Middleware\BodyParserMiddleware;
use Cake\Utility\Hash;
use CakeDC\Api\ApiInitializer;
use CakeDC\Api\Middleware\ParseApiRequestMiddleware;
use CakeDC\Api\Middleware\ProcessApiRequestMiddleware;
use CakeDC\Api\Service\Auth\TwoFactorAuthentication\DefaultOneTimePasswordAuthenticationChecker;
use CakeDC\Api\Service\Auth\TwoFactorAuthentication\DefaultWebauthn2fAuthenticationChecker;
use CakeDC\Api\Service\FallbackService;

Configure::write('Api', []);
$config = Configure::read('Test.Api.Config');

if (empty($config)) {
    $config = [
        'Api' => [
            'renderer' => 'CakeDC/Api.JSend',
            'parser' => 'CakeDC/Api.Form',
            'ServiceFallback' => FallbackService::class,

            '2fa' => [
                'enabled' => false,
            ],

            'OneTimePasswordAuthenticator' => [
                'login' => false,
                'checker' => DefaultOneTimePasswordAuthenticationChecker::class,
            ],
            'Webauthn2fa' => [
                'checker' => DefaultWebauthn2fAuthenticationChecker::class,
                'localhost' => [
                    'enabled' => false,
                    'appName' => 'apilocal',
                    'id' => 'localhost',
                ],
            ],

            'Jwt' => [
                'AccessToken' => [
                    'lifetime' => 600,
                    'secret' => 'this is a long secret, that must be longer than 512 bits if not an exception will be thrown',
                ],
                'RefreshToken' => [
                    'lifetime' => 14 * 86400,
                    'secret' => 'this is another long secret for refresh tokens, also longer than 512 bits, or an exception is thrown',
                ],
            ],

            'Middleware' => [
                'authentication' => [
                    'class' => AuthenticationMiddleware::class,
                    'request' => ApiInitializer::class,
                    'method' => 'getAuthenticationService',
                ],
                'bodyParser' => [
                    'class' => BodyParserMiddleware::class,
                ],
                'apiParser' => [
                    'class' => ParseApiRequestMiddleware::class,
                ],
                'apiAuthorize' => [
                    'class' => AuthorizationMiddleware::class,
                    'request' => ApiInitializer::class,
                    'params' => [
                        'unauthorizedHandler' => 'CakeDC/Api.ApiException',
                    ],
                ],
                'apiAuthorizeRequest' => [
                    'class' => RequestAuthorizationMiddleware::class,
                ],
                'apiProcessor' => [
                    'class' => ProcessApiRequestMiddleware::class,
                ],
            ],

            'Auth' => [
                'Crud' => [
                    'default' => 'auth',
                ],
            ],
            'Service' => [
            ],

            'useVersioning' => false,
            'versionPrefix' => 'v',
        ],
    ];
}

$auth = Configure::read('Test.Api.Auth');
if (!empty($auth)) {
    $config['Api']['Auth'] = $auth;
}

// tests can replace middleware options, for example the authorization service provider
$middleware = Configure::read('Test.Api.Middleware');
if (!empty($middleware)) {
    $config['Api']['Middleware'] = Hash::merge($config['Api']['Middleware'], $middleware);
}

$serviceOptions = Configure::read('Test.Api.Service');
if (!empty($serviceOptions)) {
    $config['Api']['Service'] = Hash::merge($config['Api']['Service'], $serviceOptions);
}

return $config;
