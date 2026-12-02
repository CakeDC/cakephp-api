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

use RuntimeException;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Webauthn\AttestationStatement\AttestationStatementSupportManager;
use Webauthn\Denormalizer\WebauthnSerializerFactory;

/**
 * Builds the serializer of web-auth/webauthn-lib, which reads client responses and stored
 * credentials and writes options and credentials as arrays.
 */
class WebauthnSerializer
{
    /**
     * @param \Webauthn\AttestationStatement\AttestationStatementSupportManager|null $manager Attestation
     *   formats to accept; only `none` when null.
     * @return \Symfony\Component\Serializer\Normalizer\NormalizerInterface&\Symfony\Component\Serializer\Normalizer\DenormalizerInterface
     * @throws \RuntimeException When the library's serializer cannot work with arrays.
     */
    public static function create(
        ?AttestationStatementSupportManager $manager = null,
    ): NormalizerInterface&DenormalizerInterface {
        $serializer = (new WebauthnSerializerFactory($manager ?? new AttestationStatementSupportManager()))->create();
        // the factory declares the serialize/deserialize interface only; arrays need these two
        if (!$serializer instanceof NormalizerInterface || !$serializer instanceof DenormalizerInterface) {
            throw new RuntimeException('The WebAuthn serializer cannot normalize and denormalize');
        }

        return $serializer;
    }
}
