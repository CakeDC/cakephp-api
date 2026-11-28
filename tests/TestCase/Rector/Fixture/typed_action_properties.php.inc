<?php

namespace CakeDC\Api\Test\TestCase\Rector\Fixture;

use CakeDC\Api\Service\Action\CrudIndexAction;

class PublishedIndexAction extends CrudIndexAction
{
    protected $_finder = 'published';

    protected $_table;

    protected $_route;

    protected $pageSize = 20;
}

?>
-----
<?php

namespace CakeDC\Api\Test\TestCase\Rector\Fixture;

use CakeDC\Api\Service\Action\CrudIndexAction;

class PublishedIndexAction extends CrudIndexAction
{
    protected ?string $finder = 'published';

    protected ?\Cake\ORM\Table $table = null;

    protected ?array $route = null;

    protected $pageSize = 20;
}

?>
