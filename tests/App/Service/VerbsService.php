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
use CakeDC\Api\Service\FallbackService;
use CakeDC\Api\Test\App\Service\Action\AttributeScopedPlainAction;
use CakeDC\Api\Test\App\Service\Action\AttributeVerbDeleteAction;
use CakeDC\Api\Test\App\Service\Action\AttributeVerbOptionsAction;
use CakeDC\Api\Test\App\Service\Action\AttributeVerbPatchAction;
use CakeDC\Api\Test\App\Service\Action\AttributeVerbPostAction;
use CakeDC\Api\Test\App\Service\Action\AttributeVerbPutAction;
use CakeDC\Api\Test\App\Service\Action\AttributeVerbRepeatedAction;
use CakeDC\Api\Test\App\Service\Action\AttributeVerbRouteAction;

/**
 * Attribute routing test service: one action per HTTP method shortcut,
 * no ApiResource and no ApiScope.
 *
 * The ApiActions on `initialize()` must be ignored: only class-level
 * attributes are read.
 */
#[ApiActions([
    AttributeVerbPostAction::class,
    AttributeVerbPutAction::class,
    AttributeVerbPatchAction::class,
    AttributeVerbDeleteAction::class,
    AttributeVerbOptionsAction::class,
    AttributeVerbRouteAction::class,
    AttributeVerbRepeatedAction::class,
])]
class VerbsService extends FallbackService
{
    /**
     * @inheritDoc
     */
    #[ApiActions([AttributeScopedPlainAction::class])]
    public function initialize(): void
    {
        parent::initialize();
    }
}
