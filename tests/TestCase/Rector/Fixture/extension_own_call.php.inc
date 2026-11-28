<?php

namespace CakeDC\Api\Test\TestCase\Rector\Fixture;

use CakeDC\Api\Service\Action\Action;
use CakeDC\Api\Service\Action\Extension\PaginateExtension;

class SmallPageExtension extends PaginateExtension
{
    protected function _limit(Action $action)
    {
        return min(parent::_limit($action), 50);
    }

    public function describe(Action $action): string
    {
        return 'limit ' . $this->_limit($action) . ', page ' . static::_page($action);
    }
}

?>
-----
<?php

namespace CakeDC\Api\Test\TestCase\Rector\Fixture;

use CakeDC\Api\Service\Action\Action;
use CakeDC\Api\Service\Action\Extension\PaginateExtension;

class SmallPageExtension extends PaginateExtension
{
    protected function limit(Action $action): mixed
    {
        return min(parent::limit($action), 50);
    }

    public function describe(Action $action): string
    {
        return 'limit ' . $this->limit($action) . ', page ' . static::page($action);
    }
}

?>
