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
use CakeDC\Api\Test\Settings;
use CakeDC\Api\TestSuite\IntegrationTestCase;

/**
 * Class ValidateAccountRequestActionTest
 *
 * @package CakeDC\Api\Test\TestCase\Integration\Service\Action\Auth
 */
class ValidateAccountRequestActionTest extends IntegrationTestCase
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

    public function testSuccessValidateAccountRequest(): void
    {
        $this->sendRequest('/auth/validate_account_request', 'POST', ['reference' => 'user-6']);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertTextEquals('Token has been reset successfully. Please check your email.', $result['data']);

        $Users = TableRegistry::getTableLocator()->get('CakeDC/Users.Users');
        $user = $Users->find()->where(['id' => Settings::USER6])->enableHydration(false)->first();
        $this->assertNotEmpty($user['token']);
    }

    public function testMissingReferenceFailsValidation(): void
    {
        $this->sendRequest('/auth/validate_account_request', 'POST', []);
        $result = $this->getJsonResponse();
        $this->assertSame('error', $result['status']);
        $this->assertErrorMessage($result, 'Validation failed');
    }

    public function testUnknownUserIsRejected(): void
    {
        $this->sendRequest('/auth/validate_account_request', 'POST', ['reference' => 'nobody']);
        $result = $this->getJsonResponse();
        $this->assertError($result, 404);
        $this->assertErrorMessage($result, 'User nobody was not found');
    }

    public function testActiveUserIsRejected(): void
    {
        $this->sendRequest('/auth/validate_account_request', 'POST', ['reference' => 'user-1']);
        $result = $this->getJsonResponse();
        $this->assertError($result, 404);
        $this->assertErrorMessage($result, 'User user-1 is already active');

        $user = TableRegistry::getTableLocator()->get('CakeDC/Users.Users')->find()->where(['id' => Settings::USER1])->enableHydration(false)->first();
        $this->assertSame('ae93ddbe32664ce7927cf0c5c5a5e59d', $user['token'], 'the active user keeps its token');
    }
}
