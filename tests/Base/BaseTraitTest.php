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

namespace CakeDC\Api\Test\Base;

use Cake\ORM\TableRegistry;

// phpcs:disable
trait BaseTraitTest
{
    /**
     * Sets up the session as a logged in user for an user with id $id
     *
     * @param mixed $id
     * @return void
     */
    protected function loginAsUserId($id)
    {
        $data = TableRegistry::get('CakeDC/Users.Users')->get($id)->toArray();
        $this->session(['Auth' => ['User' => $data]]);
    }
}
