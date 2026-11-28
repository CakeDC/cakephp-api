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

namespace CakeDC\Api\Utility;

use Cake\Http\ServerRequest;

/**
 * RequestParser class.
 */
class RequestParser
{
    /**
     * Get the domain from the request.
     *
     * @param \Cake\Http\ServerRequest $request The request object.
     * @param bool $replace Whether to replace the domain.
     * @return string
     */
    public static function getDomain(ServerRequest $request, $replace = true): string
    {
        $domain = null;
        $referer = $request->getHeaderLine('Referer');
        if ($referer !== '') {
            $domain = parse_url($referer);
        }
        $host = is_array($domain) && !empty($domain['host']) ? $domain['host'] : $request->domain();

        if ($replace) {
            return str_replace('.', '$', $host);
        }

        return $host;
    }
}
