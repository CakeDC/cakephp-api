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
use CakeDC\Api\Rbac\Rules\TwoFactorPassedScope;
use CakeDC\Api\Rbac\Rules\TwoFactorScope;
use CakeDC\Api\Service\ServiceRegistry;
use CakeDC\Api\Test\ConfigTrait;
use CakeDC\Api\TestSuite\IntegrationTestCase;
use RobThree\Auth\TwoFactorAuth;

/**
 * End-to-end OTP second factor: password login gives a `/2fa` token, otp_verify hands out the
 * shared secret, otp_verify_check with a valid code issues a `/` token, and refresh keeps `/`.
 * Completing the second factor is the only legitimate way to reach the `/` audience.
 */
class OtpVerifyFlowTest extends IntegrationTestCase
{
    use ConfigTrait;

    protected array $fixtures = [
        'plugin.CakeDC/Api.SocialAccounts',
        'plugin.CakeDC/Api.Users',
        'plugin.CakeDC/Api.Articles',
        'plugin.CakeDC/Api.Authors',
        'plugin.CakeDC/Api.JwtRefreshTokens',
    ];

    protected const PENDING = 'http://example.com/2fa';

    protected const PASSED = 'http://example.com/';

    protected function setUp(): void
    {
        parent::setUp();
        TableRegistry::getTableLocator()->clear();
        $this->_authAccess();
        Configure::write('App.fullBaseUrl', 'http://example.com');

        $config = include dirname(__DIR__, 5) . DS . 'Config' . DS . 'api.php';
        $config['Api']['2fa']['enabled'] = true;
        $config['Api']['OneTimePasswordAuthenticator']['login'] = true;
        Configure::write('Test.Api.Config', $config);
        // the documented setup: the OTP endpoints need a `/2fa` token, protected data a `/` token
        Configure::write('Test.Api.Permissions', [
            [
                'role' => '*',
                'service' => 'auth',
                'action' => ['otp_verify', 'otp_verify_check'],
                'allowed' => ['className' => TwoFactorScope::class],
            ],
            [
                'role' => '*',
                'service' => 'articles',
                'action' => 'index',
                'allowed' => ['className' => TwoFactorPassedScope::class],
            ],
            [
                'role' => '*',
                'service' => '*',
                'action' => '*',
                'method' => '*',
                'bypassAuth' => true,
            ],
        ]);

        // start without an enrolled OTP secret
        TableRegistry::getTableLocator()->get('CakeDC/Users.Users')->updateQuery()
            ->set(['secret' => null, 'secret_verified' => false])
            ->where(['username' => 'user-1'])
            ->execute();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        Configure::delete('Test.Api.Config');
        Configure::delete('Test.Api.Permissions');
    }

    /**
     * Decodes the claims of a JWT without verifying it.
     *
     * @param string $token JWT.
     * @return array<string, mixed>
     */
    protected function jwtPayload(string $token): array
    {
        $parts = explode('.', $token);

        return json_decode(base64_decode(strtr($parts[1], '-_', '+/')), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * Sends a request with a JWT and returns the decoded JSend body.
     *
     * @param string $url Url.
     * @param string $method HTTP method.
     * @param array $data Request data.
     * @param string $token JWT.
     * @return array
     */
    protected function withToken(string $url, string $method, array $data, string $token): array
    {
        ServiceRegistry::getServiceLocator()->clear();
        $this->sendRequest($url, $method, $data, null, ['Authorization' => $token]);

        return (array)json_decode((string)$this->_response->getBody(), true);
    }

    /**
     * Logs user-1 in with the password.
     *
     * @return array Token response data.
     */
    protected function login(): array
    {
        ServiceRegistry::getServiceLocator()->clear();
        $this->sendRequest('/auth/jwt_login', 'POST', ['username' => 'user-1', 'password' => '12345']);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);

        return $result['data'];
    }

    /**
     * Returns the current TOTP code for a secret, with the same settings as the OTP actions.
     *
     * @param string $secret Base32 shared secret.
     * @return string
     */
    protected function currentCode(string $secret): string
    {
        $tfa = new TwoFactorAuth(qrcodeprovider: Configure::read('OneTimePasswordAuthenticator.qrcodeprovider'));

        return $tfa->getCode($secret);
    }

    public function testOtpFlowReachesFullAccessAndRefreshKeepsIt(): void
    {
        // step 1: the password alone gives a `/2fa` token, which protected data refuses
        $login = $this->login();
        $this->assertSame(self::PENDING, $this->jwtPayload($login['access_token'])['aud']);
        $this->assertSame('error', $this->withToken('/articles', 'GET', [], $login['access_token'])['status']);

        // step 2: the `/2fa` token gets the shared secret and its QR code
        $verify = $this->withToken('/auth/otp_verify', 'GET', [], $login['access_token']);
        $this->assertSame('success', $verify['status']);
        $this->assertFalse($verify['data']['verified']);
        $this->assertNotEmpty($verify['data']['secret']);
        $this->assertStringStartsWith('data:image/', $verify['data']['secretDataUri']);
        $secret = $verify['data']['secret'];

        // step 3: a valid code issues `/` tokens and marks the secret verified
        $check = $this->withToken('/auth/otp_verify_check', 'POST', ['code' => $this->currentCode($secret)], $login['access_token']);
        $this->assertSame('success', $check['status']);
        $this->assertSame(self::PASSED, $this->jwtPayload($check['data']['access_token'])['aud']);
        $this->assertSame(self::PASSED, $this->jwtPayload($check['data']['refresh_token'])['aud']);
        $this->assertArrayNotHasKey('secret', $check['data']);
        $user = TableRegistry::getTableLocator()->get('CakeDC/Users.Users')->find()->where(['username' => 'user-1'])->firstOrFail();
        $this->assertTrue((bool)$user->get('secret_verified'));

        // step 4: the `/` token reaches protected data
        $this->assertSame('success', $this->withToken('/articles', 'GET', [], $check['data']['access_token'])['status']);

        // step 5: refreshing the `/` session keeps `/`
        $refresh = $this->withToken('/auth/jwt_refresh', 'POST', [], $check['data']['refresh_token']);
        $this->assertSame('success', $refresh['status']);
        $this->assertSame(self::PASSED, $this->jwtPayload($refresh['data']['access_token'])['aud']);
        $this->assertSame('success', $this->withToken('/articles', 'GET', [], $refresh['data']['access_token'])['status']);
    }

    public function testInvalidCodeIsRejected(): void
    {
        $login = $this->login();
        $verify = $this->withToken('/auth/otp_verify', 'GET', [], $login['access_token']);
        $this->assertSame('success', $verify['status']);
        $valid = $this->currentCode($verify['data']['secret']);
        $wrong = str_pad((string)(((int)$valid + 1) % 1000000), 6, '0', STR_PAD_LEFT);

        $check = $this->withToken('/auth/otp_verify_check', 'POST', ['code' => $wrong], $login['access_token']);
        $this->assertSame('error', $check['status']);
        $this->assertStringContainsString('Verification code is invalid', (string)($check['message'] ?? ''));
        $this->assertArrayNotHasKey('access_token', (array)($check['data'] ?? []));

        $user = TableRegistry::getTableLocator()->get('CakeDC/Users.Users')->find()->where(['username' => 'user-1'])->firstOrFail();
        $this->assertFalse((bool)$user->get('secret_verified'));
    }

    public function testNumericCodeFromJsonIsAccepted(): void
    {
        // a JSON body gives an int; robthree's verifyCode() requires a string
        $login = $this->login();
        $verify = $this->withToken('/auth/otp_verify', 'GET', [], $login['access_token']);
        do {
            $code = $this->currentCode($verify['data']['secret']);
        } while ($code[0] === '0' && sleep(1) === 0);

        $check = $this->withToken('/auth/otp_verify_check', 'POST', ['code' => (int)$code], $login['access_token']);
        $this->assertSame('success', $check['status'] ?? null, (string)$this->_response->getBody());
        $this->assertSame(self::PASSED, $this->jwtPayload($check['data']['access_token'])['aud']);
    }

    public function testMissingOrNonScalarCodeIsRejected(): void
    {
        $login = $this->login();
        $this->withToken('/auth/otp_verify', 'GET', [], $login['access_token']);
        foreach (['missing' => [], 'array' => ['code' => ['123456']]] as $case => $data) {
            $check = $this->withToken('/auth/otp_verify_check', 'POST', $data, $login['access_token']);
            $this->assertSame('error', $check['status'] ?? null, $case . ': ' . $this->_response->getBody());
            $this->assertStringContainsString('Verification code is invalid', (string)($check['message'] ?? ''), $case);
            $this->assertArrayNotHasKey('access_token', (array)($check['data'] ?? []), $case);
        }
    }

    public function testFullAccessTokenCannotUseTheOtpEndpoints(): void
    {
        // TwoFactorScope limits the OTP endpoints to `/2fa` tokens; this also proves the
        // permission rules above match, so the flow test does not pass through bypassAuth
        $login = $this->login();
        $verify = $this->withToken('/auth/otp_verify', 'GET', [], $login['access_token']);
        $check = $this->withToken('/auth/otp_verify_check', 'POST', ['code' => $this->currentCode($verify['data']['secret'])], $login['access_token']);
        $this->assertSame('success', $check['status']);

        $this->assertSame('error', $this->withToken('/auth/otp_verify', 'GET', [], $check['data']['access_token'])['status']);
    }

    public function testSecretIsNotDisclosedAfterVerification(): void
    {
        $login = $this->login();
        $verify = $this->withToken('/auth/otp_verify', 'GET', [], $login['access_token']);
        $check = $this->withToken('/auth/otp_verify_check', 'POST', ['code' => $this->currentCode($verify['data']['secret'])], $login['access_token']);
        $this->assertSame('success', $check['status']);

        // a later password login is `/2fa` again, but the enrolled secret is not handed out
        $second = $this->login();
        $this->assertSame(self::PENDING, $this->jwtPayload($second['access_token'])['aud']);
        $again = $this->withToken('/auth/otp_verify', 'GET', [], $second['access_token']);
        $this->assertSame('success', $again['status']);
        $this->assertSame(['verified' => true], $again['data']);
    }
}
