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

namespace CakeDC\Api\Service\Action\Auth;

use Cake\Core\Configure;
use Cake\ORM\TableRegistry;
use Cake\Routing\Router;
use Cake\Utility\Hash;
use CakeDC\Api\Exception\ValidationException;
use CakeDC\Api\Service\Auth\TwoFactorAuthentication\OneTimePasswordAuthenticationCheckerFactory;
use CakeDC\Api\Service\Auth\TwoFactorAuthentication\OneTimePasswordAuthenticationCheckerInterface;
use CakeDC\Api\Service\Auth\TwoFactorAuthentication\Webauthn2fAuthenticationCheckerFactory;
use CakeDC\Api\Service\Auth\TwoFactorAuthentication\Webauthn2fAuthenticationCheckerInterface;
use DateInterval;
use DateTimeImmutable;
use Firebase\JWT\JWT;
use InvalidArgumentException;
use SensitiveParameter;

/**
 * JwtTokenTrait
 */
trait JwtTokenTrait
{
    /**
     * Generates token response.
     *
     * @param array $user User info.
     * @param string|null $type The type of token: `login` or `2fa`. Null means a refresh, which this
     *   method cannot issue because it takes no refresh token payload.
     * @throws \CakeDC\Api\Exception\ValidationException When `$type` is null.
     * @return array
     */
    public function generateTokenResponse(array $user, $type): array
    {
        $timestamp = new DateTimeImmutable('-1 second');
        unset($user['additional_data'], $user['secret'], $user['secret_verified']);

        return Hash::merge($user, [
            'access_token' => $this->generateAccessToken($user, $timestamp, $type),
            'refresh_token' => $this->generateRefreshToken($user, $timestamp, $type),
            'expired' => $this->accessTokenLifeTime($timestamp),
            'enabled2FA' => $this->is2FAEnabled($user),
            'enabledWebauthn' => $this->isEnabledWebauthn2faAuthentication($user),
            'enabledOtp' => $this->isEnabledOneTimePasswordAuthentication($user),
        ]);
    }

    /**
     * Generates refresh token response.
     *
     * @param array $user User info.
     * @param object|array|null $payload Payload of the refresh token; it must carry a non-empty string `aud`.
     * @throws \CakeDC\Api\Exception\ValidationException When a refresh payload has no non-empty string audience.
     * @return array
     */
    public function generateRefreshTokenResponse(array $user, $payload): array
    {
        $timestamp = new DateTimeImmutable();

        return Hash::merge($user, [
            'access_token' => $this->generateAccessToken($user, $timestamp, null, $payload),
            'refresh_token' => $this->generateRefreshToken($user, $timestamp, null, $payload),
            'expired' => $this->accessTokenLifeTime($timestamp),
        ]);
    }

    /**
     * Generates access token.
     *
     * @param \Cake\Datasource\EntityInterface|array $user User info.
     * @param \DateTimeImmutable $timestamp Timestamp.
     * @param string|null $type The type of token: `login` or `2fa` issues new tokens, null means a
     *   refresh and requires a payload with a non-empty string `aud`.
     * @param object|array|null $payload Additional payload data.
     * @throws \CakeDC\Api\Exception\ValidationException When a refresh payload has no non-empty string audience.
     * @return string|false
     */
    public function generateAccessToken($user, DateTimeImmutable $timestamp, $type, $payload = null): false|string
    {
        if (empty($user)) {
            return false;
        }

        $subject = $user['id'];
        $audience = $this->getAudience($user, $type, $payload);
        $issuer = Router::url('/', true);

        return $this->signToken([
            'iss' => $issuer,
            'iat' => $this->claimDate($timestamp),
            'aud' => $audience,
            'exp' => $this->claimDate($this->accessTokenLifeTime($timestamp)),
            'sub' => (string)$subject,
        ], Configure::read('Api.Jwt.AccessToken.secret'));
    }

    /**
     * Signs the claims as a JWT with HS512.
     *
     * The token is the same, byte for byte, as the one lcobucci/jwt built before 14.0: the same header,
     * the claims in the given order, and JSON with slashes and characters outside ASCII left as they are
     * (`JWT::encode()` would escape those characters).
     *
     * @param array<string, mixed> $claims Claims of the token.
     * @param string $secret Signing secret.
     * @return string
     * @throws \InvalidArgumentException When the secret is shorter than the 512 bits that HS512 needs.
     */
    private function signToken(array $claims, #[SensitiveParameter] string $secret): string
    {
        if (strlen($secret) < 64) {
            throw new InvalidArgumentException(sprintf(
                'The JWT secret is too short: HS512 needs at least 64 bytes (512 bits), %d given.',
                strlen($secret),
            ));
        }
        $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;
        $message = JWT::urlsafeB64Encode(json_encode(['typ' => 'JWT', 'alg' => 'HS512'], $flags))
            . '.' . JWT::urlsafeB64Encode(json_encode($claims, $flags));

        return $message . '.' . JWT::urlsafeB64Encode(JWT::sign($message, $secret, 'HS512'));
    }

    /**
     * Converts a time to the value of a date claim (`iat`, `exp`).
     *
     * A time with microseconds becomes a float, as in the tokens issued before 14.0.
     *
     * @param \DateTimeImmutable $date Time.
     * @return float|int
     */
    private function claimDate(DateTimeImmutable $date): int|float
    {
        if ($date->format('u') === '000000') {
            return $date->getTimestamp();
        }

        return (float)$date->format('U.u');
    }

    /**
     * Get the audience for the token.
     *
     * @param \Cake\Datasource\EntityInterface|array $user User info.
     * @param string|null $type The type of token being generated.
     * @param object|array|null $payload Additional payload data.
     * @return string
     * @throws \CakeDC\Api\Exception\ValidationException When a refresh payload has no non-empty string audience.
     */
    public function getAudience($user, $type, $payload): string
    {
        // the JWT authenticator returns the decoded payload as an object
        if (is_object($payload)) {
            $payload = (array)$payload;
        }
        if ($type === null) {
            // A refresh keeps the audience of the refresh token. A missing, empty or non-string
            // audience is refused: the default audience below would drop a pending second factor.
            $audience = is_array($payload) ? $payload['aud'] ?? null : null;
            if (!is_string($audience) || $audience === '') {
                throw new ValidationException('Invalid token provided', 401);
            }

            return $audience;
        }
        if ($type == 'login' && $this->is2FAEnabled($user)) {
            return Router::url('/2fa', true);
        }

        return Router::url('/', true);
    }

    /**
     * Check if 2FA is enabled for the user.
     *
     * @param \Cake\Datasource\EntityInterface|array $user User info.
     * @return bool
     */
    protected function is2FAEnabled($user): bool
    {
        if ($this->isEnabledWebauthn2faAuthentication($user)) {
            return true;
        }

        return (bool)$this->isEnabledOneTimePasswordAuthentication($user);
    }

    /**
     * Check if Webauthn 2FA authentication is enabled for the user.
     *
     * @param \Cake\Datasource\EntityInterface|array $user User info.
     * @return bool
     */
    public function isEnabledWebauthn2faAuthentication($user): bool
    {
        $enabledTwoFactorVerify = Configure::read('Api.2fa.enabled');
        $webauthn2faChecker = $this->getWebauthn2fAuthenticationChecker();

        return $enabledTwoFactorVerify && $webauthn2faChecker->isRequired((array)$user);
    }

    /**
     * Check if One-Time Password authentication is enabled for the user.
     *
     * @param \Cake\Datasource\EntityInterface|array $user User info.
     * @return bool
     */
    public function isEnabledOneTimePasswordAuthentication($user): bool
    {
        $enabledTwoFactorVerify = Configure::read('Api.2fa.enabled');
        $otpChecker = $this->getOneTimePasswordAuthenticationChecker();

        return $enabledTwoFactorVerify && $otpChecker->isRequired((array)$user);
    }

    /**
     * Get the One-Time Password Authentication Checker.
     *
     * @return \CakeDC\Api\Service\Auth\TwoFactorAuthentication\OneTimePasswordAuthenticationCheckerInterface
     */
    protected function getOneTimePasswordAuthenticationChecker(): OneTimePasswordAuthenticationCheckerInterface
    {
        return (new OneTimePasswordAuthenticationCheckerFactory())->build();
    }

    /**
     * Get the configured u2f authentication checker
     *
     * @return \CakeDC\Api\Service\Auth\TwoFactorAuthentication\Webauthn2fAuthenticationCheckerInterface
     */
    protected function getWebauthn2fAuthenticationChecker(): Webauthn2fAuthenticationCheckerInterface
    {
        return (new Webauthn2fAuthenticationCheckerFactory())->build();
    }

    /**
     * Generates refresh token.
     *
     * @param \Cake\Datasource\EntityInterface|array $user User info.
     * @param \DateTimeImmutable $timestamp Timestamp.
     * @param string|null $type The type of token: `login` or `2fa` issues new tokens, null means a
     *   refresh and requires a payload with a non-empty string `aud`.
     * @param object|array|null $payload Additional payload data.
     * @throws \CakeDC\Api\Exception\ValidationException When a refresh payload has no non-empty string audience.
     * @return string|false
     */
    public function generateRefreshToken($user, DateTimeImmutable $timestamp, $type, $payload = null): false|string
    {
        if (empty($user)) {
            return false;
        }

        $subject = $user['id'];
        $audience = $this->getAudience($user, $type, $payload);
        $issuer = Router::url('/', true);

        $claims = [
            'iss' => $issuer,
            'iat' => $this->claimDate($timestamp),
            'aud' => $audience,
            'exp' => $this->claimDate($this->refreshTokenLifeTime($timestamp)),
            'sub' => (string)$subject,
        ];
        $authTime = $this->authTime($type, $payload, $timestamp);
        if ($authTime !== null) {
            $claims['auth_time'] = $authTime;
        }
        $rawToken = $this->signToken($claims, Configure::read('Api.Jwt.RefreshToken.secret'));

        $modelAlias = Configure::read('Users.table');
        $UsersTable = TableRegistry::getTableLocator()->get($modelAlias);
        $model = $UsersTable->getAlias();

        $table = TableRegistry::getTableLocator()->get('CakeDC/Api.JwtRefreshTokens');
        /** @var \CakeDC\Api\Model\Entity\JwtRefreshToken|null $entity */
        $entity = $table->find()->where([
            'model' => $model,
            'foreign_key' => $subject,
        ])->first();
        $expired = $this->refreshTokenLifeTime($timestamp)->getTimeStamp();
        if ($entity) {
            $entity->token = $rawToken;
            $entity->expired = $expired;
        } else {
            $entity = $table->newEntity([
                'model' => $model,
                'foreign_key' => $subject,
                'token' => $rawToken,
                'expired' => $expired,
            ]);
        }
        $table->save($entity);

        return $rawToken;
    }

    /**
     * Returns when the session was authenticated, as a unix timestamp.
     *
     * A login, or completing the second factor, starts a new session. A refresh keeps the
     * `auth_time` of the refresh token, so `Api.Jwt.RefreshToken.maxSessionLifetime` bounds the
     * session however often it is refreshed. A refresh token issued before this claim existed
     * stays without it, so enabling the setting later still ends such a session.
     *
     * @param string|null $type The type of token being generated, null for a refresh.
     * @param object|array|null $payload Payload of the refresh token.
     * @param \DateTimeImmutable $timestamp Timestamp.
     * @return int|null
     */
    private function authTime($type, $payload, DateTimeImmutable $timestamp): ?int
    {
        if ($type !== null) {
            return $timestamp->getTimestamp();
        }
        $payload = is_object($payload) ? (array)$payload : $payload;
        $authTime = is_array($payload) ? $payload['auth_time'] ?? null : null;

        return is_int($authTime) ? $authTime : null;
    }

    /**
     * Generates access token with life time.
     *
     * @param \DateTimeImmutable $timestamp Timestamp.
     * @return \DateTimeImmutable
     */
    private function accessTokenLifeTime(DateTimeImmutable $timestamp): DateTimeImmutable
    {
        $accessTokenLifeTime = Configure::read('Api.Jwt.AccessToken.lifetime');

        return $timestamp->add(new DateInterval('PT' . $accessTokenLifeTime . 'S'));
    }

    /**
     * Generates refresh token with life time.
     *
     * @param \DateTimeImmutable $timestamp Timestamp.
     * @return \DateTimeImmutable
     */
    private function refreshTokenLifeTime(DateTimeImmutable $timestamp): DateTimeImmutable
    {
        $refreshTokenLifeTime = Configure::read('Api.Jwt.RefreshToken.lifetime');

        return $timestamp->add(new DateInterval('PT' . $refreshTokenLifeTime . 'S'));
    }
}
