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

use CakeDC\Api\Service\Attribute\ApiActions;
use CakeDC\Api\Service\Attribute\ApiScope;
use CakeDC\Api\Test\App\Service\Action\AttributeScopedCodeAction;
use CakeDC\Api\Test\App\Service\Action\AttributeScopedPlainAction;
use CakeDC\Api\Test\App\Service\Action\AttributeScopedTaggedAction;

/**
 * Attribute routing test service: repeated ApiScope on the class, stacked on
 * the parent's ApiScope. Routes live under /scoped/base/v2/extra.
 */
#[ApiScope('/v2', defaults: ['tier' => 'child'], patterns: ['code' => '[a-z]{3}'])]
#[ApiScope('/extra')]
#[ApiActions([
    AttributeScopedCodeAction::class,
    AttributeScopedTaggedAction::class,
    AttributeScopedPlainAction::class,
])]
class ScopedService extends AttributeScopeBaseService
{
}
