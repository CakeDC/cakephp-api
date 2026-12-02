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

namespace CakeDC\Api\Service\Extension;

use Cake\Core\InstanceConfigTrait;
use Cake\Event\EventListenerInterface;
use CakeDC\Api\Service\ExtensionRegistry;
use CakeDC\Api\Utility\LegacyMemberGuard;

/**
 * Class Extension
 *
 * @package CakeDC\Api\Service\Extension
 */
abstract class Extension implements EventListenerInterface
{
    use InstanceConfigTrait;

    protected array $_defaultConfig = [];

    /**
     * ExtensionRegistry instance.
     */
    protected ExtensionRegistry $registry;

    /**
     * Extension constructor.
     *
     * @param \CakeDC\Api\Service\ExtensionRegistry $registry An ExtensionRegistry instance.
     * @param array $config Configuration.
     */
    public function __construct(ExtensionRegistry $registry, array $config = [])
    {
        LegacyMemberGuard::check($this, LegacyMemberGuard::SERVICE_EXTENSION);
        $this->registry = $registry;
        $this->setConfig($config);
    }
}
