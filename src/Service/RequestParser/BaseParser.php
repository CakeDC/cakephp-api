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

namespace CakeDC\Api\Service\RequestParser;

use CakeDC\Api\Service\Service;
use CakeDC\Api\Utility\LegacyMemberGuard;

/**
 * Base class for a Service content negotiation Adapter.
 */
abstract class BaseParser
{
    /**
     * Reference to the Service.
     */
    protected ?Service $service = null;

    /**
     * Constructor
     *
     * @param \CakeDC\Api\Service\Service $service The Service instantiating the Adapter.
     */
    public function __construct(Service $service)
    {
        LegacyMemberGuard::check($this, LegacyMemberGuard::PARSER);
        $this->service = $service;
    }

    /**
     * Resolves the request params as a key => value array.
     *
     * @return array
     */
    abstract public function getParams(): array;

    /**
     * Processes the HTTP request.
     *
     * @return bool
     */
    abstract public function request(): bool;
}
