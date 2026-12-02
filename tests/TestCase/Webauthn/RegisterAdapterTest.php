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

namespace CakeDC\Api\Test\TestCase\Webauthn;

use Cake\Core\Configure;
use Cake\Http\Exception\BadRequestException;
use Cake\Http\ServerRequest;
use Cake\ORM\TableRegistry;
use CakeDC\Api\Test\Settings;
use CakeDC\Api\Test\TestCase\Integration\Service\Action\Auth\SoftwareAuthenticatorTrait;
use CakeDC\Api\TestSuite\TestCase;
use CakeDC\Api\Webauthn\RegisterAdapter;

/**
 * The WebAuthn adapters keep their ceremony data under the bearer token of the request.
 */
class RegisterAdapterTest extends TestCase
{
    use SoftwareAuthenticatorTrait;

    protected array $fixtures = [
        'plugin.CakeDC/Api.Users',
        'plugin.CakeDC/Api.AuthStore',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Configure::write('Api.Webauthn2fa.example$com', ['appName' => 'example', 'id' => 'example.com']);
    }

    protected function tearDown(): void
    {
        Configure::delete('Api.Webauthn2fa.example$com');
        parent::tearDown();
    }

    /**
     * @param array<string, string> $headers Request headers.
     * @return \CakeDC\Api\Webauthn\RegisterAdapter
     */
    protected function adapter(array $headers = []): RegisterAdapter
    {
        $environment = ['HTTP_HOST' => 'example.com'];
        foreach ($headers as $name => $value) {
            $environment['HTTP_' . strtoupper($name)] = $value;
        }
        $users = TableRegistry::getTableLocator()->get('CakeDC/Users.Users');

        return new RegisterAdapter(new ServerRequest(['environment' => $environment]), $users, $users->get(Settings::USER1));
    }

    public function testStoreKeyIsTheBearerToken(): void
    {
        $this->assertSame('a.jwt.token', $this->adapter(['Authorization' => 'Bearer a.jwt.token'])->getStoreKey());
    }

    public function testAdapterWorksWithoutAnAuthorizationHeader(): void
    {
        // a session login has no bearer token; checking for credentials must not fail
        $adapter = $this->adapter();

        $this->assertSame('', $adapter->getStoreKey());
        $this->assertFalse($adapter->hasCredential());
        $this->assertFalse($adapter->hasCredentialOnAnyDomain());
    }

    /**
     * @param \CakeDC\Api\Webauthn\RegisterAdapter $adapter Adapter.
     * @return list<int> The algorithm identifiers the registration options offer.
     */
    protected function offeredAlgorithms(RegisterAdapter $adapter): array
    {
        return array_column($adapter->getOptionsData($adapter->getOptions())['pubKeyCredParams'], 'alg');
    }

    public function testOptionsOfferEdDsaWhenSodiumIsLoaded(): void
    {
        $algorithms = $this->offeredAlgorithms($this->adapter(['Authorization' => 'Bearer a.jwt.token']));

        $this->assertContains(-7, $algorithms); // ES256
        $this->assertContains(-257, $algorithms); // RS256
        $this->assertContains(-8, $algorithms); // EdDSA
    }

    public function testOptionsWithoutSodiumOfferTheOtherAlgorithms(): void
    {
        // a PHP build without ext-sodium cannot create EdDSA; WebAuthn must keep working with the others
        $users = TableRegistry::getTableLocator()->get('CakeDC/Users.Users');
        $request = new ServerRequest(['environment' => ['HTTP_HOST' => 'example.com', 'HTTP_AUTHORIZATION' => 'Bearer a.jwt.token']]);
        $adapter = new class ($request, $users, $users->get(Settings::USER1)) extends RegisterAdapter {
            protected function isEdDsaSupported(): bool
            {
                return false;
            }
        };

        $algorithms = $this->offeredAlgorithms($adapter);
        $this->assertContains(-7, $algorithms);
        $this->assertContains(-257, $algorithms);
        $this->assertNotContains(-8, $algorithms);
    }

    public function testOptionsNeedABearerToken(): void
    {
        // without a token the ceremony data would be shared by every such request
        $this->expectException(BadRequestException::class);
        $this->adapter()->getOptions();
    }

    /**
     * An adapter for the `localhost` domain, which the software authenticator signs for.
     *
     * @param array $data Request body.
     * @return \CakeDC\Api\Webauthn\RegisterAdapter
     */
    protected function localAdapter(array $data = []): RegisterAdapter
    {
        $users = TableRegistry::getTableLocator()->get('CakeDC/Users.Users');
        $request = new ServerRequest([
            'environment' => ['HTTP_HOST' => 'localhost', 'HTTP_AUTHORIZATION' => 'Bearer a.jwt.token'],
            'post' => $data,
        ]);

        return new RegisterAdapter($request, $users, $users->get(Settings::USER1));
    }

    public function testCredentialIdThatIsAlreadyRegisteredIsRefused(): void
    {
        Configure::write('Api.Webauthn2fa.localhost', ['appName' => 'local', 'id' => 'localhost']);
        try {
            $credentialId = random_bytes(16);
            $adapter = $this->localAdapter();
            $challenge = $adapter->getOptionsData($adapter->getOptions())['challenge'];
            $credential = $this->localAdapter($this->attestation($this->newKey(), $credentialId, $challenge))
                ->verifyResponse();
            $this->assertSame($credentialId, $credential->publicKeyCredentialId);
            $this->assertTrue($this->localAdapter()->hasCredential());

            // the same credential id again, with a valid response for new options
            $adapter = $this->localAdapter();
            $challenge = $adapter->getOptionsData($adapter->getOptions())['challenge'];
            $adapter = $this->localAdapter($this->attestation($this->newKey(), $credentialId, $challenge));

            $this->expectException(BadRequestException::class);
            $this->expectExceptionMessage('The credential is already registered');
            $adapter->verifyResponse();
        } finally {
            Configure::delete('Api.Webauthn2fa.localhost');
        }
    }

    public function testDomainWithoutSettingsIsRefused(): void
    {
        Configure::delete('Api.Webauthn2fa.example$com');

        $this->expectException(BadRequestException::class);
        $this->expectExceptionMessage('WebAuthn is not configured for this domain');
        $this->adapter();
    }

    public function testStoreIsNotSavedWithoutABearerToken(): void
    {
        $this->expectException(BadRequestException::class);
        $this->adapter()->saveStore(['api' => []]);
    }
}
