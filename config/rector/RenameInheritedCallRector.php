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
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Reflection\ClassReflection;
use Rector\Contract\Rector\ConfigurableRectorInterface;
use Rector\PHPStan\ScopeFetcher;
use Rector\Rector\AbstractRector;
use Rector\Renaming\ValueObject\MethodCallRename;
use Symplify\RuleDocGenerator\ValueObject\CodeSample\ConfiguredCodeSample;
use Symplify\RuleDocGenerator\ValueObject\RuleDefinition;

/**
 * Renames the calls of renamed methods that a subclass makes on itself or on its parent.
 *
 * RenameMethodRector misses two of them: it resolves `parent` to a static type that never
 * matches the configured class, and it skips `$this->_x()` while the class still declares `_x()`,
 * which is the case until the declaration itself is renamed in the same run.
 */
final class RenameInheritedCallRector extends AbstractRector implements ConfigurableRectorInterface
{
    /**
     * @var array<\Rector\Renaming\ValueObject\MethodCallRename>
     */
    private array $renames = [];

    /**
     * @inheritDoc
     */
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Rename the calls a subclass makes to renamed methods of its parents', [
            new ConfiguredCodeSample(
                'return parent::_getEntitiesQuery();',
                'return parent::getEntitiesQuery();',
                [new MethodCallRename('CakeDC\Api\Service\Action\CrudAction', '_getEntitiesQuery', 'getEntitiesQuery')],
            ),
        ]);
    }

    /**
     * @inheritDoc
     */
    public function getNodeTypes(): array
    {
        return [MethodCall::class, StaticCall::class];
    }

    /**
     * @param \PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\StaticCall $node
     * @return \PhpParser\Node|null
     */
    public function refactor(Node $node): ?Node
    {
        $name = $this->getName($node->name);
        if ($name === null) {
            return null;
        }
        $class = ScopeFetcher::fetch($node)->getClassReflection();
        if (!$class instanceof ClassReflection) {
            return null;
        }
        if ($node instanceof MethodCall) {
            if (!$node->var instanceof Variable || !$this->isName($node->var, 'this')) {
                return null;
            }
            $target = $class;
        } elseif ($node->class instanceof Name && $this->isName($node->class, 'parent')) {
            $target = $class->getParentClass();
        } elseif ($node->class instanceof Name && $this->isNames($node->class, ['self', 'static'])) {
            $target = $class;
        } else {
            return null;
        }
        if (!$target instanceof ClassReflection) {
            return null;
        }
        foreach ($this->renames as $rename) {
            if ($rename->getOldMethod() !== $name || !$target->is($rename->getClass())) {
                continue;
            }
            $new = $rename->getNewMethod();
            // the plugin must have the new name, and a class that declares both names keeps its calls
            if (!$target->hasMethod($new) || $this->declaresBoth($target, $name, $new)) {
                continue;
            }
            $node->name = new Identifier($new);

            return $node;
        }

        return null;
    }

    /**
     * @param array<\Rector\Renaming\ValueObject\MethodCallRename> $configuration Method renames.
     * @return void
     */
    public function configure(array $configuration): void
    {
        $this->renames = $configuration;
    }

    /**
     * Whether the class itself declares both the old and the new method.
     *
     * @param \PHPStan\Reflection\ClassReflection $class Class reflection.
     * @param string $old Old method name.
     * @param string $new New method name.
     * @return bool
     */
    private function declaresBoth(ClassReflection $class, string $old, string $new): bool
    {
        $native = $class->getNativeReflection();
        if (!$native->hasMethod($old) || !$native->hasMethod($new)) {
            return false;
        }

        return $native->getMethod($old)->getDeclaringClass()->getName() === $class->getName()
            && $native->getMethod($new)->getDeclaringClass()->getName() === $class->getName();
    }
}
