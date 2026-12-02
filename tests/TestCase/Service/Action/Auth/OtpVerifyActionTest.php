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

namespace CakeDC\Api\Test\TestCase\Service\Action\Auth;

use Cake\Core\Configure;
use Cake\Database\Exception\DatabaseException;
use Cake\ORM\Query\UpdateQuery;
use Cake\ORM\TableRegistry;
use CakeDC\Api\Service\Action\Auth\OtpVerifyGetAction;
use CakeDC\Api\Service\ServiceRegistry;
use CakeDC\Api\Test\ConfigTrait;
use CakeDC\Api\TestSuite\TestCase;
use CakeDC\Users\Model\Table\UsersTable;
use Exception;
use RobThree\Auth\Algorithm;
use RobThree\Auth\TwoFactorAuth;
use RuntimeException;

/**
 * Class OtpVerifyActionTest
 *
 * @package CakeDC\Api\Test\TestCase\Service\Action\Auth
 */
class OtpVerifyActionTest extends TestCase
{
    use AuthActionTrait;
    use ConfigTrait;

    protected array $fixtures = [
        'plugin.CakeDC/Api.SocialAccounts',
        'plugin.CakeDC/Api.Users',
        'plugin.CakeDC/Api.AuthStore',
    ];

    protected const USER_ID = '00000000-0000-0000-0000-000000000001';

    public $request;

    public $response;

    /**
     * setUp
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        Configure::load('CakeDC/Users.users');
    }

    /**
     * tearDown
     *
     * @return void
     */
    protected function tearDown(): void
    {
        ServiceRegistry::getServiceLocator()->clear();
        Configure::delete('OneTimePasswordAuthenticator');
        unset($this->request, $this->response);
        parent::tearDown();
    }

    /**
     * Builds the otp_verify action of the auth service.
     *
     * @return \CakeDC\Api\Service\Action\Auth\OtpVerifyGetAction
     */
    protected function getAction(): OtpVerifyGetAction
    {
        $this->_initializeRequest([
            'params' => [
                'service' => 'auth',
                'pass' => ['otp_verify'],
            ],
        ], 'GET');
        $service = ServiceRegistry::getServiceLocator()->get('auth', [
            'version' => null,
            'service' => 'auth',
            'request' => $this->request,
            'response' => $this->response,
            'baseUrl' => '/auth/otp_verify',
        ]);
        $action = $service->buildAction();
        $this->assertInstanceOf(OtpVerifyGetAction::class, $action);

        return $action;
    }

    public function testDefaultUsersConfig(): void
    {
        $action = $this->getAction();

        $secret = $action->createSecret();
        $this->assertNotEmpty($secret);
        $this->assertStringStartsWith('data:image/', $action->getQRCodeImageAsDataUri('user@example.com', $secret));
        $this->assertTrue($action->verifyCode($secret, $action->tfa->getCode($secret)));
    }

    public function testStringAlgorithm(): void
    {
        Configure::write('OneTimePasswordAuthenticator.algorithm', 'SHA256');
        $action = $this->getAction();

        $secret = $action->createSecret();
        $sha256 = new TwoFactorAuth(
            qrcodeprovider: Configure::read('OneTimePasswordAuthenticator.qrcodeprovider'),
            algorithm: Algorithm::Sha256,
        );
        $this->assertSame($sha256->getCode($secret, 1000000), $action->tfa->getCode($secret, 1000000));
        $this->assertTrue($action->verifyCode($secret, $action->tfa->getCode($secret)));
    }

    public function testMissingQrCodeProvider(): void
    {
        Configure::write('OneTimePasswordAuthenticator.qrcodeprovider');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('An error has occurred configuring OneTimePasswordAuthenticator');
        try {
            $this->getAction();
        } catch (RuntimeException $runtimeException) {
            // the inner TypeError text (types, file paths) is logged, not returned to the client
            $this->assertStringNotContainsString('must be of type', $runtimeException->getMessage());
            $this->assertStringContainsString('qrcodeprovider is set', $runtimeException->getMessage());
            throw $runtimeException;
        }
    }

    /**
     * Builds the otp_verify action for user-1, whose fixture secret is not verified yet.
     *
     * @param array $fields Fields to set on the identity.
     * @return \CakeDC\Api\Service\Action\Auth\OtpVerifyGetAction
     */
    protected function getActionFor(array $fields = []): OtpVerifyGetAction
    {
        $user = TableRegistry::getTableLocator()->get('CakeDC/Users.Users')->get(self::USER_ID);
        $user->patch($fields);
        // the WebAuthn store used to check for another factor is keyed by the bearer token
        $action = $this->authAction('otp_verify', [], 'GET', $user, ['Authorization' => 'Bearer otp-test-token']);
        $this->assertInstanceOf(OtpVerifyGetAction::class, $action);

        return $action;
    }

    public function testUnverifiedSecretIsReused(): void
    {
        $result = $this->getActionFor(['secret' => 'JBSWY3DPEHPK3PXP'])->execute();

        $this->assertFalse($result['verified']);
        $this->assertSame('JBSWY3DPEHPK3PXP', $result['secret']);
        $this->assertStringStartsWith('data:image/', $result['secretDataUri']);
        $stored = TableRegistry::getTableLocator()->get('CakeDC/Users.Users')->get(self::USER_ID);
        $this->assertSame('yyy', $stored->get('secret'), 'the existing secret is not replaced');
    }

    public function testSecretStoreFailureIsReportedGenerically(): void
    {
        $action = $this->getActionFor(['secret' => null]);
        $action->setUsersTable(new class (['alias' => 'Users', 'table' => 'users']) extends UsersTable {
            public function updateQuery(): UpdateQuery
            {
                throw new DatabaseException('SQLSTATE[HY000]: database is locked');
            }
        });

        try {
            $action->execute();
            $this->fail('An exception was expected');
        } catch (Exception $exception) {
            $this->assertSame('Could not verify, please try again', $exception->getMessage());
            $this->assertStringNotContainsString('SQLSTATE', $exception->getMessage());
        }
    }
}
