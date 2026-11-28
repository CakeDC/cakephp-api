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

use CakeDC\Api\Service\Action\Auth\LoginAction as Action;
use Override;

/**
 * Class LoginAction
 *
 * @package CakeDC\Api\Service\Action
 */
class JwtLoginAction extends Action
{
    use JwtTokenTrait;

    /**
     * Update remember me and determine redirect url after user identified
     *
     * @param array $user user data after identified
     * @param bool $socialLogin is social login
     * @return array
     */
    #[Override]
    protected function afterIdentifyUser(?array $user, bool $socialLogin = false): array
    {
        $user = parent::afterIdentifyUser($user, $socialLogin);

        if ($user === []) {
            return [];
        }

        return $this->generateTokenResponse($user, 'login');
    }
}
