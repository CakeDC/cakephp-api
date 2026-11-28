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

namespace CakeDC\Api\Test\TestCase\Integration\Service\Action\Auth;

use Cake\Core\Configure;
use Cake\ORM\TableRegistry;
use CakeDC\Api\Test\ConfigTrait;
use CakeDC\Api\TestSuite\IntegrationTestCase;

/**
 * `auth/two_factor_auth` reports which second factors the identity has registered and which
 * are enabled, so a client knows whether to enroll or to verify.
 */
class TwoFactorAuthActionTest extends IntegrationTestCase
{
    use ConfigTrait;
    use SoftwareAuthenticatorTrait;

    protected array $fixtures = [
        'plugin.CakeDC/Api.SocialAccounts',
        'plugin.CakeDC/Api.Users',
        'plugin.CakeDC/Api.JwtRefreshTokens',
        'plugin.CakeDC/Api.AuthStore',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        TableRegistry::getTableLocator()->clear();
        $this->_authAccess();
        Configure::write('App.fullBaseUrl', 'http://example.com');
        $this->enableTwoFactor(true);
        // start without any second factor
        $this->setOtp(null, false);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        Configure::delete('Test.Api.Config');
    }

    /**
     * @param bool $enabled Whether 2FA and OTP login are enabled.
     * @return void
     */
    protected function enableTwoFactor(bool $enabled): void
    {
        $config = include dirname(__DIR__, 5) . DS . 'Config' . DS . 'api.php';
        $config['Api']['2fa']['enabled'] = $enabled;
        $config['Api']['OneTimePasswordAuthenticator']['login'] = $enabled;
        Configure::write('Test.Api.Config', $config);
    }

    /**
     * @param string|null $secret OTP secret of user-1.
     * @param bool $verified Whether the secret is verified.
     * @return void
     */
    protected function setOtp(?string $secret, bool $verified): void
    {
        TableRegistry::getTableLocator()->get('CakeDC/Users.Users')->updateQuery()
            ->set(['secret' => $secret, 'secret_verified' => $verified])
            ->where(['username' => 'user-1'])
            ->execute();
    }

    /**
     * Calls two_factor_auth with a fresh login token.
     *
     * @return array The action data.
     */
    protected function twoFactorStatus(): array
    {
        $result = $this->withToken('/auth/two_factor_auth', 'GET', [], $this->login()['access_token']);
        $this->assertSame('success', $result['status']);

        return $result['data'];
    }

    public function testNothingRegistered(): void
    {
        $this->assertSame([
            'hasRegistered2fa' => false,
            'hasOtp' => false,
            'hasWebauthn' => false,
            'enabledWebauthn' => true,
            'enabledOtp' => true,
        ], $this->twoFactorStatus());
    }

    public function testVerifiedOtpSecretCountsAsOtp(): void
    {
        $this->setOtp('JBSWY3DPEHPK3PXP', true);
        $status = $this->twoFactorStatus();
        $this->assertTrue($status['hasOtp']);
        $this->assertFalse($status['hasWebauthn']);
    }

    public function testUnverifiedOtpSecretDoesNotCount(): void
    {
        // otp_verify stores the secret before the first code is checked
        $this->setOtp('JBSWY3DPEHPK3PXP', false);
        $this->assertFalse($this->twoFactorStatus()['hasOtp']);
    }

    public function testRegisteredWebauthnCredentialCounts(): void
    {
        $this->loginAndRegister();
        $status = $this->twoFactorStatus();
        $this->assertTrue($status['hasWebauthn']);
        $this->assertFalse($status['hasOtp']);
    }

    public function testBothFactorsRegistered(): void
    {
        $this->loginAndRegister();
        $this->setOtp('JBSWY3DPEHPK3PXP', true);
        $status = $this->twoFactorStatus();
        $this->assertTrue($status['hasWebauthn']);
        $this->assertTrue($status['hasOtp']);
        $this->assertTrue($status['hasRegistered2fa']);
    }

    public function testDisabledTwoFactorIsReported(): void
    {
        $this->enableTwoFactor(false);
        $status = $this->twoFactorStatus();
        $this->assertFalse($status['enabledWebauthn']);
        $this->assertFalse($status['enabledOtp']);
    }
}
