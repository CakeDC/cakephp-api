# Middlewares

Middleware defined by plugin:

Initial `ApiMiddleware` was splited into parts to allow inject authorization middleware from Authorization plugin.

* ParseApiRequestMiddleware - perform url analyze and creates service instance and stores it in the `service` request attribute.
* ProcessApiRequestMiddleware - perform api request.


`Api.Middleware` section in api.php defined set of middlewares loaded for the router.

By default it looks next way:

```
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
```

## Authentication
Defined schema allow user to use Authentication plugin for user authentication.

To override default \CakeDC\Api\ApiInitializer::getAuthenticationService autenticators
user should define class with same signatures and generates AuthenticationService with needed Identifiers and Authenticators.

## Authrization
Defined schema allow user to use Authorization plugin both for request authorizations and for code level checks. For this we loading RequestAuthorizationMiddleware and AuthorizationMiddleware.



## Installation

Rbac for authorize middlware setup performed by copy file cakephp-api/config/api_permissions.php.default to 
config/api_permissions.php and defining needed permissions.
The `.default` file allows every request without authentication; replace its rule before production.
Without `config/api_permissions.php` the built-in rules apply: the public `auth` actions (login, register, social login,
account validation, password reset) need no authentication, role `admin` may do everything, and role `user` may send
GET requests.

A rule applies when all its keys other than `allowed` and `bypassAuth` match; those two then give the result. They are checked after the other keys, wherever they appear in the rule, so a rule always applies only to the roles, services, actions and methods it names. A boolean `allowed` allows a request only when it has an authenticated user, and `'bypassAuth' => true` allows it without one. A callable, a `Rule` object or a `className` rule as the value of `allowed` or `bypassAuth` is called for every request the rule applies to, also for one without a user (`$user` is empty and `$role` is the default role), and its result is final: such a check must test `$user` itself, or it opens the endpoint to everyone.
