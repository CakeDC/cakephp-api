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

use CakeDC\Api\Service\Action\Action;

/**
 * Returns a plain string, for the Raw renderer.
 */
class FilesTextAction extends Action
{
    public const TEXT = "plain <text> & \"quotes\"\nsecond line";

    public function execute(): mixed
    {
        return self::TEXT;
    }
}
