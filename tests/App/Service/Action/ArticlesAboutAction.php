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
 * Reports which service class handled the request and its version, to test versioning.
 */
class ArticlesAboutAction extends Action
{
    public function execute(): mixed
    {
        $service = $this->getService();

        return [
            'service' => $service::class,
            'version' => $service->getVersion(),
        ];
    }
}
