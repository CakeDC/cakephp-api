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

use Cake\Http\ServerRequest;
use RuntimeException;

/**
 * Parse form based data representation.
 */
class FormParser extends BaseParser
{
    /**
     * Resolves the request params as a key => value array.
     *
     * @return array
     */
    public function getParams(): array
    {
        $request = $this->service->getRequest();
        if (!$request instanceof ServerRequest) {
            throw new RuntimeException('Request is not available in the parser.');
        }
        if ($request->is(['post', 'put'])) {
            return (array)$request->getData();
        }

        return (array)$request->getQuery();
    }

    /**
     * Processes the HTTP request.
     *
     * @return bool
     */
    public function request(): bool
    {
        return true;
    }
}
