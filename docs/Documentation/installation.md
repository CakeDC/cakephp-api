# Installation

## Composer

Installation
You can install this plugin into your CakePHP application using [composer](http://getcomposer.org/doc/00-intro.md).

The recommended way to install composer packages is:

```
composer require cakedc/cakephp-api
```

## Load the Plugin

Load the plugin with the command line:

```
bin/cake plugin load CakeDC/Api
```

or in your `src/Application.php` file:

```php
public function bootstrap(): void
{
    parent::bootstrap();
    $this->addPlugin('CakeDC/Api');
}
```

## Create the database tables

JWT login stores refresh tokens in the `jwt_refresh_tokens` table, and the WebAuthn second factor stores its state in the `auth_store` table. Create both with the plugin migrations. They need [cakephp/migrations](https://github.com/cakephp/migrations) (^4.5 or ^5.0) in your application:

```bash
bin/cake migrations migrate -p CakeDC/Api
```

You can skip this step if your API uses neither JWT login nor WebAuthn.

## Configuration
You can configure the api overwriting the api.php, how?
we need to create an **api.php** file in the *config* folder. You can copy the existing configuration file
under `vendor/cakedc/cakephp-api/config/api.php` and customize it for your application.
Remember to name the new configuration file in `Api.config` before the plugin is loaded.

Configuration loading from the Application class:

```php
Configure::write('Api.config', ['api']);
$this->addPlugin('CakeDC/Api', ['bootstrap' => true, 'routes' => true]);
```
In this case plugin will load default configuration file from CakeDC/Api/config/api.php
and after that append the configuration from ./config/api.php

If needed to overwrite one of sections in the default confugration file it is possible to pass
config names as key and merge param as value of `Api.config` settings.

Example, if we want merge api.php and overwrite specific node like Api.Middleware we can create addtional configuration file config/api_mw.php
```php
return [
    'Api.Middleware' => [
		// ... overwrite section here
	]
];
```
And in Application.php we will have
```php
Configure::write('Api.config', ['api' => true, 'api_mw' => false]);
$this->addPlugin('CakeDC/Api', ['bootstrap' => true, 'routes' => true]);
```

## Users Plugin

We rely on CakeDC/Users plugin for Auth. `cakedc/users` (^17.1) is installed with this plugin.
Load it from your `src/Application.php` when your API authenticates users.

### Configuration and Loading

```
Configure::write('Users.config', ['users']);
$this->addPlugin('CakeDC/Users');
```
Check more details about how CakeDC/Users plugin could be configured here: https://github.com/CakeDC/users/blob/master/Docs/Documentation/Configuration.md
