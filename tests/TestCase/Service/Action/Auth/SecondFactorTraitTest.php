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

namespace CakeDC\Api\Test\TestCase\Service\Action\Auth;

use Cake\Http\Exception\BadRequestException;
use Cake\ORM\Entity;
use CakeDC\Api\Service\Action\Auth\SecondFactorTrait;
use CakeDC\Api\TestSuite\TestCase;
use Exception;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Unit tests for the registered second factor checks.
 */
class SecondFactorTraitTest extends TestCase
{
    /**
     * Object using the trait, with public wrappers for its methods.
     */
    protected function subject(): object
    {
        return new class {
            use SecondFactorTrait;

            public function getService(): never
            {
                throw new Exception('the service is not needed');
            }

            public function getUsersTable(): never
            {
                throw new Exception('the users table is not needed');
            }

            public function otp(mixed $identity): bool
            {
                return $this->hasVerifiedOtp($identity);
            }

            public function webauthn(mixed $identity): bool
            {
                return $this->hasWebauthnCredential($identity);
            }

            public function refuse(bool $registered): void
            {
                $this->refuseEnrollmentIf($registered);
            }
        };
    }

    /**
     * @return array<string, array{mixed, bool}>
     */
    public static function otpIdentityProvider(): array
    {
        return [
            'array verified' => [['secret' => 'ABC', 'secret_verified' => true], true],
            'array not verified' => [['secret' => 'ABC', 'secret_verified' => false], false],
            'array without secret' => [['secret' => null, 'secret_verified' => true], false],
            'array without fields' => [['id' => 1], false],
            'entity verified' => [new Entity(['secret' => 'ABC', 'secret_verified' => true]), true],
            'entity not verified' => [new Entity(['secret' => 'ABC', 'secret_verified' => false]), false],
            'no identity' => [null, false],
        ];
    }

    /**
     * Only an identity with a secret that is also verified counts as an OTP factor.
     */
    #[DataProvider('otpIdentityProvider')]
    public function testHasVerifiedOtp(mixed $identity, bool $expected): void
    {
        $this->assertSame($expected, $this->subject()->otp($identity));
    }

    /**
     * An identity with hidden secret fields is still read field by field.
     */
    public function testHasVerifiedOtpReadsHiddenEntityFields(): void
    {
        $entity = new Entity(['secret' => 'ABC', 'secret_verified' => true]);
        $entity->setHidden(['secret', 'secret_verified']);
        $this->assertSame([], $entity->toArray());
        $this->assertTrue($this->subject()->otp($entity));
    }

    /**
     * Without an identity there is no WebAuthn credential and no lookup is made.
     */
    public function testNoWebauthnCredentialWithoutIdentity(): void
    {
        $this->assertFalse($this->subject()->webauthn(null));
    }

    /**
     * Enrollment is refused only while another factor is registered.
     */
    public function testRefuseEnrollmentIf(): void
    {
        $subject = $this->subject();
        $subject->refuse(false);

        $this->expectException(BadRequestException::class);
        $this->expectExceptionMessage('Another second factor is already registered; verify with it instead');
        $subject->refuse(true);
    }
}
