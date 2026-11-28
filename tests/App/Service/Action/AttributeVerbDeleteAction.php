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

use CakeDC\Api\Service\Attribute\ApiDelete;

/**
 * DELETE-only attribute route with a CORS preflight route.
 */
#[ApiDelete(action: 'purge', path: '/purge', mapCors: true)]
class AttributeVerbDeleteAction extends AttributeEchoAction
{
}
