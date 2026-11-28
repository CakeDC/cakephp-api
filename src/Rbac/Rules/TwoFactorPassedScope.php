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
namespace CakeDC\Api\Rbac\Rules;

use ArrayAccess;
use Authentication\Authenticator\JwtAuthenticator;
use Cake\Routing\Router;
use CakeDC\Auth\Rbac\Rules\AbstractRule;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Owner rule class, used to match ownership permissions
 */
class TwoFactorPassedScope extends AbstractRule
{
    protected array $_defaultConfig = [
    ];

    /**
     * @inheritDoc
     */
    public function allowed(array|ArrayAccess $user, string $role, ServerRequestInterface $request): bool
    {
        $authentication = $request->getAttribute('authentication');
        if ($authentication === null) {
            return false;
        }
        $provider = $authentication->getAuthenticationProvider();
        if ($provider === null || !($provider instanceof JwtAuthenticator)) {
            return false;
        }
        $payload = $provider->getPayload();
        $aud = Router::url('/', true);

        return $payload->aud == $aud;
    }
}
