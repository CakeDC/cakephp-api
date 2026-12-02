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

use CakeDC\Api\Service\Attribute\ApiGet;
use CakeDC\Api\Service\Attribute\ApiPost;
use CakeDC\Api\Service\Attribute\ApiScope;

/**
 * POST-only attribute route.
 *
 * The ApiScope here and the ApiGet on `execute()` must be ignored: scopes are
 * read from service classes only, routes from class-level attributes only.
 */
#[ApiPost(action: 'create', path: '/create')]
#[ApiScope('/ignored')]
class AttributeVerbPostAction extends AttributeEchoAction
{
    /**
     * @inheritDoc
     */
    #[ApiGet(action: 'methodLevel', path: '/method-level')]
    public function execute(): mixed
    {
        return parent::execute();
    }
}
