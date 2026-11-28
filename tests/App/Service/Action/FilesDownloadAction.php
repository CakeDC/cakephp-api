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
 * Returns the path of a file under tests/Fixture/files, for the File renderer.
 */
class FilesDownloadAction extends Action
{
    public const DIRECTORY = ROOT . DS . 'tests' . DS . 'Fixture' . DS . 'files' . DS;

    public function execute(): mixed
    {
        $file = (string)$this->getService()->getRequest()->getQuery('file', 'report.csv');

        return self::DIRECTORY . basename($file);
    }
}
