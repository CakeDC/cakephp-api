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

namespace CakeDC\Api\Test\App\Service\Extension;

use CakeDC\Api\Service\Extension\Extension;
use CakeDC\Api\Service\ExtensionRegistry;
use Override;

/**
 * Application level service extension used to test extension class resolution.
 */
class CoreProbeExtension extends Extension
{
    /**
     * Number of handled beforeDispatch events.
     */
    public int $calls = 0;

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function implementedEvents(): array
    {
        return [
            'Service.beforeDispatch' => 'beforeDispatch',
        ];
    }

    /**
     * Counts handled events.
     *
     * @return void
     */
    public function beforeDispatch(): void
    {
        $this->calls++;
    }

    /**
     * @return \CakeDC\Api\Service\ExtensionRegistry
     */
    public function getRegistry(): ExtensionRegistry
    {
        return $this->registry;
    }
}
