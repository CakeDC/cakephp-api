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
use Cake\ORM\TableRegistry;
use CakeDC\Api\Service\Action\Auth\ResetPasswordRequestAction;
use CakeDC\Api\TestSuite\TestCase;
use CakeDC\Users\Model\Behavior\PasswordBehavior;
use Exception;
use RuntimeException;

/**
 * Unit tests for the failures of the reset password request action.
 */
class ResetPasswordRequestActionTest extends TestCase
{
    use AuthActionTrait;

    protected function setUp(): void
    {
        parent::setUp();
        Configure::load('CakeDC/Users.users');
    }

    /**
     * Builds the action for a reference.
     */
    protected function action(string $reference): ResetPasswordRequestAction
    {
        $action = $this->authAction('reset_password_request', ['reference' => $reference]);
        $this->assertInstanceOf(ResetPasswordRequestAction::class, $action);

        return $action;
    }

    /**
     * Replaces the Password behavior of the users table with a mock.
     */
    protected function mockPasswordBehavior(): PasswordBehavior
    {
        $behavior = $this->createMock(PasswordBehavior::class);
        TableRegistry::getTableLocator()->get(Configure::read('Users.table'))->behaviors()->set('Password', $behavior);

        return $behavior;
    }

    /**
     * Runs the action and returns the exception it throws.
     */
    protected function failure(ResetPasswordRequestAction $action): Exception
    {
        try {
            $action->execute();
        } catch (Exception $exception) {
            return $exception;
        }
        $this->fail('An exception was expected');
    }

    /**
     * An inactive user gets a 404 when the configuration requires an active account.
     */
    public function testInactiveUserIsRejectedWhenActiveAccountIsRequired(): void
    {
        Configure::write('Users.Registration.ensureActive', true);
        $users = TableRegistry::getTableLocator()->get(Configure::read('Users.table'));
        $token = $users->find()->where(['username' => 'user-3'])->firstOrFail()->get('token');

        $exception = $this->failure($this->action('user-3'));

        $this->assertSame('The user is not active', $exception->getMessage());
        $this->assertSame(404, $exception->getCode());
        $this->assertSame($token, $users->find()->where(['username' => 'user-3'])->firstOrFail()->get('token'));
    }

    /**
     * When no token is generated the client gets a generic 500.
     */
    public function testNoTokenGeneratedIsAServerError(): void
    {
        $this->mockPasswordBehavior()
            ->expects($this->once())
            ->method('resetToken')
            ->with('user-1', $this->callback(fn(array $options): bool => $options['type'] === 'password'))
            ->willReturn(null);

        $exception = $this->failure($this->action('user-1'));

        $this->assertSame('Token could not be reset', $exception->getMessage());
        $this->assertSame(500, $exception->getCode());
        $this->assertSame(
            'The password token could not be generated. Please try again',
            $exception->getPrevious()->getMessage(),
        );
    }

    /**
     * Any other failure is a generic 500 that keeps the cause as the previous exception.
     */
    public function testOtherFailureIsAServerError(): void
    {
        $cause = new RuntimeException('Mail transport is down');
        $this->mockPasswordBehavior()
            ->expects($this->once())
            ->method('resetToken')
            ->willThrowException($cause);

        $exception = $this->failure($this->action('user-1'));

        $this->assertSame('Token could not be reset', $exception->getMessage());
        $this->assertSame(500, $exception->getCode());
        $this->assertSame($cause, $exception->getPrevious());
    }
}
