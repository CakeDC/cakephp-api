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

namespace CakeDC\Api\Test\App\Service\Action;

use CakeDC\Api\Service\Attribute\ApiGet;
use CakeDC\Api\Service\Attribute\ApiRoute;

/**
 * Plain ApiRoute with explicit methods, plus a GET route using every optional route parameter.
 */
#[ApiRoute(action: 'search', path: '/search', method: ['GET', 'POST'])]
#[ApiGet(
    action: 'lookup',
    path: '/lookup/{code}',
    name: 'verbsLookupNamed',
    patterns: ['code' => '[0-9]+'],
    defaults: ['flag' => 'on'],
    pass: ['code'],
)]
class AttributeVerbRouteAction extends AttributeEchoAction
{
}
