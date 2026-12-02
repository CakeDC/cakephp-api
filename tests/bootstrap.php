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

use Cake\Cache\Cache;
use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\Error\ErrorTrap;
use Cake\Error\ExceptionTrap;
use Cake\Mailer\Mailer;
use Cake\Mailer\TransportFactory;
use Cake\Routing\Router;
use Cake\TestSuite\Fixture\SchemaLoader;
use Cake\Utility\Security;
use CakeDC\Api\Test\App\Application;
use CakeDC\Api\Test\App\Controller\AppController;

$findRoot = function (): ?string {
    $root = dirname(__DIR__);
    if (is_dir($root . '/vendor/cakephp/cakephp')) {
        return $root;
    }

    $root = dirname(__DIR__, 2);
    if (is_dir($root . '/vendor/cakephp/cakephp')) {
        return $root;
    }

    $root = dirname(__DIR__, 3);
    if (is_dir($root . '/vendor/cakephp/cakephp')) {
        return $root;
    }

    return null;
};

function def($name, $value): void
{
    if (!defined($name)) {
        define($name, $value);
    }
}

def('DS', DIRECTORY_SEPARATOR);
def('ROOT', $findRoot());
def('APP_DIR', 'App');
def('WEBROOT_DIR', 'webroot');
def('APP', ROOT . '/tests/App/');
def('CONFIG', ROOT . '/tests/Config/');
def('WWW_ROOT', ROOT . DS . WEBROOT_DIR . DS);
def('TESTS', ROOT . DS . 'tests' . DS);
def('TMP', ROOT . DS . 'tmp' . DS);
def('LOGS', TMP . 'logs' . DS);
def('CACHE', TMP . 'cache' . DS);
def('CAKE_CORE_INCLUDE_PATH', ROOT . '/vendor/cakephp/cakephp');
def('CORE_PATH', CAKE_CORE_INCLUDE_PATH . DS);
def('CAKE', CORE_PATH . 'src' . DS);

require ROOT . '/vendor/cakephp/cakephp/src/functions.php';
require ROOT . '/vendor/autoload.php';

Configure::write('App', [
    'namespace' => 'CakeDC\Api\Test\App',
    'encoding' => 'UTF-8',
    'base' => false,
    'baseUrl' => false,
    'dir' => 'src',
    'webroot' => WEBROOT_DIR,
    'wwwRoot' => WWW_ROOT,
    'fullBaseUrl' => 'http://localhost',
    'imageBaseUrl' => 'img/',
    'jsBaseUrl' => 'js/',
    'cssBaseUrl' => 'css/',
    'paths' => [
        'plugins' => [dirname(APP) . DS . 'plugins' . DS],
        // 'templates' => [TEST_APP . 'templates' . DS]
    ],
]);

// Cake\Core\Configure::write('App.namespace', 'CakeDC\Api\Test\App');
// Cake\Core\Configure::write('App.encoding', 'UTF-8');
Configure::write('debug', true);

if (!file_exists(TMP . 'cache/models')) {
    mkdir(TMP . 'cache/models', 0777, true);
}
if (!file_exists(TMP . 'cache/persistent')) {
    mkdir(TMP . 'cache/persistent', 0777, true);
}
if (!file_exists(TMP . 'cache/views')) {
    mkdir(TMP . 'cache/views', 0777, true);
}

$cache = [
    'default' => [
        'engine' => 'File',
    ],
    '_cake_translations_' => [
        'className' => 'File',
        'prefix' => 'api_app_cake_core_',
        'path' => CACHE . 'persistent/',
        'serialize' => true,
        'duration' => '+10 seconds',
    ],
    '_cake_model_' => [
        'className' => 'File',
        'prefix' => 'api_app_cake_model_',
        'path' => CACHE . 'models/',
        'serialize' => 'File',
        'duration' => '+10 seconds',
    ],
];

Cache::setConfig($cache);
Configure::write('EmailTransport', [
    'default' => [
        'className' => 'Debug',
        'host' => 'localhost',
        'port' => 25,
        'timeout' => 30,
        'username' => 'user',
        'password' => 'secret',
        'client' => null,
        'tls' => null,
        'log' => true,
    ],
]);
Configure::write('Email', [
    'default' => [
        'transport' => 'default',
        'from' => 'test@localhost',
        'log' => true,
    ],
]);
Configure::write('Session', [
    'defaults' => 'php',
]);
session_id('cli');
date_default_timezone_set('UTC');

Configure::write('Security.salt', 'bc8b5b70eb0e18bac40204dc3a5b9fbc8b5b70eb0e18bac40204dc3a5b9f');

mb_internal_encoding(Configure::read('App.encoding'));
Security::setSalt(Configure::read('Security.salt'));
TransportFactory::setConfig(Configure::consume('EmailTransport'));
Mailer::setConfig(Configure::consume('Email'));

// Ensure default test connection is defined
if (!getenv('db_dsn')) {
    putenv('db_dsn=sqlite:///:memory:');
}

ConnectionManager::setConfig('test', [
    'url' => getenv('db_dsn'),
    'timezone' => 'UTC',
]);

if (env('FIXTURE_SCHEMA_METADATA')) {
    $loader = new SchemaLoader();
    $loader->loadInternalFile(env('FIXTURE_SCHEMA_METADATA'));
}

class_alias(AppController::class, 'App\Controller\AppController');

$conf = (array)Configure::read('Error');
(new ErrorTrap($conf))->register();
(new ExceptionTrap($conf))->register();
Router::reload();
$application = new Application(CONFIG);
$application->bootstrap();
$application->pluginBootstrap();
