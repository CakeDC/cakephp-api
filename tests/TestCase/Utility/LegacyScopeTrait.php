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

use Cake\ORM\Query\SelectQuery;

/**
 * A trait of an application that scopes the index query through the pre-13.0 hook name.
 */
trait LegacyScopeTrait
{
    /**
     * @return \Cake\ORM\Query\SelectQuery
     */
    protected function _getEntitiesQuery(): SelectQuery
    {
        return $this->getTable()->find()->where(['owner_id' => 1]);
    }
}
