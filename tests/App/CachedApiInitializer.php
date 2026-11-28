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

namespace CakeDC\Api\Test\App;

use Authorization\AuthorizationService;
use Authorization\AuthorizationServiceInterface as ASI;
use Authorization\Policy\MapResolver;
use Authorization\Policy\OrmResolver;
use Authorization\Policy\ResolverCollection;
use Cake\Http\ServerRequest;
use CakeDC\Api\ApiInitializer;
use CakeDC\Api\Rbac\CachedApiRbac;
use CakeDC\Auth\Policy\CollectionPolicy;
use CakeDC\Auth\Policy\RbacPolicy;
use Override;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Initializer that authorizes API requests with the cached permissions map.
 */
class CachedApiInitializer extends ApiInitializer
{
    /**
     * @param \Psr\Http\Message\ServerRequestInterface $request Request instance.
     * @return \Authorization\AuthorizationServiceInterface
     */
    #[Override]
    public function getAuthorizationService(ServerRequestInterface $request): ASI
    {
        $map = new MapResolver();
        $map->map(
            ServerRequest::class,
            new CollectionPolicy([
                new RbacPolicy([
                    'adapter' => new CachedApiRbac(),
                ]),
            ]),
        );

        return new AuthorizationService(new ResolverCollection([
            $map,
            new OrmResolver(),
        ]));
    }
}
