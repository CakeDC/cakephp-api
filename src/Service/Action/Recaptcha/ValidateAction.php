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

namespace CakeDC\Api\Service\Action\Recaptcha;

use CakeDC\Api\Service\Action\Action;
use CakeDC\Api\Service\Action\Traits\ReCaptchaTrait;

/**
 * Validates the reCaptcha response of the request.
 *
 * @package CakeDC\Api\Service\Action
 */
class ValidateAction extends Action
{
    use ReCaptchaTrait;

    /**
     * Execute action.
     *
     * @return mixed
     */
    public function execute(): mixed
    {
        return $this->validateReCaptcha();
    }
}
