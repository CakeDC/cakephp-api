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

use CakeDC\Api\Service\Action\Auth\SocialLoginAction as Action;
use Override;

/**
 * Class SocialLoginAction
 *
 * @package CakeDC\Api\Service\Action
 */
class JwtSocialLoginAction extends Action
{
    use JwtTokenTrait;

    /**
     * Execute action.
     *
     * @return array|false
     * @throws \Exception
     */
    #[Override]
    public function execute(): false|array
    {
        $user = parent::execute();

        if (empty($user)) {
            return false;
        }

        return $this->generateTokenResponse($user, 'login');
    }
}
