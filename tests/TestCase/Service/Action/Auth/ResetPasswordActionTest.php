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
use Cake\Datasource\EntityInterface;
use Cake\ORM\TableRegistry;
use CakeDC\Api\Service\Action\Auth\ResetPasswordAction;
use CakeDC\Api\TestSuite\TestCase;
use CakeDC\Users\Exception\UserNotFoundException;
use CakeDC\Users\Model\Behavior\PasswordBehavior;
use Exception;

/**
 * Unit tests for the password change failures of the reset password action.
 */
class ResetPasswordActionTest extends TestCase
{
    use AuthActionTrait;

    /**
     * Valid, not expired reset token of user-1 in the fixture.
     */
    protected const TOKEN = 'ae93ddbe32664ce7927cf0c5c5a5e59d';

    protected const USER_ID = '00000000-0000-0000-0000-000000000001';

    protected function setUp(): void
    {
        parent::setUp();
        Configure::load('CakeDC/Users.users');
    }

    /**
     * Builds the action with a valid token and a new password.
     */
    protected function action(): ResetPasswordAction
    {
        $action = $this->authAction('reset_password', [
            'token' => self::TOKEN,
            'password' => 'new-password',
            'password_confirm' => 'new-password',
        ]);
        $this->assertInstanceOf(ResetPasswordAction::class, $action);
        $this->assertTrue($action->validates());

        return $action;
    }

    /**
     * Replaces the Password behavior of the users table with a mock.
     */
    protected function mockChangePassword(): PasswordBehavior
    {
        $behavior = $this->createMock(PasswordBehavior::class);
        TableRegistry::getTableLocator()->get(Configure::read('Users.table'))->behaviors()->set('Password', $behavior);

        return $behavior;
    }

    /**
     * Runs the action and returns the exception it throws.
     */
    protected function failure(ResetPasswordAction $action): Exception
    {
        try {
            $action->execute();
        } catch (Exception $exception) {
            return $exception;
        }
        $this->fail('An exception was expected');
    }

    /**
     * A password the users table does not save is a 500.
     */
    public function testUnsavedPasswordIsAServerError(): void
    {
        $this->mockChangePassword()
            ->expects($this->once())
            ->method('changePassword')
            ->with($this->callback(fn(EntityInterface $user): bool => $user->get('id') === self::USER_ID))
            ->willReturn(false);

        $exception = $this->failure($this->action());

        $this->assertSame('Password could not be changed', $exception->getMessage());
        $this->assertSame(500, $exception->getCode());
        $this->assertSame('Password could not be changed', $exception->getPrevious()->getMessage());
    }

    /**
     * A user removed after the token was validated is a 404.
     */
    public function testUserNotFoundOnPasswordChangeIsA404(): void
    {
        $cause = new UserNotFoundException('User not found');
        $this->mockChangePassword()
            ->expects($this->once())
            ->method('changePassword')
            ->willThrowException($cause);

        $exception = $this->failure($this->action());

        $this->assertSame('User was not found', $exception->getMessage());
        $this->assertSame(404, $exception->getCode());
        $this->assertSame($cause, $exception->getPrevious());
    }
}
