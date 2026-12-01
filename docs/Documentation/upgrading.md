Upgrading to 14.x
=================

This page lists what an application must check or change when it upgrades to 14.x. The full list of changes is in the [CHANGELOG](../../CHANGELOG.md).

- From 13.x (13.0.0 or 13.0.1): read [Upgrading from 13.x](#upgrading-from-13x).
- From 12.x: read [Upgrading from 12.x](#upgrading-from-12x) first, then [Upgrading from 13.x](#upgrading-from-13x). Both apply.

```bash
composer require cakedc/cakephp-api:^14.0
```

Upgrading from 13.x
-------------------

14.x supports the same CakePHP (5.4 or newer) and PHP (8.3 or newer) versions as 13.x.

### Requirements

- `cakedc/users` 17.1 or newer (13.x allowed 17.0). `cakephp/authentication` 4.2 or newer is now required directly; 13.x got it through `cakedc/users`.
- `firebase/php-jwt` 7. Version 6 is no longer allowed.
- `crustum/cakephp-attribute-resolver` 1.0.3 or newer (13.x allowed 1.0.0). Older versions can read the same attribute twice, which doubles the path of an `#[ApiScope]`.
- `lcobucci/jwt` and `lcobucci/clock` are no longer required. The plugin signs its JWT tokens with `firebase/php-jwt`, which already verified them. The tokens are the same, byte for byte, and tokens issued before the upgrade stay valid, so clients notice nothing. Two things can concern your code:
  - If it uses `Lcobucci\JWT` or `lcobucci/clock` itself, for example in an override of `generateAccessToken()` or `generateRefreshToken()`, add the package to your own `composer.json`. `lcobucci/clock` 3 can now be installed, which the plugin's `<2.3.0` limit prevented.
  - A JWT secret shorter than 64 bytes is still refused when a token is issued, but with an `InvalidArgumentException`. A `catch` of `Lcobucci\JWT\Signer\InvalidKeyProvided` no longer matches; a `catch` of `InvalidArgumentException` still does.

### Removed classes

| Removed | Use instead |
| --- | --- |
| `CakeDC\Api\Plugin` | `CakeDC\Api\ApiPlugin`. `addPlugin('CakeDC/Api')` already loads `ApiPlugin`, so only code that names the old class changes. |
| `CakeDC\Api\Middleware\RequestHandlerMiddleware` | `Cake\Http\Middleware\BodyParserMiddleware`, which it only extended. Update `Api.Middleware` if your config lists the old class; the plugin's own `config/api.php` already uses `BodyParserMiddleware`. |

The [Rector set](#automated-upgrade-with-rector) replaces both classes in your code.

### Members with a pre-13.0 name now fail

13.0.0 dropped the leading underscore from protected members of the plugin classes, see [Renamed protected members](#renamed-protected-members). A subclass that still declares an old name, such as `_getEntitiesQuery()` or `$_table`, is never called or read in 13.x, so for example a query scope silently stops applying.

Since 14.0 the constructors of actions, services, extensions, renderers and parsers throw a `CakeException` that lists the members of your classes that still override an old name. Rename them by hand or with the [Rector set](#automated-upgrade-with-rector).

Where to look for the message: for an action or an action extension it is the API answer, an error with code 500. For a service, a service extension, a renderer or a parser the service cannot be built, so the exception goes to the error handling of your application: the error log, and the error page in debug mode.

- A member is reported when the plugin class that your class extends has the new name, or when a plugin trait that your class uses has it. So `_getEntitiesQuery()` is reported in a subclass of `CrudAction`, also when it comes from a trait of your application, and `_sortField()` is reported in an extension that uses `SortableTrait`.
- Private members are not reported, and neither are old names that this plugin code does not have. An action that extends `Action` can therefore use the `ReCaptchaTrait` of cakedc/auth or cakedc/users, which still declare `_getReCaptchaInstance()`.
- Classes of the other kinds are not checked. For example, an override of `ApiRbac::_matchPermission()`, `ApiConfigProvider::_loadPermissions()`, `ParseApiRequestMiddleware::_matchRequest()`, or of a member of `ConfigReader`, `ServiceLocator`, `ServiceRegistry`, the extension registries, `Result`, `Auth` or `IntegrationTestCase` is still silently unused. Check every class of the list below that is not an action, service, extension, renderer or parser by hand.
- If the check refuses a class you cannot change, for example a class of another package, set `Api.legacyMemberGuard` to the boolean `false` in the configuration of your application (`config/app.php`, `Application::bootstrap()` or a file listed in `Api.config`). That turns the check off for every class. Any other value, such as the string `'false'` from an environment variable, leaves it on.

### Changed signatures

| Member | Change |
| :----- | :----- |
| `OtpVerifyGetAction::onVerifyGetSecret()` | `onVerifyGetSecret($user): string`. The parameter is no longer typed `array`, because the identity is an entity; an override that types `$user` as `array` stops PHP with a fatal error. |
| `JwtRefreshAction::$payload` | An array, not an object. This changed in 13.0.1, so only an upgrade from 13.0.0 or 12.x sees it. |
| `SecondFactorTrait::hasVerifiedOtp()`, `SecondFactorTrait::hasWebauthnCredential()` | The parameter is typed `EntityInterface\|array\|null`. A call with an identity of another type stops with a `TypeError`. |

### Deprecated in 14.0

These still work in 14.x and will be removed in 15.0.0. They are left over from the auth layer that cakephp/authentication replaced in 10.0.

| Deprecated | Use instead |
| --- | --- |
| `CakeDC\Api\Service\Auth\Auth`, `Action::$Auth`, `Action::initializeAuth()`, `Action::authConfig()` | The `AuthenticationMiddleware` in `Api.Middleware` and the RBAC rules in `api_permissions.php`. |
| `CakeDC\Api\Service\Auth\AuthenticateTrait` | `Action::getIdentity()`, or the request's `identity` attribute. |
| `CakeDC\Api\Service\Action\Extension\AuthenticationExtension` | The `AuthenticationMiddleware`. Enabling the extension now raises a deprecation warning. |

`$this->Auth->allow(...)` in an action has never controlled access: nothing reads the allow list. An endpoint is public only through a rule in `api_permissions.php`: one with `'bypassAuth' => true`, or one whose `allowed` value is a callable or a `Rule` that returns true without checking the user. So you can delete these calls. The plugin's own actions no longer make them.

`LoginAction` now reads the identity with `Action::getIdentity()`, from the `identity` attribute of the request, and no longer through `$this->Auth`. An `identityAttribute` that an `authConfig()` override sets no longer applies to the login.

The plugin's `config/api.php` changed in the same area. None of these settings was ever read, so removing them from your own configuration changes nothing:

- `Api.Jwt.enabled` is removed. The JWT actions (`jwt_login`, `jwt_refresh`) and the JWT authenticator are always registered; the rules in `config/api_permissions.php` decide who may call them.
- `require_ssl`, under the `Auth` settings of the default action (`authenticate` > `CakeDC/Api.Token`), is removed. The plugin has no HTTPS check; enforce HTTPS in your application or web server.
- The comment that called `'allow' => '*'` in those `Auth` settings the switch for public access is corrected. Removing that line secures nothing: access is decided by the authentication middleware and by the rules in `config/api_permissions.php`. Check that file if you relied on the comment.

### Sort and ExtendedSort

- The new `order` setting gives a default order. It is appended after the request sort as a tie-breaker. See [Extensions](extensions.md).
- Ignored sort fields and invalid ExtendedSort JSON are logged at `debug` level with the `api` scope.
- An ExtendedSort entry with an order that is not a string now sorts ascending. 13.x skipped the entry.
- `SortableTrait` has the new protected methods `order()`, `logIgnoredSort()`, `logValue()` and `ignoredSortField()`. A subclass of `SortExtension` or `ExtendedSortExtension` that already declares a method with one of these names must give it a compatible signature, or rename it.

### JWT and two-factor authentication

- `Api.Jwt.RefreshToken.maxSessionLifetime` (seconds, default `null` = unlimited) is new. It ends a session that long after login or after completing the second factor, however often it is refreshed. Refresh tokens issued by 13.x or older carry no `auth_time` claim, so they are refused once that setting is on. Set it to `null`, a positive integer or a string of digits. Any other value except `false`, such as `0` or a negative number, does not mean unlimited: every refresh then fails with an `InvalidArgumentException`.
- A failed WebAuthn verification now returns code 401 (`webauthn2fa_auth`) or 400 (`webauthn2fa_register`) with a generic message, instead of code 500 with the library's reason. Clients that matched messages such as `Invalid signature` should check the code instead.
- WebAuthn registration and authentication options need a bearer token and are answered with code 400 without one.
- WebAuthn no longer offers or verifies the non-standard `Ed256` (-260) and `Ed512` (-261) algorithms; `EdDSA` (Ed25519, -8) is offered instead. No known authenticator uses them, so few or no keys are affected. A key registered with one of them on 13.x can no longer log in: the login is refused with code 401. Its user cannot register a new key either, because registration is refused while the user has a credential. To let such a user register again, remove the credential from `additional_data.api.<domain>.webauthn_credentials` of the user; its `credentialPublicKey` names algorithm -260 or -261.
- `EdDSA` needs the PHP `sodium` extension, which PHP builds include by default. Without it, WebAuthn offers and verifies the other algorithms (ES256, RS256 and the rest) and leaves `EdDSA` out.
- A missing or non-scalar `code` in `otp_verify_check` is an invalid code, not an HTTP 500.

### WebAuthn with web-auth/webauthn-lib 5

Applications that use the WebAuthn endpoints install the new library version:

```bash
composer require web-auth/webauthn-lib:^5.3.13
```

Remove any `policy.advisories` or `audit.ignore` entry your `composer.json` has for `web-auth/webauthn-lib` or `web-auth/metadata-service`; it is no longer needed.

What stays the same:

- Registered keys keep working. Stored credentials are read as they are.
- The endpoints, and the JSON that clients receive and send. Responses in standard base64 are still accepted, and the relying party name is still the `appName` setting of the domain.
- Going back to 13.x: credentials saved by 14.x are written in a form that 13.x reads.

What changes:

- A registration or login that was started before the deploy must be started again. Between the two requests only the challenge is stored now, not a serialized options object.
- A response sent from a cross-origin frame (one that carries `topOrigin`) is refused.
- A domain without an `Api.Webauthn2fa.<domain>` entry is answered with code 400, "WebAuthn is not configured for this domain".
- `cakedc/users` 17.1 or newer is required. It uses the same `web-auth/webauthn-lib` version, so its WebAuthn pages and the WebAuthn endpoints of this plugin work in the same application. `cakedc/users` 17.0 was written for `web-auth/webauthn-lib` 4.x.

If your application extends the WebAuthn classes of the plugin:

| Class or method | Change |
| :-------------- | :----- |
| `CakeDC\Api\Webauthn\PublicKeyCredentialLoader` | Removed. `BaseAdapter::loadPublicKeyCredential()` reads the client response |
| `BaseAdapter::createPublicKeyCredentialLoader()` | Removed. Use `getSerializer()` and `getCeremonyStepManagerFactory()` |
| `RegisterAdapter::verifyResponse()`, `AuthenticateAdapter::verifyResponse()` | Return a `Webauthn\CredentialRecord` instead of a `PublicKeyCredentialSource` |
| `UserCredentialSourceRepository` | No longer implements `Webauthn\PublicKeyCredentialSourceRepository`, which the library removed. `findOneByCredentialId()`, `findAllForUserEntity()` and `saveCredentialSource()` work with `CredentialRecord` |
| `Webauthn2faRegisterOptionsAction::execute()`, `Webauthn2faAuthOptionsAction::execute()` | Return `array`, from `BaseAdapter::getOptionsData()` |
| Auth store entries `registerOptions`, `authenticateOptions` | Replaced by `registerChallenge` and `authenticateChallenge` |
| `BaseAdapter::saveStore()`, `readStore()`, `deleteStore()` | For a request without a bearer token: `saveStore()` throws a `BadRequestException`, `readStore()` returns a new, empty entity, and `deleteStore()` returns `false` |
| `UserCredentialSourceRepository::__construct()` | Takes the WebAuthn serializer as an optional fourth argument |

### Versioning

With `useVersioning`, a version or URL without its own service class is now served by the unversioned service class of the application before `FallbackService`. In 13.x such a request, for example `/api/v2/articles`, reached `FallbackService`, so the default CRUD actions of the table were exposed instead of the actions of your `ArticlesService`. With `Api.defaultVersion` set, a URL without a version now reports that version and gets its `Api.Service` options.

Options are read as follows:

- Two kinds of version read the unversioned `Api.Service.<service>` keys together with the keys under the version (`Api.Service.v1.<service>` and `Api.Service.v1.default`): the default version, and a version that has no service class of its own for the service, which the unversioned class serves. So an option set for the service, such as an extension that scopes the query, cannot be skipped by asking for another version number. On a conflict the keys under the version win, also `Api.Service.v1.default` over an unversioned key of the service. Lists differ by level:
  - In action options (`Action.*`), list values are joined, not replaced: `sortableFields` and `Extension` lists under both keys add up.
  - In service `options`, a key under the version replaces the unversioned key whole, an `Extension` list included. Repeat under the version the service extensions that must keep running.
- A version with its own service class, such as `Service/v2/ArticlesService`, reads only the keys under its version and `Api.Service.default`, unless it is the default version.

This changes three cases against 13.x; check them if your configuration has keys both under `Api.Service.<service>` and under a version:

| URL | 13.x read | 14.x reads |
| --- | --- | --- |
| Without a version, with `Api.defaultVersion` set: `/api/articles` | Only the unversioned keys | The unversioned keys and the keys of the default version |
| Names the default version: `/api/v1/articles` | Only the keys of that version | The keys of that version and the unversioned keys |
| Names a version without its own service class: `/api/v7/articles` | Only the keys of that version, and `FallbackService` served it | The keys of that version and the unversioned keys |

For the last two cases, an unversioned setting that loosens a check, such as `checkPermissions => false` for CrudRelations or a longer `sortableFields` list, now also applies to those URLs.

### Other behaviour changes

- `RegisterAction` dispatches `Users.Global.afterRegister` after saving the user. It used to dispatch `Users.Global.beforeRegister` a second time; listeners that relied on that second call must listen to `Users.Global.afterRegister`.
- `FileRenderer` answers 404, not 400, for a missing file.
- Paginate and CursorPaginate: a `limit` or `count` below 1 falls back to the configured maximum, and a `page` below 1 to the first page.
- A role that is not a string, such as a role from an integer column, is matched as its string form instead of failing with a `TypeError`. A role mapped to an enum is matched by the value of its case. Any other role, such as an array, is denied and logged as a warning; it does not fall back to `default_role`.
- `OptionsHandlerExtension` sets its result on the event; its listener returns null.
- A service that cannot be built, for example because of a wrong setting or a missing extension class, is no longer answered with an empty HTTP 400. The exception is passed on to the error handling of your application, which logs it and answers with a 500. An `UnauthenticatedException` thrown before the service is built is still answered with an empty HTTP 400.
- Attribute routes: `patterns`, `pass`, `name` and `defaults` of `#[ApiRoute]` and the verb attributes, and `patterns` and `defaults` of `#[ApiScope]`, were ignored in 13.x and now take effect. A route with a pattern no longer matches URLs that the pattern excludes.
- An action that has a transformer and returns an empty list now answers with an empty list. 13.x passed the empty array to the transformer as one item.

### Optional packages

| Package | Change |
| --- | --- |
| `league/flysystem` | Version 3 (^3.35.3) instead of 1. The result `filesystem` must be a `League\Flysystem\FilesystemOperator`, `FlysystemRenderer::deliverAsset()` takes the filesystem and the path, and `getFile()` is removed. Storage errors other than a missing file now produce an error response instead of a 404. |
| `robthree/twofactorauth` | Version 3 (^3.0.1) instead of 1. `OneTimePasswordAuthenticator.qrcodeprovider` must not be null, or every OTP action fails; the `cakedc/users` default config sets one. `endroid/qr-code` 5 and 6 are supported. |
| `web-auth/webauthn-lib` | Version 5 (^5.3.13) instead of 4.x. It has no open security advisory, and it brings `symfony/serializer`, `symfony/property-info` and `symfony/property-access`. See [WebAuthn with web-auth/webauthn-lib 5](#webauthn-with-web-authwebauthn-lib-5). |
| `google/recaptcha` | ^1.3 or ^2.1. A missing or non-string response token now fails validation. |
| `cakephp/migrations` | Needed to run the plugin migrations, ^4.5 or ^5.0. |

Composer `conflict` rules block versions outside these ranges.

Upgrading from 12.x
-------------------

The changes in this section shipped in 13.0.0 and 13.0.1. After them, apply [Upgrading from 13.x](#upgrading-from-13x).

### Automated upgrade with Rector

The plugin ships a [Rector](https://getrector.com) set that does the mechanical part of this upgrade in your application code:

- It renames the members listed under [Renamed protected members](#renamed-protected-members), except those of `CachedApiRbac`, in your subclasses, in their `parent::`, `$this->`, `self::` and `static::` calls, and in calls on variables whose type Rector knows.
- It replaces the removed `CakeDC\Api\Plugin` and `CakeDC\Api\Middleware\RequestHandlerMiddleware` classes.
- It adds the native return types that overrides now need, and the types of redeclared properties.

Install 14.x first, so that Rector reads the new signatures, and Rector 2:

```bash
composer require cakedc/cakephp-api:^14.0
composer require --dev rector/rector:^2.6
```

Add the set to the `rector.php` of your application:

```php
use Rector\Config\RectorConfig;

return RectorConfig::configure()
    ->withPaths([__DIR__ . '/src', __DIR__ . '/tests'])
    ->withSets([__DIR__ . '/vendor/cakedc/cakephp-api/config/rector/cakephp-api-13.php']);
```

Run `vendor/bin/rector process --dry-run`, review the diff, then run `vendor/bin/rector process`. Added types are written fully qualified, such as `\Cake\Datasource\ResultSetInterface`; add `->withImportNames()` to the configuration, or run phpcbf, to import them.

The set does not change:

- calls on variables whose type Rector cannot infer, such as `$action->_getEntitiesQuery()` on an untyped `$action`; the `CakeException` described under [Members with a pre-13.0 name now fail](#members-with-a-pre-130-name-now-fail) still reports overrides with an old name;
- class names written as strings, for example in `Api.Middleware`;
- the configuration and behaviour changes described in the rest of this page.

### Requirements

- PHP 8.3 or newer (12.x required 8.2).
- CakePHP 5.4 or newer (12.x required 5.1).
- `cakedc/users` 17.1 or newer (12.x required 16) and `cakephp/authentication` 4.2 or newer (12.x got 3.x through `cakedc/users` 16).

### Renamed protected members

Protected (and a few public) methods and properties of the plugin classes lost their leading underscore: `_getEntitiesQuery()` is now `getEntitiesQuery()`, `$_table` is now `$table`, and so on. Nothing else about them changed.

Rename the members your subclasses override or set. This matters most for hooks such as `getEntitiesQuery()`: an override that keeps the old name is never called, so for example a query scope stops applying.

| Class | Members whose leading `_` was dropped |
| :---- | :---- |
| `CakeDC\Api\Middleware\ParseApiRequestMiddleware` | `_matchRequest()` |
| `CakeDC\Api\Rbac\ApiRbac` | `_matchPermission()`, `_terminalKeysLast()`, `_matchOrAsterisk()`, `_camelizeByChars()`, `_startsWith()` |
| `CakeDC\Api\Rbac\CachedApiRbac` | `_loadPermissionsMap()`, `_cacheKey()`, `_keyData()`, `_isIndexable()`, `_isRefused()`, `_matchesAnyService()` (12.0.2 and 12.0.3 only) |
| `CakeDC\Api\Rbac\Permissions\ApiConfigProvider` | `_loadPermissions()` |
| `CakeDC\Api\Service\Action\Action` | `$_service`, `$_route`, `$_name`, `_executeAction()`, `_loadExtensions()`, `_initializeAuth()`, `_authConfig()` |
| `CakeDC\Api\Service\Action\Auth\JwtLoginAction` | `_afterIdentifyUser()` |
| `CakeDC\Api\Service\Action\Auth\LoginAction` | `$_identifiedField`, `$_passwordField`, `_afterIdentifyUser()`, `_authConfig()` |
| `CakeDC\Api\Service\Action\Auth\RegisterAction` | `_afterRegister()`, `_authConfig()`, `_registerOptions()` |
| `CakeDC\Api\Service\Action\Auth\ResetPasswordAction` | `_changePassword()`, `_authConfig()` |
| `CakeDC\Api\Service\Action\Auth\ResetPasswordRequestAction` | `_authConfig()` |
| `CakeDC\Api\Service\Action\Auth\SecondFactorTrait` (`OtpVerifyAction`, `TwoFactorAuthAction`, `Webauthn2faRegisterAction`, `Webauthn2faRegisterOptionsAction`) | `_hasVerifiedOtp()`, `_hasWebauthnCredential()`, `_refuseEnrollmentIf()` (12.0.2 and 12.0.3 only) |
| `CakeDC\Api\Service\Action\Auth\SocialLoginAction` | `_authConfig()` |
| `CakeDC\Api\Service\Action\Auth\ValidateAccountAction` | `_authConfig()` |
| `CakeDC\Api\Service\Action\Auth\ValidateAccountRequestAction` | `_authConfig()` |
| `CakeDC\Api\Service\Action\Collection\CollectionAction` | `_validateMany()`, `_saveMany()`, `_newEntities()`, `_validateDataIsArray()` |
| `CakeDC\Api\Service\Action\Collection\DeleteAction` | `_deleteMany()` |
| `CakeDC\Api\Service\Action\CrudAction` | `$_table`, `$_id`, `$_idName`, `$_service`, `$_parentId`, `$_parentIdName`, `$_finder`, `_newEntity()`, `_patchEntity()`, `_getEntities()`, `_getEntitiesQuery()`, `_getEntity()`, `_getEntityQuery()`, `_buildViewCondition()`, `_save()`, `_describe()` |
| `CakeDC\Api\Service\Action\Extension\Auth\UserFormattingExtension` | `_userCleanup()` |
| `CakeDC\Api\Service\Action\Extension\CrudAutocompleteListExtension` | `_autocompleteList()` |
| `CakeDC\Api\Service\Action\Extension\CrudHateoasExtension` | `$_reverseRouter`, `_buildIndexLinks()`, `_buildViewLinks()` |
| `CakeDC\Api\Service\Action\Extension\CrudRelationsExtension` | `_includeAssociations()`, `_includeDirectAssociations()`, `_attachAssociations()`, `_isRelationAccessible()`, `_relatedServiceName()` |
| `CakeDC\Api\Service\Action\Extension\CursorPaginateExtension` | `$_reverseRouter`, `_sinceId()`, `_maxId()`, `_count()` |
| `CakeDC\Api\Service\Action\Extension\Extension` | `$_registry` |
| `CakeDC\Api\Service\Action\Extension\PaginateExtension` | `_page()`, `_limit()` |
| `CakeDC\Api\Service\Action\Extension\SortableTrait` (`SortExtension`, `ExtendedSortExtension`) | `_sortField()`, `_qualifyField()`, `_sortDirection()` |
| `CakeDC\Api\Service\Action\ExtensionRegistry` | `$_action` |
| `CakeDC\Api\Service\Action\Result` | `$_code`, `$_data`, `$_payload`, `$_exception` |
| `CakeDC\Api\Service\Action\Traits\ReCaptchaTrait` | `_getReCaptchaInstance()` |
| `CakeDC\Api\Service\Auth\Auth` | `$_registry`, `$_service`, `$_action`, `_setDefaults()`, `_isAllowed()` |
| `CakeDC\Api\Service\Auth\AuthenticateTrait` | `$_authentication` |
| `CakeDC\Api\Service\AuthService` | `_actionOptions()` |
| `CakeDC\Api\Service\ConfigReader` | `_checkServiceOptions()`, `_mergeWithDefaults()` |
| `CakeDC\Api\Service\CrudService` | `$_actionsClassMap`, `$_table`, `$_idName`, `_actionOptions()` |
| `CakeDC\Api\Service\DescribeService` | `$_actionsClassMap` |
| `CakeDC\Api\Service\Extension\CollectionExtension` | `$_service` |
| `CakeDC\Api\Service\Extension\Extension` | `$_registry` |
| `CakeDC\Api\Service\Extension\LogExtension` | `$_service`, `$_action`, `$_timer`, `_redact()` |
| `CakeDC\Api\Service\ExtensionRegistry` | `$_service` |
| `CakeDC\Api\Service\FallbackService` | `$_table` |
| `CakeDC\Api\Service\ListingService` | `$_actionsClassMap` |
| `CakeDC\Api\Service\Locator\LocatorAwareTrait` | `$_serviceLocator` |
| `CakeDC\Api\Service\Locator\ServiceLocator` | `$_config`, `$_instances`, `$_fallbacked`, `$_options`, `_getClassName()`, `_create()`, `_compareOptions()` |
| `CakeDC\Api\Service\NestedCrudService` | `$_parentIdName`, `_actionOptions()` |
| `CakeDC\Api\Service\Renderer\BaseRenderer` | `$_service`, `_buildMessage()`, `_stackTrace()` |
| `CakeDC\Api\Service\Renderer\FileRenderer` | `_encode()` |
| `CakeDC\Api\Service\Renderer\JSendRenderer` | `_format()`, `_success()`, `_fail()`, `_mapStatus()` |
| `CakeDC\Api\Service\Renderer\JsonRenderer` | `_encode()` |
| `CakeDC\Api\Service\Renderer\XmlRenderer` | `_format()`, `_object()`, `_array()`, `_encode()` |
| `CakeDC\Api\Service\RequestParser\BaseParser` | `$_service` |
| `CakeDC\Api\Service\Service` | `$_actions`, `$_actionsClassMap`, `$_routeExtensions`, `$_routePrefix`, `$_name`, `$_version`, `$_parser`, `$_renderer`, `$_parserClass`, `$_rendererClass`, `$_innerServices`, `$_parentService`, `$_result`, `$_baseUrl`, `$_request`, `$_response`, `$_corsSuffix`, `$_action`, `_routesWrapper()`, `_prepareAction()`, `_processAction()`, `_actionOptions()`, `_loadExtensions()`, `_initializeParser()`, `_initializeRenderer()` |
| `CakeDC\Api\Service\ServiceRegistry` | `$_locator`, `$_defaultLocatorClass` |
| `CakeDC\Api\TestSuite\IntegrationTestCase` | `$_defaultUserId`, `_userToken()`, `_appendGetParam()` |

The members of `CachedApiRbac` in this table had an underscore only in 12.0.2 and 12.0.3. They are the only members of the table that the Rector set does not rename, and the constructor check does not report them, so rename them by hand. `cacheKey()` was protected and is now public; it is still static.

### Native types

Most public and protected methods now declare native parameter and return types. An override must use a compatible signature, otherwise PHP stops with a fatal error when the class is loaded. Common ones:

| Method | Signature since 13.0 |
| :----- | :------------------- |
| `Action::execute()` | `execute(): mixed` (the CRUD actions narrow it, for example `CrudIndexAction::execute(): ResultSetInterface`) |
| `Action::validates()` | `validates(): bool` |
| `Action::process()` | `process(): mixed` |
| `Action::getData()` | `getData($name = null, $default = null): mixed` |
| `Action::getService()` | `getService(): Service` (`CrudAction::getService(): CrudService`) |
| `CrudAction::getEntitiesQuery()` | `getEntitiesQuery(): SelectQuery` |
| `CrudAction::getEntityQuery()` | `getEntityQuery($primaryKey): SelectQuery` |
| `CrudAction::getEntity()` | `getEntity($primaryKey): EntityInterface\|array` |
| `CrudAction::newEntity()`, `patchEntity()`, `save()` | return `EntityInterface` |
| `TransformerInterface::transform()` | `transform(mixed $data): array` |

### Sort field validation

Sort fields from the request are now validated. Without configuration only columns of the action's own table are accepted, except columns the entity hides from output (`$_hidden`).

- To sort by an associated table field, a computed select alias, or a hidden column, list it in the new `sortableFields` setting. The associated table must be joined in the main query.
- `sortableFields` replaces the default allowance instead of extending it: once it is set, list the action's own sortable columns too.
- Fields that are not allowed are ignored, so such a request returns HTTP 200 with unsorted results instead of an error. Check the clients of your list endpoints after upgrading.
- ExtendedSort accepts only the JSON object form, for example `{"title": "asc"}`. The list form `["title"]` and numeric keys are ignored.

```php
'Api' => [
    'Service' => [
        'articles' => [
            'Action' => [
                'Index' => [
                    'Extension' => [
                        'CakeDC/Api.Sort' => [
                            'sortableFields' => ['id', 'title', 'created', 'Authors.last_name'],
                        ],
                    ],
                ],
            ],
        ],
    ],
],
```

See [Extensions](extensions.md) for the `sortableFields` setting.

### JWT and two-factor authentication (13.0.1)

- In `JwtTokenTrait` a `null` token type now means a refresh and requires a payload with a non-empty string `aud`; otherwise it throws a 401 `ValidationException`. Custom actions that issue new tokens must pass `'login'`, or `'2fa'` once the second factor is completed.
- If 2FA is enabled, invalidate the refresh tokens issued before the upgrade: empty the `jwt_refresh_tokens` table, rotate `Api.Jwt.RefreshToken.secret`, or set `Api.Jwt.RefreshToken.maxSessionLifetime`.
- A user can enroll a second factor only while no other factor is registered: WebAuthn registration is refused when OTP is verified, and a new OTP secret is refused when a WebAuthn credential exists. Users who should have both must enroll the second one in a flow you control.
- WebAuthn keys are stored per domain, and the domain can come from the client's `Referer` header. A key registered under any domain now counts as a registered second factor, so a user who has a key under one domain cannot register another key, or OTP, under a different domain of `Api.Webauthn2fa`.
- reCaptcha: `Api.reCaptcha.<domain>.disabled` no longer turns validation off, because the domain can come from the client's `Referer` header; it is ignored and a warning is logged. Set `Api.reCaptcha.disabled` to `true` instead, in the configuration of the environments where validation should be off.
- WebAuthn credentials registered while the application ran 13.0.0 were saved where they are never read, so they are lost: those users register their authenticator again. Credentials registered with 12.x are stored under `additional_data.api.<domain>`, where 14.x reads them. Their format was not tested against data written by 12.x, so test a login with such a key after the upgrade. Registration no longer replaces the rest of `additional_data`.

### Permission rules and embedded associations (13.0.1)

- `allowed` and `bypassAuth` are now checked after the other keys of a rule in `api_permissions.php`, wherever they appear. A rule that listed one of them first used to match every request; it now applies only to the roles, services, actions and methods it names. Keys after `allowed`/`bypassAuth` are now checked too, including keys used as notes (`'note' => '...'`), which are matched against the user record. Check rules that do not list these keys last.
- CrudRelations embeds an association named in `include_relations` / `include_associations`, or added by `include_direct`, only when the user may access the `index` action of the related service. Otherwise it is left out of the response, which is still HTTP 200. Allow that action for the roles that need the embedded data, or keep the old behaviour with:

```php
'Api' => ['Service' => ['default' => ['Action' => ['default' => ['Extension' => [
    'CakeDC/Api.CrudRelations' => ['checkPermissions' => false],
]]]]]],
```

  Set it per action under `Api.Service.<service>.Action.<action>.Extension` to keep the check elsewhere.
- The Log extension masks values whose key contains `password`, `token`, `secret` or `authorization`, and no longer writes the exception trace to `api.log`.
- `CachedApiRbac` now checks the rules in the order of `api_permissions.php`, like `ApiRbac`: the first matching rule decides. Before, the rules of the user's role and of the requested service were checked before the `*` rules, so a later role or service rule could override an earlier `*` rule. Check rule lists that relied on that, and note that a rule for a service written in another form, such as `Auth`, now applies to the `auth` service, and that rules for the inner service of nested routes, such as `articles` in `/authors/1/articles`, now apply there. A rule without `service` or `action`, or with a `user` key, denies every request that reaches it, as in `ApiRbac`, and is logged as a warning when the map is built. A role or service named like a PHP function, such as `file`, is called as that function, as in `ApiRbac`. The map holds rule positions only and its cache key depends on the rules, so no cache clear is needed after the upgrade or after a change of the rules, and rules with closures work with every cache engine.
