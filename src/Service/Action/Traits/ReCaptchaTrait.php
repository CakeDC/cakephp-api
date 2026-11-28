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

namespace CakeDC\Api\Service\Action\Traits;

use Cake\Core\Configure;
use Cake\Log\Log;
use CakeDC\Api\Utility\RequestParser;
use ReCaptcha\ReCaptcha;

/**
 * Covers registration features and email token validation
 *
 * @property \Cake\Http\ServerRequest $request
 */
trait ReCaptchaTrait
{
    /**
     * Validates reCaptcha response
     *
     * @param string $recaptchaResponse response
     * @return bool
     */
    public function validateReCaptcha($recaptchaResponse = null): bool
    {
        if (Configure::read('Api.reCaptcha.disabled') === true) {
            return true;
        }
        // the domain can come from the client's Referer header, so its settings must not turn the
        // check off: a client could name a domain that has it disabled. The warnings carry no scope,
        // so the application's default logs record them.
        $domain = RequestParser::getDomain($this->getService()->getRequest());
        if (Configure::read('Api.reCaptcha.' . $domain . '.disabled')) {
            Log::warning(sprintf(
                '`Api.reCaptcha.%s.disabled` is ignored; set `Api.reCaptcha.disabled` to true instead',
                $domain,
            ));
        }

        $recaptcha = $this->getReCaptchaInstance();
        if ($recaptcha === null) {
            Log::warning(sprintf('No reCaptcha secret is configured for `%s`; validation fails', $domain));

            return false;
        }
        $recaptchaResponse ??= $this->getService()->getRequest()->getData('g-recaptcha-response');
        if (!is_string($recaptchaResponse) || $recaptchaResponse === '') {
            return false;
        }
        $resp = $recaptcha->verify($recaptchaResponse, $this->getService()->getRequest()->clientIp());

        return $resp->isSuccess();
    }

    /**
     * Create reCaptcha instance if enabled in configuration
     *
     * @return \ReCaptcha\ReCaptcha|null
     */
    protected function getReCaptchaInstance(): ?ReCaptcha
    {
        $domain = RequestParser::getDomain($this->getService()->getRequest());
        $reCaptchaSecret = Configure::read('Api.reCaptcha.' . $domain . '.secret');
        if (!empty($reCaptchaSecret)) {
            return new ReCaptcha($reCaptchaSecret);
        }

        return null;
    }
}
