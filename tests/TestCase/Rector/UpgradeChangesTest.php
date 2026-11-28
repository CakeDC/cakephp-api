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

namespace CakeDC\Api\Test\TestCase\Rector;

use CakeDC\Api\Service\Action\Action;
use CakeDC\Api\Service\Action\Extension\Extension as ActionExtension;
use CakeDC\Api\Service\Extension\Extension as ServiceExtension;
use CakeDC\Api\Service\Renderer\BaseRenderer;
use CakeDC\Api\Service\RequestParser\BaseParser;
use CakeDC\Api\Service\Service;
use CakeDC\Api\Utility\LegacyMemberGuard;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionProperty;
use ReflectionType;
use ReflectionUnionType;

/**
 * The changes listed for the Rector set match the plugin code and LegacyMemberGuard.
 */
class UpgradeChangesTest extends TestCase
{
    /**
     * @return array
     */
    protected function changes(): array
    {
        return require dirname(__DIR__, 3) . '/config/rector/cakephp-api-13-changes.php';
    }

    public function testRemovedClassesHaveReplacements(): void
    {
        foreach ($this->changes()['classes'] as $old => $new) {
            $this->assertFalse(class_exists($old), $old);
            $this->assertTrue(class_exists($new), $new);
        }
    }

    public function testRenamedMethodsExistOnlyWithTheNewName(): void
    {
        $src = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR;
        foreach ($this->changes()['methods'] as $class => $names) {
            foreach ($names as $name) {
                // RegisterAction still has the `_afterRegister()` of the cakedc/users RegisterTrait
                $old = method_exists($class, $name) ? (string)(new ReflectionMethod($class, $name))->getFileName() : '';
                $this->assertStringStartsNotWith($src, $old, "$class::$name()");
                $this->assertTrue(method_exists($class, substr($name, 1)), "$class::" . substr($name, 1) . '()');
            }
        }
    }

    public function testRenamedPropertiesExistOnlyWithTheNewName(): void
    {
        foreach ($this->changes()['properties'] as $class => $names) {
            foreach ($names as $name) {
                $this->assertFalse(property_exists($class, $name), "$class::\$$name");
                $this->assertTrue(property_exists($class, substr($name, 1)), "$class::\$" . substr($name, 1));
            }
        }
    }

    public function testTypesOfRenamedPropertiesCanBeWrittenByTheSet(): void
    {
        // AddInheritedPropertyTypeRector repeats named and union types; it leaves an intersection type out,
        // and a subclass that redeclares such a property would then stop PHP with a fatal error
        $typed = 0;
        foreach ($this->changes()['properties'] as $class => $names) {
            foreach ($names as $name) {
                $declared = (new ReflectionProperty($class, substr($name, 1)))->getType();
                if (!$declared instanceof ReflectionType) {
                    continue;
                }
                $typed++;
                $this->assertTrue(
                    $declared instanceof ReflectionNamedType || $declared instanceof ReflectionUnionType,
                    "$class::\$" . substr($name, 1),
                );
            }
        }
        // the renamed properties do have native types, so the set must add them
        $this->assertGreaterThan(20, $typed);
    }

    public function testRenamesMatchTheLegacyMemberGuard(): void
    {
        $groups = [
            Action::class => LegacyMemberGuard::ACTION,
            Service::class => LegacyMemberGuard::SERVICE,
            ActionExtension::class => LegacyMemberGuard::ACTION_EXTENSION,
            ServiceExtension::class => LegacyMemberGuard::SERVICE_EXTENSION,
            BaseRenderer::class => LegacyMemberGuard::RENDERER,
            BaseParser::class => LegacyMemberGuard::PARSER,
        ];
        $changes = $this->changes();
        foreach ($groups as $root => $legacy) {
            foreach (['methods', 'properties'] as $kind) {
                $renamed = [];
                foreach ($changes[$kind] as $class => $names) {
                    if (is_a($class, $root, true)) {
                        $renamed = array_merge($renamed, $names);
                    }
                }
                $renamed = array_values(array_unique($renamed));
                sort($renamed);
                $guarded = $legacy[$kind];
                sort($guarded);
                $this->assertSame($guarded, $renamed, "$root $kind");
            }
        }
    }
}
