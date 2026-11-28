<?php

namespace CakeDC\Api\Test\TestCase\Rector\Fixture;

use CakeDC\Api\Service\FallbackService;

class ArticlesService extends FallbackService
{
    protected $_table = 'articles';

    public function initialize(): void
    {
        parent::initialize();
        $this->_actionsClassMap['index'] = PublishedIndexAction::class;
    }
}

?>
-----
<?php

namespace CakeDC\Api\Test\TestCase\Rector\Fixture;

use CakeDC\Api\Service\FallbackService;

class ArticlesService extends FallbackService
{
    protected $table = 'articles';

    public function initialize(): void
    {
        parent::initialize();
        $this->actionsClassMap['index'] = PublishedIndexAction::class;
    }
}

?>
