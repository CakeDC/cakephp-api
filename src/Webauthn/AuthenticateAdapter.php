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
use Webauthn\AuthenticatorAssertionResponse;
use Webauthn\AuthenticatorAssertionResponseValidator;
use Webauthn\AuthenticatorSelectionCriteria;
use Webauthn\CredentialRecord;
use Webauthn\PublicKeyCredentialRequestOptions;

class AuthenticateAdapter extends BaseAdapter
{
    /**
     * Store name of the authentication challenge.
     */
    protected const CHALLENGE = 'authenticateChallenge';

    /**
     * Creates the authentication options and stores their challenge for verifyResponse().
     *
     * Everything else stored for the bearer token, such as a registration challenge, is dropped.
     *
     * @return \Webauthn\PublicKeyCredentialRequestOptions
     * @throws \Cake\Http\Exception\BadRequestException Without a bearer token.
     */
    public function getOptions(): PublicKeyCredentialRequestOptions
    {
        $challenge = random_bytes(32);
        $options = $this->buildOptions($challenge);
        $this->storeChallenge(static::CHALLENGE, $challenge, true);

        return $options;
    }

    /**
     * Builds the authentication options for a challenge.
     *
     * Everything but the challenge comes from the settings and the credentials of the user, so
     * verifyResponse() builds the same options again from the stored challenge.
     *
     * @param string $challenge Challenge, as binary.
     * @return \Webauthn\PublicKeyCredentialRequestOptions
     */
    protected function buildOptions(string $challenge): PublicKeyCredentialRequestOptions
    {
        $allowedCredentials = [];
        foreach ($this->repository->findAllForUserEntity($this->getUserEntity()) as $credential) {
            $allowedCredentials[] = $credential->getPublicKeyCredentialDescriptor();
        }

        return PublicKeyCredentialRequestOptions::create(
            $challenge,
            $this->rpEntity->id,
            $allowedCredentials,
            AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_PREFERRED,
        );
    }

    /**
     * Verify the authentication response and store the updated credential, with its new counter.
     *
     * @return \Webauthn\CredentialRecord
     * @throws \Cake\Http\Exception\BadRequestException When no options were requested, the body is not
     *   an authentication response, or the credential is not one of the user.
     * @throws \InvalidArgumentException When the body is not a WebAuthn credential.
     * @throws \Webauthn\Exception\WebauthnException When the response does not pass the checks.
     */
    public function verifyResponse(): CredentialRecord
    {
        $challenge = $this->readChallenge(static::CHALLENGE);
        // without the challenge there is nothing to verify against
        if ($challenge === null) {
            throw new BadRequestException(__d('cake_d_c/api', 'Request the authentication options first'));
        }
        $options = $this->buildOptions($challenge);

        $publicKeyCredential = $this->loadPublicKeyCredential();
        $response = $publicKeyCredential->response;
        if (!$response instanceof AuthenticatorAssertionResponse) {
            throw new BadRequestException(
                __d('cake_d_c/api', 'Could not validate credential response for authentication'),
            );
        }
        // the library checks the response against the credential it is given, so find it here
        $credential = $this->repository->findOneByCredentialId($publicKeyCredential->rawId);
        if (!$credential instanceof CredentialRecord) {
            throw new BadRequestException(__d('cake_d_c/api', 'The credential is not registered'));
        }

        $credential = $this->createAssertionResponseValidator()->check(
            $credential,
            $response,
            $options,
            $this->getHost(),
            $this->getUserEntity()->id,
        );
        $this->repository->saveCredentialSource($credential);

        return $credential;
    }

    /**
     * @return \Webauthn\AuthenticatorAssertionResponseValidator
     */
    protected function createAssertionResponseValidator(): AuthenticatorAssertionResponseValidator
    {
        return AuthenticatorAssertionResponseValidator::create(
            $this->getCeremonyStepManagerFactory()->requestCeremony(),
        );
    }
}
