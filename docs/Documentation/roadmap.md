Roadmap
=======

This page lists work that is known but not done yet. Items for 14.1 can ship in a minor release; items for 15.0 break backward compatibility.

14.1
----

### Two-factor authentication

- **Meaning of `hasRegistered2fa`.** In the `auth/two_factor_auth` response, `hasRegistered2fa` is true only when the user has registered both OTP and WebAuthn. Since 13.0.1 a user can enroll only one factor through the plugin, so it is false for nearly every user. Decide whether it should mean "any factor", then document it and add a test for the single-factor case.
- **Allowed WebAuthn origins.** A WebAuthn response is accepted from the relying party id and from every HTTPS subdomain of it. Add an `Api.Webauthn2fa.<domain>` setting that lists the allowed origins and pass it to the library's allowed-origins check. The check used today is deprecated in web-auth/webauthn-lib 5.2 and removed in 6.0, and a list of origins also allows a plain `http://localhost` origin in development.

### Tests

- Cover the `WrongPasswordException` branch of `ResetPasswordAction::changePassword()`.
- `ResetPasswordAction` catches `UserAlreadyActiveException`, which the reset flow does not seem to throw. Confirm this, then remove the catch or cover it with a test.

### Development tools

- PHPStan runs at level 5 with no errors. Level 6 reports about 430 errors, almost all of them missing iterable value types in docblocks. Fix them and raise the level.
- Decide whether Rector stays a CI gate.

15.0
----

- Add native parameter and return types to the remaining public and protected signatures. The type sniffs in `phpcs.xml` and the type rules in `rector.php` are off until then, because adding them breaks app subclasses.
- `OptionsHandlerExtension::onDispatch()` always returns null since 14.0; declare it `void`.
- Remove the auth layer deprecated in 14.0: `CakeDC\Api\Service\Auth\Auth`, `CakeDC\Api\Service\Auth\AuthenticateTrait`, `CakeDC\Api\Service\Action\Extension\AuthenticationExtension`, and `Action::$Auth`, `Action::initializeAuth()` and `Action::authConfig()`. See [Upgrading](upgrading.md#deprecated-in-140).
