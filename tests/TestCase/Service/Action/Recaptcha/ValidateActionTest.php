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

namespace CakeDC\Api\Test\TestCase\Service\Action\Recaptcha;

use Cake\Core\Configure;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use CakeDC\Api\Service\Action\Recaptcha\ValidateAction;
use CakeDC\Api\Service\RecaptchaService;
use CakeDC\Api\TestSuite\TestCase;
use ReCaptcha\ReCaptcha;
use ReflectionMethod;

/**
 * Covers the real `getReCaptchaInstance()` of ReCaptchaTrait through ValidateAction.
 * `verify()` is never called, so no request goes to Google.
 */
class ValidateActionTest extends TestCase
{
    protected function tearDown(): void
    {
        Configure::delete('Api.reCaptcha');
        parent::tearDown();
    }

    protected function buildAction(): ValidateAction
    {
        $request = new ServerRequest([
            'url' => '/recaptcha/validate',
            'environment' => [
                'HTTP_HOST' => 'example.com',
                'REQUEST_METHOD' => 'POST',
            ],
        ]);
        $service = new RecaptchaService([
            'request' => $request,
            'response' => new Response(),
            'service' => 'recaptcha',
            'baseUrl' => '/recaptcha/validate',
        ]);

        return new ValidateAction(['service' => $service, 'name' => 'validate']);
    }

    protected function getReCaptchaInstance(ValidateAction $action): ?ReCaptcha
    {
        return (new ReflectionMethod($action, 'getReCaptchaInstance'))->invoke($action);
    }

    public function testInstanceCreatedWhenSecretConfigured(): void
    {
        Configure::write('Api.reCaptcha.example$com', ['secret' => 'secret']);
        $this->assertInstanceOf(ReCaptcha::class, $this->getReCaptchaInstance($this->buildAction()));
    }

    public function testNoInstanceWithoutSecret(): void
    {
        Configure::write('Api.reCaptcha.example$com', ['disabled' => false]);
        $this->assertNull($this->getReCaptchaInstance($this->buildAction()));
    }

    public function testNoInstanceWithEmptySecret(): void
    {
        Configure::write('Api.reCaptcha.example$com', ['secret' => '']);
        $this->assertNull($this->getReCaptchaInstance($this->buildAction()));
    }

    public function testNoInstanceForOtherDomain(): void
    {
        Configure::write('Api.reCaptcha.other$com', ['secret' => 'secret']);
        $this->assertNull($this->getReCaptchaInstance($this->buildAction()));
    }

    public function testExecuteReturnsTrueWhenDisabled(): void
    {
        Configure::write('Api.reCaptcha.disabled', true);
        $this->assertTrue($this->buildAction()->execute());
    }
}
