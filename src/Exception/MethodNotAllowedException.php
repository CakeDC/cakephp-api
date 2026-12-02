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

namespace CakeDC\Api\Exception;

use Cake\Core\Exception\CakeException;
use Throwable;

/**
 * Class MethodNotAllowedException
 * Used to configure an exception for a service error.
 *
 * @package CakeDC\Api\Exception
 */
class MethodNotAllowedException extends CakeException
{
    /**
     * MethodNotAllowedException constructor.
     *
     * @param string $message the string of the error message
     * @param int $code The code of the error
     * @param \Exception|null $previous the previous exception.
     */
    public function __construct(array|string|null $message = null, ?int $code = 405, ?Throwable $previous = null)
    {
        if (empty($message)) {
            $message = 'Method not allowed';
        }
        parent::__construct($message, $code, $previous);
    }

    /**
     * File setter
     *
     * @param string $file file name
     * @return void
     */
    public function setFile(string $file = ''): void
    {
        $this->file = $file;
    }

    /**
     * Line setter
     *
     * @param int $line set the line of the code
     * @return void
     */
    public function setLine(int $line = 0): void
    {
        $this->line = $line;
    }
}
