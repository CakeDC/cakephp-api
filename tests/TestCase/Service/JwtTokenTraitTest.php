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
use Cake\Routing\Router;
use CakeDC\Api\Exception\ValidationException;
use CakeDC\Api\Test\Settings;
use CakeDC\Api\TestSuite\TestCase;
use DateTimeImmutable;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use InvalidArgumentException;

/**
 * Unit tests for the JWT token generation trait.
 */
class JwtTokenTraitTest extends TestCase
{
    protected array $fixtures = [
        'plugin.CakeDC/Api.JwtRefreshTokens',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Configure::write('App.fullBaseUrl', 'http://example.com');
        Configure::write('Users.table', 'CakeDC/Users.Users');
        Configure::write('Api.Jwt.AccessToken.secret', '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789');
        Configure::write('Api.Jwt.AccessToken.lifetime', 600);
        Configure::write('Api.Jwt.RefreshToken.secret', 'ZYXWVUTSRQPONMLKJIHGFEDCBAzyxwvutsrqponmlkjihgfedcba9876543210123456789');
        Configure::write('Api.Jwt.RefreshToken.lifetime', 1209600);
        Configure::write('Api.2fa.enabled', false);
    }

    protected function tearDown(): void
    {
        Configure::delete('Users.table');
        Configure::delete('Api.Jwt');
        Configure::delete('Api.2fa');
        Configure::delete('Api.OneTimePasswordAuthenticator');
        parent::tearDown();
    }

    /**
     * Verifies an access token as the request pipeline does and returns its claims.
     *
     * @param string $token Access token.
     * @return array<string, mixed>
     */
    protected function decode(string $token): array
    {
        $key = new Key('0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789', 'HS512');

        return (array)JWT::decode($token, $key);
    }

    public function testGenerateAccessTokenHasClaims(): void
    {
        $harness = new JwtTokenHarness();
        $timestamp = new DateTimeImmutable('-1 second');
        $tokenString = $harness->generateAccessToken(['id' => 1], $timestamp, 'login');
        $this->assertIsString($tokenString);
        $claims = $this->decode($tokenString);
        $this->assertSame('1', $claims['sub']);
        $this->assertSame(Router::url('/', true), $claims['iss']);
        $this->assertEqualsWithDelta($timestamp->getTimestamp() + 600, $claims['exp'], 1.0);
    }

    /**
     * Builds the token the plugin must issue, with nothing but PHP's own functions.
     *
     * @param string $payload The claims as the JSON text of the token.
     * @param string $secret Signing secret.
     * @return string
     */
    protected function expectedToken(string $payload, string $secret): string
    {
        $encode = static fn(string $raw): string => rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
        $message = $encode('{"typ":"JWT","alg":"HS512"}') . '.' . $encode($payload);

        return $message . '.' . $encode(hash_hmac('sha512', $message, $secret, true));
    }

    public function testAccessTokenIsTheSameTokenAsBefore14(): void
    {
        // the exact bytes that 13.x issued: header order, claim order, and dates with microseconds as floats
        $timestamp = new DateTimeImmutable('2026-11-27 12:00:00.123456 UTC');
        $url = Router::url('/', true);
        $expected = $this->expectedToken(
            '{"iss":"' . $url . '","iat":1795780800.123456,"aud":"' . $url . '","exp":1795781400.123456,"sub":"42"}',
            (string)Configure::read('Api.Jwt.AccessToken.secret'),
        );

        $this->assertSame($expected, (new JwtTokenHarness())->generateAccessToken(['id' => 42], $timestamp, 'login'));
    }

    public function testRefreshTokenIsTheSameTokenAsBefore14(): void
    {
        $timestamp = new DateTimeImmutable('2026-11-27 12:00:00.123456 UTC');
        $url = Router::url('/', true);
        $expected = $this->expectedToken(
            '{"iss":"' . $url . '","iat":1795780800.123456,"aud":"' . $url . '","exp":1796990400.123456,"sub":"'
                . Settings::USER1 . '","auth_time":1795780800}',
            (string)Configure::read('Api.Jwt.RefreshToken.secret'),
        );

        $token = (new JwtTokenHarness())->generateRefreshToken(['id' => Settings::USER1], $timestamp, 'login');
        $this->assertSame($expected, $token);
    }

    public function testTokenDatesWithoutMicrosecondsAreIntegers(): void
    {
        $timestamp = new DateTimeImmutable('2026-11-27 12:00:00 UTC');
        $url = Router::url('/', true);
        $expected = $this->expectedToken(
            '{"iss":"' . $url . '","iat":1795780800,"aud":"' . $url . '","exp":1795781400,"sub":"42"}',
            (string)Configure::read('Api.Jwt.AccessToken.secret'),
        );

        $this->assertSame($expected, (new JwtTokenHarness())->generateAccessToken(['id' => 42], $timestamp, 'login'));
    }

    public function testTokenKeepsCharactersOutsideAsciiUnescaped(): void
    {
        $base = Router::fullBaseUrl();
        Router::fullBaseUrl('http://żółw.example');
        try {
            $timestamp = new DateTimeImmutable('2026-11-27 12:00:00 UTC');
            $expected = $this->expectedToken(
                '{"iss":"http://żółw.example/","iat":1795780800,"aud":"http://żółw.example/","exp":1795781400,'
                    . '"sub":"użytkownik"}',
                (string)Configure::read('Api.Jwt.AccessToken.secret'),
            );

            $token = (new JwtTokenHarness())->generateAccessToken(['id' => 'użytkownik'], $timestamp, 'login');
            $this->assertSame($expected, $token);
        } finally {
            Router::fullBaseUrl($base);
        }
    }

    public function testIssuedTokenIsAcceptedByTheVerifierOfTheRequestPipeline(): void
    {
        // cakephp/authentication verifies bearer tokens with firebase/php-jwt
        $token = (new JwtTokenHarness())->generateAccessToken(['id' => 42], new DateTimeImmutable('-1 second'), 'login');
        $key = new Key((string)Configure::read('Api.Jwt.AccessToken.secret'), 'HS512');

        $this->assertSame('42', JWT::decode((string)$token, $key)->sub);
    }

    public function testSecretShorterThan64BytesIsRefused(): void
    {
        // HS512 needs a key of 512 bits; a shorter one must never sign a token
        Configure::write('Api.Jwt.AccessToken.secret', str_repeat('k', 63));

        $this->expectException(InvalidArgumentException::class);
        (new JwtTokenHarness())->generateAccessToken(['id' => 42], new DateTimeImmutable(), 'login');
    }

    public function testSecretOfExactly64BytesSigns(): void
    {
        // 64 bytes is the documented minimum, and what `openssl rand -hex 32` gives
        $secret = str_repeat('k', 64);
        Configure::write('Api.Jwt.AccessToken.secret', $secret);

        $token = (new JwtTokenHarness())->generateAccessToken(['id' => 42], new DateTimeImmutable('-1 second'), 'login');

        $this->assertSame('42', JWT::decode((string)$token, new Key($secret, 'HS512'))->sub);
    }

    public function testEmptySecretIsRefused(): void
    {
        Configure::write('Api.Jwt.RefreshToken.secret', '');

        $this->expectException(InvalidArgumentException::class);
        (new JwtTokenHarness())->generateRefreshToken(['id' => Settings::USER1], new DateTimeImmutable(), 'login');
    }

    public function testGenerateAccessTokenEmptyUserReturnsFalse(): void
    {
        $harness = new JwtTokenHarness();
        $this->assertFalse($harness->generateAccessToken([], new DateTimeImmutable(), 'login'));
    }

    public function testGetAudienceLoginWithout2fa(): void
    {
        $harness = new JwtTokenHarness();
        $this->assertSame(Router::url('/', true), $harness->getAudience(['id' => 1], 'login', null));
    }

    public function testGetAudienceLoginWith2fa(): void
    {
        Configure::write('Api.2fa.enabled', true);
        Configure::write('Api.OneTimePasswordAuthenticator.login', true);
        $harness = new JwtTokenHarness();
        $this->assertSame(Router::url('/2fa', true), $harness->getAudience(['id' => 1], 'login', null));
    }

    public function testGetAudienceFromPayload(): void
    {
        $harness = new JwtTokenHarness();
        $this->assertSame('custom-audience', $harness->getAudience(['id' => 1], null, ['aud' => 'custom-audience']));
    }

    public function testGetAudienceRejectsArrayPayloadAudience(): void
    {
        // RFC 7519 allows a multi-valued `aud`, which cannot be carried into a new token
        $harness = new JwtTokenHarness();
        $this->expectException(ValidationException::class);
        $harness->getAudience(['id' => 1], null, (object)['aud' => [Router::url('/2fa', true), 'other']]);
    }

    public function testGetAudienceRejectsEmptyPayloadAudience(): void
    {
        $harness = new JwtTokenHarness();
        $this->expectException(ValidationException::class);
        $harness->getAudience(['id' => 1], null, ['aud' => '']);
    }

    public function testGetAudienceFromObjectPayloadKeepsTwoFactorAudience(): void
    {
        $harness = new JwtTokenHarness();
        $payload = (object)['aud' => Router::url('/2fa', true), 'sub' => 1];
        $this->assertSame(Router::url('/2fa', true), $harness->getAudience(['id' => 1], null, $payload));
    }

    public function testGetAudienceFromObjectPayloadKeepsPassedAudience(): void
    {
        $harness = new JwtTokenHarness();
        $payload = (object)['aud' => Router::url('/', true)];
        $this->assertSame(Router::url('/', true), $harness->getAudience(['id' => 1], null, $payload));
    }

    public function testGetAudienceRejectsRefreshPayloadWithoutAudience(): void
    {
        // a refresh (type null) must not fall back to the full-access default audience
        $harness = new JwtTokenHarness();
        foreach (['null' => null, 'empty array' => [], 'empty object' => (object)[], 'no aud' => ['sub' => 1], 'null aud' => ['aud' => null], 'non-string aud' => ['aud' => 1]] as $case => $payload) {
            try {
                $harness->getAudience(['id' => 1], null, $payload);
                $this->fail('No exception for a refresh payload with ' . $case);
            } catch (ValidationException $exception) {
                $this->assertSame(401, $exception->getCode(), $case);
            }
        }
    }

    public function testGetAudienceWithoutPayloadDefaultsForLogin(): void
    {
        // an explicit type still uses the computed audience
        $harness = new JwtTokenHarness();
        $this->assertSame(Router::url('/', true), $harness->getAudience(['id' => 1], 'login', null));
        $this->assertSame(Router::url('/', true), $harness->getAudience(['id' => 1], '2fa', []));
    }

    public function testGetAudienceLoginIgnoresPayloadAudience(): void
    {
        Configure::write('Api.2fa.enabled', true);
        Configure::write('Api.OneTimePasswordAuthenticator.login', true);
        $harness = new JwtTokenHarness();
        $payload = (object)['aud' => Router::url('/', true)];
        $this->assertSame(Router::url('/2fa', true), $harness->getAudience(['id' => 1], 'login', $payload));
    }

    public function testGenerateRefreshTokenResponseKeepsObjectPayloadAudience(): void
    {
        $harness = new JwtTokenHarness();
        $payload = (object)['aud' => Router::url('/2fa', true)];
        $result = $harness->generateRefreshTokenResponse(['id' => Settings::USER1], $payload);

        $this->assertSame(Router::url('/2fa', true), $this->decode($result['access_token'])['aud']);
        $refreshParts = explode('.', $result['refresh_token']);
        $refreshClaims = json_decode(base64_decode(strtr($refreshParts[1], '-_', '+/')), true);
        $this->assertSame(Router::url('/2fa', true), $refreshClaims['aud']);
    }

    public function testGenerateTokenResponseShape(): void
    {
        $harness = new JwtTokenHarness();
        $result = $harness->generateTokenResponse(['id' => Settings::USER1, 'email' => 'a@b.c'], 'login');
        $this->assertArrayHasKey('access_token', $result);
        $this->assertArrayHasKey('refresh_token', $result);
        $this->assertArrayHasKey('expired', $result);
        $this->assertArrayHasKey('enabled2FA', $result);
        $this->assertArrayHasKey('enabledWebauthn', $result);
        $this->assertArrayHasKey('enabledOtp', $result);
        $this->assertFalse($result['enabled2FA']);
        $this->assertFalse($result['enabledOtp']);
    }

    public function testGenerateTokenResponse2faFlagsEnabled(): void
    {
        Configure::write('Api.2fa.enabled', true);
        Configure::write('Api.OneTimePasswordAuthenticator.login', true);
        $harness = new JwtTokenHarness();
        $result = $harness->generateTokenResponse(['id' => Settings::USER1], 'login');
        $this->assertTrue($result['enabled2FA']);
        $this->assertTrue($result['enabledOtp']);
    }

    public function testGenerateTokenResponseRemovesSensitiveUserFields(): void
    {
        $harness = new JwtTokenHarness();
        $result = $harness->generateTokenResponse([
            'id' => Settings::USER1,
            'secret' => 'should-be-removed',
            'secret_verified' => true,
        ], 'login');
        $this->assertArrayNotHasKey('secret', $result);
        $this->assertArrayNotHasKey('secret_verified', $result);
    }

    /**
     * Decodes the claims of a token without verifying it.
     *
     * @param string $token JWT.
     * @return array<string, mixed>
     */
    protected function refreshClaims(string $token): array
    {
        $parts = explode('.', $token);

        return json_decode(base64_decode(strtr($parts[1], '-_', '+/')), true);
    }

    public function testLoginStartsAuthTime(): void
    {
        $harness = new JwtTokenHarness();
        $before = time();
        $result = $harness->generateTokenResponse(['id' => Settings::USER1], 'login');
        $authTime = $this->refreshClaims($result['refresh_token'])['auth_time'];

        // login tokens are issued one second in the past
        $this->assertGreaterThanOrEqual($before - 1, $authTime);
        $this->assertLessThanOrEqual(time(), $authTime);
    }

    public function testRefreshKeepsPayloadAuthTime(): void
    {
        $harness = new JwtTokenHarness();
        $payload = (object)['aud' => Router::url('/', true), 'auth_time' => 1000];
        $result = $harness->generateRefreshTokenResponse(['id' => Settings::USER1], $payload);

        $this->assertSame(1000, $this->refreshClaims($result['refresh_token'])['auth_time']);
    }

    public function testRefreshWithoutPayloadAuthTimeKeepsItMissing(): void
    {
        // a session from before auth_time existed must not get a fresh one, or enabling
        // maxSessionLifetime later would never end it
        $harness = new JwtTokenHarness();
        $payload = (object)['aud' => Router::url('/', true)];
        $result = $harness->generateRefreshTokenResponse(['id' => Settings::USER1], $payload);

        $this->assertArrayNotHasKey('auth_time', $this->refreshClaims($result['refresh_token']));
    }

    public function testSecondFactorStartsAuthTime(): void
    {
        $harness = new JwtTokenHarness();
        $before = time();
        $result = $harness->generateTokenResponse(['id' => Settings::USER1], '2fa');
        $authTime = $this->refreshClaims($result['refresh_token'])['auth_time'];

        $this->assertGreaterThanOrEqual($before - 1, $authTime);
        $this->assertLessThanOrEqual(time(), $authTime);
    }
}
