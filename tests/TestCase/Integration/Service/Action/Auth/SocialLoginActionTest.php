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
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The social_login action receives a profile that the client already obtained from the
 * provider (no provider call happens server side) and resolves it through the
 * CakeDC/Users social behavior.
 */
class SocialLoginActionTest extends IntegrationTestCase
{
    use ConfigTrait;

    protected array $fixtures = [
        'plugin.CakeDC/Api.SocialAccounts',
        'plugin.CakeDC/Api.Users',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        TableRegistry::getTableLocator()->clear();
        $this->_authAccess();
        Configure::write('App.fullBaseUrl', 'http://example.com');
    }

    /**
     * Posts a social profile as a JSON body, so numeric values keep their type.
     *
     * @param array $body Request body.
     * @return array Decoded JSend response.
     */
    protected function socialLogin(array $body): array
    {
        $this->sendRequest(
            '/auth/social_login',
            'POST',
            json_encode($body, JSON_THROW_ON_ERROR),
            null,
            ['Content-Type' => 'application/json', 'Accept' => 'application/json'],
        );

        return $this->getJsonResponse();
    }

    public function testExistingSocialAccountLogsInItsUser(): void
    {
        $result = $this->socialLogin([
            'data' => [
                'provider' => 'Facebook',
                'id' => 'reference-1-1234',
                'link' => 'https://facebook.example/user-1',
                'credentials' => ['token' => 'fresh-token', 'secret' => 'fresh-secret', 'expires' => 2000000000],
            ],
            'options' => [],
        ]);

        $this->assertSuccess($result);
        $this->assertSame('00000000-0000-0000-0000-000000000001', $result['data']['id']);
        $this->assertSame('user-1', $result['data']['username']);
        foreach (['password', 'api_token', 'secret', 'token', 'token_expires'] as $hidden) {
            $this->assertArrayNotHasKey($hidden, $result['data']);
        }

        // the stored account is refreshed with the provider credentials
        $account = TableRegistry::getTableLocator()->get('CakeDC/Users.SocialAccounts')
            ->get('00000000-0000-0000-0000-000000000001');
        $this->assertSame('fresh-token', $account->get('token'));
        $this->assertSame('fresh-secret', $account->get('token_secret'));
        $this->assertSame(2000000000, $account->get('token_expires')->getTimestamp());
    }

    public function testNewProfileCreatesUserAndSocialAccount(): void
    {
        $result = $this->socialLogin([
            'data' => [
                'provider' => 'Google',
                'id' => 'google-ref-1',
                'link' => 'https://google.example/new-user',
                'email' => 'new.user@example.com',
                'validated' => true,
                'first_name' => 'New',
                'last_name' => 'User',
                'credentials' => ['token' => 'google-token'],
            ],
            'options' => ['use_email' => true],
        ]);

        $this->assertSuccess($result);
        $this->assertSame('new.user', $result['data']['username']);
        $this->assertSame('new.user@example.com', $result['data']['email']);
        $this->assertTrue($result['data']['active']);
        $this->assertSame('user', $result['data']['role']);
        $this->assertArrayNotHasKey('password', $result['data']);
        $this->assertSame('google-ref-1', $result['data']['social_accounts'][0]['reference']);
        $this->assertArrayNotHasKey('token', $result['data']['social_accounts'][0]);

        $user = TableRegistry::getTableLocator()->get('CakeDC/Users.Users')
            ->find()
            ->where(['email' => 'new.user@example.com'])
            ->contain(['SocialAccounts'])
            ->firstOrFail();
        $this->assertSame($result['data']['id'], $user->get('id'));
        $this->assertTrue($user->get('active'));
        $this->assertCount(1, $user->get('social_accounts'));
        $this->assertSame('Google', $user->get('social_accounts')[0]->get('provider'));
        $this->assertTrue($user->get('social_accounts')[0]->get('active'));
        $this->assertSame('google-token', $user->get('social_accounts')[0]->get('token'));
    }

    /**
     * @return array<string, array{array, string}>
     */
    public static function missingInputProvider(): array
    {
        return [
            'no data' => [['options' => []], 'data'],
            'no options' => [['data' => ['provider' => 'Facebook', 'id' => 'reference-1-1234']], 'options'],
        ];
    }

    #[DataProvider('missingInputProvider')]
    public function testMissingInputFailsValidation(array $body, string $field): void
    {
        $result = $this->socialLogin($body);

        $this->assertSame('error', $result['status']);
        $this->assertSame(422, $result['code']);
        $this->assertStringStartsWith('Validation failed', $result['message']);
        $this->assertSame(['_required' => 'This field is required'], $result['data'][$field]);
    }

    public function testInactiveSocialAccountIsRejected(): void
    {
        // the Twitter account `reference-2-2` is not active in the fixture
        $result = $this->socialLogin([
            'data' => ['provider' => 'Twitter', 'id' => 'reference-2-2', 'link' => 'https://twitter.example/2'],
            'options' => [],
        ]);

        $this->assertSame('error', $result['status']);
        $this->assertSame(500, $result['code']);
        $this->assertNull($result['data']);
    }

    public function testInactiveUserIsRejected(): void
    {
        TableRegistry::getTableLocator()->get('CakeDC/Users.Users')->updateQuery()
            ->set(['active' => false])
            ->where(['id' => '00000000-0000-0000-0000-000000000002'])
            ->execute();

        $result = $this->socialLogin([
            'data' => ['provider' => 'Facebook', 'id' => 'reference-2-1', 'link' => 'https://facebook.example/2'],
            'options' => [],
        ]);

        $this->assertSame('error', $result['status']);
        $this->assertSame(501, $result['code']);
        $this->assertStringStartsWith('User account has not validated yet', $result['message']);
        $this->assertNull($result['data']);
    }

    public function testMissingEmailIsRejectedWhenEmailIsRequired(): void
    {
        $result = $this->socialLogin([
            'data' => ['provider' => 'Google', 'id' => 'google-ref-2', 'link' => 'https://google.example/2'],
            'options' => ['use_email' => true],
        ]);

        $this->assertSame('error', $result['status']);
        $this->assertSame(505, $result['code']);
        $this->assertStringStartsWith('Email not present', $result['message']);
        $this->assertSame(
            0,
            TableRegistry::getTableLocator()->get('CakeDC/Users.SocialAccounts')->find()->where(['reference' => 'google-ref-2'])->count(),
        );
    }
}
