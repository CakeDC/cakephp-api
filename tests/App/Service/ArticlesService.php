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

namespace CakeDC\Api\Test\App\Service;

use CakeDC\Api\Service\FallbackService;
use CakeDC\Api\Test\App\DI\Service\TestService;
use CakeDC\Api\Test\App\Service\Action\FeaturedAction;
use Override;

class ArticlesService extends FallbackService
{
    protected array $actions = [
        'tag' => ['method' => ['PUT', 'POST'], 'path' => 'tag/{id}'],
        'untag' => ['method' => ['PUT', 'POST'], 'path' => 'untag/{id}'],
        'data' => ['method' => ['GET'], 'path' => 'data'],
        'featured' => ['method' => ['GET'], 'path' => 'featured'],
    ];

    #[Override]
    public function initialize(): void
    {
        parent::initialize();

        $this->mapAction('data', DataAction::class, [
            'method' => ['GET'],
            'mapCors' => true,
            'path' => 'data',
        ]);

        $this->mapAction('featured', FeaturedAction::class, [
            'method' => ['GET'],
            'path' => 'featured',
        ]);

        $this->setTable('Articles');

        if ($this->container !== null) {
            $testS = $this->container->get(TestService::class);
            assert($testS instanceof TestService);
        }
    }
}
