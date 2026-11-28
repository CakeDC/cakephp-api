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

use CakeDC\Api\Service\Action\Collection\CollectionAction;

/**
 * An app-style subclass that overrides plugin hooks without native types. If the plugin adds a
 * native type to one of these hooks, loading this class is a fatal error.
 */
class UntypedCollectionAction extends CollectionAction
{
    /**
     * @param iterable $entities Entities.
     * @return array
     */
    protected function saveMany(iterable $entities)
    {
        return [];
    }

    /**
     * @return mixed
     */
    public function execute(): mixed
    {
        return null;
    }
}
