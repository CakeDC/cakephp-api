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

namespace CakeDC\Api\Test\TestCase\Integration\Service\Action;

use Cake\Core\Configure;
use CakeDC\Api\Service\RecaptchaService;
use CakeDC\Api\Service\ServiceRegistry;
use CakeDC\Api\TestSuite\IntegrationTestCase;

/**
 * `recaptcha/validate` is served by the plugin's RecaptchaService (the test app has none) and
 * answers whether the posted `g-recaptcha-response` passes the reCaptcha check configured for
 * the request domain. No test here configures a secret together with a token, so Google is
 * never contacted.
 */
class RecaptchaValidateTest extends IntegrationTestCase
{
    protected array $fixtures = [];

    protected function tearDown(): void
    {
        parent::tearDown();
        Configure::delete('Test.Api.Config');
    }

    /**
     * Configure `Api.reCaptcha` for the integration request host (`localhost`).
     *
     * @param array $settings reCaptcha settings for the domain.
     * @param array $global Settings for every domain, such as `disabled`.
     * @return void
     */
    protected function configureReCaptcha(array $settings, array $global = []): void
    {
        $config = include dirname(__DIR__, 4) . DS . 'Config' . DS . 'api.php';
        $config['Api']['reCaptcha'] = $global + ['localhost' => $settings];
        Configure::write('Test.Api.Config', $config);
    }

    public function testValidateIsServedByPluginRecaptchaService(): void
    {
        $this->configureReCaptcha([], ['disabled' => true]);
        $this->sendRequest('/recaptcha/validate', 'POST', []);
        $this->assertSuccess($this->getJsonResponse());

        $service = ServiceRegistry::getServiceLocator()->get('recaptcha');
        $this->assertInstanceOf(RecaptchaService::class, $service);
    }

    public function testDisabledReturnsTrue(): void
    {
        $this->configureReCaptcha(['secret' => 'never-used'], ['disabled' => true]);
        $this->sendRequest('/recaptcha/validate', 'POST', ['g-recaptcha-response' => 'token']);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertTrue($result['data']);
    }

    public function testDisabledForTheDomainIsIgnored(): void
    {
        $this->configureReCaptcha(['disabled' => true]);
        $this->sendRequest('/recaptcha/validate', 'POST', ['g-recaptcha-response' => 'token']);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertFalse($result['data']);
    }

    public function testRefererCannotPickADisabledDomain(): void
    {
        // the domain comes from the Referer header when there is one
        $config = include dirname(__DIR__, 4) . DS . 'Config' . DS . 'api.php';
        $config['Api']['reCaptcha'] = ['localhost' => ['secret' => 'secret'], 'dev$test' => ['disabled' => true]];
        Configure::write('Test.Api.Config', $config);
        $this->sendRequest('/recaptcha/validate', 'POST', ['g-recaptcha-response' => ''], null, ['Referer' => 'https://dev.test/']);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertFalse($result['data']);
    }

    public function testNoSecretReturnsFalse(): void
    {
        $this->configureReCaptcha(['disabled' => false]);
        $this->sendRequest('/recaptcha/validate', 'POST', ['g-recaptcha-response' => 'token']);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertFalse($result['data']);
    }

    public function testNoReCaptchaConfigReturnsFalse(): void
    {
        $this->sendRequest('/recaptcha/validate', 'POST', ['g-recaptcha-response' => 'token']);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertFalse($result['data']);
    }

    public function testMissingTokenReturnsFalse(): void
    {
        $this->configureReCaptcha(['secret' => 'secret']);
        $this->sendRequest('/recaptcha/validate', 'POST', []);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertFalse($result['data']);
    }

    public function testEmptyTokenReturnsFalse(): void
    {
        $this->configureReCaptcha(['secret' => 'secret']);
        $this->sendRequest('/recaptcha/validate', 'POST', ['g-recaptcha-response' => '']);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertFalse($result['data']);
    }

    public function testNonStringTokenReturnsFalse(): void
    {
        $this->configureReCaptcha(['secret' => 'secret']);
        $this->sendRequest('/recaptcha/validate', 'POST', ['g-recaptcha-response' => ['token']]);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertFalse($result['data']);
    }

    public function testGetIsRefused(): void
    {
        $this->configureReCaptcha([], ['disabled' => true]);
        $this->sendRequest('/recaptcha/validate', 'GET', []);
        $result = $this->getJsonResponse();
        // validate is mapped for POST only: GET finds no route; JSend errors keep HTTP 200
        $this->assertError($result, 404);
        $this->assertErrorMessage($result, 'A route matching `/recaptcha/validate` could not be found.');
    }
}
