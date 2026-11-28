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

use Cake\Core\Configure;
use Cake\Log\Log;
use CakeDC\Api\Service\Action\Action;
use CakeDC\Users\Controller\Traits\CustomUsersTableTrait;
use Override;
use RobThree\Auth\Algorithm;
use RobThree\Auth\TwoFactorAuth;
use RuntimeException;
use Throwable;

/**
 * Class LoginAction
 *
 * @package CakeDC\Api\Service\Action
 */
abstract class OtpVerifyAction extends Action
{
    use CustomUsersTableTrait;
    use SecondFactorTrait;

    /**
     * @var \RobThree\Auth\TwoFactorAuth $tfa
     */
    public ?TwoFactorAuth $tfa = null;

    /**
     * initialize
     *
     * @param array $config Configuration.
     * @return void
     */
    #[Override]
    public function initialize(array $config): void
    {
        try {
            $algorithm = Configure::read('OneTimePasswordAuthenticator.algorithm') ?? Algorithm::Sha1;
            if (is_string($algorithm)) {
                $algorithm = Algorithm::tryFrom(strtolower($algorithm)) ?? $algorithm;
            }
            $this->tfa = new TwoFactorAuth(
                qrcodeprovider: Configure::read('OneTimePasswordAuthenticator.qrcodeprovider'),
                issuer: Configure::read('OneTimePasswordAuthenticator.issuer'),
                digits: Configure::read('OneTimePasswordAuthenticator.digits') ?? 6,
                period: Configure::read('OneTimePasswordAuthenticator.period') ?? 30,
                algorithm: $algorithm,
                rngprovider: Configure::read('OneTimePasswordAuthenticator.rngprovider'),
            );
        } catch (Throwable $throwable) {
            Log::error(sprintf('OneTimePasswordAuthenticator configuration failed: %s', $throwable->getMessage()));
            throw new RuntimeException(__d(
                'cake_d_c/api',
                'An error has occurred configuring OneTimePasswordAuthenticator. ' .
                'Please ensure you have installed robthree/twofactorauth and endroid/qr-code ' .
                '(or your preferred QR provider), and that OneTimePasswordAuthenticator.qrcodeprovider is set.',
            ), (int)$throwable->getCode(), previous: $throwable);
        }
    }

    /**
     * createSecret
     *
     * @return string base32 shared secret stored in users table
     */
    public function createSecret(): string
    {
        return $this->tfa->createSecret();
    }

    /**
     * verifyCode
     * Verifying tfa code with shared secret
     *
     * @param string $secret of the user
     * @param mixed $code from verification form; a JSON body may give an int, or nothing
     * @return bool
     */
    public function verifyCode($secret, $code): bool
    {
        // robthree requires strings; a missing or non-scalar code is simply not a valid code
        if (!is_string($code) && !is_int($code)) {
            return false;
        }

        return $this->tfa->verifyCode((string)$secret, (string)$code);
    }

    /**
     * getQRCodeImageAsDataUri
     *
     * @param string $issuer issuer
     * @param string $secret secret
     * @return string base64 string containing QR code for shared secret
     */
    public function getQRCodeImageAsDataUri($issuer, $secret): string
    {
        return $this->tfa->getQRCodeImageAsDataUri($issuer, $secret);
    }
}
