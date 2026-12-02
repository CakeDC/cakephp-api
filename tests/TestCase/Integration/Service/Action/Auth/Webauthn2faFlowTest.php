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
use Cake\Utility\Hash;
use CakeDC\Api\Rbac\Rules\TwoFactorPassedScope;
use CakeDC\Api\Rbac\Rules\TwoFactorScope;
use CakeDC\Api\Test\ConfigTrait;
use CakeDC\Api\Test\Settings;
use CakeDC\Api\TestSuite\IntegrationTestCase;
use CBOR\ByteStringObject;
use CBOR\MapObject;
use CBOR\NegativeIntegerObject;
use CBOR\UnsignedIntegerObject;
use Webauthn\TrustPath\EmptyTrustPath;

/**
 * End-to-end WebAuthn second factor with a software authenticator: password login gives a
 * `/2fa` token, the token registers an ES256 credential, an assertion signed by that credential
 * issues a `/` token, and refresh keeps `/`.
 */
class Webauthn2faFlowTest extends IntegrationTestCase
{
    use ConfigTrait;
    use SoftwareAuthenticatorTrait;

    protected array $fixtures = [
        'plugin.CakeDC/Api.SocialAccounts',
        'plugin.CakeDC/Api.Users',
        'plugin.CakeDC/Api.Articles',
        'plugin.CakeDC/Api.Authors',
        'plugin.CakeDC/Api.JwtRefreshTokens',
        'plugin.CakeDC/Api.AuthStore',
    ];

    protected const PENDING = 'http://example.com/2fa';

    protected const PASSED = 'http://example.com/';

    protected function setUp(): void
    {
        parent::setUp();
        TableRegistry::getTableLocator()->clear();
        $this->_authAccess();
        Configure::write('App.fullBaseUrl', 'http://example.com');

        $config = include dirname(__DIR__, 5) . DS . 'Config' . DS . 'api.php';
        $config['Api']['2fa']['enabled'] = true;
        Configure::write('Test.Api.Config', $config);
        // the WebAuthn endpoints need a `/2fa` token, protected data a `/` token
        Configure::write('Test.Api.Permissions', [
            [
                'role' => '*',
                'service' => 'auth',
                'action' => [
                    'webauthn2fa',
                    'webauthn2fa_register_options',
                    'webauthn2fa_register',
                    'webauthn2fa_auth_options',
                    'webauthn2fa_auth',
                ],
                'allowed' => ['className' => TwoFactorScope::class],
            ],
            [
                'role' => '*',
                'service' => 'articles',
                'action' => 'index',
                'allowed' => ['className' => TwoFactorPassedScope::class],
            ],
            [
                'role' => '*',
                'service' => '*',
                'action' => '*',
                'method' => '*',
                'bypassAuth' => true,
            ],
        ]);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        Configure::delete('Test.Api.Config');
        Configure::delete('Test.Api.Permissions');
    }

    /**
     * Asserts a WebAuthn verification failure is a client error with a generic message and no tokens.
     *
     * @param array $result JSend body.
     * @param int $code Expected JSend error code.
     * @param string $message Expected message.
     * @return void
     */
    protected function assertRejected(array $result, int $code, string $message): void
    {
        $this->assertSame('error', $result['status'] ?? null, (string)$this->_response->getBody());
        $this->assertSame($code, $result['code'] ?? null);
        // debug mode appends the file and line to every error message
        $this->assertStringStartsWith($message, (string)($result['message'] ?? ''));
        $this->assertArrayNotHasKey('access_token', (array)($result['data'] ?? []));
    }

    public function testAssertionWithoutRequestedOptionsIsRejected(): void
    {
        [$login, $key, $credentialId] = $this->loginAndRegister();

        // no webauthn2fa_auth_options call, so there is no stored challenge to check against
        $auth = $this->withToken(
            '/auth/webauthn2fa_auth',
            'POST',
            $this->assertion($key, $credentialId, static::b64url(random_bytes(32))),
            $login['access_token'],
        );
        $this->assertRejected($auth, 401, 'WebAuthn authentication failed');
    }

    public function testMalformedRegistrationIsRejected(): void
    {
        $login = $this->login();
        $this->withToken('/auth/webauthn2fa_register_options', 'GET', [], $login['access_token']);
        $register = $this->withToken('/auth/webauthn2fa_register', 'POST', ['id' => 'x', 'type' => 'public-key'], $login['access_token']);
        $this->assertRejected($register, 400, 'WebAuthn registration failed');
    }

    public function testRegisterThenAuthenticateReachesFullAccessAndRefreshKeepsIt(): void
    {
        // step 1: the password alone gives a `/2fa` token, which protected data refuses
        $login = $this->login();
        $this->assertSame(self::PENDING, $this->jwtPayload($login['access_token'])['aud']);
        $this->assertSame('error', $this->withToken('/articles', 'GET', [], $login['access_token'])['status']);

        // step 2: no credential yet, so the client is told to register
        $status = $this->withToken('/auth/webauthn2fa', 'GET', [], $login['access_token']);
        $this->assertSame('success', $status['status']);
        $this->assertTrue($status['data']['isRegister']);

        // step 3: register an ES256 credential
        $options = $this->withToken('/auth/webauthn2fa_register_options', 'GET', [], $login['access_token']);
        $this->assertSame('success', $options['status']);
        $this->assertSame(self::RP_ID, $options['data']['rp']['id']);
        $key = $this->newKey();
        $credentialId = random_bytes(16);
        $register = $this->withToken(
            '/auth/webauthn2fa_register',
            'POST',
            $this->attestation($key, $credentialId, $options['data']['challenge']),
            $login['access_token'],
        );
        $this->assertSame('success', $register['status']);
        $this->assertFalse($this->withToken('/auth/webauthn2fa', 'GET', [], $login['access_token'])['data']['isRegister']);

        // step 4: authenticate with that credential, which issues `/` tokens
        $authOptions = $this->withToken('/auth/webauthn2fa_auth_options', 'GET', [], $login['access_token']);
        $this->assertSame('success', $authOptions['status']);
        $this->assertSame(static::b64url($credentialId), $authOptions['data']['allowCredentials'][0]['id']);
        $auth = $this->withToken(
            '/auth/webauthn2fa_auth',
            'POST',
            $this->assertion($key, $credentialId, $authOptions['data']['challenge']),
            $login['access_token'],
        );
        $this->assertSame('success', $auth['status']);
        $this->assertSame(self::PASSED, $this->jwtPayload($auth['data']['access_token'])['aud']);
        $this->assertSame(self::PASSED, $this->jwtPayload($auth['data']['refresh_token'])['aud']);

        // step 5: the `/` token reaches protected data, and refreshing keeps `/`
        $this->assertSame('success', $this->withToken('/articles', 'GET', [], $auth['data']['access_token'])['status']);
        $refresh = $this->withToken('/auth/jwt_refresh', 'POST', [], $auth['data']['refresh_token']);
        $this->assertSame('success', $refresh['status']);
        $this->assertSame(self::PASSED, $this->jwtPayload($refresh['data']['access_token'])['aud']);
    }

    public function testAssertionSignedByAnotherKeyIsRejected(): void
    {
        [$login, , $credentialId] = $this->loginAndRegister();

        $authOptions = $this->withToken('/auth/webauthn2fa_auth_options', 'GET', [], $login['access_token']);
        $auth = $this->withToken(
            '/auth/webauthn2fa_auth',
            'POST',
            $this->assertion($this->newKey(), $credentialId, $authOptions['data']['challenge']),
            $login['access_token'],
        );
        $this->assertRejected($auth, 401, 'WebAuthn authentication failed');
    }

    public function testAssertionForAnotherChallengeIsRejected(): void
    {
        [$login, $key, $credentialId] = $this->loginAndRegister();

        $this->withToken('/auth/webauthn2fa_auth_options', 'GET', [], $login['access_token']);
        $auth = $this->withToken(
            '/auth/webauthn2fa_auth',
            'POST',
            $this->assertion($key, $credentialId, static::b64url(random_bytes(32))),
            $login['access_token'],
        );
        $this->assertRejected($auth, 401, 'WebAuthn authentication failed');
    }

    public function testAssertionForACredentialOfNobodyIsRejected(): void
    {
        // the credential is looked up in the record of the token's user only
        [$login, $key] = $this->loginAndRegister();

        $authOptions = $this->withToken('/auth/webauthn2fa_auth_options', 'GET', [], $login['access_token']);
        $auth = $this->withToken(
            '/auth/webauthn2fa_auth',
            'POST',
            $this->assertion($key, random_bytes(16), $authOptions['data']['challenge']),
            $login['access_token'],
        );
        $this->assertRejected($auth, 401, 'WebAuthn authentication failed');
    }

    public function testAssertionFromAnotherOriginIsRejected(): void
    {
        [$login, $key, $credentialId] = $this->loginAndRegister();
        $authOptions = $this->withToken('/auth/webauthn2fa_auth_options', 'GET', [], $login['access_token']);

        $origins = [
            'another site' => 'https://evil.example',
            'the relying party over http' => 'http://localhost',
            'a site that only ends with the relying party id' => 'https://evillocalhost',
        ];
        foreach ($origins as $case => $origin) {
            $auth = $this->withToken(
                '/auth/webauthn2fa_auth',
                'POST',
                $this->assertion($key, $credentialId, $authOptions['data']['challenge'], 1, ['origin' => $origin]),
                $login['access_token'],
            );
            $this->assertSame(401, $auth['code'] ?? null, $case . ': ' . $this->_response->getBody());
            $this->assertRejected($auth, 401, 'WebAuthn authentication failed');
        }
    }

    public function testAssertionFromACrossOriginFrameIsRejected(): void
    {
        // a response that carries `topOrigin` was made inside a frame of another site
        [$login, $key, $credentialId] = $this->loginAndRegister();
        $authOptions = $this->withToken('/auth/webauthn2fa_auth_options', 'GET', [], $login['access_token']);
        $clientData = ['crossOrigin' => true, 'topOrigin' => 'https://evil.example'];

        $auth = $this->withToken(
            '/auth/webauthn2fa_auth',
            'POST',
            $this->assertion($key, $credentialId, $authOptions['data']['challenge'], 1, $clientData),
            $login['access_token'],
        );
        $this->assertRejected($auth, 401, 'WebAuthn authentication failed');
    }

    public function testRegistrationFromAnotherOriginIsRejected(): void
    {
        $login = $this->login();
        $options = $this->withToken('/auth/webauthn2fa_register_options', 'GET', [], $login['access_token']);
        $register = $this->withToken(
            '/auth/webauthn2fa_register',
            'POST',
            $this->attestation($this->newKey(), random_bytes(16), $options['data']['challenge'], 'https://evil.example'),
            $login['access_token'],
        );
        $this->assertRejected($register, 400, 'WebAuthn registration failed');
        $this->assertTrue($this->withToken('/auth/webauthn2fa', 'GET', [], $login['access_token'])['data']['isRegister']);
    }

    public function testSecondRegistrationIsRejected(): void
    {
        [$login] = $this->loginAndRegister();

        $options = $this->withToken('/auth/webauthn2fa_register_options', 'GET', [], $login['access_token']);
        $this->assertSame('error', $options['status']);
        $this->assertStringContainsString('already has configured webauthn2fa', (string)($options['message'] ?? ''));
    }

    /**
     * WebAuthn credentials are stored per domain, and the domain comes from the client's Referer.
     * A password alone must not enroll another key by naming another configured domain.
     */
    public function testRegistrationUnderAnotherDomainIsRejected(): void
    {
        [$login] = $this->loginAndRegister();
        $config = Configure::read('Test.Api.Config');
        $config['Api']['Webauthn2fa']['other$test'] = ['appName' => 'other', 'id' => self::RP_ID];
        Configure::write('Test.Api.Config', $config);
        $_SERVER['HTTP_REFERER'] = 'https://other.test/';
        try {
            $options = $this->withToken('/auth/webauthn2fa_register_options', 'GET', [], $login['access_token']);
            $this->assertSame('error', $options['status'], (string)$this->_response->getBody());
            $this->assertStringContainsString('already has configured webauthn2fa', (string)($options['message'] ?? ''));

            $register = $this->withToken(
                '/auth/webauthn2fa_register',
                'POST',
                $this->attestation($this->newKey(), random_bytes(16), static::b64url(random_bytes(32))),
                $login['access_token'],
            );
            $this->assertRejected($register, 400, 'User already has configured webauthn2fa');

            // nor set up OTP as a second factor while a WebAuthn key exists under another domain
            $otp = $this->withToken('/auth/otp_verify', 'GET', [], $login['access_token']);
            $this->assertSame('error', $otp['status'], (string)$this->_response->getBody());
        } finally {
            unset($_SERVER['HTTP_REFERER']);
        }
    }

    public function testSecondRegistrationPostIsRejected(): void
    {
        // posting a new attestation without asking for options again still cannot add a second credential
        [$login] = $this->loginAndRegister();

        $register = $this->withToken(
            '/auth/webauthn2fa_register',
            'POST',
            $this->attestation($this->newKey(), random_bytes(16), static::b64url(random_bytes(32))),
            $login['access_token'],
        );
        $this->assertRejected($register, 400, 'User already has configured webauthn2fa');

        $user = TableRegistry::getTableLocator()->get('CakeDC/Users.Users')->find()->where(['username' => 'user-1'])->firstOrFail();
        $credentials = Hash::extract((array)$user->get('additional_data'), 'api.{s}.webauthn_credentials');
        $this->assertCount(1, $credentials);
        $this->assertCount(1, $credentials[0]);
    }

    /**
     * Asserts that no member of the data is null, at any level.
     *
     * @param array $data Data.
     * @param string $path Path of the data, for the failure message.
     * @return void
     */
    protected function assertNoNulls(array $data, string $path = 'data'): void
    {
        foreach ($data as $key => $value) {
            $this->assertNotNull($value, $path . '.' . $key);
            if (is_array($value)) {
                $this->assertNoNulls($value, $path . '.' . $key);
            }
        }
    }

    public function testOptionsAreSentInTheShapeClientsExpect(): void
    {
        $login = $this->login();
        $options = $this->withToken('/auth/webauthn2fa_register_options', 'GET', [], $login['access_token']);
        $this->assertSame('success', $options['status'], (string)$this->_response->getBody());
        $data = $options['data'];

        // the relying party name is the appName setting of the domain
        $this->assertEquals(['name' => 'apilocal', 'id' => self::RP_ID], $data['rp']);
        $this->assertSame('user-1', $data['user']['name']);
        $this->assertSame(static::b64url(Settings::USER1), $data['user']['id']);
        // binary members are unpadded base64url: 16 bytes give 22 characters
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{22}$/', $data['challenge']);
        $this->assertSame('none', $data['attestation']);
        // the members earlier versions sent, for clients that decode the options strictly
        $this->assertEquals(
            ['requireResidentKey' => false, 'userVerification' => 'preferred'],
            $data['authenticatorSelection'],
        );
        $this->assertContains(['type' => 'public-key', 'alg' => -7], $data['pubKeyCredParams']);
        $this->assertArrayNotHasKey('excludeCredentials', $data);
        $this->assertNoNulls($data);

        // without a registered key there is no list of allowed credentials
        $authOptions = $this->withToken('/auth/webauthn2fa_auth_options', 'GET', [], $login['access_token']);
        $this->assertSame('success', $authOptions['status'], (string)$this->_response->getBody());
        $this->assertArrayNotHasKey('allowCredentials', $authOptions['data']);

        [$login, , $credentialId] = $this->loginAndRegister();
        $authOptions = $this->withToken('/auth/webauthn2fa_auth_options', 'GET', [], $login['access_token']);
        $this->assertSame('success', $authOptions['status'], (string)$this->_response->getBody());
        $data = $authOptions['data'];
        $this->assertSame(self::RP_ID, $data['rpId']);
        $this->assertSame('preferred', $data['userVerification']);
        // 32 bytes give 43 characters
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $data['challenge']);
        $this->assertCount(1, $data['allowCredentials']);
        $this->assertSame('public-key', $data['allowCredentials'][0]['type']);
        $this->assertSame(static::b64url($credentialId), $data['allowCredentials'][0]['id']);
        $this->assertNoNulls($data);
    }

    public function testCredentialStoredByEarlierVersionsStillAuthenticates(): void
    {
        [$login, $key, $credentialId] = $this->loginAndRegister();

        // rewrite the entry as web-auth/webauthn-lib 4.4 stored it
        $users = TableRegistry::getTableLocator()->get('CakeDC/Users.Users');
        $user = $users->find()->where(['username' => 'user-1'])->firstOrFail();
        $additionalData = (array)$user->get('additional_data');
        $id = static::b64url($credentialId);
        $entry = $additionalData['api']['localhost']['webauthn_credentials'][$id];
        unset($entry['backupEligible'], $entry['backupStatus'], $entry['uvInitialized']);
        $entry['otherUI'] = null;
        $entry['transports'] = [];
        $this->assertSame(['type' => EmptyTrustPath::class], $entry['trustPath']);
        $additionalData['api']['localhost']['webauthn_credentials'][$id] = $entry;
        $user->set('additional_data', $additionalData);
        $users->saveOrFail($user);

        $authOptions = $this->withToken('/auth/webauthn2fa_auth_options', 'GET', [], $login['access_token']);
        $this->assertSame($id, $authOptions['data']['allowCredentials'][0]['id']);
        $auth = $this->withToken(
            '/auth/webauthn2fa_auth',
            'POST',
            $this->assertion($key, $credentialId, $authOptions['data']['challenge']),
            $login['access_token'],
        );
        $this->assertSame('success', $auth['status'], (string)$this->_response->getBody());
        $this->assertSame(self::PASSED, $this->jwtPayload($auth['data']['access_token'])['aud']);
    }

    public function testCredentialWithTheRemovedEd256AlgorithmIsRejected(): void
    {
        [$login, $key, $credentialId] = $this->loginAndRegister();

        // 13.x offered Ed256 (-260); 14.x no longer verifies it. -260 is WalnutDSA for IANA.
        $users = TableRegistry::getTableLocator()->get('CakeDC/Users.Users');
        $user = $users->find()->where(['username' => 'user-1'])->firstOrFail();
        $additionalData = (array)$user->get('additional_data');
        $id = static::b64url($credentialId);
        $ec = openssl_pkey_get_details($key)['ec'];
        $coseKey = MapObject::create()
            ->add(UnsignedIntegerObject::create(1), UnsignedIntegerObject::create(2))
            ->add(UnsignedIntegerObject::create(3), NegativeIntegerObject::create(-260))
            ->add(NegativeIntegerObject::create(-1), UnsignedIntegerObject::create(1))
            ->add(NegativeIntegerObject::create(-2), ByteStringObject::create(str_pad($ec['x'], 32, "\0", STR_PAD_LEFT)))
            ->add(NegativeIntegerObject::create(-3), ByteStringObject::create(str_pad($ec['y'], 32, "\0", STR_PAD_LEFT)));
        $additionalData['api']['localhost']['webauthn_credentials'][$id]['credentialPublicKey'] = static::b64url((string)$coseKey);
        $user->set('additional_data', $additionalData);
        $users->saveOrFail($user);

        $authOptions = $this->withToken('/auth/webauthn2fa_auth_options', 'GET', [], $login['access_token']);
        $auth = $this->withToken(
            '/auth/webauthn2fa_auth',
            'POST',
            $this->assertion($key, $credentialId, $authOptions['data']['challenge']),
            $login['access_token'],
        );
        // a clear refusal, not a 500
        $this->assertRejected($auth, 401, 'WebAuthn authentication failed');
    }

    public function testCeremonyStartedBeforeTheUpgradeIsRejected(): void
    {
        // earlier versions stored the serialized options, not the challenge
        $legacy = base64_encode(serialize(['challenge' => 'x']));
        $store = TableRegistry::getTableLocator()->get('CakeDC/Api.AuthStore');

        $login = $this->login();
        $entity = $store->newEmptyEntity();
        $entity->set('id', $login['access_token']);
        $entity->set('store', ['api' => ['Webauthn2fa' => ['localhost' => ['registerOptions' => $legacy]]]]);

        $store->saveOrFail($entity);
        $register = $this->withToken(
            '/auth/webauthn2fa_register',
            'POST',
            $this->attestation($this->newKey(), random_bytes(16), static::b64url(random_bytes(16))),
            $login['access_token'],
        );
        $this->assertRejected($register, 400, 'WebAuthn registration failed');

        [$login, $key, $credentialId] = $this->loginAndRegister();
        $entity = $store->get($login['access_token']);
        $entity->set('store', ['api' => ['Webauthn2fa' => ['localhost' => ['authenticateOptions' => $legacy]]]]);

        $store->saveOrFail($entity);
        $auth = $this->withToken(
            '/auth/webauthn2fa_auth',
            'POST',
            $this->assertion($key, $credentialId, static::b64url(random_bytes(32))),
            $login['access_token'],
        );
        $this->assertRejected($auth, 401, 'WebAuthn authentication failed');
    }

    public function testCounterIsStoredAndAReplayedAssertionIsRejected(): void
    {
        [$login, $key, $credentialId] = $this->loginAndRegister();
        $authOptions = $this->withToken('/auth/webauthn2fa_auth_options', 'GET', [], $login['access_token']);
        $auth = $this->withToken(
            '/auth/webauthn2fa_auth',
            'POST',
            $this->assertion($key, $credentialId, $authOptions['data']['challenge'], 5),
            $login['access_token'],
        );
        $this->assertSame('success', $auth['status'], (string)$this->_response->getBody());

        $users = TableRegistry::getTableLocator()->get('CakeDC/Users.Users');
        $user = $users->find()->where(['username' => 'user-1'])->firstOrFail();
        $path = 'api.localhost.webauthn_credentials.' . static::b64url($credentialId) . '.counter';
        $this->assertSame(5, Hash::get((array)$user->get('additional_data'), $path));

        // a later login: an assertion that does not advance the counter is a replay or a cloned key
        $login = $this->login();
        $authOptions = $this->withToken('/auth/webauthn2fa_auth_options', 'GET', [], $login['access_token']);
        $replay = $this->withToken(
            '/auth/webauthn2fa_auth',
            'POST',
            $this->assertion($key, $credentialId, $authOptions['data']['challenge'], 5),
            $login['access_token'],
        );
        $this->assertRejected($replay, 401, 'WebAuthn authentication failed');

        $next = $this->withToken(
            '/auth/webauthn2fa_auth',
            'POST',
            $this->assertion($key, $credentialId, $authOptions['data']['challenge'], 6),
            $login['access_token'],
        );
        $this->assertSame('success', $next['status'], (string)$this->_response->getBody());
        $user = $users->find()->where(['username' => 'user-1'])->firstOrFail();
        $this->assertSame(6, Hash::get((array)$user->get('additional_data'), $path));
    }

    public function testRegistrationOptionsCanBeRequestedAgain(): void
    {
        // a client that asks for the options twice registers with the second challenge
        $login = $this->login();
        $first = $this->withToken('/auth/webauthn2fa_register_options', 'GET', [], $login['access_token']);
        $second = $this->withToken('/auth/webauthn2fa_register_options', 'GET', [], $login['access_token']);
        $this->assertNotSame($first['data']['challenge'], $second['data']['challenge']);

        $key = $this->newKey();
        $stale = $this->withToken(
            '/auth/webauthn2fa_register',
            'POST',
            $this->attestation($key, random_bytes(16), $first['data']['challenge']),
            $login['access_token'],
        );
        $this->assertRejected($stale, 400, 'WebAuthn registration failed');

        $register = $this->withToken(
            '/auth/webauthn2fa_register',
            'POST',
            $this->attestation($key, random_bytes(16), $second['data']['challenge']),
            $login['access_token'],
        );
        $this->assertSame('success', $register['status'], (string)$this->_response->getBody());
    }

    public function testResponsesThatCannotBeDecodedAreRejected(): void
    {
        $login = $this->login();
        $options = $this->withToken('/auth/webauthn2fa_register_options', 'GET', [], $login['access_token']);
        $valid = $this->attestation($this->newKey(), random_bytes(16), $options['data']['challenge']);

        $broken = [
            'attestation object that is not CBOR' => ['attestationObject', static::b64url('not cbor')],
            'client data that is not JSON' => ['clientDataJSON', static::b64url('{not json')],
            'client data that is not base64' => ['clientDataJSON', '***'],
        ];
        foreach ($broken as $case => [$member, $value]) {
            $payload = $valid;
            $payload['response'][$member] = $value;
            $register = $this->withToken('/auth/webauthn2fa_register', 'POST', $payload, $login['access_token']);
            $this->assertSame(400, $register['code'] ?? null, $case . ': ' . $this->_response->getBody());
            $this->assertRejected($register, 400, 'WebAuthn registration failed');
        }
        $this->assertTrue($this->withToken('/auth/webauthn2fa', 'GET', [], $login['access_token'])['data']['isRegister']);
    }

    public function testStandardBase64ResponseMembersAreAccepted(): void
    {
        // clients written for earlier versions may send standard base64 with padding
        [$login, $key, $credentialId] = $this->loginAndRegister();
        $authOptions = $this->withToken('/auth/webauthn2fa_auth_options', 'GET', [], $login['access_token']);
        $payload = $this->assertion($key, $credentialId, $authOptions['data']['challenge']);
        foreach (['clientDataJSON', 'authenticatorData', 'signature'] as $member) {
            $binary = base64_decode(strtr($payload['response'][$member], '-_', '+/'));
            $payload['response'][$member] = base64_encode($binary);
        }

        $auth = $this->withToken('/auth/webauthn2fa_auth', 'POST', $payload, $login['access_token']);
        $this->assertSame('success', $auth['status'], (string)$this->_response->getBody());
    }

    public function testDomainWithoutWebauthnSettingsIsRefused(): void
    {
        // the domain comes from the Referer header when there is one
        $login = $this->login();
        foreach (['/auth/webauthn2fa', '/auth/webauthn2fa_register_options', '/auth/webauthn2fa_auth_options'] as $url) {
            $result = $this->withToken($url, 'GET', [], $login['access_token'], 'https://unconfigured.test/');
            $this->assertRejected($result, 400, 'WebAuthn is not configured for this domain');
        }
    }

    public function testFullAccessTokenCannotUseTheWebauthnEndpoints(): void
    {
        // TwoFactorScope limits the WebAuthn endpoints to `/2fa` tokens; this also proves the
        // permission rules above match, so the flow test does not pass through bypassAuth
        [$login, $key, $credentialId] = $this->loginAndRegister();
        $authOptions = $this->withToken('/auth/webauthn2fa_auth_options', 'GET', [], $login['access_token']);
        $auth = $this->withToken(
            '/auth/webauthn2fa_auth',
            'POST',
            $this->assertion($key, $credentialId, $authOptions['data']['challenge']),
            $login['access_token'],
        );
        $this->assertSame('success', $auth['status']);

        $this->assertSame('error', $this->withToken('/auth/webauthn2fa', 'GET', [], $auth['data']['access_token'])['status']);
    }
}
