<?php

namespace CakeDC\Api\Test\TestCase\Rector\Fixture;

use Cake\ORM\Query\SelectQuery;
use CakeDC\Api\Service\Action\CrudIndexAction;

class PublishedIndexAction extends CrudIndexAction
{
    protected function _getEntitiesQuery(): SelectQuery
    {
        $query = parent::_getEntitiesQuery();

        return $query->where([$this->_table->aliasField('published') => true]);
    }

    public function execute()
    {
        return parent::execute();
    }
}

?>
-----
<?php

namespace CakeDC\Api\Test\TestCase\Rector\Fixture;

use Cake\ORM\Query\SelectQuery;
use CakeDC\Api\Service\Action\CrudIndexAction;

class PublishedIndexAction extends CrudIndexAction
{
    protected function getEntitiesQuery(): SelectQuery
    {
        $query = parent::getEntitiesQuery();

        return $query->where([$this->table->aliasField('published') => true]);
    }

    public function execute(): \Cake\Datasource\ResultSetInterface
    {
        return parent::execute();
    }
}

?>
