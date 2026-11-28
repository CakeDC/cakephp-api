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

namespace CakeDC\Api\Test\App\Service;

use CakeDC\Api\Service\Attribute\ApiScope;
use CakeDC\Api\Service\FallbackService;

/**
 * Abstract parent whose ApiScope stacks under the child's scopes.
 */
#[ApiScope('/base', defaults: ['tier' => 'base', 'origin' => 'parent'], patterns: ['code' => '[0-9]+'])]
abstract class AttributeScopeBaseService extends FallbackService
{
}
