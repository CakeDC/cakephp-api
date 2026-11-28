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

use Cake\Datasource\EntityInterface;
use CakeDC\Api\Service\Action\Action;
use CakeDC\Users\Controller\Traits\CustomUsersTableTrait;

/**
 * Class LoginAction
 *
 * @package CakeDC\Api\Service\Action
 */
class TwoFactorAuthAction extends Action
{
    use CustomUsersTableTrait;
    use JwtTokenTrait;
    use SecondFactorTrait;

    /**
     * Execute action.
     *
     * @return array
     */
    public function execute(): array
    {
        $identity = $this->getIdentity();
        $hasWebauthn = $this->hasWebauthnCredential($identity);
        $hasOtp = $this->hasVerifiedOtp($identity);
        $user = $identity instanceof EntityInterface ? $identity->toArray() : (array)$identity;

        return [
            'hasRegistered2fa' => $hasWebauthn && $hasOtp,
            'hasOtp' => $hasOtp,
            'hasWebauthn' => $hasWebauthn,
            'enabledWebauthn' => $this->isEnabledWebauthn2faAuthentication($user),
            'enabledOtp' => $this->isEnabledOneTimePasswordAuthentication($user),
        ];
    }
}
