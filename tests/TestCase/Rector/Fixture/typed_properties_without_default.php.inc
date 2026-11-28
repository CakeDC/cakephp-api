<?php

namespace CakeDC\Api\Test\TestCase\Rector\Fixture;

use CakeDC\Api\Service\Action\CrudViewAction;

class ArchivedViewAction extends CrudViewAction
{
    protected $_finder;

    protected $_parentIdName;

    protected $_idName;
}

?>
-----
<?php

namespace CakeDC\Api\Test\TestCase\Rector\Fixture;

use CakeDC\Api\Service\Action\CrudViewAction;

class ArchivedViewAction extends CrudViewAction
{
    protected ?string $finder = null;

    protected ?string $parentIdName = null;

    protected string $idName;
}

?>
