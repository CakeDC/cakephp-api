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

namespace CakeDC\Api\Test\TestCase;

use CakeDC\Api\Controller\AppController;
use CakeDC\Api\TestSuite\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Loads every class, interface and trait in src/, so a broken import, an invalid
 * #[Override] or a wrong signature fails here even in classes without their own tests.
 */
class ClassLoadingTest extends TestCase
{
    /**
     * Classes that need the host application to load.
     *
     * @var array<string>
     */
    protected const NEEDS_APP = [
        // extends App\Controller\AppController
        AppController::class,
    ];

    public function testEverySourceClassLoads(): void
    {
        $src = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'src';
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, RecursiveDirectoryIterator::SKIP_DOTS));
        $loaded = 0;
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $relative = substr($file->getPathname(), strlen($src) + 1, -4);
            $class = 'CakeDC\\Api\\' . str_replace(DIRECTORY_SEPARATOR, '\\', $relative);
            if (in_array($class, static::NEEDS_APP, true)) {
                continue;
            }
            $this->assertTrue(
                class_exists($class) || interface_exists($class) || trait_exists($class) || enum_exists($class),
                $class . ' does not load',
            );
            $loaded++;
        }
        $this->assertGreaterThan(100, $loaded);
    }
}
