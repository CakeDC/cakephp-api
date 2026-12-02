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

namespace CakeDC\Api\Webauthn\Repository;

use ArrayAccess;
use Cake\Datasource\EntityInterface;
use Cake\Http\ServerRequest;
use Cake\ORM\Table;
use Cake\Utility\Hash;
use CakeDC\Api\Utility\RequestParser;
use CakeDC\Api\Webauthn\Base64Utility;
use CakeDC\Api\Webauthn\WebauthnSerializer;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Webauthn\CredentialRecord;
use Webauthn\PublicKeyCredentialUserEntity;

/**
 * Keeps the WebAuthn credentials of a user in the `additional_data` of the user record, under
 * `api.<domain>.webauthn_credentials`.
 *
 * An entry is the normalized credential record of web-auth/webauthn-lib. Entries written with
 * web-auth/webauthn-lib 4.4 (`PublicKeyCredentialSource::jsonSerialize()`) have the same keys and
 * are read as they are.
 */
class UserCredentialSourceRepository
{
    private ServerRequest $request;

    private EntityInterface $user;

    private ?Table $usersTable;

    private (NormalizerInterface&DenormalizerInterface)|null $serializer;

    /**
     * @param \Cake\Http\ServerRequest $request The request.
     * @param \Cake\Datasource\EntityInterface $user The user.
     * @param \Cake\ORM\Table|null $usersTable The users table.
     * @param (\Symfony\Component\Serializer\Normalizer\NormalizerInterface&\Symfony\Component\Serializer\Normalizer\DenormalizerInterface)|null $serializer
     *   WebAuthn serializer; built on first use when null.
     */
    public function __construct(
        ServerRequest $request,
        EntityInterface $user,
        ?Table $usersTable = null,
        (NormalizerInterface&DenormalizerInterface)|null $serializer = null,
    ) {
        $this->request = $request;
        $this->user = $user;
        $this->usersTable = $usersTable;
        $this->serializer = $serializer;
    }

    /**
     * @param string $publicKeyCredentialId Public key credential id, as binary.
     * @return \Webauthn\CredentialRecord|null
     */
    public function findOneByCredentialId(string $publicKeyCredentialId): ?CredentialRecord
    {
        $encodedId = Base64Utility::basicEncode($publicKeyCredentialId);
        $credentials = $this->getUserData($this->user);
        $credential = $credentials[$encodedId] ?? null;

        return $credential
            ? $this->toRecord($credential)
            : null;
    }

    /**
     * The credentials of the user under the current domain.
     *
     * @param \Webauthn\PublicKeyCredentialUserEntity $publicKeyCredentialUserEntity User entity.
     * @return list<\Webauthn\CredentialRecord>
     */
    public function findAllForUserEntity(PublicKeyCredentialUserEntity $publicKeyCredentialUserEntity): array
    {
        if ($publicKeyCredentialUserEntity->id != $this->user->get('id')) {
            return [];
        }
        $credentials = $this->getUserData($this->user);

        $list = [];
        foreach ($credentials as $credential) {
            $list[] = $this->toRecord($credential);
        }

        return $list;
    }

    /**
     * Builds the credential record of a stored entry.
     *
     * @param array $credential Stored entry.
     * @return \Webauthn\CredentialRecord
     * @throws \Webauthn\Exception\WebauthnException When the entry is not a credential.
     */
    protected function toRecord(array $credential): CredentialRecord
    {
        return $this->getSerializer()->denormalize($credential, CredentialRecord::class);
    }

    /**
     * @return \Symfony\Component\Serializer\Normalizer\NormalizerInterface&\Symfony\Component\Serializer\Normalizer\DenormalizerInterface
     */
    protected function getSerializer(): NormalizerInterface&DenormalizerInterface
    {
        return $this->serializer ??= WebauthnSerializer::create();
    }

    /**
     * Whether the user has a WebAuthn credential stored under any domain.
     *
     * Credentials are stored per domain, and the domain can come from the client's Referer header,
     * so checks that decide whether a user may enroll a second factor must not depend on it.
     *
     * @return bool
     */
    public function hasCredentialOnAnyDomain(): bool
    {
        return static::userHasCredentialOnAnyDomain($this->user);
    }

    /**
     * Whether a user record has a WebAuthn credential stored under any domain.
     *
     * Needs no WebAuthn settings, so it also works for a domain that has none.
     *
     * @param \Cake\Datasource\EntityInterface|array $user User record.
     * @return bool
     */
    public static function userHasCredentialOnAnyDomain(EntityInterface|array $user): bool
    {
        $apiData = Hash::get($user, 'additional_data.api', []);
        if (!is_array($apiData)) {
            return false;
        }
        foreach ($apiData as $domainData) {
            if (is_array($domainData) && !empty($domainData['webauthn_credentials'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Stores a credential, new or updated, in the user record.
     *
     * @param \Webauthn\CredentialRecord $credentialRecord Credential record.
     * @return void
     */
    public function saveCredentialSource(CredentialRecord $credentialRecord): void
    {
        $credentials = $this->getUserData($this->user);
        $id = Base64Utility::basicEncode($credentialRecord->publicKeyCredentialId);
        $entry = (array)$this->getSerializer()->normalize($credentialRecord);
        // the trust path is written with its class, as web-auth/webauthn-lib 4.4 did, so an
        // application that goes back to that version can still read the entry
        $entry['trustPath'] = ['type' => $credentialRecord->trustPath::class] + (array)($entry['trustPath'] ?? []);
        $credentials[$id] = $entry;
        $this->patchUserData($this->user, $credentials);
        $this->usersTable->saveOrFail($this->user);
    }

    /**
     * Patch user data with webauthn credentials.
     *
     * @param \Cake\Datasource\EntityInterface $entity The user entity
     * @param array $options The webauthn credentials
     * @return \Cake\Datasource\EntityInterface
     */
    public function patchUserData($entity, $options): EntityInterface
    {
        $additionalData = $entity->get('additional_data');
        if (!is_array($additionalData)) {
            $additionalData = [];
        }
        $apiData = $additionalData['api'] ?? [];
        $apiData[$this->getDomain()] ??= [];
        $apiData[$this->getDomain()]['webauthn_credentials'] = $options;
        $additionalData['api'] = $apiData;
        $entity->set('additional_data', $additionalData);

        return $entity;
    }

    /**
     * Get user data for webauthn credentials.
     *
     * @param \Cake\Datasource\EntityInterface $entity The user entity
     * @return array
     */
    public function getUserData(ArrayAccess|array $entity): mixed
    {
        $path = 'additional_data.api.' . $this->getDomain() . '.webauthn_credentials';

        return Hash::get($entity, $path, []);
    }

    /**
     * Get the current domain.
     *
     * @return string
     */
    public function getDomain(): string
    {
        return RequestParser::getDomain($this->request);
    }
}
