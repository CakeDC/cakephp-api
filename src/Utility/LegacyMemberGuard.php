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

namespace CakeDC\Api\Utility;

use Cake\Core\Configure;
use Cake\Core\Exception\CakeException;
use ReflectionClass;

/**
 * 13.0 dropped the leading underscore from the protected members of the plugin classes. A subclass
 * that still overrides an old name, such as `_getEntitiesQuery()` or `$_table`, is never called or
 * read, so its logic is silently skipped: for example a query scope stops applying. This guard
 * fails loudly instead, once per class.
 *
 * It reports an old name only when the plugin class that the object extends, or a plugin trait that
 * its own classes use, has the new name, and never a private member. `Api.legacyMemberGuard` set to
 * the boolean false turns it off.
 */
class LegacyMemberGuard
{
    public const ACTION = [
        'methods' => [
            '_executeAction', '_loadExtensions', '_initializeAuth', '_authConfig', '_afterIdentifyUser',
            '_afterRegister', '_registerOptions', '_changePassword', '_validateMany', '_saveMany', '_newEntities',
            '_validateDataIsArray', '_deleteMany', '_newEntity', '_patchEntity', '_getEntities', '_getEntitiesQuery',
            '_getEntity', '_getEntityQuery', '_buildViewCondition', '_save', '_describe', '_getReCaptchaInstance',
            // SecondFactorTrait, with an underscore only in 12.0.2 and 12.0.3
            '_hasVerifiedOtp', '_hasWebauthnCredential', '_refuseEnrollmentIf',
        ],
        'properties' => [
            '_service', '_route', '_name', '_identifiedField', '_passwordField', '_table', '_id', '_idName',
            '_parentId', '_parentIdName', '_finder',
        ],
    ];

    public const SERVICE = [
        'methods' => [
            '_actionOptions', '_routesWrapper', '_prepareAction', '_processAction', '_loadExtensions',
            '_initializeParser', '_initializeRenderer',
        ],
        'properties' => [
            '_actionsClassMap', '_table', '_idName', '_parentIdName', '_actions', '_routeExtensions', '_routePrefix',
            '_name', '_version', '_parser', '_renderer', '_parserClass', '_rendererClass', '_innerServices',
            '_parentService', '_result', '_baseUrl', '_request', '_response', '_corsSuffix', '_action',
        ],
    ];

    public const ACTION_EXTENSION = [
        'methods' => [
            '_userCleanup', '_autocompleteList', '_buildIndexLinks', '_buildViewLinks', '_includeAssociations',
            '_includeDirectAssociations', '_attachAssociations', '_isRelationAccessible', '_relatedServiceName',
            '_sinceId', '_maxId', '_count', '_page', '_limit', '_sortField', '_qualifyField', '_sortDirection',
        ],
        'properties' => [
            '_reverseRouter', '_registry',
        ],
    ];

    public const SERVICE_EXTENSION = [
        'methods' => [
            '_redact',
        ],
        'properties' => [
            '_service', '_registry', '_action', '_timer',
        ],
    ];

    public const RENDERER = [
        'methods' => [
            '_buildMessage', '_stackTrace', '_encode', '_format', '_success', '_fail', '_mapStatus', '_object',
            '_array',
        ],
        'properties' => [
            '_service',
        ],
    ];

    public const PARSER = [
        'methods' => [],
        'properties' => [
            '_service',
        ],
    ];

    /**
     * Classes already checked.
     *
     * @var array<class-string, true>
     */
    protected static array $checked = [];

    /**
     * Throws when a class outside the plugin declares a member with a pre-13.0 name.
     *
     * @param object $object Instance to check.
     * @param array{methods: list<string>, properties: list<string>} $legacy Old member names, with the `_`.
     * @return void
     * @throws \Cake\Core\Exception\CakeException When an old name is declared.
     */
    public static function check(object $object, array $legacy): void
    {
        $class = $object::class;
        if (isset(static::$checked[$class]) || Configure::read('Api.legacyMemberGuard') === false) {
            return;
        }
        // the plugin class the object extends: only a member it renamed can have been overridden
        $plugin = new ReflectionClass($object);
        while ($plugin && !static::isPluginClass($plugin)) {
            $plugin = $plugin->getParentClass();
        }
        // the plugin code the object builds on: that class, and the plugin traits its own classes use
        $sources = $plugin ? [$plugin] : [];
        $reflection = new ReflectionClass($object);
        while ($plugin && $reflection && $reflection->getName() !== $plugin->getName()) {
            $sources = array_merge($sources, static::pluginTraits($reflection));
            $reflection = $reflection->getParentClass();
        }
        $found = [];
        $reflection = new ReflectionClass($object);
        while ($plugin && $reflection && $reflection->getName() !== $plugin->getName()) {
            $name = $reflection->getName();
            foreach ($legacy['methods'] as $method) {
                // an old name whose new name the plugin code lacks is a member of the application or
                // of another package, such as `_getReCaptchaInstance()` of the cakedc/auth trait
                if (!$reflection->hasMethod($method) || !static::has($sources, substr($method, 1), true)) {
                    continue;
                }
                $declared = $reflection->getMethod($method);
                // a private member cannot have overridden a protected one
                if ($declared->class === $name && !$declared->isPrivate()) {
                    $found[] = sprintf('%s::%s() (now %s())', $name, $method, substr($method, 1));
                }
            }
            foreach ($legacy['properties'] as $property) {
                if (!$reflection->hasProperty($property) || !static::has($sources, substr($property, 1), false)) {
                    continue;
                }
                $declared = $reflection->getProperty($property);
                if ($declared->class === $name && !$declared->isPrivate()) {
                    $found[] = sprintf('%s::$%s (now $%s)', $name, $property, substr($property, 1));
                }
            }
            $reflection = $reflection->getParentClass();
        }
        if ($found !== []) {
            throw new CakeException(sprintf(
                'These members use names from before CakeDC/Api 13.0, which dropped the leading underscore, ' .
                'so the plugin no longer calls or reads them: %s. Rename them, for example with the Rector set ' .
                'config/rector/cakephp-api-13.php; see docs/Documentation/upgrading.md. ' .
                'To turn this check off, set `Api.legacyMemberGuard` to the boolean false in the application ' .
                'configuration.',
                implode(', ', $found),
            ));
        }
        static::$checked[$class] = true;
    }

    /**
     * The traits of this plugin that a class uses, also through other traits.
     *
     * @param \ReflectionClass<object> $reflection Class or trait.
     * @return list<\ReflectionClass<object>>
     */
    protected static function pluginTraits(ReflectionClass $reflection): array
    {
        $traits = [];
        foreach ($reflection->getTraits() as $trait) {
            if (static::isPluginClass($trait)) {
                $traits[] = $trait;
            }
            $traits = array_merge($traits, static::pluginTraits($trait));
        }

        return $traits;
    }

    /**
     * Whether one of the classes or traits has the member.
     *
     * @param list<\ReflectionClass<object>> $sources Plugin classes and traits.
     * @param string $member Member name, without `$`.
     * @param bool $method True for a method, false for a property.
     * @return bool
     */
    protected static function has(array $sources, string $member, bool $method): bool
    {
        foreach ($sources as $source) {
            if ($method ? $source->hasMethod($member) : $source->hasProperty($member)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the class is a class of this plugin.
     *
     * An anonymous class is named after its parent, so it is never one.
     *
     * @param \ReflectionClass<object> $reflection Class.
     * @return bool
     */
    protected static function isPluginClass(ReflectionClass $reflection): bool
    {
        $name = $reflection->getName();

        return !$reflection->isAnonymous()
            && str_starts_with($name, 'CakeDC\\Api\\')
            && !str_starts_with($name, 'CakeDC\\Api\\Test\\');
    }
}
