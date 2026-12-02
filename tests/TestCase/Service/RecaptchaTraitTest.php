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

namespace CakeDC\Api\Test\TestCase\Service;

use Cake\Core\Configure;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Cake\Log\Log;
use CakeDC\Api\Service\FallbackService;
use CakeDC\Api\TestSuite\TestCase;
use ReCaptcha\ReCaptcha;

/**
 * Unit tests for the reCaptcha validation trait.
 */
class RecaptchaTraitTest extends TestCase
{
    protected string $domainKey = 'Api.reCaptcha.example$com';

    protected function tearDown(): void
    {
        Configure::delete('Api.reCaptcha');
        parent::tearDown();
    }

    protected function buildHarness(?object $recaptchaInstance = null, array $data = []): RecaptchaTraitHarness
    {
        $request = new ServerRequest([
            'url' => '/recaptcha',
            'environment' => [
                'HTTP_HOST' => 'example.com',
                'REQUEST_METHOD' => 'POST',
            ],
            // ServerRequest reads the parsed body from `post`; `data` would be silently ignored
            'post' => $data,
        ]);
        $service = new FallbackService([
            'request' => $request,
            'response' => new Response(),
            'service' => 'recaptcha',
            'baseUrl' => '/recaptcha',
        ]);

        return new RecaptchaTraitHarness($service, $recaptchaInstance);
    }

    protected function buildVerifyStub(bool $success): object
    {
        return new class ($success) {
            public function __construct(private readonly bool $success)
            {
            }

            public function verify(mixed $response, mixed $remoteIp = null): object
            {
                return new class ($this->success) {
                    public function __construct(private readonly bool $success)
                    {
                    }

                    public function isSuccess(): bool
                    {
                        return $this->success;
                    }
                };
            }
        };
    }

    public function testDisabledReturnsTrue(): void
    {
        Configure::write('Api.reCaptcha.disabled', true);
        $harness = $this->buildHarness();
        $this->assertTrue($harness->exposedValidateReCaptcha('any-token'));
    }

    public function testDisabledMustBeTheBooleanTrue(): void
    {
        // a string, as read from an environment variable, does not turn validation off
        Configure::write('Api.reCaptcha.disabled', 'true');
        Configure::write($this->domainKey, ['secret' => 'secret']);
        $harness = $this->buildHarness($this->buildVerifyStub(false));
        $this->assertFalse($harness->exposedValidateReCaptcha('token'));
    }

    public function testDisabledForTheDomainStillVerifies(): void
    {
        // the domain can come from the client's Referer, so its settings cannot turn the check off
        Configure::write($this->domainKey, ['disabled' => true, 'secret' => 'secret']);
        $harness = $this->buildHarness($this->buildVerifyStub(false));
        $this->assertFalse($harness->exposedValidateReCaptcha('token'));
    }

    public function testVerifySuccessWithExplicitResponse(): void
    {
        Configure::write($this->domainKey, ['secret' => 'secret']);
        $harness = $this->buildHarness($this->buildVerifyStub(true));
        $this->assertTrue($harness->exposedValidateReCaptcha('valid-token'));
    }

    public function testVerifyFailure(): void
    {
        Configure::write($this->domainKey, ['secret' => 'secret']);
        $harness = $this->buildHarness($this->buildVerifyStub(false));
        $this->assertFalse($harness->exposedValidateReCaptcha('invalid-token'));
    }

    public function testVerifyUsesRequestDataFallback(): void
    {
        Configure::write($this->domainKey, ['secret' => 'secret']);
        $harness = $this->buildHarness($this->buildVerifyStub(true), [
            'g-recaptcha-response' => 'from-request',
        ]);
        $this->assertTrue($harness->exposedValidateReCaptcha());
    }

    public function testNoSecretReturnsNullInstance(): void
    {
        Configure::write($this->domainKey, ['disabled' => false]);
        $harness = $this->buildHarness();
        $this->assertNull($harness->getReCaptchaInstance());
    }

    public function testMissingTokenFailsWithRealClient(): void
    {
        // google/recaptcha 2.x declares verify(string ...): a missing token must not reach it
        Configure::write($this->domainKey, ['secret' => 'secret']);
        $harness = $this->buildHarness(new ReCaptcha('secret'));
        $this->assertFalse($harness->exposedValidateReCaptcha());
    }

    public function testNonStringTokenFails(): void
    {
        Configure::write($this->domainKey, ['secret' => 'secret']);
        $harness = $this->buildHarness(new ReCaptcha('secret'), ['g-recaptcha-response' => ['x']]);
        $this->assertFalse($harness->exposedValidateReCaptcha());
    }

    public function testNoSecretFails(): void
    {
        Configure::write($this->domainKey, ['disabled' => false]);
        $harness = $this->buildHarness(null, ['g-recaptcha-response' => 'token']);
        $this->assertFalse($harness->exposedValidateReCaptcha());
    }

    /**
     * Reads what a logger like the application skeleton's, which takes messages without a scope, records.
     *
     * @param callable $run Code that logs.
     * @return string
     */
    protected function logged(callable $run): string
    {
        Log::setConfig('recaptcha_test', ['className' => 'Array', 'levels' => ['warning'], 'scopes' => null]);
        try {
            $run();

            return implode("\n", Log::engine('recaptcha_test')->read());
        } finally {
            Log::drop('recaptcha_test');
        }
    }

    public function testDisabledForTheDomainIsLogged(): void
    {
        Configure::write($this->domainKey, ['disabled' => true, 'secret' => 'secret']);
        $logged = $this->logged(fn() => $this->buildHarness($this->buildVerifyStub(false))->exposedValidateReCaptcha('token'));

        $this->assertStringContainsString('`Api.reCaptcha.example$com.disabled` is ignored', $logged);
    }

    public function testNoSecretIsLogged(): void
    {
        $logged = $this->logged(fn() => $this->buildHarness()->exposedValidateReCaptcha('token'));

        $this->assertStringContainsString('No reCaptcha secret is configured for `example$com`', $logged);
    }
}
