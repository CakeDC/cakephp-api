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

use Cake\Core\Configure;

$permissions = [
    [
        'role' => '*',
        'service' => '*',
        'action' => '*',
        'method' => '*',
        'bypassAuth' => true,
    ],
    [
        'role' => '*',
        'service' => 'Auth',
        'action' => 'login',
        'method' => '*',
        'bypassAuth' => true,
    ],
];

// tests can replace the permission list
$override = Configure::read('Test.Api.Permissions');
if (is_array($override)) {
    $permissions = $override;
}

return [
    'CakeDC/Auth.api_permissions' => $permissions,
];
