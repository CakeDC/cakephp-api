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

namespace CakeDC\Api\Service\Action;

use Cake\Datasource\EntityInterface;
use CakeDC\Api\Exception\ValidationException;
use Override;

/**
 * Class CrudEditAction
 *
 * @package CakeDC\Api\Service\Action
 */
class CrudEditAction extends CrudAction
{
    /**
     * Apply validation process.
     *
     * @return bool
     */
    #[Override]
    public function validates(): bool
    {
        $validator = $this->getTable()->getValidator();
        $errors = $validator->validate($this->getData(), false);
        if ($errors !== []) {
            throw new ValidationException(__('Validation failed'), 0, null, $errors);
        }

        return true;
    }

    /**
     * Execute action.
     *
     * @return \Cake\Datasource\EntityInterface
     */
    public function execute(): EntityInterface
    {
        $entity = $this->getEntity($this->id);
        $entity = $this->patchEntity($entity, $this->getData());

        return $this->save($entity);
    }
}
