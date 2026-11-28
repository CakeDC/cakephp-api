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

/**
 * Route whose own pattern overrides the service ApiScope pattern.
 */
#[ApiGet(action: 'tagged', path: '/tagged/{code}', patterns: ['code' => '[0-9]+'])]
class AttributeScopedTaggedAction extends AttributeEchoAction
{
}
