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

use Authentication\Authenticator\JwtAuthenticator;
use Authentication\Identifier\JwtSubjectIdentifier;
use Cake\Core\Configure;
use Cake\Datasource\EntityInterface;
use Cake\ORM\TableRegistry;
use CakeDC\Api\Exception\ValidationException;
use CakeDC\Api\Service\Action\Action;
use InvalidArgumentException;
use Override;

/**
 * Class RefreshAction
 *
 * @package CakeDC\Api\Service\Action
 */
class JwtRefreshAction extends Action
{
    use JwtTokenTrait;

    /**
     * @var array<array-key, mixed>|null $user
     */
    protected $user;

    /**
     * @var array<string, mixed>
     */
    protected $payload;

    /**
     * Initialize an action instance
     *
     * @param array $config Configuration options passed to the constructor
     * @return void
     */
    #[Override]
    public function initialize(array $config): void
    {
        parent::initialize($config);
    }

    /**
     * Apply validation process.
     *
     * @return bool
     */
    #[Override]
    public function validates(): bool
    {
        $authHeader = $this->getService()->getRequest()->getHeader('Authorization');
        if ($authHeader !== []) {
            $authHeader = array_pop($authHeader);
        }

        $identifier = new JwtSubjectIdentifier();
        $options = [
            'header' => 'Authorization',
            'queryParam' => 'token',
            'tokenPrefix' => 'bearer',
            'algorithm' => 'HS512',
            'returnPayload' => false,
            'secretKey' => Configure::read('Api.Jwt.RefreshToken.secret'),
        ];
        $auth = new JwtAuthenticator($identifier, $options);
        $result = $auth->authenticate($this->getService()->getRequest());

        if (!$result->isValid()) {
            throw new ValidationException('Invalid token provided', 401);
        }
        $this->user = $result->getData();
        if ($this->user instanceof EntityInterface) {
            $this->user = $this->user->toArray();
        }

        $modelAlias = Configure::read('Users.table');
        $UsersTable = TableRegistry::getTableLocator()->get($modelAlias);
        $model = $UsersTable->getAlias();

        $table = TableRegistry::getTableLocator()->get('CakeDC/Api.JwtRefreshTokens');
        $entity = $table->find()
            ->where([
                'model' => $model,
                'foreign_key' => $this->user['id'],
            ])->first();

        $authHeader = str_ireplace($options['tokenPrefix'] . ' ', '', $authHeader);
        if (!$entity || !is_string($authHeader) || !hash_equals((string)$entity->get('token'), $authHeader)) {
            throw new ValidationException('Invalid token provided', 401);
        }

        $this->payload = (array)$auth->getPayload();
        // A refresh token must carry the audience it was issued with. getAudience() refuses a
        // missing or non-string `aud` too; checking here rejects the request before any token
        // is generated.
        if (!is_string($this->payload['aud'] ?? null) || $this->payload['aud'] === '') {
            throw new ValidationException('Invalid token provided', 401);
        }
        // Bound the whole session, not only this refresh token: `auth_time` is set at login and
        // carried through every refresh. A token without it predates the claim and is refused.
        $maxSessionLifetime = Configure::read('Api.Jwt.RefreshToken.maxSessionLifetime');
        // a value read from an environment variable is a string of digits
        if (is_string($maxSessionLifetime) && ctype_digit($maxSessionLifetime)) {
            $maxSessionLifetime = (int)$maxSessionLifetime;
        }
        if ($maxSessionLifetime !== null && $maxSessionLifetime !== false) {
            if (!is_int($maxSessionLifetime) || $maxSessionLifetime <= 0) {
                throw new InvalidArgumentException(
                    'Api.Jwt.RefreshToken.maxSessionLifetime must be null or a positive number of seconds.',
                );
            }
            $authTime = $this->payload['auth_time'] ?? null;
            if (!is_int($authTime) || $authTime + $maxSessionLifetime < time()) {
                throw new ValidationException('Invalid token provided', 401);
            }
        }

        return true;
    }

    /**
     * Execute action.
     *
     * @return array|false
     */
    public function execute(): false|array
    {
        if (empty($this->user)) {
            return false;
        }

        return $this->generateRefreshTokenResponse($this->user, $this->payload);
    }
}
