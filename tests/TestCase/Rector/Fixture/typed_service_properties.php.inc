<?php

namespace CakeDC\Api\Test\TestCase\Rector\Fixture;

use CakeDC\Api\Service\NestedCrudService;

class CommentsService extends NestedCrudService
{
    protected $_actionsClassMap = [
        'index' => CommentsIndexAction::class,
    ];

    protected $_idName = 'uuid';

    protected $_parentIdName = 'article_id';

    protected $_routePrefix = 'comments';
}

?>
-----
<?php

namespace CakeDC\Api\Test\TestCase\Rector\Fixture;

use CakeDC\Api\Service\NestedCrudService;

class CommentsService extends NestedCrudService
{
    protected array $actionsClassMap = [
        'index' => CommentsIndexAction::class,
    ];

    protected string $idName = 'uuid';

    protected ?string $parentIdName = 'article_id';

    protected string $routePrefix = 'comments';
}

?>
