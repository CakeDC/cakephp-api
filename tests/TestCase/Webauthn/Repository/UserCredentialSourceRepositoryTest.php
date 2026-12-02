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

namespace CakeDC\Api\Test\TestCase\Webauthn\Repository;

use Cake\Http\ServerRequest;
use Cake\ORM\TableRegistry;
use CakeDC\Api\Test\Settings;
use CakeDC\Api\TestSuite\TestCase;
use CakeDC\Api\Webauthn\Base64Utility;
use CakeDC\Api\Webauthn\Repository\UserCredentialSourceRepository;
use Symfony\Component\Uid\Uuid;
use Webauthn\CredentialRecord;
use Webauthn\PublicKeyCredentialUserEntity;
use Webauthn\TrustPath\CertificateTrustPath;
use Webauthn\TrustPath\EmptyTrustPath;

/**
 * Class UserCredentialSourceRepositoryTest
 *
 * @package CakeDC\Api\Test\TestCase\Webauthn\Repository
 */
class UserCredentialSourceRepositoryTest extends TestCase
{
    protected array $fixtures = [
        'plugin.CakeDC/Api.Users',
    ];

    /**
     * Builds a repository for the user.
     *
     * @param \Cake\Datasource\EntityInterface $user User entity.
     * @return \CakeDC\Api\Webauthn\Repository\UserCredentialSourceRepository
     */
    protected function getRepository($user): UserCredentialSourceRepository
    {
        $request = new ServerRequest(['environment' => ['HTTP_HOST' => 'example.com']]);

        return new UserCredentialSourceRepository($request, $user, TableRegistry::getTableLocator()->get('CakeDC/Users.Users'));
    }

    /**
     * Builds a credential record.
     *
     * @param string $credentialId Credential id.
     * @return \Webauthn\CredentialRecord
     */
    protected function getCredential(string $credentialId): CredentialRecord
    {
        return CredentialRecord::create(
            $credentialId,
            'public-key',
            ['usb'],
            'none',
            EmptyTrustPath::create(),
            Uuid::fromString('00000000-0000-0000-0000-000000000000'),
            'public-key-data',
            Settings::USER1,
            7,
        );
    }

    public function testSavedCredentialCanBeFound(): void
    {
        $usersTable = TableRegistry::getTableLocator()->get('CakeDC/Users.Users');
        $user = $usersTable->get(Settings::USER1);
        $user->set('additional_data', ['other' => 'kept']);

        $usersTable->saveOrFail($user);

        $this->getRepository($user)->saveCredentialSource($this->getCredential('credential-1'));

        $user = $usersTable->get(Settings::USER1);
        $repository = $this->getRepository($user);
        $found = $repository->findOneByCredentialId('credential-1');
        $this->assertInstanceOf(CredentialRecord::class, $found);
        $this->assertSame('credential-1', $found->publicKeyCredentialId);
        $this->assertSame('public-key-data', $found->credentialPublicKey);
        $this->assertSame(Settings::USER1, $found->userHandle);
        $this->assertSame(['usb'], $found->transports);
        $this->assertSame(7, $found->counter);
        $this->assertNull($repository->findOneByCredentialId('credential-2'));

        $additionalData = $user->get('additional_data');
        $this->assertSame('kept', $additionalData['other']);
        $this->assertArrayHasKey('webauthn_credentials', $additionalData['api'][$repository->getDomain()]);
    }

    public function testSavedCredentialKeepsTheShapeOfEarlierVersions(): void
    {
        $usersTable = TableRegistry::getTableLocator()->get('CakeDC/Users.Users');
        $user = $usersTable->get(Settings::USER1);
        $repository = $this->getRepository($user);
        $repository->saveCredentialSource($this->getCredential('credential-1'));

        $key = Base64Utility::basicEncode('credential-1');
        $stored = $repository->getUserData($usersTable->get(Settings::USER1));
        $this->assertSame([$key], array_keys($stored));
        // unpadded base64url values, a 36 character AAGUID, and a trust path named by its class:
        // the entry 13.x wrote, which its PublicKeyCredentialSource::createFromArray() can read back
        $this->assertSame($key, $stored[$key]['publicKeyCredentialId']);
        $this->assertSame(Base64Utility::basicEncode('public-key-data'), $stored[$key]['credentialPublicKey']);
        $this->assertSame(Base64Utility::basicEncode(Settings::USER1), $stored[$key]['userHandle']);
        $this->assertSame('public-key', $stored[$key]['type']);
        $this->assertSame(['usb'], $stored[$key]['transports']);
        $this->assertSame('none', $stored[$key]['attestationType']);
        $this->assertSame(['type' => EmptyTrustPath::class], $stored[$key]['trustPath']);
        $this->assertSame('00000000-0000-0000-0000-000000000000', $stored[$key]['aaguid']);
        $this->assertSame(7, $stored[$key]['counter']);
    }

    public function testCertificateTrustPathIsStoredWithItsClass(): void
    {
        // an application that adds attestation formats gets certificate trust paths
        $usersTable = TableRegistry::getTableLocator()->get('CakeDC/Users.Users');
        $user = $usersTable->get(Settings::USER1);
        $repository = $this->getRepository($user);
        $record = $this->getCredential('credential-1');
        $record->trustPath = CertificateTrustPath::create(['certificate-1', 'certificate-2']);

        $repository->saveCredentialSource($record);

        $stored = $repository->getUserData($usersTable->get(Settings::USER1));
        $this->assertSame(
            ['type' => CertificateTrustPath::class, 'x5c' => ['certificate-1', 'certificate-2']],
            $stored[Base64Utility::basicEncode('credential-1')]['trustPath'],
        );

        $found = $this->getRepository($usersTable->get(Settings::USER1))->findOneByCredentialId('credential-1');
        $this->assertInstanceOf(CertificateTrustPath::class, $found->trustPath);
        $this->assertSame(['certificate-1', 'certificate-2'], $found->trustPath->certificates);
    }

    public function testCredentialStoredByEarlierVersionsIsRead(): void
    {
        // the entry web-auth/webauthn-lib 4.4 wrote through PublicKeyCredentialSource::jsonSerialize()
        $key = Base64Utility::basicEncode('credential-1');
        $usersTable = TableRegistry::getTableLocator()->get('CakeDC/Users.Users');
        $user = $usersTable->get(Settings::USER1);
        $user->set('additional_data', ['api' => ['example$com' => ['webauthn_credentials' => [$key => [
            'publicKeyCredentialId' => $key,
            'type' => 'public-key',
            'transports' => [],
            'attestationType' => 'none',
            'trustPath' => ['type' => EmptyTrustPath::class],
            'aaguid' => '00000000-0000-0000-0000-000000000000',
            'credentialPublicKey' => Base64Utility::basicEncode('public-key-data'),
            'userHandle' => Base64Utility::basicEncode(Settings::USER1),
            'counter' => 3,
            'otherUI' => null,
        ]]]]]);
        $repository = $this->getRepository($user);

        $found = $repository->findOneByCredentialId('credential-1');
        $this->assertInstanceOf(CredentialRecord::class, $found);
        $this->assertSame('credential-1', $found->publicKeyCredentialId);
        $this->assertSame('public-key-data', $found->credentialPublicKey);
        $this->assertSame(Settings::USER1, $found->userHandle);
        $this->assertSame(3, $found->counter);
        $this->assertInstanceOf(EmptyTrustPath::class, $found->trustPath);

        $all = $repository->findAllForUserEntity(PublicKeyCredentialUserEntity::create('user-1', Settings::USER1, 'User'));
        $this->assertCount(1, $all);
        $this->assertSame('credential-1', $all[0]->publicKeyCredentialId);
        // another user's entity gets none of them
        $this->assertSame([], $repository->findAllForUserEntity(PublicKeyCredentialUserEntity::create('x', 'other-id', 'X')));
    }

    public function testPatchUserDataKeepsOtherDomains(): void
    {
        $user = TableRegistry::getTableLocator()->get('CakeDC/Users.Users')->newEmptyEntity();
        $user->set('additional_data', ['api' => ['other.com' => ['webauthn_credentials' => ['a' => []]]]]);

        $repository = $this->getRepository($user);
        $repository->patchUserData($user, ['b' => []]);

        $this->assertSame(['b' => []], $repository->getUserData($user));
        $this->assertSame(['a' => []], $user->get('additional_data')['api']['other.com']['webauthn_credentials']);
    }
}
