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
use Cake\Event\EventInterface;
use Cake\ORM\Entity;
use Cake\ORM\TableRegistry;
use Cake\Routing\Router;
use CakeDC\Api\Exception\ValidationException;
use CakeDC\Api\Service\Action\Auth\RegisterAction;
use CakeDC\Api\TestSuite\TestCase;
use CakeDC\Users\Plugin;

/**
 * Unit tests for the register action events and failures.
 */
class RegisterActionTest extends TestCase
{
    use AuthActionTrait;

    protected function setUp(): void
    {
        parent::setUp();
        Configure::load('CakeDC/Users.users');
        Configure::write('Users.Email.validate', false);
        Configure::write('App.fullBaseUrl', 'http://example.com');
        Router::createRouteBuilder('/')->connect('/users/validate-email/*', [
            'plugin' => 'CakeDC/Users',
            'controller' => 'Users',
            'action' => 'validateEmail',
        ]);
    }

    /**
     * Registration data that passes the register validation.
     *
     * @param string $username Username.
     * @return array
     */
    protected function registration(string $username): array
    {
        return [
            'username' => $username,
            'email' => $username . '@example.com',
            'password' => '12345678',
            'password_confirm' => '12345678',
            'first_name' => 'First',
            'last_name' => 'Last',
            'tos' => true,
        ];
    }

    /**
     * Counts the users with the given username.
     */
    protected function countUsers(string $username): int
    {
        return TableRegistry::getTableLocator()->get('CakeDC/Users.Users')->find()->where(['username' => $username])->count();
    }

    /**
     * A beforeRegister listener can provide the data of the user to register.
     */
    public function testBeforeRegisterEntityIsRegistered(): void
    {
        $action = $this->authAction('register', $this->registration('request-user'));
        $this->assertInstanceOf(RegisterAction::class, $action);
        $action->getEventManager()->on(Plugin::EVENT_BEFORE_REGISTER, function (EventInterface $event): void {
            if ($event->getData('userEntity') !== null) {
                $event->setResult(new Entity($this->registration('event-user')));
            }
        });

        $user = $action->execute();

        $this->assertSame('event-user', $user['username']);
        $this->assertSame('You have registered successfully, please log in', $user['message']);
        $this->assertSame(1, $this->countUsers('event-user'));
        $this->assertSame(0, $this->countUsers('request-user'));
    }

    /**
     * The saved user goes to afterRegister listeners, not to beforeRegister listeners again.
     */
    public function testAfterRegisterReceivesTheSavedUser(): void
    {
        $action = $this->authAction('register', $this->registration('after-user'));
        $calls = ['before' => 0, 'after' => []];
        $action->getEventManager()->on(Plugin::EVENT_BEFORE_REGISTER, function () use (&$calls): void {
            $calls['before']++;
        });
        $action->getEventManager()->on(Plugin::EVENT_AFTER_REGISTER, function (EventInterface $event) use (&$calls): void {
            $calls['after'][] = $event->getData('user')->get('username');
        });

        $user = $action->execute();

        $this->assertSame('after-user', $user['username']);
        $this->assertSame(1, $calls['before']);
        $this->assertSame(['after-user'], $calls['after']);
    }

    /**
     * A beforeRegister listener that stops the event cancels the registration.
     */
    public function testStoppedBeforeRegisterCancelsRegistration(): void
    {
        $action = $this->authAction('register', $this->registration('stopped-user'));
        $action->getEventManager()->on(Plugin::EVENT_BEFORE_REGISTER, function (EventInterface $event): void {
            $event->stopPropagation();
        });

        $this->assertFalse($action->execute());
        $this->assertSame(0, $this->countUsers('stopped-user'));
    }

    /**
     * Data the users table cannot save is reported with the entity errors.
     */
    public function testUnsavedUserThrowsValidationException(): void
    {
        $data = $this->registration('invalid-user');
        $data['password_confirm'] = 'different';
        $action = $this->authAction('register', $data);

        try {
            $action->execute();
            $this->fail('ValidationException was expected');
        } catch (ValidationException $validationException) {
            $this->assertSame('The user could not be saved', $validationException->getMessage());
            $errors = $validationException->getValidationErrors();
            $this->assertArrayHasKey('password_confirm_check', $errors['password'] ?? []);
        }
        $this->assertSame(0, $this->countUsers('invalid-user'));
    }
}
