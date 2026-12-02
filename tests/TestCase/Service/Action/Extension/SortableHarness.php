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

namespace CakeDC\Api\Test\TestCase\Service\Action\Extension;

use Cake\Core\InstanceConfigTrait;
use CakeDC\Api\Service\Action\Extension\SortableTrait;

/**
 * Exposes SortableTrait for unit tests.
 */
class SortableHarness
{
    use InstanceConfigTrait;
    use SortableTrait {
        sortField as public;
        ignoredSortField as public;
        logIgnoredSort as public;
        logValue as public;
        order as public;
    }

    /**
     * @var array
     */
    protected array $_defaultConfig = [
        'sortableFields' => [],
    ];

    /**
     * @param array $config Extension config.
     */
    public function __construct(array $config = [])
    {
        $this->setConfig($config);
    }
}
