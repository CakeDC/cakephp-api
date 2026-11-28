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

namespace CakeDC\Api\Rbac;

use ArrayAccess;
use BackedEnum;
use Cake\Core\Configure;
use Cake\Core\InstanceConfigTrait;
use Cake\Log\LogTrait;
use Cake\Utility\Hash;
use Cake\Utility\Inflector;
use CakeDC\Api\Rbac\Permissions\AbstractProvider;
use CakeDC\Api\Rbac\Permissions\ApiConfigProvider;
use CakeDC\Auth\Rbac\PermissionMatchResult;
use CakeDC\Auth\Rbac\RbacInterface;
use CakeDC\Auth\Rbac\Rules\Rule;
use CakeDC\Auth\Rbac\Rules\RuleRegistry;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LogLevel;
use RuntimeException;
use Stringable;
use UnitEnum;

/**
 * Class Rbac, determine if a request matches any of the given rbac rules
 *
 * @package Rbac
 */
class ApiRbac implements RbacInterface
{
    use InstanceConfigTrait;
    use LogTrait;

    /**
     * Request attribute that names the service and action to check instead of the current action.
     *
     * Set by the plugin to ask whether the user may access another service, for example the
     * service of an association that CrudRelations embeds: `['service' => ..., 'action' => ...]`.
     * The service may be a list of spellings of the same name.
     *
     * Callables and `Rule` objects receive the probe request: its `service` attribute and route
     * params still describe the current action, so a rule that inspects the request must read this
     * attribute to know which service is checked.
     */
    public const TARGET_ATTRIBUTE = 'apiRbacTarget';

    /**
     * @var array default configuration
     */
    protected array $_defaultConfig = [
        // autoload permissions based on a configuration
        'autoload_config' => 'api_permissions',
        // role field in the Users table
        'role_field' => 'role',
        // default role, used in new users registered and also as role matcher when no role is available
        'default_role' => 'user',
        // Class used to provide the RBAC rules, by default from a config file, must extend AbstractProvider
        'permissions_provider_class' => ApiConfigProvider::class,
        // Used to set permissions array from configuration, ignoring the permissionsProvider
        'permissions' => null,
        // 'log' will match the value of 'debug' if not set on configuration
        'log' => false,
        'route_breaking_chars' => ['_', '-'],
    ];

    /**
     * A list of rules
     *
     * @var array<array>  rules array
     */
    protected ?array $permissions = null;

    /**
     * Rbac constructor.
     *
     * @param array $config Class configuration
     */
    public function __construct(array $config = [])
    {
        $config['log'] ??= Configure::read('debug');
        $this->setConfig($config);
        $permissions = $this->getConfig('api_permissions');
        if ($permissions !== null) {
            $this->permissions = $permissions;
        } else {
            $permissionsProviderClass = $this->getConfig('permissions_provider_class');
            if (!is_subclass_of($permissionsProviderClass, AbstractProvider::class)) {
                $message = sprintf('Class "%s" must extend AbstractProvider', $permissionsProviderClass);
                throw new RuntimeException($message);
            }
            $permissionsProvider = new $permissionsProviderClass([
                'autoload_config' => $this->getConfig('autoload_config'),
            ]);
            $this->permissions = $permissionsProvider->getPermissions();
        }
    }

    /**
     * @return array
     */
    public function getPermissions(): array
    {
        return (array)$this->permissions;
    }

    /**
     * @param array $permissions permissions
     * @return void
     */
    public function setPermissions(array $permissions): void
    {
        $this->permissions = $permissions;
    }

    /**
     * The role of the user, as the name that the `role` key of the rules is matched against.
     *
     * A user without a role has the `default_role`. A role from an integer column is its string
     * form, and a role mapped to an enum is the value of its case, or the name of a case without
     * a value. Any other role cannot be matched: it is logged as a warning and the user gets no
     * role, not the default one, so that a rule for the default role does not apply by accident.
     *
     * @param \ArrayAccess|array $user current user array
     * @return string|null The role, or null when it cannot be matched.
     */
    protected function userRole(array|ArrayAccess $user): ?string
    {
        $roleField = (string)$this->getConfig('role_field');
        $role = Hash::get($user, $roleField, $this->getConfig('default_role'));
        if ($role instanceof BackedEnum) {
            return (string)$role->value;
        }
        if ($role instanceof UnitEnum) {
            return $role->name;
        }
        if (is_scalar($role) || $role instanceof Stringable) {
            return (string)$role;
        }
        $this->log(sprintf(
            'The role field `%s` of the user holds a value of type %s, which no permission rule can match; '
            . 'access is denied',
            $roleField,
            get_debug_type($role),
        ), LogLevel::WARNING);

        return null;
    }

    /**
     * Match against permissions, return if matched
     * Permissions are processed based on the 'permissions' config values
     *
     * @param \ArrayAccess|array $user current user array
     * @param \Psr\Http\Message\ServerRequestInterface $request request
     * @return bool true if there is a match in permissions
     */
    public function checkPermissions(array|ArrayAccess $user, ServerRequestInterface $request): bool
    {
        $role = $this->userRole($user);
        if ($role === null) {
            return false;
        }

        if ($this->permissions === null) {
            return false;
        }

        foreach ($this->permissions as $permission) {
            $matchResult = $this->matchPermission($permission, $user, $role, $request);
            if ($matchResult instanceof PermissionMatchResult) {
                if ($this->getConfig('log')) {
                    $this->log($matchResult->getReason(), LogLevel::DEBUG);
                }

                return $matchResult->isAllowed();
            }
        }

        return false;
    }

    /**
     * Match the rule for current permission
     *
     * @param array<string, mixed> $permission The permission configuration
     * @param \ArrayAccess|array $user Current user data
     * @param string $role Effective user's role
     * @param \Psr\Http\Message\ServerRequestInterface $request Current request
     * @return \CakeDC\Auth\Rbac\PermissionMatchResult|null Null if permission is discarded, PermissionMatchResult if a final
     * result is produced
     */
    protected function matchPermission(
        array $permission,
        array|ArrayAccess $user,
        string $role,
        ServerRequestInterface $request,
    ): ?PermissionMatchResult {
        $issetService = isset($permission['service']) || isset($permission['*service']);
        $issetAction = isset($permission['action']) || isset($permission['*action']);
        $issetUser = isset($permission['user']) || isset($permission['*user']);

        if (!$issetService || !$issetAction) {
            $reason = "Cannot evaluate permission when 'service' and/or 'action' or 'method' keys are absent";

            return new PermissionMatchResult(false, $reason);
        }
        if ($issetUser) {
            $reason = "Permission key 'user' is illegal, cannot evaluate the permission";

            return new PermissionMatchResult(false, $reason);
        }

        $permission += ['allowed' => true];
        // `allowed` and `bypassAuth` end the check, so the other keys of the rule are checked first
        $permission = $this->terminalKeysLast($permission);
        $userArr = ['user' => $user];
        /** @var \CakeDC\Api\Service\Service $service */
        $service = $request->getAttribute('service');

        $action = $service->getAction();
        // a target set by the plugin, for example by CrudRelations, is checked instead of the action
        $target = (array)$request->getAttribute(self::TARGET_ATTRIBUTE);
        $reserved = [
            'service' => $target['service'] ?? $action->getService()->getName(),
            'action' => $target['action'] ?? $action->getName(),
            'method' => $request->getMethod(),
            'role' => $role,
        ];

        foreach ($permission as $key => $value) {
            $inverse = is_string($key) && $this->startsWith($key, '*');
            if ($inverse) {
                $key = ltrim($key, '*');
            }

            if (is_callable($value)) {
                $return = (bool)call_user_func($value, $user, $role, $request);
            } elseif (is_array($value) && isset($value['className'])) {
                $ruleInstance = RuleRegistry::get($value['className'], $value['options'] ?? []);
                $return = $ruleInstance->allowed($user, $role, $request);
            } elseif ($value instanceof Rule) {
                $return = $value->allowed($user, $role, $request);
            } elseif ($key === 'bypassAuth' && $value === true) {
                $return = true;
            } elseif ($key === 'allowed') {
                $return = !empty($user) && (bool)$value;
            } elseif ($key === 'service' && is_array($reserved['service'])) {
                // a target may name its service in more than one spelling; any of them may match
                $return = false;
                foreach ($reserved['service'] as $candidate) {
                    $return = $return || $this->matchOrAsterisk($value, $candidate, true);
                }
            } elseif (array_key_exists($key, $reserved)) {
                $return = $this->matchOrAsterisk($value, $reserved[$key], true);
            } else {
                if (!$this->startsWith($key, 'user.')) {
                    $key = 'user.' . $key;
                }

                $return = $this->matchOrAsterisk($value, Hash::get($userArr, $key));
            }

            if ($inverse) {
                $return = !$return;
            }
            if ($key === 'allowed' || $key === 'bypassAuth') {
                $reason = sprintf(
                    'For %s --> Rule matched %s with result = %s',
                    json_encode($reserved, JSON_THROW_ON_ERROR),
                    json_encode($permission, JSON_THROW_ON_ERROR),
                    $return,
                );

                return new PermissionMatchResult($return, $reason);
            }
            if (!$return) {
                break;
            }
        }

        return null;
    }

    /**
     * Moves the `allowed` and `bypassAuth` keys of a permission rule after its other keys.
     *
     * These keys end the check of a rule, so a rule that started with one of them matched
     * without checking its service, action, method or role.
     *
     * @param array $permission Permission rule.
     * @return array
     */
    protected function terminalKeysLast(array $permission): array
    {
        $terminal = [];
        foreach ($permission as $key => $value) {
            if (in_array(ltrim((string)$key, '*'), ['allowed', 'bypassAuth'], true)) {
                $terminal[$key] = $value;
                unset($permission[$key]);
            }
        }

        return $permission + $terminal;
    }

    /**
     * Check if rule matched or '*' present in rule matching anything
     *
     * @param array|string|null $possibleValues Values that are accepted (from permission config)
     * @param mixed|string|null $value Value to check with. We'll check the 'dasherized' value too
     * @param bool $allowEmpty If true and $value is null, the rule will pass
     * @return bool
     */
    protected function matchOrAsterisk($possibleValues, $value, $allowEmpty = false): bool
    {
        $possibleArray = (array)$possibleValues;

        return $possibleValues === '*' ||
        $value === $possibleValues ||
        in_array($value, $possibleArray) ||
        in_array($this->camelizeByChars((string)$value), $possibleArray);
    }

    /**
     * Camelize by breaking chars.
     *
     * @param string $value String to camelize.
     * @return string
     */
    protected function camelizeByChars(string $value): string
    {
        $result = $value;
        foreach ($this->getConfig('route_breaking_chars') as $char) {
            $result = Inflector::camelize($result, $char);
        }

        return $result;
    }

    /**
     * Checks if $haystack begins with $needle
     *
     * @see http://stackoverflow.com/a/7168986/2588539
     * @param string $haystack The whole string
     * @param string $needle The beginning to check
     * @return bool
     */
    protected function startsWith($haystack, $needle): bool
    {
        return str_starts_with($haystack, $needle);
    }
}
