 ## Json Web Token Authentication

The plugin ships JWT login. No custom service or action is needed: `AuthService` already maps the `jwt_login` and
`jwt_refresh` actions, and the `Authentication.Jwt` authenticator is always registered.

 ### Configuration

1. Read about [Installation](../installation.md) and [configuration](../configuration.md), and create the plugin tables:
refresh tokens are stored in the `jwt_refresh_tokens` table.

    ```bash
    bin/cake migrations migrate -p CakeDC/Api
    ```

2. Set the two secrets in your configuration. Tokens are signed with HS512, so each secret needs at least 64 bytes.

    ```php
    'Api' => [
        'Jwt' => [
            'AccessToken' => [
                'lifetime' => 600,
                'secret' => env('JWT_SECRET'),
            ],
            'RefreshToken' => [
                'lifetime' => 14 * 86400,
                'secret' => env('JWT_REFRESH_SECRET'),
                // seconds from login or second factor, null = unlimited
                'maxSessionLifetime' => null,
            ],
        ],
    ],
    ```

3. The permission rules in `config/api_permissions.php` decide who may call the actions. A client calls them before it
has an access token, so allow them with a `bypassAuth` rule:

    ```php
    [
        'role' => '*',
        'service' => 'auth',
        'action' => ['jwt_login', 'jwt_refresh'],
        'bypassAuth' => true,
    ],
    ```

 ### Usage

* `POST /api/auth/jwt_login` with `username` and `password` returns the user with `access_token`, `refresh_token`
and `expired`.
* Send the access token with each request in the `Authorization: Bearer <token>` header.
* `POST /api/auth/jwt_refresh` with the refresh token in the `Authorization: Bearer <token>` header returns new tokens.

See [JWT Authentication](../../index.md#jwt-authentication) for the responses and the two-factor flow.
