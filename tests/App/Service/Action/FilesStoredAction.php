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
use League\Flysystem\Filesystem;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;

/**
 * Returns an in-memory filesystem and a path in it, for the Flysystem renderer.
 */
class FilesStoredAction extends Action
{
    public const PATH = 'docs/report.csv';

    public const CONTENTS = "id,title\n1,Stored\n";

    public function execute(): mixed
    {
        $filesystem = new Filesystem(new InMemoryFilesystemAdapter());
        $filesystem->write(self::PATH, self::CONTENTS);

        return [
            'filesystem' => $filesystem,
            'path' => (string)$this->getService()->getRequest()->getQuery('path', self::PATH),
            'name' => 'report.csv',
        ];
    }
}
