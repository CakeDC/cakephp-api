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

/**
 * Class CrudDeleteAction
 *
 * @package CakeDC\Api\Service\Action
 */
class CrudDeleteAction extends CrudAction
{
    /**
     * Execute action.
     *
     * @return mixed
     */
    public function execute(): mixed
    {
        $record = $this->getEntity($this->id);

        return $this->getTable()->delete($record);
    }
}
