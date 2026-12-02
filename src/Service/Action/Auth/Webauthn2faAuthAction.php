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

namespace CakeDC\Api\Service\Action\Auth;

use Cake\Http\Exception\BadRequestException;
use Cake\Http\Exception\UnauthorizedException;
use Cake\Log\Log;
use CakeDC\Api\Service\Action\Action;
use CakeDC\Api\Webauthn\AuthenticateAdapter;
use CakeDC\Users\Controller\Traits\CustomUsersTableTrait;
use InvalidArgumentException;
use Webauthn\Exception\WebauthnException;

/**
 * Class LoginAction
 *
 * @package CakeDC\Api\Service\Action
 */
class Webauthn2faAuthAction extends Action
{
    use CustomUsersTableTrait;
    use JwtTokenTrait;

    /**
     * Execute action.
     *
     * @return array
     * @throws \Cake\Http\Exception\UnauthorizedException When the assertion does not verify.
     */
    public function execute(): array
    {
        $user = $this->getIdentity();
        $adapter = new AuthenticateAdapter($this->getService()->getRequest(), $this->getUsersTable(), $user);
        try {
            $adapter->verifyResponse();
        } catch (WebauthnException | BadRequestException | InvalidArgumentException $exception) {
            // a failed verification is a client error; the reason stays in the log, not in the response
            $reason = sprintf('user id %s: %s', $user['id'] ?? 'empty', $exception->getMessage());
            Log::debug('WebAuthn authentication failed for ' . $reason, ['scope' => ['api']]);

            throw new UnauthorizedException(__d('cake_d_c/api', 'WebAuthn authentication failed'), 401, $exception);
        }
        $adapter->deleteStore();

        return $this->generateTokenResponse($user->toArray(), '2fa');
    }
}
