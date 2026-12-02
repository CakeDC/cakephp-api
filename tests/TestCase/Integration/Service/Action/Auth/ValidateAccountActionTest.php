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
use CakeDC\Api\Test\ConfigTrait;
use CakeDC\Api\TestSuite\IntegrationTestCase;

/**
 * Class ValidateAccountActionTest
 *
 * @package CakeDC\Api\Test\TestCase\Integration\Service\Action\Auth
 */
class ValidateAccountActionTest extends IntegrationTestCase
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

    public function testSuccessValidateAccount(): void
    {
        $this->sendRequest('/auth/login', 'POST', ['username' => 'user-6', 'password' => '12345']);
        $result = $this->getJsonResponse();
        $this->assertError($result, 401);
        $this->assertErrorMessage($result, 'User not found');

        $this->sendRequest('/auth/validate_account', 'POST', ['token' => 'token-6']);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertEquals(__d('CakeDC/Api', 'User account validated successfully'), $result['data']);

        $this->sendRequest('/auth/login', 'POST', ['username' => 'user-6', 'password' => '12345']);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
    }

    public function testMissingTokenFailsValidation(): void
    {
        $this->sendRequest('/auth/validate_account', 'POST', []);
        $result = $this->getJsonResponse();
        $this->assertSame('error', $result['status']);
        $this->assertErrorMessage($result, 'Validation failed');
    }

    public function testUnknownTokenIsRejected(): void
    {
        $this->sendRequest('/auth/validate_account', 'POST', ['token' => 'no-such-token']);
        $result = $this->getJsonResponse();
        $this->assertSame('error', $result['status']);
        $this->assertErrorMessage($result, 'Invalid token or user account already validated');
    }

    public function testExpiredTokenIsRejected(): void
    {
        // user-5's token expired in 2015
        $this->sendRequest('/auth/validate_account', 'POST', ['token' => 'token-5']);
        $result = $this->getJsonResponse();
        $this->assertSame('error', $result['status']);
        $this->assertErrorMessage($result, 'Token already expired');
    }

    public function testAlreadyActiveUserIsRejected(): void
    {
        // user-4 is active and has a valid token
        $this->sendRequest('/auth/validate_account', 'POST', ['token' => 'token-4']);
        $result = $this->getJsonResponse();
        $this->assertSame('error', $result['status']);
        $this->assertErrorMessage($result, 'User already active');
    }

    public function testTokenCannotBeReusedAfterValidation(): void
    {
        $this->sendRequest('/auth/validate_account', 'POST', ['token' => 'token-6']);
        $this->assertSuccess($this->getJsonResponse());

        // validating clears the token
        $this->sendRequest('/auth/validate_account', 'POST', ['token' => 'token-6']);
        $result = $this->getJsonResponse();
        $this->assertSame('error', $result['status']);
        $this->assertErrorMessage($result, 'Invalid token or user account already validated');
    }
}
