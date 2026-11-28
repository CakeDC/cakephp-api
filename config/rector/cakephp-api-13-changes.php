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

use CakeDC\Api\Middleware\ParseApiRequestMiddleware;
use CakeDC\Api\Rbac\ApiRbac;
use CakeDC\Api\Rbac\Permissions\ApiConfigProvider;
use CakeDC\Api\Service\Action\Action;
use CakeDC\Api\Service\Action\Auth\LoginAction;
use CakeDC\Api\Service\Action\Auth\OtpVerifyAction;
use CakeDC\Api\Service\Action\Auth\RegisterAction;
use CakeDC\Api\Service\Action\Auth\ResetPasswordAction;
use CakeDC\Api\Service\Action\Auth\SecondFactorTrait;
use CakeDC\Api\Service\Action\Auth\TwoFactorAuthAction;
use CakeDC\Api\Service\Action\Auth\Webauthn2faRegisterAction;
use CakeDC\Api\Service\Action\Auth\Webauthn2faRegisterOptionsAction;
use CakeDC\Api\Service\Action\Collection\CollectionAction;
use CakeDC\Api\Service\Action\Collection\DeleteAction;
use CakeDC\Api\Service\Action\CrudAction;
use CakeDC\Api\Service\Action\Extension\Auth\UserFormattingExtension;
use CakeDC\Api\Service\Action\Extension\CrudAutocompleteListExtension;
use CakeDC\Api\Service\Action\Extension\CrudHateoasExtension;
use CakeDC\Api\Service\Action\Extension\CrudRelationsExtension;
use CakeDC\Api\Service\Action\Extension\CursorPaginateExtension;
use CakeDC\Api\Service\Action\Extension\ExtendedSortExtension;
use CakeDC\Api\Service\Action\Extension\Extension as ActionExtension;
use CakeDC\Api\Service\Action\Extension\PaginateExtension;
use CakeDC\Api\Service\Action\Extension\SortableTrait;
use CakeDC\Api\Service\Action\Extension\SortExtension;
use CakeDC\Api\Service\Action\ExtensionRegistry as ActionExtensionRegistry;
use CakeDC\Api\Service\Action\Recaptcha\ValidateAction;
use CakeDC\Api\Service\Action\Result;
use CakeDC\Api\Service\Action\Traits\ReCaptchaTrait;
use CakeDC\Api\Service\Auth\Auth;
use CakeDC\Api\Service\Auth\AuthenticateTrait;
use CakeDC\Api\Service\ConfigReader;
use CakeDC\Api\Service\CrudService;
use CakeDC\Api\Service\Extension\CollectionExtension;
use CakeDC\Api\Service\Extension\Extension as ServiceExtension;
use CakeDC\Api\Service\Extension\LogExtension;
use CakeDC\Api\Service\ExtensionRegistry as ServiceExtensionRegistry;
use CakeDC\Api\Service\Locator\LocatorAwareTrait;
use CakeDC\Api\Service\Locator\ServiceLocator;
use CakeDC\Api\Service\NestedCrudService;
use CakeDC\Api\Service\Renderer\BaseRenderer;
use CakeDC\Api\Service\Renderer\FileRenderer;
use CakeDC\Api\Service\Renderer\JSendRenderer;
use CakeDC\Api\Service\Renderer\JsonRenderer;
use CakeDC\Api\Service\Renderer\XmlRenderer;
use CakeDC\Api\Service\RequestParser\BaseParser;
use CakeDC\Api\Service\Service;
use CakeDC\Api\Service\ServiceRegistry;
use CakeDC\Api\TestSuite\IntegrationTestCase;

/**
 * What changed between cakephp-api 12.x and 13.x, for the Rector set in cakephp-api-13.php.
 *
 * `methods` and `properties` list the members that lost their leading underscore, by the plugin
 * class or trait that declares them; subclasses are matched by type.
 */
return [
    'classes' => [
        'CakeDC\\Api\\Plugin' => 'CakeDC\\Api\\ApiPlugin',
        'CakeDC\\Api\\Middleware\\RequestHandlerMiddleware' => 'Cake\\Http\\Middleware\\BodyParserMiddleware',
    ],
    'methods' => [
        ParseApiRequestMiddleware::class => [
            '_matchRequest',
        ],
        ApiRbac::class => [
            '_camelizeByChars', '_matchOrAsterisk', '_matchPermission', '_startsWith', '_terminalKeysLast',
        ],
        ApiConfigProvider::class => [
            '_loadPermissions',
        ],
        Action::class => [
            '_authConfig', '_executeAction', '_initializeAuth', '_loadExtensions',
        ],
        LoginAction::class => [
            '_afterIdentifyUser',
        ],
        RegisterAction::class => [
            '_afterRegister', '_registerOptions',
        ],
        ResetPasswordAction::class => [
            '_changePassword',
        ],
        // 12.0.2 and 12.0.3 named the second-factor checks with an underscore
        OtpVerifyAction::class => [
            '_hasVerifiedOtp', '_hasWebauthnCredential', '_refuseEnrollmentIf',
        ],
        TwoFactorAuthAction::class => [
            '_hasVerifiedOtp', '_hasWebauthnCredential', '_refuseEnrollmentIf',
        ],
        Webauthn2faRegisterAction::class => [
            '_hasVerifiedOtp', '_hasWebauthnCredential', '_refuseEnrollmentIf',
        ],
        Webauthn2faRegisterOptionsAction::class => [
            '_hasVerifiedOtp', '_hasWebauthnCredential', '_refuseEnrollmentIf',
        ],
        SecondFactorTrait::class => [
            '_hasVerifiedOtp', '_hasWebauthnCredential', '_refuseEnrollmentIf',
        ],
        CollectionAction::class => [
            '_newEntities', '_saveMany', '_validateDataIsArray', '_validateMany',
        ],
        DeleteAction::class => [
            '_deleteMany',
        ],
        CrudAction::class => [
            '_buildViewCondition', '_describe', '_getEntities', '_getEntitiesQuery', '_getEntity',
            '_getEntityQuery', '_newEntity', '_patchEntity', '_save',
        ],
        UserFormattingExtension::class => [
            '_userCleanup',
        ],
        CrudAutocompleteListExtension::class => [
            '_autocompleteList',
        ],
        CrudHateoasExtension::class => [
            '_buildIndexLinks', '_buildViewLinks',
        ],
        CrudRelationsExtension::class => [
            '_attachAssociations', '_includeAssociations', '_includeDirectAssociations', '_isRelationAccessible',
            '_relatedServiceName',
        ],
        CursorPaginateExtension::class => [
            '_count', '_maxId', '_sinceId',
        ],
        PaginateExtension::class => [
            '_limit', '_page',
        ],
        SortExtension::class => [
            '_qualifyField', '_sortDirection', '_sortField',
        ],
        ExtendedSortExtension::class => [
            '_qualifyField', '_sortDirection', '_sortField',
        ],
        SortableTrait::class => [
            '_qualifyField', '_sortDirection', '_sortField',
        ],
        ValidateAction::class => [
            '_getReCaptchaInstance',
        ],
        ReCaptchaTrait::class => [
            '_getReCaptchaInstance',
        ],
        Auth::class => [
            '_isAllowed', '_setDefaults',
        ],
        ConfigReader::class => [
            '_checkServiceOptions', '_mergeWithDefaults',
        ],
        LogExtension::class => [
            '_redact',
        ],
        ServiceLocator::class => [
            '_compareOptions', '_create', '_getClassName',
        ],
        BaseRenderer::class => [
            '_buildMessage', '_stackTrace',
        ],
        FileRenderer::class => [
            '_encode',
        ],
        JSendRenderer::class => [
            '_fail', '_format', '_mapStatus', '_success',
        ],
        JsonRenderer::class => [
            '_encode',
        ],
        XmlRenderer::class => [
            '_array', '_encode', '_format', '_object',
        ],
        Service::class => [
            '_actionOptions', '_initializeParser', '_initializeRenderer', '_loadExtensions', '_prepareAction',
            '_processAction', '_routesWrapper',
        ],
        IntegrationTestCase::class => [
            '_appendGetParam', '_userToken',
        ],
    ],
    'properties' => [
        Action::class => [
            '_name', '_route', '_service',
        ],
        LoginAction::class => [
            '_identifiedField', '_passwordField',
        ],
        CrudAction::class => [
            '_finder', '_id', '_idName', '_parentId', '_parentIdName', '_table',
        ],
        ActionExtensionRegistry::class => [
            '_action',
        ],
        CrudHateoasExtension::class => [
            '_reverseRouter',
        ],
        CursorPaginateExtension::class => [
            '_reverseRouter',
        ],
        ActionExtension::class => [
            '_registry',
        ],
        Result::class => [
            '_code', '_data', '_exception', '_payload',
        ],
        Auth::class => [
            '_action', '_authentication', '_registry', '_service',
        ],
        AuthenticateTrait::class => [
            '_authentication',
        ],
        CrudService::class => [
            '_idName', '_table',
        ],
        ServiceExtensionRegistry::class => [
            '_service',
        ],
        CollectionExtension::class => [
            '_service',
        ],
        ServiceExtension::class => [
            '_registry',
        ],
        LogExtension::class => [
            '_action', '_service', '_timer',
        ],
        LocatorAwareTrait::class => [
            '_serviceLocator',
        ],
        ServiceLocator::class => [
            '_config', '_fallbacked', '_instances', '_options',
        ],
        NestedCrudService::class => [
            '_parentIdName',
        ],
        BaseRenderer::class => [
            '_service',
        ],
        BaseParser::class => [
            '_service',
        ],
        Service::class => [
            '_action', '_actions', '_actionsClassMap', '_baseUrl', '_corsSuffix', '_innerServices', '_name',
            '_parentService', '_parser', '_parserClass', '_renderer', '_rendererClass', '_request', '_response',
            '_result', '_routeExtensions', '_routePrefix', '_version',
        ],
        ServiceRegistry::class => [
            '_defaultLocatorClass', '_locator',
        ],
        IntegrationTestCase::class => [
            '_defaultUserId',
        ],
    ],
];
