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

namespace CakeDC\Api\Test;

/**
 * Class FixturesTrait
 *
 * @package CakeDC\Api\Test
 */
trait FixturesTrait
{
    /**
     * Fixtures
     *
     * @var array
     */
    public $defaultFixtures = [
        'plugin.CakeDC/Api.SocialAccounts',
        'plugin.CakeDC/Api.Users',
        'plugin.CakeDC/Api.Articles',
        'plugin.CakeDC/Api.Authors',
        'plugin.CakeDC/Api.Tags',
        'plugin.CakeDC/Api.ArticlesTags',
    ];

    public function mergeFixtures(): void
    {
        if (empty($this->fixtures)) {
            $this->fixtures = $this->defaultFixtures;
        }
    }
}
