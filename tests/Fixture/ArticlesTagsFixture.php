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

namespace CakeDC\Api\Test\Fixture;

use Cake\TestSuite\Fixture\TestFixture;

/**
 * Short description for class.
 */
class ArticlesTagsFixture extends TestFixture
{
    /**
     * records property
     *
     * @var array
     */
    public array $records = [
        ['article_id' => 1, 'tag_id' => 1],
        ['article_id' => 1, 'tag_id' => 2],
        ['article_id' => 2, 'tag_id' => 1],
        ['article_id' => 2, 'tag_id' => 3],
        ['article_id' => 3, 'tag_id' => 1],
        ['article_id' => 4, 'tag_id' => 2],
        ['article_id' => 5, 'tag_id' => 1],
        ['article_id' => 6, 'tag_id' => 3],
        ['article_id' => 7, 'tag_id' => 1],
        ['article_id' => 8, 'tag_id' => 2],
        ['article_id' => 9, 'tag_id' => 1],
        ['article_id' => 10, 'tag_id' => 3],
    ];
}
