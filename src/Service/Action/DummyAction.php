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

namespace CakeDC\Api\Service\Action;

use Override;

/**
 * Class DummyAction
 *
 * @package CakeDC\Api\Service\Action
 */
class DummyAction extends Action
{
    /**
     * Apply validation process.
     *
     * @return bool
     */
    #[Override]
    public function validates(): bool
    {
        return true;
    }

    /**
     * Describe service.
     * For services that inherited from CrudService it provides action description using CrudDescribeAction.
     *
     * @return null
     */
    public function execute(): null
    {
        return null;
    }
}
