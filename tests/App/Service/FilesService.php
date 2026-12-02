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
use CakeDC\Api\Test\App\Service\Action\FilesDownloadAction;
use CakeDC\Api\Test\App\Service\Action\FilesStampAction;
use CakeDC\Api\Test\App\Service\Action\FilesStoredAction;
use CakeDC\Api\Test\App\Service\Action\FilesTextAction;

/**
 * Service with non-CRUD actions used to exercise the renderers end-to-end.
 *
 * The renderer is not fixed here: tests select it per request with the
 * `rendererClass` service option or the global `Api.renderer` setting.
 */
class FilesService extends Service
{
    protected array $actions = [
        'text' => ['method' => ['GET'], 'path' => 'text'],
        'stamp' => ['method' => ['GET'], 'path' => 'stamp'],
        'download' => ['method' => ['GET'], 'path' => 'download'],
        'stored' => ['method' => ['GET'], 'path' => 'stored'],
    ];

    protected array $actionsClassMap = [
        'text' => FilesTextAction::class,
        'stamp' => FilesStampAction::class,
        'download' => FilesDownloadAction::class,
        'stored' => FilesStoredAction::class,
    ];

    protected array $resourceOptions = [
        'only' => ['text', 'stamp', 'download', 'stored'],
    ];
}
