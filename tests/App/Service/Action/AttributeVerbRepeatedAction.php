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
use CakeDC\Api\Service\Attribute\ApiPost;
use CakeDC\Api\Service\Attribute\ApiRoute;

/**
 * One action class serving several routes through repeated attributes.
 */
#[ApiGet(action: 'ping', path: '/ping')]
#[ApiPost(action: 'pong', path: '/pong')]
#[ApiRoute(action: 'stamp', path: '/', method: 'PATCH')]
class AttributeVerbRepeatedAction extends AttributeEchoAction
{
}
