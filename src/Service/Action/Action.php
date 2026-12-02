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

namespace CakeDC\Api\Service\Action;

use AllowDynamicProperties;
use Authentication\IdentityInterface;
use Cake\Core\InstanceConfigTrait;
use Cake\Datasource\EntityInterface;
use Cake\Datasource\ResultSetInterface;
use Cake\Event\EventDispatcherInterface;
use Cake\Event\EventDispatcherTrait;
use Cake\Event\EventListenerInterface;
use Cake\Event\EventManager;
use Cake\Utility\Hash;
use Cake\Utility\MergeVariablesTrait;
use Cake\Validation\ValidatorAwareTrait;
use CakeDC\Api\Exception\ValidationException;
use CakeDC\Api\Service\Auth\Auth;
use CakeDC\Api\Service\Service;
use CakeDC\Api\Transformer\TransformerInterface;
use CakeDC\Api\Utility\LegacyMemberGuard;
use Exception;
use InvalidArgumentException;
use ReflectionMethod;

/**
 * Class Action
 *
 * Attachable extensions are set as properties named after them, such as `$this->Cors`.
 *
 * @package CakeDC\Api\Service\Action
 * @implements \Cake\Event\EventDispatcherInterface<\CakeDC\Api\Service\Action\Action>
 */
#[AllowDynamicProperties]
abstract class Action implements EventListenerInterface, EventDispatcherInterface
{
    /**
     * @use \Cake\Event\EventDispatcherTrait<\CakeDC\Api\Service\Action\Action>
     */
    use EventDispatcherTrait;
    use InstanceConfigTrait;
    use MergeVariablesTrait;
    use ValidatorAwareTrait;

    /**
     * Extensions to load and attach to listener
     *
     * @var array
     */
    public array $extensions = [];

    /**
     * An Auth instance.
     *
     * @deprecated 14.0.0 See \CakeDC\Api\Service\Auth\Auth. Will be removed in 15.0.0.
     */
    public ?Auth $Auth = null;

    /**
     * Default Action options.
     */
    protected array $_defaultConfig = [];

    /**
     * A Service reference.
     *
     * @var \CakeDC\Api\Service\Service
     */
    protected $service;

    /**
     * Activated route.
     */
    protected ?array $route = null;

    /**
     * Extension registry.
     */
    protected ?ExtensionRegistry $_extensions = null;

    /**
     * Action name.
     */
    protected ?string $name = null;

    /**
     * Action constructor.
     *
     * @param array $config Configuration options passed to the constructor
     * @throws \Exception
     */
    public function __construct(array $config = [])
    {
        LegacyMemberGuard::check($this, LegacyMemberGuard::ACTION);
        if (!empty($config['name'])) {
            $this->setName($config['name']);
        }
        if (!empty($config['service'])) {
            $this->setService($config['service']);
        }
        if (!empty($config['route'])) {
            $this->setRoute($config['route']);
        }
        if (!empty($config['Extension'])) {
            $this->extensions = Hash::merge($this->extensions, $config['Extension']);
        }
        $extensionRegistry = null;
        $eventManager = null;
        if (!empty($config['eventManager'])) {
            $eventManager = $config['eventManager'];
        }
        $this->_eventManager = $eventManager ?: new EventManager();
        $this->setConfig($config);
        $this->initialize($config);
        $this->_eventManager->on($this);
        $this->setExtensions($extensionRegistry);
        $this->loadExtensions();
    }

    /**
     * Initialize an action instance
     *
     * @param array $config Configuration options passed to the constructor
     * @return void
     */
    public function initialize(array $config): void
    {
        $this->Auth = $this->initializeAuth();
    }

    /**
     * Gets an action name.
     *
     * @return string|null
     */
    public function getName(): ?string
    {
        return $this->name;
    }

    /**
     * Sets an action name.
     *
     * @param string $name An action name.
     * @return self
     */
    public function setName(string $name): self
    {
        $this->name = $name;

        return $this;
    }

    /**
     * Returns activated route.
     *
     * @return ?array
     */
    public function getRoute(): ?array
    {
        return $this->route;
    }

    /**
     * Sets activated route.
     *
     * @param array $route Route config.
     * @return self
     */
    public function setRoute(array $route): self
    {
        $this->route = $route;

        return $this;
    }

    /**
     * @return \CakeDC\Api\Service\Service
     */
    public function getService(): Service
    {
        return $this->service;
    }

    /**
     * Set a service
     *
     * @param \CakeDC\Api\Service\Service $service service
     * @return void
     */
    public function setService(Service $service): void
    {
        $this->service = $service;
    }

    /**
     * Apply validation process.
     *
     * @return bool
     */
    public function validates(): bool
    {
        return true;
    }

    /**
     * Execute action.
     *
     * @return mixed
     */
    abstract public function execute(): mixed;

    /**
     * Action execution life cycle.
     *
     * @return mixed
     * @throws \Exception
     */
    public function process(): mixed
    {
        $event = $this->dispatchEvent('Action.beforeProcess', ['action' => $this]);

        if ($event->isStopped()) {
            return $event->getResult();
        }

        $event = $this->dispatchEvent('Action.onAuth', ['action' => $this]);
        if ($event->isStopped()) {
            return $event->getResult();
        }
        $event = $this->dispatchEvent('Action.beforeValidate', []);

        if ($event->isStopped()) {
            $this->dispatchEvent('Action.beforeValidateStopped', []);

            return $event->getResult();
        }

        if (!$this->validates()) {
            $this->dispatchEvent('Action.validationFailed', []);
            throw new ValidationException(__('Validation failed'), 0, null, []);
        }

        $event = $this->dispatchEvent('Action.beforeExecute', []);

        if ($event->isStopped()) {
            $this->dispatchEvent('Action.beforeExecuteStopped', []);

            return $event->getResult();
        }

        $result = method_exists($this, 'action') ? $this->executeAction() : $this->execute();
        $this->dispatchEvent('Action.afterProcess', ['result' => $result]);

        return $result;
    }

    /**
     * Execute action call to the method.
     *
     * This method pass action params as method params.
     *
     * @param string $methodName Method name.
     * @return mixed
     * @throws \Exception
     */
    protected function executeAction(string $methodName = 'action'): mixed
    {
        $parser = $this->getService()->getParser();
        $params = $parser->getParams();
        $arguments = [];
        $reflection = new ReflectionMethod($this, $methodName);
        foreach ($reflection->getParameters() as $param) {
            $paramName = $param->getName();
            if (!isset($params[$paramName])) {
                if ($param->isOptional()) {
                    $arguments[] = $param->getDefaultValue();
                } else {
                    throw new Exception('Missing required param: ' . $paramName, 409);
                }
            } elseif ($params[$paramName] === '' && $param->isOptional()) {
                $arguments[] = $param->getDefaultValue();
            } else {
                $value = $params[$paramName];
                $arguments[] = is_numeric($value) ? 0 + $value : $value;
            }
        }

        return call_user_func_array([$this, $methodName], $arguments);
    }

    /**
     * @return array
     */
    public function implementedEvents(): array
    {
        $eventMap = [
            'Action.beforeProcess' => 'beforeProcess',
            'Action.beforeValidate' => 'beforeValidate',
            'Action.beforeExecute' => 'beforeExecute',
            'Action.afterProcess' => 'afterProcess',
        ];
        $events = [];

        foreach ($eventMap as $event => $method) {
            if (!method_exists($this, $method)) {
                continue;
            }
            $events[$event] = $method;
        }

        return $events;
    }

    /**
     * Returns action input params
     *
     * @param string|null $name Dot separated name of the value to read. Or null to read all data.
     * @param mixed $default The default data.
     * @return mixed The value being read.
     */
    public function getData($name = null, $default = null): mixed
    {
        $data = $this->getService()->getParser()->getParams();
        if ($name === null) {
            return $data;
        }

        /** @psalm-suppress PossiblyNullArgument */
        return Hash::get($data, $name, $default);
    }

    /**
     * @return ?\CakeDC\Api\Service\Action\ExtensionRegistry
     */
    public function getExtensions(): ?ExtensionRegistry
    {
        return $this->_extensions;
    }

    /**
     * Returns unpacked identity request attribute. Helper auth method.
     *
     * @return mixed
     */
    public function getIdentity(): mixed
    {
        $identity = $this->getService()->getRequest()->getAttribute('identity');
        if ($identity) {
            return $identity instanceof IdentityInterface ? $identity->getOriginalData() : $identity;
        }

        return $identity;
    }

    /**
     * Set a service
     *
     * @param \CakeDC\Api\Service\Action\ExtensionRegistry|null $extensions Extension registry.
     * @return self
     */
    public function setExtensions(?ExtensionRegistry $extensions = null): self
    {
        if ($extensions instanceof ExtensionRegistry) {
            $this->_extensions = $extensions;
        } elseif (!$this->_extensions instanceof ExtensionRegistry) {
            $this->_extensions = new ExtensionRegistry($this);
        }

        return $this;
    }

    /**
     * Loads the defined extensions using the Extension factory.
     *
     * @return void
     * @throws \Exception
     */
    protected function loadExtensions(): void
    {
        if ($this->extensions === []) {
            return;
        }
        $registry = $this->getExtensions();
        $this->_mergeVars(['extensions'], ['associative' => ['extensions']]);
        foreach ($this->extensions as $key => $value) {
            if (is_string($key) && $value === false) {
                unset($this->extensions[$key]);
            }
        }

        $extensions = $registry->normalizeArray($this->extensions);
        foreach ($extensions as $name => $properties) {
            // an extension listed without a plugin prefix, such as `Sort`, has no `className` key
            $instance = $registry->load((string)$name, $properties);
            $this->_eventManager->on($instance);
            if ($instance->attachable()) {
                [, $prop] = pluginSplit($name);
                $this->{$prop} = $instance;
            }
        }
    }

    /**
     * Initialize auth.
     *
     * @return \CakeDC\Api\Service\Auth\Auth
     * @deprecated 14.0.0 See \CakeDC\Api\Service\Auth\Auth. Will be removed in 15.0.0.
     */
    protected function initializeAuth(): Auth
    {
        $config = $this->authConfig();
        $auth = new Auth($config);
        if (array_key_exists('allow', $config)) {
            $auth->allow($config['allow']);

            return $auth;
        }

        return $auth;
    }

    /**
     * Prepare Auth configuration.
     *
     * @return array
     * @deprecated 14.0.0 See \CakeDC\Api\Service\Auth\Auth. Will be removed in 15.0.0.
     */
    protected function authConfig(): array
    {
        $defaultConfig = (array)$this->getConfig('Auth');

        return Hash::merge($defaultConfig, [
            'service' => $this->service,
            'request' => $this->service->getRequest(),
            'response' => $this->service->getResponse(),
            'action' => $this,
        ]);
    }

    /**
     * Transform data using specified transformer
     *
     * Automatically handles:
     * - Single entities
     * - Collections (ResultSet, array, iterable)
     * - Paginated results (preserves pagination metadata)
     * - Arrays (JOIN results, matchingData, joinData)
     *
     * @param mixed $data Entity, array, or collection to transform
     * @param string $transformerClass Transformer class name (must implement TransformerInterface)
     * @return array Transformed data
     * @throws \InvalidArgumentException If transformer class doesn't exist or doesn't implement TransformerInterface
     */
    protected function transform($data, string $transformerClass): array
    {
        if (!class_exists($transformerClass)) {
            throw new InvalidArgumentException(sprintf('Transformer class %s does not exist', $transformerClass));
        }

        if (!is_subclass_of($transformerClass, TransformerInterface::class)) {
            throw new InvalidArgumentException(
                sprintf('Transformer class %s must implement %s', $transformerClass, TransformerInterface::class),
            );
        }

        $transformer = new $transformerClass();

        if (is_array($data) && isset($data['data']) && isset($data['pagination'])) {
            $data['data'] = $this->transformCollection($data['data'], $transformer);

            return $data;
        }

        if ($data instanceof ResultSetInterface) {
            return $this->transformCollection($data, $transformer);
        }

        if (is_iterable($data) && !($data instanceof EntityInterface) && !is_array($data)) {
            return $this->transformCollection($data, $transformer);
        }

        if (is_array($data)) {
            if (array_is_list($data)) {
                return $this->transformCollection($data, $transformer);
            }

            return $transformer->transform($data);
        }

        return $transformer->transform($data);
    }

    /**
     * Transform collection
     *
     * @param iterable $collection Collection to transform
     * @param \CakeDC\Api\Transformer\TransformerInterface $transformer Transformer instance
     * @return array Transformed collection
     */
    private function transformCollection(iterable $collection, TransformerInterface $transformer): array
    {
        $result = [];
        foreach ($collection as $item) {
            $result[] = $transformer->transform($item);
        }

        return $result;
    }
}
