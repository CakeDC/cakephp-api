<?php

namespace CakeDC\Api\Test\TestCase\Rector\Fixture;

use CakeDC\Api\Service\Action\Auth\Webauthn2faRegisterAction;

class StrictWebauthn2faRegisterAction extends Webauthn2faRegisterAction
{
    protected function _hasWebauthnCredential($identity): bool
    {
        return parent::_hasWebauthnCredential($identity) || $this->_hasVerifiedOtp($identity);
    }

    protected function _refuseEnrollmentIf(bool $otherFactorRegistered): void
    {
        parent::_refuseEnrollmentIf($otherFactorRegistered);
    }
}

?>
-----
<?php

namespace CakeDC\Api\Test\TestCase\Rector\Fixture;

use CakeDC\Api\Service\Action\Auth\Webauthn2faRegisterAction;

class StrictWebauthn2faRegisterAction extends Webauthn2faRegisterAction
{
    protected function hasWebauthnCredential($identity): bool
    {
        return parent::hasWebauthnCredential($identity) || $this->hasVerifiedOtp($identity);
    }

    protected function refuseEnrollmentIf(bool $otherFactorRegistered): void
    {
        parent::refuseEnrollmentIf($otherFactorRegistered);
    }
}

?>
