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

namespace CakeDC\Api\Test\App\Service\v1;

use CakeDC\Api\Test\App\Service\Action\ArticlesAboutAction;
use CakeDC\Api\Test\App\Service\ArticlesService as BaseArticlesService;
use Override;

/**
 * Version 1 of the articles service: adds an `about` route reporting the serving class.
 */
class ArticlesService extends BaseArticlesService
{
    #[Override]
    public function initialize(): void
    {
        parent::initialize();

        $this->mapAction('about', ArticlesAboutAction::class, [
            'method' => ['GET'],
            'path' => 'about',
        ]);
    }
}
