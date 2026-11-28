## Authentication and Authorization.

Authentication and authorization run in the middleware listed in `Api.Middleware` (see [Middlewares](middleware.md)).
The cakephp/authentication plugin identifies the user, and the cakephp/authorization plugin checks the RBAC rules.

IMPORTANT: access is decided by the `AuthenticationMiddleware` and by the RBAC rules in `config/api_permissions.php`.
A request without an authenticated user is allowed in two cases only: a matching rule has `'bypassAuth' => true`, or the
`allowed` (or `bypassAuth`) value of a matching rule is a callable, a `Rule` object or a `className` rule that returns true.
Such a value is called for every request the rule matches, also without a user: `$user` is then empty and `$role` is the
default role, so a check that must not open the endpoint has to test `$user` itself. A boolean `'allowed' => true` never
allows a request without a user. The shipped `api_permissions.php.default` makes every endpoint public; replace its rule
before production. The `Auth` key of the action configuration
(`allow`, `authorize`, `authenticate`) is not read by the request lifecycle and is deprecated in 14.0:
removing `'allow' => '*'` does not protect anything.

## Auth Configuration

Authentication is built by the class and method named in `Api.Middleware.authentication` (`request` and `method`,
default `CakeDC\Api\ApiInitializer::getAuthenticationService()`). It loads these authenticators:

* `Authentication.Session` - the session of the application.
* `CakeDC/Auth.Form` - username and password against the users table.
* `Authentication.Token` - a static token, see below.
* `Authentication.Jwt` - JWT bearer tokens, see below.

To change them, point `request` and `method` to your own class that returns an `AuthenticationService`.

Authorization is built by `ApiInitializer::getAuthorizationService()` and uses the rules in `config/api_permissions.php`.

 ### Token authentication

 The `Authentication.Token` authenticator reads the token from the `token` query parameter and matches it against
 the `api_token` field of the user.

 The plugin does not check that the request uses HTTPS; enforce HTTPS in the application or the web server.
 You should always require HTTPS to use tokens for Auth.

 ### RBAC authorization (`ApiRbac`)

 `ApiRbac` is based on CakeDC Users plugin Simple Rbac Authorize with modification to api structure.
 The rules are read from `config/api_permissions.php`, see [Middlewares](middleware.md).

 #### Permission rules syntax

 * Rules are evaluated top-down, first matching rule will apply
 * Each rule is defined:
 ```php
 [
     'role' => 'OPTIONAL_NAME_OF_THE_ROLE_OR_[]_OR_*',
     'service' => 'REQUIRED_NAME_OF_THE_SERVICE_OR_[]_OR_*',
     'action' => 'REQUIRED_NAME_OF_ACTION_OR_[]_OR_*',
     'method' => 'OPTIONAL_HTTP_METHOD_OR_[]_OR_*',
     'allowed' => 'OPTIONAL_BOOLEAN_OR_CALLABLE_OR_INSTANCE_OF_RULE_DEFAULT_TRUE',
     'bypassAuth' => 'OPTIONAL_TRUE_ALLOWS_THE_REQUEST_WITHOUT_AUTHENTICATION',
 ]
 ```
 * Any other key is compared with the user field of that name. There is no `version` key.
 * If no rule allowed = true is matched for a given user role and url, default return value will be false

 ### JWT (Json Web Token Authentication).

 * [JWT authentication](Auth/jwt.md)
