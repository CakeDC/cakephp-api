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

namespace CakeDC\Api\Test\TestCase\Utility;

use Cake\Core\Configure;
use Cake\Core\Exception\CakeException;
use Cake\ORM\Query\SelectQuery;
use CakeDC\Api\Service\Action\Action;
use CakeDC\Api\Service\Action\Auth\SecondFactorTrait;
use CakeDC\Api\Service\Action\CrudIndexAction;
use CakeDC\Api\Service\Action\Extension\CursorPaginateExtension;
use CakeDC\Api\Service\Action\Extension\Extension as ActionExtension;
use CakeDC\Api\Service\Action\Extension\SortableTrait;
use CakeDC\Api\Service\Action\Traits\ReCaptchaTrait;
use CakeDC\Api\Service\FallbackService;
use CakeDC\Api\TestSuite\TestCase;
use CakeDC\Api\Utility\LegacyMemberGuard;
use CakeDC\Auth\Traits\ReCaptchaTrait as AuthReCaptchaTrait;

/**
 * An override that still uses a pre-13.0 name is never called, so the guard must refuse it.
 */
class LegacyMemberGuardTest extends TestCase
{
    public function testActionOverridingAnOldHookIsRefused(): void
    {
        $this->expectException(CakeException::class);
        $this->expectExceptionMessage('::_getEntitiesQuery() (now getEntitiesQuery())');

        // an app action that scoped the index query through the old hook
        new class extends CrudIndexAction {
            protected function _getEntitiesQuery(): SelectQuery
            {
                return $this->getTable()->find()->where(['owner_id' => 1]);
            }
        };
    }

    public function testServiceDeclaringAnOldPropertyIsRefused(): void
    {
        $this->expectException(CakeException::class);
        $this->expectExceptionMessage('::$_table (now $table)');

        new class extends FallbackService {
            protected $_table = 'Articles';
        };
    }

    public function testOldNameOfAnotherPackageTraitPasses(): void
    {
        // the cakedc/auth trait still names its method `_getReCaptchaInstance()`, and an application
        // cannot rename it; Action has no `getReCaptchaInstance()`, so nothing is overridden
        $object = new class extends Action {
            use AuthReCaptchaTrait;

            /**
             * No service is needed for this check.
             */
            public function __construct()
            {
            }

            public function execute(): mixed
            {
                return null;
            }
        };

        LegacyMemberGuard::check($object, LegacyMemberGuard::ACTION);
        $this->assertTrue(method_exists($object, '_getReCaptchaInstance'));
    }

    public function testPrivateHelperWithAnOldNamePasses(): void
    {
        // a private method cannot have overridden a protected one, so it is the application's own helper
        $object = new class extends CursorPaginateExtension {
            /**
             * No registry is needed for this check.
             */
            public function __construct()
            {
            }

            private function _count(): int
            {
                return 0;
            }

            public function helper(): int
            {
                return $this->_count();
            }
        };

        LegacyMemberGuard::check($object, LegacyMemberGuard::ACTION_EXTENSION);
        $this->assertSame(0, $object->helper());
    }

    public function testOldNameInATraitOfTheApplicationIsRefused(): void
    {
        $this->expectException(CakeException::class);
        $this->expectExceptionMessage('::_getEntitiesQuery() (now getEntitiesQuery())');

        new class extends CrudIndexAction {
            use LegacyScopeTrait;
        };
    }

    public function testOldNameOfAPluginTraitIsRefused(): void
    {
        $this->expectException(CakeException::class);
        $this->expectExceptionMessage('::_getReCaptchaInstance() (now getReCaptchaInstance())');

        // the new name comes from the plugin trait, not from Action, and the override is never called
        new class extends Action {
            use ReCaptchaTrait;

            protected function _getReCaptchaInstance(): ?object
            {
                return null;
            }

            public function execute(): mixed
            {
                return null;
            }
        };
    }

    public function testOldSortHelperWithThePluginTraitIsRefused(): void
    {
        $object = new class extends ActionExtension {
            use SortableTrait;

            /**
             * No registry is needed for this check.
             */
            public function __construct()
            {
            }

            public function implementedEvents(): array
            {
                return [];
            }

            protected function _sortField(?Action $action, mixed $field): ?string
            {
                return $field === 'title' ? 'title' : null;
            }
        };

        $this->expectException(CakeException::class);
        $this->expectExceptionMessage('::_sortField() (now sortField())');
        LegacyMemberGuard::check($object, LegacyMemberGuard::ACTION_EXTENSION);
    }

    public function testOldSecondFactorCheckIsRefused(): void
    {
        $this->expectException(CakeException::class);
        $this->expectExceptionMessage('::_hasWebauthnCredential() (now hasWebauthnCredential())');

        // 12.0.2 and 12.0.3 named the enrollment checks with an underscore; an override that keeps the
        // old name is never asked, so the plugin's own check would decide who may enroll a second factor
        new class extends Action {
            use SecondFactorTrait;

            protected function _hasWebauthnCredential(mixed $identity): bool
            {
                return true;
            }

            public function execute(): mixed
            {
                return null;
            }
        };
    }

    public function testOffSwitchSetBeforeThePluginConfigLoadsIsKept(): void
    {
        $api = Configure::read('Api');
        Configure::write('Api.legacyMemberGuard', false);
        try {
            // the plugin bootstrap loads this file after the application has set its configuration
            Configure::load('CakeDC/Api.api');
            $this->assertFalse(Configure::read('Api.legacyMemberGuard'));
        } finally {
            Configure::delete('Api');
            if ($api !== null) {
                Configure::write('Api', $api);
            }
        }
    }

    public function testOnlyTheBooleanFalseTurnsTheGuardOff(): void
    {
        // a string, as read from an environment variable, leaves the check on
        Configure::write('Api.legacyMemberGuard', 'false');
        try {
            $this->expectException(CakeException::class);
            new class extends CrudIndexAction {
                protected function _getEntitiesQuery(): SelectQuery
                {
                    return $this->getTable()->find();
                }
            };
        } finally {
            Configure::delete('Api.legacyMemberGuard');
        }
    }

    public function testGuardCanBeTurnedOff(): void
    {
        Configure::write('Api.legacyMemberGuard', false);
        try {
            $object = new class extends CrudIndexAction {
                /**
                 * No service is needed for this check.
                 */
                public function __construct()
                {
                }

                protected function _getEntitiesQuery(): SelectQuery
                {
                    return $this->getTable()->find();
                }
            };
            LegacyMemberGuard::check($object, LegacyMemberGuard::ACTION);
        } finally {
            Configure::delete('Api.legacyMemberGuard');
        }

        // turning the guard off does not mark the class as checked
        $this->expectException(CakeException::class);
        LegacyMemberGuard::check($object, LegacyMemberGuard::ACTION);
    }

    public function testCurrentNamesPass(): void
    {
        $object = new class {
            protected ?string $table = 'Articles';

            protected function getEntitiesQuery(): string
            {
                return 'a member with its current name';
            }
        };
        LegacyMemberGuard::check($object, LegacyMemberGuard::ACTION);
        LegacyMemberGuard::check($object, LegacyMemberGuard::SERVICE);
        $this->assertTrue(true);
    }
}
