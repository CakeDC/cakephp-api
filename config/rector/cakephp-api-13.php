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

/**
 * Rector set for applications that upgrade from cakephp-api 12.x to 13.x or newer.
 *
 * It renames the members that lost their leading underscore in the subclasses and calls of the
 * application, replaces the removed classes, and adds the native return and property types that
 * overrides now need. Run it after installing the new version, see docs/Documentation/upgrading.md.
 */

use CakeDC\Api\Rector\AddInheritedPropertyTypeRector;
use CakeDC\Api\Rector\RenameInheritedCallRector;
use Rector\Config\RectorConfig;
use Rector\Renaming\Rector\MethodCall\RenameMethodRector;
use Rector\Renaming\Rector\Name\RenameClassRector;
use Rector\Renaming\Rector\PropertyFetch\RenamePropertyRector;
use Rector\Renaming\ValueObject\MethodCallRename;
use Rector\Renaming\ValueObject\RenameProperty;
use Rector\TypeDeclaration\Rector\ClassMethod\AddReturnTypeDeclarationBasedOnParentClassMethodRector;

require_once __DIR__ . '/AddInheritedPropertyTypeRector.php';
require_once __DIR__ . '/RenameInheritedCallRector.php';

return static function (RectorConfig $rectorConfig): void {
    $changes = require __DIR__ . '/cakephp-api-13-changes.php';

    $rectorConfig->ruleWithConfiguration(RenameClassRector::class, $changes['classes']);

    $methodRenames = [];
    foreach ($changes['methods'] as $class => $names) {
        foreach ($names as $name) {
            $methodRenames[] = new MethodCallRename($class, $name, substr($name, 1));
        }
    }
    $rectorConfig->ruleWithConfiguration(RenameMethodRector::class, $methodRenames);
    // RenameMethodRector misses `parent::` calls, and `$this->` calls while the old declaration exists
    $rectorConfig->ruleWithConfiguration(RenameInheritedCallRector::class, $methodRenames);

    $propertyRenames = [];
    foreach ($changes['properties'] as $class => $names) {
        foreach ($names as $name) {
            $propertyRenames[] = new RenameProperty($class, $name, substr($name, 1));
        }
    }
    $rectorConfig->ruleWithConfiguration(RenamePropertyRector::class, $propertyRenames);

    // a redeclared property must repeat the type the plugin class now declares; Rector's own
    // AddPropertyTypeDeclarationRector is deprecated and throws since Rector 2.8
    $rectorConfig->ruleWithConfiguration(AddInheritedPropertyTypeRector::class, ['CakeDC\\Api\\']);

    // an override must declare the native return type that the plugin method now has
    $rectorConfig->rule(AddReturnTypeDeclarationBasedOnParentClassMethodRector::class);
};
