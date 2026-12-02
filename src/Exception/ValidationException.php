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

use Throwable;

/**
 * Used to return validation errors.
 */
class ValidationException extends ServiceException
{
    protected int $_defaultCode = 422;

    /**
     * Validation errors
     */
    protected array $_validationErrors = [];

    /**
     * Construct method, for fast instantiation
     *
     * @param string $message the string of the error message
     * @param int $code The code of the error
     * @param \Exception|null $previous the previous exception.
     * @param array $validationErrors the array with the validations
     */
    public function __construct(
        array|string $message = 'Validation errors',
        ?int $code = 0,
        ?Throwable $previous = null,
        array $validationErrors = [],
    ) {
        if ($code === 0) {
            $code = $this->_defaultCode;
        }
        $this->_validationErrors = $validationErrors;
        parent::__construct($message, $code, $previous);
    }

    /**
     * Sets validation errors
     *
     * @param array $validationErrors the array with the validations
     * @return void
     */
    public function setValidationErrors(array $validationErrors = []): void
    {
        $this->_validationErrors = $validationErrors;
    }

    /**
     * Gets validation errors
     *
     * @return array
     */
    public function getValidationErrors(): array
    {
        return $this->_validationErrors;
    }
}
