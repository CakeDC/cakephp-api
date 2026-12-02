<?php
/**
 * Copyright 2016 - 2026, Cake Development Corporation (https://cakedc.com)
 *
 * Licensed under The MIT License
 * Redistributions of files must retain the above copyright notice.
 *
 * @copyright Copyright 2016 - 2026, Cake Development Corporation (https://cakedc.com)
 * @license MIT License (https://www.opensource.org/licenses/mit-license.php)
 */
use Authentication\AuthenticationService;
use Authentication\Middleware\AuthenticationMiddleware;
use Authorization\Middleware\AuthorizationMiddleware;
use Authorization\Middleware\RequestAuthorizationMiddleware;
use Cake\Http\Middleware\BodyParserMiddleware;
use CakeDC\Api\Middleware\ParseApiRequestMiddleware;
use CakeDC\Api\Middleware\ProcessApiRequestMiddleware;
use CakeDC\Api\ApiInitializer;

return [
    'Api' => [
        // if service class is not defined we use crud fallback service
        'ServiceFallback' => '\\CakeDC\\Api\\Service\\FallbackService',
        // response rendered as JSend
        'renderer' => 'CakeDC/Api.JSend',
        // Data parse from cakephp request object
        'parser' => 'CakeDC/Api.Form',

        //routes inflector: specify underscore, dasherize, or false for neither/no inflection
        'routesInflectorMethod' => false,

        // version is not used
        'useVersioning' => false,
        'versionPrefix' => 'v',
        'serviceLookupPlugins' => null,
        'lookupMode' => 'underscore',

        // `legacyMemberGuard` is on unless the application sets it to the boolean false: application
        // classes that still override a member by its pre-13.0 underscore name, which the plugin no
        // longer calls, are refused. It has no default here, so that a value set in the application
        // configuration is kept. See docs/Documentation/upgrading.md before turning it off.

        '2fa' => [
            'enabled' => false,
        ],

        'OneTimePasswordAuthenticator' => [
            'login' => false,
            'checker' => \CakeDC\Api\Service\Auth\TwoFactorAuthentication\DefaultOneTimePasswordAuthenticationChecker::class,
        ],
        'Webauthn2fa' => [
            'checker' => \CakeDC\Api\Service\Auth\TwoFactorAuthentication\DefaultWebauthn2fAuthenticationChecker::class,
            'localhost' => [
                'enabled' => false,
                'appName' => 'apilocal',
                'id' => 'localhost',
            ],
        ],

        // auth permission uses require auth strategy
        'Auth' => [
            'Crud' => [
                'default' => 'auth'
            ],
        ],

        // The JWT actions (jwt_login, jwt_refresh) and the JWT authenticator are always registered.
        // They need both secrets, and the permission rules decide who may call them.
        'Jwt' => [
            'AccessToken' => [
                'lifetime' => 600,
                'secret' => '',
            ],
            'RefreshToken' => [
                'lifetime' => 14 * 86400,
                'secret' => '',
                // Maximum age of a session in seconds, counted from login across all refreshes.
                // null lets a session be refreshed forever, as long as each refresh is in time.
                'maxSessionLifetime' => null,
            ],
        ],
        'Middleware' => [
            'bodyParser' => [
                'class' => BodyParserMiddleware::class,
            ],
            'authentication' => [
                'class' => AuthenticationMiddleware::class,
                'request' => ApiInitializer::class,
                'method' => 'getAuthenticationService',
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

        'Service' => [
            'default' => [
                'options' => [],
                'Action' => [
                    'default' => [
                        // Configuration of the deprecated `Action::$Auth` object (removed in 15.0.0).
                        // It does NOT control access: the request lifecycle never reads it. Access is
                        // decided by the authentication middleware and by the rules in
                        // config/api_permissions.php, so removing `allow` secures nothing.
                        'Auth' => [
                            'allow' => '*',
                            'authorize' => [
                                'CakeDC/Api.Crud' => []
                            ],
                            'authenticate' => [
                                'CakeDC/Api.Token' => [],
                            ],
                        ],
                        // default app extensions
                        'Extension' => [
                            // allow request from other domains
                            'CakeDC/Api.Cors',
                            // enable sort
                            'CakeDC/Api.Sort',
                            // load Hateoas
                            'CakeDC/Api.CrudHateoas',
                            // enable relations
                            'CakeDC/Api.CrudRelations',
                        ]
                    ],
                    // all index actions configuration
                    'Index' => [
                        'Extension' => [
                            // enable pagination for index actions
                            'CakeDC/Api.Paginate',
                        ],
                    ],
                ],
            ],
        ],
        'Log' => [
            'className' => 'File',
            'scopes' => ['api'],
            'levels' => ['error', 'info'],
            'file' => 'api.log',
        ],
        'Flysystem' => [
            'expire' => '+1 day'
        ]
    ]
];
