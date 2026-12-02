
## Configuration


* Api.defaultVersion - number of the default version, without the prefix (`1` for `v1`); used when the URL has no version.
* Api.useVersioning - enable versions support. Boolean, default `false`.
* Api.versionPrefix - by default version in routes is /v\d+/

 Api.ServiceFallback - if defined class name service will loaded using this fallback class if service does not exists.

 
## Services configuration. 

Any service, that is loaded as a fallback service or specific service possible to setup using configuration file.

In the config/api.php in Api.Service section you can define service options.

Lets consider how one can configure options for `ArticlesService`.

Configuration are hierarchical in the next sense: 

* one can define default options for any service in the application in `Api.Service.default.options` section.
* one can define options for any service in the application in `Api.Service.articles.options` section.

Now let consider case we have service with defined version number 2. In this case there are more ways to configure service supported:

* one can define default options for any service in the application in `Api.Service.default.options` section.
* one can define default options for any service for defined version, and in this case you will user `Api.Service.v2.default.options` section.
* one can define options for specific (`articles`) service for defined version in the application in `Api.Service.v2.articles.options` section.
* the default version (`Api.defaultVersion`), and a version without its own service class, also read the unversioned `Api.Service.articles.options`; keys under the version win.


All defined options are overridden from up to down in described order.
This allow to have common service settings, and overwrite then in bottom level.


 * `Api.Service.<service>.options.classMap` - map of action names to action class names, merged into the service's actions class map. It allows define services action classes with custom location logic.

## Actions configuration. 

Any action, that could be loaded as default action defined in fallback class, or specific action class could be 
configured using configuration file.

Lets consider how one can configure options for `IndexAction` of `ArticlesService`.

Configuration are hierarchical in the next sense: 

* one can define default options for any action for all services in the application in `Api.Service.default.Action.default` section.
* one can define default options for `index` action for all services in the application in `Api.Service.default.Action.Index` section.
* one can define options for any action in the specific (`articles`) service in `Api.Service.articles.Action.default` section.
* one can define options for `index` action in the specific (`articles`) service in `Api.Service.articles.Action.Index` section.

Now let consider case we have service with defined version number 1. In this case there are more ways to configure action supported:

* one can define default options for any action for all services in the application in `Api.Service.default.Action.default` section.
* one can define default options for `index` action for all services in the application in `Api.Service.default.Action.Index` section.
* one can define default options for any action for all services for defined version of the application in `Api.Service.v1.default.Action.default` section.
* one can define default options for `index` action for all services for defined version of the application in `Api.Service.v1.default.Action.Index` section.
* one can define options for any action in the specific (`articles`) service for defined version in `Api.Service.v1.articles.Action.default` section.
* one can define options for `index` action in the specific (`articles`) service for defined version in `Api.Service.v1.articles.Action.Index` section.
* the default version (`Api.defaultVersion`), and a version without its own service class, also read the unversioned `Api.Service.articles.Action.default` and `Api.Service.articles.Action.Index` sections.


The action name key is camelized: use `Index`, not `index`.

All defined options are merged. List values such as `Extension` are joined across all levels.
When the same single-value key is set on several levels, the order of precedence is, highest first:

* without a version: `<service>.Action.default`, `<service>.Action.<Name>`, `default.Action.<Name>`, `default.Action.default`.
* with a version: `<version>.default.Action.default`, `<version>.default.Action.<Name>`, `<version>.<service>.Action.default`, `<version>.<service>.Action.<Name>`, then the unversioned `<service>` keys (when they are read) and the `default` keys, in the order above.

This allow to configure shared behavior for all actions or for specific subset of actions provided by the services.

## Auth configuration

See it in auth.md

## reCaptcha configuration

`ReCaptchaTrait::validateReCaptcha()`, used by the `validate` action of `RecaptchaService`, reads its settings from `Api.reCaptcha`:

```php
'Api' => [
    'reCaptcha' => [
        // turns validation off for every domain; set it only in development and test configs
        'disabled' => false,
        // the secret for each domain, with the dots of the domain replaced by `$`
        'app$example$com' => [
            'secret' => 'your-secret-key',
        ],
    ],
],
```

The domain is the host of the request's `Referer` header, or, without a `Referer`, the domain of the request without its subdomain (`api.example.com` gives `example$com`). Validation fails, and a warning is logged, when that domain has no secret. `Api.reCaptcha.<domain>.disabled` is ignored. Do not configure reCaptcha test keys for any domain in production: they accept every response.

## Two-factor authentication

A password login of a user with two-factor authentication enabled gives a token for the second step only. With that token the user verifies a registered factor (OTP or WebAuthn), or enrolls one when none is registered yet. Once a factor is registered, the other one cannot be enrolled with that token: a user with a verified OTP secret cannot register a WebAuthn key, and a user with a WebAuthn key, under any domain, cannot set up OTP or register another key.

WebAuthn keys are stored per domain, chosen like the reCaptcha domain above, and each domain needs an `Api.Webauthn2fa.<domain>` entry with `appName` and `id`. In production configs, configure only the domains you serve, and set the default `localhost` entry to `null`:

```php
'Api' => [
    'Webauthn2fa' => [
        'localhost' => null,
        'app$example$com' => [
            'appName' => 'Example',
            'id' => 'app.example.com',
        ],
    ],
],
```
