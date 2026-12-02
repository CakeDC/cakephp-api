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
use Cake\Log\Log;
use CakeDC\Api\Service\Action\Action;
use CakeDC\Api\Webauthn\RegisterAdapter;
use CakeDC\Users\Controller\Traits\CustomUsersTableTrait;
use InvalidArgumentException;
use Webauthn\Exception\WebauthnException;

/**
 * Class LoginAction
 *
 * @package CakeDC\Api\Service\Action
 */
class Webauthn2faRegisterAction extends Action
{
    use CustomUsersTableTrait;
    use SecondFactorTrait;

    /**
     * Execute action.
     *
     * @return mixed
     */
    public function execute(): mixed
    {
        $user = $this->getIdentity();
        $this->refuseEnrollmentIf($this->hasVerifiedOtp($user));
        $adapter = new RegisterAdapter($this->getService()->getRequest(), $this->getUsersTable(), $user);

        // a key registered under another domain counts too: the domain can come from the Referer
        if (!$adapter->hasCredentialOnAnyDomain()) {
            try {
                $adapter->verifyResponse();
            } catch (WebauthnException | BadRequestException | InvalidArgumentException $exception) {
                // a failed verification is a client error; the reason stays in the log, not in the response
                $reason = sprintf('user id %s: %s', $user['id'] ?? 'empty', $exception->getMessage());
                Log::debug('WebAuthn registration failed for ' . $reason, ['scope' => ['api']]);

                throw new BadRequestException(__d('cake_d_c/api', 'WebAuthn registration failed'), 400, $exception);
            }

            return ['success' => true];
        }

        throw new BadRequestException(
            __d('cake_d_c/api', 'User already has configured webauthn2fa'),
        );
    }
}
