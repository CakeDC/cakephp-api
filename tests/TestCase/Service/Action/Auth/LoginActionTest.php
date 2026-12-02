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

use ArrayObject;
use Authentication\Identity;
use Cake\Http\ServerRequest;
use CakeDC\Api\Exception\ValidationException;
use CakeDC\Api\Service\Action\Auth\LoginAction;
use CakeDC\Api\Service\FallbackService;
use CakeDC\Api\TestSuite\TestCase;

/**
 * Unit tests for the login action.
 */
class LoginActionTest extends TestCase
{
    use AuthActionTrait;

    /**
     * The identifier and password field names can be configured and are validated.
     */
    public function testConfiguredFieldsAreRequired(): void
    {
        $request = new ServerRequest([
            'environment' => ['REQUEST_METHOD' => 'POST'],
            'post' => ['username' => 'user-1', 'password' => '12345'],
        ]);
        $action = new LoginAction([
            'service' => new FallbackService(['service' => 'auth', 'request' => $request]),
            'name' => 'login',
            'identifiedField' => 'email',
            'passwordField' => 'secret_password',
        ]);

        try {
            $action->validates();
            $this->fail('ValidationException was expected');
        } catch (ValidationException $validationException) {
            $this->assertSame('Validation failed', $validationException->getMessage());
            $this->assertSame(['email', 'secret_password'], array_keys($validationException->getValidationErrors()));
        }
    }

    /**
     * Blank credentials fail the validation.
     */
    public function testBlankCredentialsFailValidation(): void
    {
        $action = $this->authAction('login', ['username' => '', 'password' => '']);
        $this->assertInstanceOf(LoginAction::class, $action);

        $this->expectException(ValidationException::class);
        $action->validates();
    }

    /**
     * An identity whose data is an ArrayAccess object (e.g. a JWT payload) is returned as an array.
     */
    public function testArrayAccessIdentityIsReturnedAsArray(): void
    {
        $payload = ['id' => '00000000-0000-0000-0000-000000000001', 'username' => 'user-1'];
        $request = (new ServerRequest(['environment' => ['REQUEST_METHOD' => 'POST']]))
            ->withAttribute('identity', new Identity(new ArrayObject($payload)));
        $action = new LoginAction([
            'service' => new FallbackService(['service' => 'auth', 'request' => $request]),
            'name' => 'login',
        ]);

        $this->assertSame($payload, $action->execute());
    }
}
