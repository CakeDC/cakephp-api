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

use Cake\Database\Driver\Postgres;
use Cake\Datasource\ConnectionInterface;
use Cake\TestSuite\Fixture\TestFixture;
use Override;

/**
 * Class TagFixture
 */
class TagsFixture extends TestFixture
{
    /**
     * records property
     *
     * @var array
     */
    public array $records = [
        ['id' => 1, 'post_id' => 1, 'name' => 'tag1'],
        ['id' => 2, 'post_id' => 1, 'name' => 'tag2'],
        ['id' => 3, 'post_id' => 2, 'name' => 'tag3'],
        ['id' => 4, 'post_id' => 2, 'name' => 'tag4'],
    ];

    #[Override]
    public function insert(ConnectionInterface $db): bool
    {
        $result = parent::insert($db);

        if ($db->getDriver() instanceof Postgres) {
            foreach (range(1, count($this->records)) as $i) {
                $db->execute("select nextval('tags_id_seq'::regclass)");
            }
        }

        return $result;
    }
}
