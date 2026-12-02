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

namespace CakeDC\Api\Model\Table;

use Cake\Database\Schema\TableSchemaInterface;
use Cake\ORM\Table;
use Cake\Validation\Validator;
use Override;

/**
 * AuthStore Model
 *
 * @method \CakeDC\Api\Model\Entity\AuthStore newEmptyEntity()
 * @method \CakeDC\Api\Model\Entity\AuthStore newEntity(array $data, array $options = [])
 * @method \CakeDC\Api\Model\Entity\AuthStore[] newEntities(array $data, array $options = [])
 * @method \CakeDC\Api\Model\Entity\AuthStore get($primaryKey, $options = [])
 * @method \CakeDC\Api\Model\Entity\AuthStore findOrCreate($search, ?callable $callback = null, $options = [])
 * @method \CakeDC\Api\Model\Entity\AuthStore patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method \CakeDC\Api\Model\Entity\AuthStore[] patchEntities(iterable $entities, array $data, array $options = [])
 * @method \CakeDC\Api\Model\Entity\AuthStore|false save(\Cake\Datasource\EntityInterface $entity, $options = [])
 * @method \CakeDC\Api\Model\Entity\AuthStore saveOrFail(\Cake\Datasource\EntityInterface $entity, $options = [])
 * @method \CakeDC\Api\Model\Entity\AuthStore[]|\Cake\Datasource\ResultSetInterface|false saveMany(iterable $entities, $options = [])
 * @method \CakeDC\Api\Model\Entity\AuthStore[]|\Cake\Datasource\ResultSetInterface saveManyOrFail(iterable $entities, $options = [])
 * @method \CakeDC\Api\Model\Entity\AuthStore[]|\Cake\Datasource\ResultSetInterface|false deleteMany(iterable $entities, $options = [])
 * @method \CakeDC\Api\Model\Entity\AuthStore[]|\Cake\Datasource\ResultSetInterface deleteManyOrFail(iterable $entities, $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class AuthStoreTable extends Table
{
    /**
     * Initialize method
     *
     * @param array $config The configuration for the Table.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('auth_store');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
    }

    /**
     * Default validation rules.
     *
     * @param \Cake\Validation\Validator $validator Validator instance.
     * @return \Cake\Validation\Validator
     */
    #[Override]
    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->scalar('store')
            ->allowEmptyString('store');

        return $validator;
    }

    /**
     * Initialize schema
     *
     * @return \Cake\Database\Schema\TableSchemaInterface
     */
    #[Override]
    public function getSchema(): TableSchemaInterface
    {
        $schema = parent::getSchema();
        $schema->setColumnType('store', 'json');

        return $schema;
    }
}
