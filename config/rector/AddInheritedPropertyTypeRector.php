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

namespace CakeDC\Api\Rector;

use PhpParser\Node;
use PhpParser\Node\ComplexType;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\NullableType;
use PhpParser\Node\Stmt\Property;
use PhpParser\Node\UnionType;
use PHPStan\Reflection\ClassReflection;
use Rector\Contract\Rector\ConfigurableRectorInterface;
use Rector\PHPStan\ScopeFetcher;
use Rector\Rector\AbstractRector;
use ReflectionNamedType;
use ReflectionProperty;
use ReflectionUnionType;
use Symplify\RuleDocGenerator\ValueObject\CodeSample\ConfiguredCodeSample;
use Symplify\RuleDocGenerator\ValueObject\RuleDefinition;

/**
 * Adds the native type that a plugin class declares to a property a subclass redeclares.
 *
 * PHP stops with a fatal error when a subclass redeclares a typed property without the same type.
 * The type is read from the plugin class, so every typed property is covered, also one that the
 * same run renames from its old underscore name. A property redeclared without a default gets
 * `= null` when its type allows null, so it keeps the value it had without a type. Rector's own
 * AddPropertyTypeDeclarationRector is deprecated and throws since Rector 2.8.
 */
final class AddInheritedPropertyTypeRector extends AbstractRector implements ConfigurableRectorInterface
{
    /**
     * Namespace prefixes of the classes whose property types are repeated in subclasses.
     *
     * @var array<string>
     */
    private array $namespaces = [];

    /**
     * @inheritDoc
     */
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Add the type of a parent property to the property a subclass redeclares', [
            new ConfiguredCodeSample(
                'protected $idName = \'uuid\';',
                'protected string $idName = \'uuid\';',
                ['CakeDC\Api\\'],
            ),
        ]);
    }

    /**
     * @inheritDoc
     */
    public function getNodeTypes(): array
    {
        return [Property::class];
    }

    /**
     * @param \PhpParser\Node\Stmt\Property $node
     * @return \PhpParser\Node|null
     */
    public function refactor(Node $node): ?Node
    {
        // a typed property is left alone, and one statement with several properties has one type
        if ($node->type !== null || count($node->props) !== 1) {
            return null;
        }
        $class = ScopeFetcher::fetch($node)->getClassReflection();
        if (!$class instanceof ClassReflection) {
            return null;
        }
        $parent = $this->findParent($class);
        if (!$parent instanceof ClassReflection) {
            return null;
        }
        $name = (string)$this->getName($node);
        $native = $parent->getNativeReflection();
        // the property may still have its old name here: the rename happens in the same run
        foreach (array_unique([$name, ltrim($name, '_')]) as $candidate) {
            if ($candidate === '' || !$native->hasProperty($candidate)) {
                continue;
            }
            $property = $native->getProperty($candidate);
            $type = $this->typeNode($property);
            if ($type instanceof Node) {
                $node->type = $type;
                // without a type the property was null until set; with a type and no default it would be
                // uninitialized, and reading it would stop PHP with an error
                if ($node->props[0]->default === null && $property->getType()?->allowsNull()) {
                    $node->props[0]->default = new ConstFetch(new Name('null'));
                }

                return $node;
            }
        }

        return null;
    }

    /**
     * @param array<string> $configuration Namespace prefixes, such as `CakeDC\Api\`.
     * @return void
     */
    public function configure(array $configuration): void
    {
        $this->namespaces = $configuration;
    }

    /**
     * The nearest parent class that belongs to one of the configured namespaces.
     *
     * @param \PHPStan\Reflection\ClassReflection $class Class of the property.
     * @return \PHPStan\Reflection\ClassReflection|null
     */
    private function findParent(ClassReflection $class): ?ClassReflection
    {
        $parent = $class->getParentClass();
        while ($parent instanceof ClassReflection) {
            foreach ($this->namespaces as $namespace) {
                if (str_starts_with($parent->getName(), $namespace)) {
                    return $parent;
                }
            }
            $parent = $parent->getParentClass();
        }

        return null;
    }

    /**
     * Builds the type node of a property's native type.
     *
     * @param \ReflectionProperty $property Property of the plugin class.
     * @return \PhpParser\Node\Identifier|\PhpParser\Node\Name|\PhpParser\Node\ComplexType|null Null when the
     *   property has no type, or a type this rule does not write (an intersection type).
     */
    private function typeNode(ReflectionProperty $property): Identifier|Name|ComplexType|null
    {
        $type = $property->getType();
        if ($type instanceof ReflectionNamedType) {
            $node = $this->namedTypeNode($type, $property);
            // `mixed` and `null` include null already and cannot be written with `?`
            $plain = in_array($type->getName(), ['mixed', 'null'], true);

            return $type->allowsNull() && !$plain ? new NullableType($node) : $node;
        }
        if ($type instanceof ReflectionUnionType) {
            $types = [];
            foreach ($type->getTypes() as $member) {
                if (!$member instanceof ReflectionNamedType) {
                    return null;
                }
                $types[] = $this->namedTypeNode($member, $property);
            }

            return new UnionType($types);
        }

        return null;
    }

    /**
     * @param \ReflectionNamedType $type Named type.
     * @param \ReflectionProperty $property Property that declares it.
     * @return \PhpParser\Node\Identifier|\PhpParser\Node\Name
     */
    private function namedTypeNode(ReflectionNamedType $type, ReflectionProperty $property): Identifier|Name
    {
        $name = $type->getName();
        if ($type->isBuiltin()) {
            return new Identifier($name);
        }
        // `self` in the plugin class means that class, not the subclass that redeclares the property
        if (in_array($name, ['self', 'static'], true)) {
            $name = $property->getDeclaringClass()->getName();
        }

        return new FullyQualified($name);
    }
}
