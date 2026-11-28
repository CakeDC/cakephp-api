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

namespace CakeDC\Api\Test\TestCase\Integration;

use CakeDC\Api\Service\FallbackService;

/**
 * A fallback service of an application that was written for 12.x: it overrides a method by its
 * old underscore name, which the plugin no longer calls.
 */
class LegacyFallbackService extends FallbackService
{
    /**
     * @param array $route Route.
     * @return array
     */
    protected function _actionOptions(array $route): array
    {
        return ['scope' => 'owner'];
    }
}
