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

namespace CakeDC\Api\Service;

use CakeDC\Api\Service\Action\Recaptcha\ValidateAction;
use Override;

/**
 * Class RecaptchaService
 *
 * @package CakeDC\Api\Service
 */
class RecaptchaService extends Service
{
    /**
     * @inheritDoc
     */
    #[Override]
    public function initialize(): void
    {
        parent::initialize();
        $methods = ['method' => ['POST'], 'mapCors' => true];

        $this->mapAction('validate', ValidateAction::class, $methods);
    }
}
