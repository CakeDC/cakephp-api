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
use CakeDC\Api\Service\Action\Action;
use CakeDC\Api\Webauthn\RegisterAdapter;
use CakeDC\Users\Controller\Traits\CustomUsersTableTrait;

/**
 * Class LoginAction
 *
 * @package CakeDC\Api\Service\Action
 */
class Webauthn2faRegisterOptionsAction extends Action
{
    use CustomUsersTableTrait;
    use SecondFactorTrait;

    /**
     * Execute action.
     *
     * @return array<string, mixed> The creation options as the client expects them.
     */
    public function execute(): array
    {
        $user = $this->getIdentity();
        $this->refuseEnrollmentIf($this->hasVerifiedOtp($user));
        $adapter = new RegisterAdapter($this->getService()->getRequest(), $this->getUsersTable(), $user);

        // a key registered under another domain counts too: the domain can come from the Referer
        if (!$adapter->hasCredentialOnAnyDomain()) {
            return $adapter->getOptionsData($adapter->getOptions());
        }
        throw new BadRequestException(
            __d('cake_d_c/api', 'User already has configured webauthn2fa'),
        );
    }
}
