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

namespace CakeDC\Api\Webauthn;

use Cake\Core\Configure;
use Cake\Datasource\EntityInterface;
use Cake\Http\Exception\BadRequestException;
use Cake\Http\ServerRequest;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\Utility\Hash;
use CakeDC\Api\Model\Entity\AuthStore;
use CakeDC\Api\Utility\RequestParser;
use CakeDC\Api\Webauthn\Repository\UserCredentialSourceRepository;
use Cose\Algorithm\Manager;
use Cose\Algorithm\Signature\ECDSA\ES256;
use Cose\Algorithm\Signature\ECDSA\ES256K;
use Cose\Algorithm\Signature\ECDSA\ES384;
use Cose\Algorithm\Signature\ECDSA\ES512;
use Cose\Algorithm\Signature\EdDSA\EdDSA;
use Cose\Algorithm\Signature\RSA\PS256;
use Cose\Algorithm\Signature\RSA\PS384;
use Cose\Algorithm\Signature\RSA\PS512;
use Cose\Algorithm\Signature\RSA\RS256;
use Cose\Algorithm\Signature\RSA\RS384;
use Cose\Algorithm\Signature\RSA\RS512;
use InvalidArgumentException;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Throwable;
use Webauthn\AttestationStatement\AttestationStatementSupportManager;
use Webauthn\AuthenticationExtensions\ExtensionOutputCheckerHandler;
use Webauthn\CeremonyStep\CeremonyStepManagerFactory;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialOptions;
use Webauthn\PublicKeyCredentialRpEntity;
use Webauthn\PublicKeyCredentialUserEntity;

class BaseAdapter
{
    public const STORE_PREFIX = 'api.Webauthn2fa';

    protected ServerRequest $request;

    protected UserCredentialSourceRepository $repository;

    private EntityInterface $user;

    /**
     * @var \Webauthn\PublicKeyCredentialRpEntity
     */
    protected PublicKeyCredentialRpEntity $rpEntity;

    /**
     * The `appName` setting of the domain, sent to the client as the relying party name.
     */
    protected string $appName = '';

    /**
     * @var (\Symfony\Component\Serializer\Normalizer\NormalizerInterface&\Symfony\Component\Serializer\Normalizer\DenormalizerInterface)|null
     */
    protected (NormalizerInterface&DenormalizerInterface)|null $serializer = null;

    /**
     * @var \CakeDC\Api\Model\Table\AuthStoreTable
     */
    protected $store;

    /**
     * @var \Webauthn\AttestationStatement\AttestationStatementSupportManager|null
     */
    protected ?AttestationStatementSupportManager $attestationStatementSupportManager = null;

    /**
     * @var \Cose\Algorithm\Manager|null
     */
    protected ?Manager $algorithmManager = null;

    /**
     * Constructor.
     *
     * @param \Cake\Http\ServerRequest $request The request.
     * @param \Cake\ORM\Table|null $usersTable The users table.
     * @param \Cake\Datasource\EntityInterface|\CakeDC\Users\Model\Entity\User $userData The user data.
     */
    public function __construct(ServerRequest $request, ?Table $usersTable, $userData)
    {
        $this->request = $request;
        /** @var \CakeDC\Api\Model\Table\AuthStoreTable $store */
        $store = TableRegistry::getTableLocator()->get('CakeDC/Api.AuthStore');
        $this->store = $store;
        $this->readStore();
        $rpId = Configure::read('Api.Webauthn2fa.' . $this->getDomain() . '.id');
        // the domain can come from the client's Referer header; without settings for it there is
        // no relying party to check a response against
        if (!is_string($rpId) || $rpId === '') {
            throw new BadRequestException(__d('cake_d_c/api', 'WebAuthn is not configured for this domain'));
        }
        $this->appName = (string)Configure::read('Api.Webauthn2fa.' . $this->getDomain() . '.appName');
        // web-auth/webauthn-lib deprecates a name on the entity; getOptionsData() sends appName instead
        $this->rpEntity = PublicKeyCredentialRpEntity::create('', $rpId);
        /**
         * @var \Cake\ORM\Entity $userSession
         */
        $userSession = $userData;
        $this->user = $usersTable->get($userSession->id);
        $this->repository = new UserCredentialSourceRepository(
            $request,
            $this->user,
            $usersTable,
            $this->getSerializer(),
        );
    }

    /**
     * Get the user entity.
     *
     * @return \Webauthn\PublicKeyCredentialUserEntity
     */
    protected function getUserEntity(): PublicKeyCredentialUserEntity
    {
        $user = $this->getUser();

        return PublicKeyCredentialUserEntity::create(
            (string)($user->webauthn_username ?? $user->username),
            (string)$user->id,
            (string)$user->first_name,
        );
    }

    /**
     * Get the user.
     *
     * @return mixed|array|null
     */
    public function getUser(): mixed
    {
        return $this->user;
    }

    /**
     * Check if the user has a credential.
     *
     * @return bool
     */
    public function hasCredential(): bool
    {
        return (bool)$this->repository->findAllForUserEntity(
            $this->getUserEntity(),
        );
    }

    /**
     * Check if the user has a credential under any domain, not only the current one.
     *
     * @return bool
     */
    public function hasCredentialOnAnyDomain(): bool
    {
        return $this->repository->hasCredentialOnAnyDomain();
    }

    /**
     * Read the store data.
     *
     * @return \CakeDC\Api\Model\Entity\AuthStore
     */
    public function readStore(): AuthStore
    {
        if ($this->getStoreKey() === '') {
            // no bearer token: nothing can have been stored for this request
            $entity = $this->store->newEmptyEntity();
            $entity->store = [];

            return $entity;
        }
        /** @var \CakeDC\Api\Model\Entity\AuthStore|null $entity */
        $entity = $this->store->find()->where(['id' => $this->getStoreKey()])->first();
        if ($entity === null) {
            $entity = $this->store->newEmptyEntity();
            $entity->id = $this->getStoreKey();
        }
        if (empty($entity->store)) {
            $entity->store = [];
        }

        return $entity;
    }

    /**
     * Save the store data.
     *
     * @param array $data The data to save.
     * @return \CakeDC\Api\Model\Entity\AuthStore|false
     */
    public function saveStore($data): AuthStore|false
    {
        $entity = $this->readStore();
        $entity->store = $data;

        return $this->persistStore($entity);
    }

    /**
     * Save the store entity under the bearer token of the request.
     *
     * @param \CakeDC\Api\Model\Entity\AuthStore $entity The store entity.
     * @return \CakeDC\Api\Model\Entity\AuthStore|false
     * @throws \Cake\Http\Exception\BadRequestException Without a bearer token.
     */
    protected function persistStore(AuthStore $entity): AuthStore|false
    {
        // without a token every such request would share one store entry
        if ($this->getStoreKey() === '') {
            throw new BadRequestException(__d('cake_d_c/api', 'WebAuthn needs a bearer token'));
        }

        return $this->store->save($entity);
    }

    /**
     * Delete the store data.
     *
     * @return bool
     */
    public function deleteStore(): bool
    {
        if ($this->getStoreKey() === '') {
            return false;
        }
        $entity = $this->readStore();

        return $this->store->delete($entity);
    }

    /**
     * Get the store key.
     *
     * @return string
     */
    public function getStoreKey(): string
    {
        $authHeader = $this->request->getHeader('Authorization');
        $authHeader = (string)array_pop($authHeader);

        $options = [
            'tokenPrefix' => 'bearer',
        ];

        return str_ireplace($options['tokenPrefix'] . ' ', '', $authHeader);
    }

    /**
     * Patch the store data.
     *
     * @param \CakeDC\Api\Model\Entity\AuthStore $entity The entity to patch.
     * @param string $name The name of the data.
     * @param array|string $options The options to patch.
     * @return \CakeDC\Api\Model\Entity\AuthStore
     */
    public function patchStore($entity, $name, $options): AuthStore
    {
        $store = (array)$entity->get('store');
        $store['api']['Webauthn2fa'][$this->getDomain()][$name] = $options;
        // set the field as a whole: a change inside the array would not mark it dirty, and an
        // existing row would keep its old value
        $entity->set('store', $store);

        return $entity;
    }

    /**
     * Get the store data.
     *
     * @param \CakeDC\Api\Model\Entity\AuthStore $entity The entity to get data from.
     * @param string $name The name of the data to get.
     * @return mixed|null
     */
    public function getStore(AuthStore $entity, $name): mixed
    {
        $path = self::STORE_PREFIX . '.' . $this->getDomain() . '.' . $name;

        return Hash::get($entity->store ?? [], $path);
    }

    /**
     * Get the current domain.
     *
     * @param bool $replace Whether to replace the domain.
     * @return string
     */
    public function getDomain($replace = true): string
    {
        return RequestParser::getDomain($this->request, $replace);
    }

    /**
     * @param \Webauthn\AttestationStatement\AttestationStatementSupportManager $attestationStatementSupportManager manager instance
     * @return void
     */
    public function setAttestationStatementSupportManager(
        AttestationStatementSupportManager $attestationStatementSupportManager,
    ): void {
        $this->attestationStatementSupportManager = $attestationStatementSupportManager;
    }

    /**
     * @return \Webauthn\AttestationStatement\AttestationStatementSupportManager
     */
    protected function getAttestationStatementSupportManager(): AttestationStatementSupportManager
    {
        if (!$this->attestationStatementSupportManager instanceof AttestationStatementSupportManager) {
            // the manager supports the `none` attestation format, and no other one unless added
            $this->attestationStatementSupportManager = new AttestationStatementSupportManager();
        }

        return $this->attestationStatementSupportManager;
    }

    /**
     * The serializer that reads client responses and stored credentials, and writes options.
     *
     * @return \Symfony\Component\Serializer\Normalizer\NormalizerInterface&\Symfony\Component\Serializer\Normalizer\DenormalizerInterface
     */
    protected function getSerializer(): NormalizerInterface&DenormalizerInterface
    {
        return $this->serializer ??= WebauthnSerializer::create($this->getAttestationStatementSupportManager());
    }

    /**
     * The factory of the checks that a registration or an authentication response must pass.
     *
     * The origin of the response must be HTTPS and its host the relying party id or a subdomain of it.
     *
     * @return \Webauthn\CeremonyStep\CeremonyStepManagerFactory
     */
    protected function getCeremonyStepManagerFactory(): CeremonyStepManagerFactory
    {
        $factory = new CeremonyStepManagerFactory();
        $factory->setAlgorithmManager($this->getAlgorithmManager());
        $factory->setAttestationStatementSupportManager($this->getAttestationStatementSupportManager());
        $factory->setExtensionOutputCheckerHandler($this->createExtensionOutputCheckerHandler());

        return $factory;
    }

    /**
     * The host of the request, which the checks use when the relying party has no id.
     *
     * @return string
     */
    protected function getHost(): string
    {
        return $this->request->getUri()->getHost();
    }

    /**
     * Reads the credential the client sent in the request body.
     *
     * @return \Webauthn\PublicKeyCredential
     * @throws \InvalidArgumentException When the body is not a WebAuthn credential.
     */
    protected function loadPublicKeyCredential(): PublicKeyCredential
    {
        $data = $this->normalizeResponseData((array)$this->request->getData());
        try {
            return $this->getSerializer()->denormalize($data, PublicKeyCredential::class);
        } catch (Throwable $throwable) {
            // malformed base64, JSON or CBOR is a client error, whatever the decoder throws; the
            // actions log this message and answer with a generic one
            throw new InvalidArgumentException('Invalid data provided: ' . $throwable->getMessage(), 0, $throwable);
        }
    }

    /**
     * Rewrites the base64 members of a client response as unpadded base64url.
     *
     * web-auth/webauthn-lib accepts only that form for these members, and clients written for
     * earlier versions may send standard base64 or padding.
     *
     * @param array $data Request body.
     * @return array
     * @throws \InvalidArgumentException When a member is not base64.
     */
    protected function normalizeResponseData(array $data): array
    {
        if (isset($data['id']) && is_string($data['id'])) {
            $data['id'] = Base64Utility::complyEncodedNoPadding($data['id']);
        }
        if (!isset($data['response']) || !is_array($data['response'])) {
            return $data;
        }
        foreach (['clientDataJSON', 'authenticatorData', 'signature', 'userHandle'] as $member) {
            $value = $data['response'][$member] ?? null;
            if (is_string($value) && $value !== '') {
                $data['response'][$member] = Base64Utility::complyEncodedNoPadding($value);
            }
        }

        return $data;
    }

    /**
     * Turns creation or request options into the array sent to the client.
     *
     * Binary members are unpadded base64url, members without a value are left out, and the
     * relying party name is the `appName` setting of the domain.
     *
     * @param \Webauthn\PublicKeyCredentialOptions $options Options.
     * @return array<string, mixed>
     */
    public function getOptionsData(PublicKeyCredentialOptions $options): array
    {
        $data = static::withoutNulls((array)$this->getSerializer()->normalize($options));
        if (isset($data['rp']) && is_array($data['rp']) && $this->appName !== '') {
            $data['rp']['name'] = $this->appName;
        }
        // keep what earlier versions sent, for clients that decode the options strictly:
        // `requireResidentKey` is always there, and an empty credential list is left out
        if (isset($data['authenticatorSelection']) && is_array($data['authenticatorSelection'])) {
            $residentKey = $data['authenticatorSelection']['residentKey'] ?? null;
            $data['authenticatorSelection'] += ['requireResidentKey' => $residentKey === 'required'];
        }
        foreach (['excludeCredentials', 'allowCredentials'] as $list) {
            if (($data[$list] ?? null) === []) {
                unset($data[$list]);
            }
        }

        return $data;
    }

    /**
     * Removes the members that are null, at every level.
     *
     * @param array $data Data.
     * @return array
     */
    protected static function withoutNulls(array $data): array
    {
        foreach ($data as $key => $value) {
            if ($value === null) {
                unset($data[$key]);
            } elseif (is_array($value)) {
                $data[$key] = static::withoutNulls($value);
            }
        }

        return $data;
    }

    /**
     * Stores the challenge of a ceremony under the bearer token of the request.
     *
     * @param string $name Store name of the challenge.
     * @param string $challenge Challenge, as binary.
     * @param bool $reset Whether to drop everything else stored for the token.
     * @return void
     * @throws \Cake\Http\Exception\BadRequestException Without a bearer token.
     */
    protected function storeChallenge(string $name, string $challenge, bool $reset = false): void
    {
        $storeEntity = $this->readStore();
        if ($reset) {
            $storeEntity->store = [];
        }
        $storeEntity = $this->patchStore($storeEntity, $name, Base64Utility::basicEncode($challenge));
        $this->persistStore($storeEntity);
    }

    /**
     * Reads a stored challenge.
     *
     * @param string $name Store name of the challenge.
     * @return string|null The challenge as binary, or null when none is stored.
     */
    protected function readChallenge(string $name): ?string
    {
        $encoded = $this->getStore($this->readStore(), $name);
        if (!is_string($encoded) || $encoded === '') {
            return null;
        }
        try {
            return Base64Utility::basicDecode($encoded);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /**
     * @return \Webauthn\AuthenticationExtensions\ExtensionOutputCheckerHandler
     */
    protected function createExtensionOutputCheckerHandler(): ExtensionOutputCheckerHandler
    {
        return ExtensionOutputCheckerHandler::create();
    }

    /**
     * @return \Cose\Algorithm\Manager
     */
    protected function getAlgorithmManager(): Manager
    {
        if (!$this->algorithmManager instanceof Manager) {
            $this->algorithmManager = Manager::create()->add(
                ES256::create(),
                ES256K::create(),
                ES384::create(),
                ES512::create(),
                RS256::create(),
                RS384::create(),
                RS512::create(),
                PS256::create(),
                PS384::create(),
                PS512::create(),
            );
            // EdDSA (-8) is the WebAuthn Ed25519 algorithm. It needs ext-sodium, and creating it without the
            // extension throws, so a PHP build without sodium offers the other algorithms only. Ed256 (-260)
            // and Ed512 (-261) are not WebAuthn algorithms, no authenticator uses them, and cose-lib warns
            // about them.
            if ($this->isEdDsaSupported()) {
                $this->algorithmManager->add(new EdDSA());
            }
        }

        return $this->algorithmManager;
    }

    /**
     * Whether EdDSA can be used, which needs the sodium extension.
     *
     * @return bool
     */
    protected function isEdDsaSupported(): bool
    {
        return EdDSA::isSupported();
    }
}
