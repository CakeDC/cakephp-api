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

use CakeDC\Api\Service\Service;

/**
 * Service whose routes collide, used to test the service routes command.
 *
 * `listing` has the same template and method as the resource `index` route.
 */
class CoreCollisionService extends Service
{
    protected array $actions = [
        'listing' => ['method' => ['GET'], 'path' => ''],
    ];

    protected array $resourceOptions = [
        'only' => ['index', 'view', 'listing'],
    ];
}
