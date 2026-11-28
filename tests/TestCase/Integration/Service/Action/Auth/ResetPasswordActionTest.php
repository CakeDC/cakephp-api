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
use Cake\Routing\Router;
use CakeDC\Api\Test\ConfigTrait;
use CakeDC\Api\Test\Settings;
use CakeDC\Api\TestSuite\IntegrationTestCase;

/**
 * Class ResetPasswordActionTest
 *
 * @package CakeDC\Api\Test\TestCase\Integration\Service\Action\Auth
 */
class ResetPasswordActionTest extends IntegrationTestCase
{
    use ConfigTrait;

    /**
     * setUp
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->_authAccess();
        Configure::write('App.fullBaseUrl', 'http://example.com');
    }

    /**
     * tearDown
     *
     * @return void
     */
    protected function tearDown(): void
    {
        parent::tearDown();
        Configure::write('Test.Api.Extension');
    }

    public function testSuccessPasswordReset(): void
    {
        $builder = Router::createRouteBuilder('/', []);
        $builder->connect('/users/reset-password/*', [
            'plugin' => 'CakeDC/Users',
            'controller' => 'Users',
            'action' => 'resetPassword',
        ]);
        $this->sendRequest('/auth/reset_password_request', 'POST', ['reference' => 'user-1']);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertTextEquals('Please check your email to continue with password reset process', $result['data']);

        $Users = TableRegistry::getTableLocator()->get('CakeDC/Users.Users');
        $user = $Users->find()->where(['id' => Settings::USER1])->enableHydration(false)->first();

        $this->sendRequest('/auth/reset_password', 'POST', [
            'token' => $user['token'],
            'password' => 'new-password',
            'password_confirm' => 'new-password',
        ]);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertTextEquals('Password has been changed successfully', $result['data']);

        $this->sendRequest('/auth/login', 'POST', ['username' => 'user-1', 'password' => 'new-password']);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
    }

    public function testMissingTokenFailsValidation(): void
    {
        $this->sendRequest('/auth/reset_password', 'POST', ['password' => 'new-password', 'password_confirm' => 'new-password']);
        $result = $this->getJsonResponse();
        $this->assertSame('error', $result['status']);
        $this->assertErrorMessage($result, 'Validation failed');
    }

    public function testPasswordMismatchFailsValidation(): void
    {
        $this->sendRequest('/auth/reset_password', 'POST', [
            'token' => 'ae93ddbe32664ce7927cf0c5c5a5e59d',
            'password' => 'new-password',
            'password_confirm' => 'other-password',
        ]);
        $result = $this->getJsonResponse();
        $this->assertSame('error', $result['status']);
        $this->assertErrorMessage($result, 'Validation failed');
        $this->assertPasswordUnchanged();
    }

    public function testUnknownTokenIsRejected(): void
    {
        $this->sendRequest('/auth/reset_password', 'POST', [
            'token' => 'no-such-token',
            'password' => 'new-password',
            'password_confirm' => 'new-password',
        ]);
        $result = $this->getJsonResponse();
        $this->assertSame('error', $result['status']);
        $this->assertErrorMessage($result, 'Invalid token or user account already validated');
        $this->assertPasswordUnchanged();
    }

    public function testExpiredTokenIsRejected(): void
    {
        // user-2's token expired in 2015
        $this->sendRequest('/auth/reset_password', 'POST', [
            'token' => '6614f65816754310a5f0553436dd89e9',
            'password' => 'new-password',
            'password_confirm' => 'new-password',
        ]);
        $result = $this->getJsonResponse();
        $this->assertSame('error', $result['status']);
        $this->assertErrorMessage($result, 'Token already expired');

        $this->sendRequest('/auth/login', 'POST', ['username' => 'user-2', 'password' => 'new-password']);
        $this->assertSame('error', $this->getJsonResponse()['status']);
    }

    public function testTokenCannotBeReusedAfterReset(): void
    {
        $token = 'ae93ddbe32664ce7927cf0c5c5a5e59d';
        $this->sendRequest('/auth/reset_password', 'POST', ['token' => $token, 'password' => 'new-password', 'password_confirm' => 'new-password']);
        $this->assertSuccess($this->getJsonResponse());

        // a reset token is single use: replaying it must not change the password again
        $this->sendRequest('/auth/reset_password', 'POST', ['token' => $token, 'password' => 'second-password', 'password_confirm' => 'second-password']);
        $this->assertSame('error', $this->getJsonResponse()['status']);

        $this->sendRequest('/auth/login', 'POST', ['username' => 'user-1', 'password' => 'new-password']);
        $this->assertSuccess($this->getJsonResponse());
    }

    /**
     * Asserts user-1 can still log in with the fixture password.
     *
     * @return void
     */
    protected function assertPasswordUnchanged(): void
    {
        $this->sendRequest('/auth/login', 'POST', ['username' => 'user-1', 'password' => '12345']);
        $this->assertSuccess($this->getJsonResponse());
    }
}
