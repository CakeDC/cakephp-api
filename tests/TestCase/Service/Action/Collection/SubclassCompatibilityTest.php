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

namespace CakeDC\Api\Test\TestCase\Service\Action\Collection;

use CakeDC\Api\Test\App\Service\Action\UntypedCollectionAction;
use CakeDC\Api\TestSuite\TestCase;

/**
 * Plugin classes are extended by apps. An app class overriding a hook without native types
 * is a fatal error as soon as the plugin adds a native type to that hook, so loading such a
 * subclass here makes that BC break fail the suite.
 */
class SubclassCompatibilityTest extends TestCase
{
    public function testCollectionActionHooksCanBeOverriddenWithoutTypes(): void
    {
        $this->assertTrue(class_exists(UntypedCollectionAction::class));
    }
}
