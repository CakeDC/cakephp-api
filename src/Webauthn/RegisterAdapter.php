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

use Cake\Http\Exception\BadRequestException;
use Webauthn\AuthenticatorAttestationResponse;
use Webauthn\AuthenticatorAttestationResponseValidator;
use Webauthn\AuthenticatorSelectionCriteria;
use Webauthn\CredentialRecord;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialParameters;

class RegisterAdapter extends BaseAdapter
{
    /**
     * Store name of the registration challenge.
     */
    protected const CHALLENGE = 'registerChallenge';

    /**
     * Creates the registration options and stores their challenge for verifyResponse().
     *
     * @return \Webauthn\PublicKeyCredentialCreationOptions
     * @throws \Cake\Http\Exception\BadRequestException Without a bearer token.
     */
    public function getOptions(): PublicKeyCredentialCreationOptions
    {
        $challenge = random_bytes(16);
        $options = $this->buildOptions($challenge);
        $this->storeChallenge(static::CHALLENGE, $challenge);

        return $options;
    }

    /**
     * Builds the registration options for a challenge.
     *
     * Everything but the challenge comes from the settings and the user, so verifyResponse()
     * builds the same options again from the stored challenge.
     *
     * @param string $challenge Challenge, as binary.
     * @return \Webauthn\PublicKeyCredentialCreationOptions
     */
    protected function buildOptions(string $challenge): PublicKeyCredentialCreationOptions
    {
        return PublicKeyCredentialCreationOptions::create(
            $this->rpEntity,
            $this->getUserEntity(),
            $challenge,
            $this->getPubKeyCredParams(),
            AuthenticatorSelectionCriteria::create(),
            PublicKeyCredentialCreationOptions::ATTESTATION_CONVEYANCE_PREFERENCE_NONE,
        );
    }

    /**
     * @return array<\Webauthn\PublicKeyCredentialParameters>
     */
    protected function getPubKeyCredParams(): array
    {
        $list = [];
        foreach ($this->getAlgorithmManager()->all() as $algorithm) {
            $list[] = PublicKeyCredentialParameters::createPk($algorithm::identifier());
        }

        return $list;
    }

    /**
     * Verify the registration response and store the new credential.
     *
     * @return \Webauthn\CredentialRecord
     * @throws \Cake\Http\Exception\BadRequestException When no options were requested, the body is not
     *   a registration response, or the credential is already registered.
     * @throws \InvalidArgumentException When the body is not a WebAuthn credential.
     * @throws \Webauthn\Exception\WebauthnException When the response does not pass the checks.
     */
    public function verifyResponse(): CredentialRecord
    {
        $challenge = $this->readChallenge(static::CHALLENGE);
        // without the challenge there is nothing to verify against
        if ($challenge === null) {
            throw new BadRequestException(__d('cake_d_c/api', 'Request the registration options first'));
        }
        $options = $this->buildOptions($challenge);

        $response = $this->loadPublicKeyCredential()->response;
        if (!$response instanceof AuthenticatorAttestationResponse) {
            throw new BadRequestException(
                __d('cake_d_c/api', 'Could not create credential response for registration'),
            );
        }

        $validator = AuthenticatorAttestationResponseValidator::create(
            $this->getCeremonyStepManagerFactory()->creationCeremony(),
        );
        $credential = $validator->check($response, $options, $this->getHost());
        // the library no longer refuses a credential id that is already registered
        if ($this->repository->findOneByCredentialId($credential->publicKeyCredentialId) instanceof CredentialRecord) {
            throw new BadRequestException(__d('cake_d_c/api', 'The credential is already registered'));
        }
        $this->repository->saveCredentialSource($credential);

        return $credential;
    }
}
