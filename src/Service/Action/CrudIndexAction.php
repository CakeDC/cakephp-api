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

use Cake\Datasource\ResultSetInterface;

/**
 * Class CrudIndexAction
 *
 * @package CakeDC\Api\Service\Action
 */
class CrudIndexAction extends CrudAction
{
    public array $extensions = [];

    /**
     * Execute action.
     *
     * @return \Cake\Datasource\ResultSetInterface
     */
    public function execute(): ResultSetInterface
    {
        return $this->getEntities();
    }
}
