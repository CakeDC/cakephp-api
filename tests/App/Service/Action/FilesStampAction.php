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

use Cake\I18n\Date;
use Cake\I18n\DateTime;
use CakeDC\Api\Service\Action\Action;

/**
 * Returns fixed date and datetime values, for the date formatting of the renderers.
 */
class FilesStampAction extends Action
{
    public function execute(): mixed
    {
        return [
            'title' => 'Stamp',
            'created' => new DateTime('2026-01-02 03:04:05', 'UTC'),
            'day' => new Date('2026-01-02'),
        ];
    }
}
