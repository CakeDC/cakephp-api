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

namespace CakeDC\Api\Service;

use Cake\Routing\RouteBuilder;
use CakeDC\Api\Routing\ApiRouter;
use CakeDC\Api\Service\Action\ListAction;
use Override;

/**
 * Class ListingService
 *
 * @package CakeDC\Api\Service
 */
class ListingService extends Service
{
    protected array $actionsClassMap = [
        'list' => ListAction::class,
    ];

    /**
     * Initialize service level routes
     *
     * @return void
     */
    #[Override]
    public function loadRoutes(): void
    {
        $builder = ApiRouter::createRouteBuilder('/', []);
        $builder->scope('/', function (RouteBuilder $routes): void {
            $routes->setExtensions($this->routeExtensions);
            $routes->connect('/listing/', ['controller' => 'listing', 'action' => 'list']);
        });
    }
}
