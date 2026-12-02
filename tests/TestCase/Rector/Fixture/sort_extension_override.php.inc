<?php

namespace CakeDC\Api\Test\TestCase\Rector\Fixture;

use CakeDC\Api\Service\Action\Action;
use CakeDC\Api\Service\Action\Extension\SortExtension;

class PrefixedSortExtension extends SortExtension
{
    protected function _sortField(?Action $action, mixed $field): ?string
    {
        return parent::_sortField($action, is_string($field) ? ltrim($field, '-') : $field);
    }

    public function direction(mixed $direction): string
    {
        return $this->_sortDirection($direction);
    }
}

?>
-----
<?php

namespace CakeDC\Api\Test\TestCase\Rector\Fixture;

use CakeDC\Api\Service\Action\Action;
use CakeDC\Api\Service\Action\Extension\SortExtension;

class PrefixedSortExtension extends SortExtension
{
    protected function sortField(?Action $action, mixed $field): ?string
    {
        return parent::sortField($action, is_string($field) ? ltrim($field, '-') : $field);
    }

    public function direction(mixed $direction): string
    {
        return $this->sortDirection($direction);
    }
}

?>
