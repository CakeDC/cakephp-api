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
use CakeDC\Api\Service\ServiceRegistry;
use CakeDC\Api\Test\ConfigTrait;
use CakeDC\Api\TestSuite\IntegrationTestCase;

/**
 * jwt_social_login resolves the social profile like social_login and issues JWT tokens.
 * A user with a second factor gets `/2fa` tokens, like a password login.
 */
class SocialLoginJwtActionTest extends IntegrationTestCase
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

    protected const USER_1 = '00000000-0000-0000-0000-000000000001';

    protected function setUp(): void
    {
        parent::setUp();
        TableRegistry::getTableLocator()->clear();
        $this->_authAccess();
        Configure::write('App.fullBaseUrl', 'http://example.com');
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
     * Posts a social profile to jwt_social_login.
     *
     * @param array $profile Social profile.
     * @param array $options Social login options.
     * @return array Decoded JSend response.
     */
    protected function socialLogin(array $profile, array $options = []): array
    {
        $this->sendRequest(
            '/auth/jwt_social_login',
            'POST',
            json_encode(['data' => $profile, 'options' => $options], JSON_THROW_ON_ERROR),
            null,
            ['Content-Type' => 'application/json', 'Accept' => 'application/json'],
        );

        return $this->getJsonResponse();
    }

    /**
     * Sends a request with a JWT and returns the decoded JSend body.
     *
     * @param string $url Url.
     * @param string $method HTTP method.
     * @param string $token JWT.
     * @return array
     */
    protected function withToken(string $url, string $method, string $token): array
    {
        ServiceRegistry::getServiceLocator()->clear();
        $this->sendRequest($url, $method, [], null, ['Authorization' => $token]);

        return (array)json_decode((string)$this->_response->getBody(), true);
    }

    /**
     * Number of refresh tokens stored for a user.
     *
     * @param string $userId User id.
     * @return int
     */
    protected function storedRefreshTokens(string $userId): int
    {
        return TableRegistry::getTableLocator()->get('CakeDC/Api.JwtRefreshTokens')
            ->find()
            ->where(['foreign_key' => $userId])
            ->count();
    }

    /**
     * Limits the articles index to tokens that passed the second factor.
     *
     * @return void
     */
    protected function protectArticles(): void
    {
        Configure::write('Test.Api.Permissions', [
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
    }

    public function testLoginIssuesFullAccessTokens(): void
    {
        $this->protectArticles();
        $result = $this->socialLogin(['provider' => 'Facebook', 'id' => 'reference-1-1234']);

        $this->assertSuccess($result);
        $data = $result['data'];
        $this->assertSame(self::USER_1, $data['id']);
        $this->assertFalse($data['enabled2FA']);
        $this->assertFalse($data['enabledOtp']);
        $this->assertFalse($data['enabledWebauthn']);
        $this->assertArrayNotHasKey('secret', $data);
        $this->assertArrayNotHasKey('secret_verified', $data);

        $access = $this->jwtPayload($data['access_token']);
        $refresh = $this->jwtPayload($data['refresh_token']);
        $this->assertSame(self::PASSED, $access['aud']);
        $this->assertSame(self::PASSED, $refresh['aud']);
        $this->assertSame(self::USER_1, $access['sub']);
        $this->assertSame(self::USER_1, $refresh['sub']);
        $this->assertSame('http://example.com/', $access['iss']);
        $this->assertIsInt($refresh['auth_time']);
        $this->assertSame('success', $this->withToken('/articles', 'GET', $data['access_token'])['status']);

        // the refresh token is stored and can be used
        $this->assertSame(1, $this->storedRefreshTokens(self::USER_1));
        $refreshed = $this->withToken('/auth/jwt_refresh', 'POST', $data['refresh_token']);
        $this->assertSame('success', $refreshed['status']);
        $this->assertSame(self::PASSED, $this->jwtPayload($refreshed['data']['access_token'])['aud']);
    }

    public function testLoginWithTwoFactorEnabledIssuesPendingTokens(): void
    {
        $config = include dirname(__DIR__, 5) . DS . 'Config' . DS . 'api.php';
        $config['Api']['2fa']['enabled'] = true;
        $config['Api']['OneTimePasswordAuthenticator']['login'] = true;
        Configure::write('Test.Api.Config', $config);
        $this->protectArticles();

        $result = $this->socialLogin(['provider' => 'Facebook', 'id' => 'reference-1-1234']);

        $this->assertSuccess($result);
        $data = $result['data'];
        $this->assertTrue($data['enabled2FA']);
        $this->assertTrue($data['enabledOtp']);
        $this->assertSame(self::PENDING, $this->jwtPayload($data['access_token'])['aud']);
        $this->assertSame(self::PENDING, $this->jwtPayload($data['refresh_token'])['aud']);

        // a social login does not skip the second factor
        $this->assertSame('error', $this->withToken('/articles', 'GET', $data['access_token'])['status']);
        $refreshed = $this->withToken('/auth/jwt_refresh', 'POST', $data['refresh_token']);
        $this->assertSame('success', $refreshed['status']);
        $this->assertSame(self::PENDING, $this->jwtPayload($refreshed['data']['access_token'])['aud']);
    }

    public function testNewProfileGetsTokensForTheCreatedUser(): void
    {
        $result = $this->socialLogin([
            'provider' => 'Google',
            'id' => 'google-ref-jwt',
            'link' => 'https://google.example/jwt',
            'email' => 'jwt.user@example.com',
            'validated' => true,
            'full_name' => 'Jwt User',
            'credentials' => ['token' => 'google-token'],
        ], ['use_email' => true]);

        $this->assertSuccess($result);
        $user = TableRegistry::getTableLocator()->get('CakeDC/Users.Users')
            ->find()
            ->where(['email' => 'jwt.user@example.com'])
            ->firstOrFail();
        $this->assertSame($user->get('id'), $result['data']['id']);
        $this->assertSame($user->get('id'), $this->jwtPayload($result['data']['access_token'])['sub']);
        $this->assertSame(self::PASSED, $this->jwtPayload($result['data']['access_token'])['aud']);
        $this->assertSame(1, $this->storedRefreshTokens($user->get('id')));
    }

    public function testRejectedLoginIssuesNoToken(): void
    {
        // the Twitter account `reference-2-2` is not active in the fixture
        $result = $this->socialLogin(['provider' => 'Twitter', 'id' => 'reference-2-2']);

        $this->assertSame('error', $result['status']);
        $this->assertNull($result['data']);
        $this->assertStringNotContainsString('access_token', (string)$this->_response->getBody());
        $this->assertSame(0, $this->storedRefreshTokens('00000000-0000-0000-0000-000000000003'));
        $this->assertSame(0, $this->storedRefreshTokens('00000000-0000-0000-0000-000000000004'));
    }

    public function testMissingOptionsFailsValidation(): void
    {
        $this->sendRequest('/auth/jwt_social_login', 'POST', ['data' => ['provider' => 'Facebook', 'id' => 'reference-1-1234']]);
        $result = $this->getJsonResponse();

        $this->assertSame('error', $result['status']);
        $this->assertSame(422, $result['code']);
        $this->assertArrayHasKey('options', $result['data']);
        $this->assertSame(0, $this->storedRefreshTokens(self::USER_1));
    }
}
