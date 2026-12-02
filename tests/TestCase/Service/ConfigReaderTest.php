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

namespace CakeDC\Api\Test\TestCase\Service;

use Cake\Core\Configure;
use CakeDC\Api\Service\ConfigReader;
use CakeDC\Api\TestSuite\TestCase;

/**
 * Unit tests for the service/action options config reader.
 */
class ConfigReaderTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Configure::write('Api.Service', []);
        Configure::write('Api.useVersioning', false);
    }

    protected function tearDown(): void
    {
        Configure::delete('Api.Service');
        Configure::delete('Api.useVersioning');
        Configure::delete('Api.versionPrefix');
        Configure::delete('Api.defaultVersion');
        parent::tearDown();
    }

    protected function writeService(array $config): void
    {
        Configure::write('Api.Service', $config);
    }

    public function testServiceOptionsDefaultsOnly(): void
    {
        $this->writeService([
            'default' => ['options' => ['version' => null, 'adapter' => 'Db']],
        ]);
        $reader = new ConfigReader();
        $options = $reader->serviceOptions('articles');
        $this->assertSame('Db', $options['adapter']);
    }

    public function testServiceOptionsServiceOverridesDefaults(): void
    {
        $this->writeService([
            'default' => ['options' => ['version' => null, 'adapter' => 'Db', 'limit' => 10]],
            'articles' => ['options' => ['limit' => 25]],
        ]);
        $reader = new ConfigReader();
        $options = $reader->serviceOptions('articles');
        $this->assertSame('Db', $options['adapter']);
        $this->assertSame(25, $options['limit']);
    }

    public function testServiceOptionsNoConfig(): void
    {
        $reader = new ConfigReader();
        $this->assertSame([], $reader->serviceOptions('articles'));
    }

    public function testServiceOptionsVersioned(): void
    {
        Configure::write('Api.useVersioning', true);
        $this->writeService([
            'default' => ['options' => ['adapter' => 'Db', 'limit' => 10]],
            'v1' => [
                'default' => ['options' => ['limit' => 50, 'foo' => 'bar']],
                'articles' => ['options' => ['limit' => 100]],
            ],
        ]);
        $reader = new ConfigReader();
        $options = $reader->serviceOptions('articles', 'v1');
        $this->assertSame('Db', $options['adapter']);
        $this->assertSame(100, $options['limit']);
        $this->assertSame('bar', $options['foo']);
    }

    public function testServiceOptionsVersionedNullDoesNotOverride(): void
    {
        Configure::write('Api.useVersioning', true);
        $this->writeService([
            'v1' => [
                'default' => ['options' => ['limit' => 50]],
                'articles' => ['options' => ['limit' => null]],
            ],
        ]);
        $reader = new ConfigReader();
        $options = $reader->serviceOptions('articles', 'v1');
        $this->assertSame(50, $options['limit']);
    }

    public function testActionOptionsServiceLevel(): void
    {
        $this->writeService([
            'articles' => [
                'Action' => [
                    'default' => ['auth' => true],
                    'Index' => ['limit' => 5],
                ],
            ],
        ]);
        $reader = new ConfigReader();
        $options = $reader->actionOptions('articles', 'index');
        $this->assertTrue($options['auth']);
        $this->assertSame(5, $options['limit']);
    }

    public function testActionOptionsDefaultByNamePrecedence(): void
    {
        // NOTE: Hash::merge gives precedence to the second (defaults) argument, so the
        // service-level Action.default wins over default.Action.<Name>. Locked-in behavior.
        $this->writeService([
            'default' => [
                'Action' => [
                    'default' => ['auth' => true, 'limit' => 10],
                    'Index' => ['limit' => 99, 'custom' => true],
                ],
            ],
            'articles' => [
                'Action' => [
                    'default' => ['limit' => 5],
                ],
            ],
        ]);
        $reader = new ConfigReader();
        $options = $reader->actionOptions('articles', 'index');
        $this->assertSame(5, $options['limit']);
        $this->assertTrue($options['auth']);
        $this->assertTrue($options['custom']);
    }

    public function testActionOptionsNoConfig(): void
    {
        $reader = new ConfigReader();
        $this->assertSame([], $reader->actionOptions('articles', 'index'));
    }

    public function testActionOptionsVersioned(): void
    {
        Configure::write('Api.useVersioning', true);
        $this->writeService([
            'v1' => [
                'default' => ['Action' => ['default' => ['auth' => false]]],
                'articles' => [
                    'Action' => [
                        'default' => ['limit' => 20],
                        'Index' => ['limit' => 5],
                    ],
                ],
            ],
        ]);
        $reader = new ConfigReader();
        $options = $reader->actionOptions('articles', 'index', 'v1');
        $this->assertSame(20, $options['limit']);
        $this->assertFalse($options['auth']);
    }

    public function testDefaultVersionKeepsTheUnversionedServiceOptions(): void
    {
        Configure::write('Api.useVersioning', true);
        Configure::write('Api.versionPrefix', 'v');
        Configure::write('Api.defaultVersion', '1');
        $this->writeService([
            'default' => ['options' => ['adapter' => 'Db', 'limit' => 10]],
            'articles' => ['options' => ['limit' => 25, 'rendererClass' => 'CakeDC/Api.Json']],
            'v1' => ['articles' => ['options' => ['limit' => 100]]],
        ]);
        $reader = new ConfigReader();

        // the unversioned keys are the options of the default version; its own keys override them
        $options = $reader->serviceOptions('articles', 'v1');
        $this->assertSame('CakeDC/Api.Json', $options['rendererClass']);
        $this->assertSame(100, $options['limit']);
        $this->assertSame('Db', $options['adapter']);

        // `v2` has no ArticlesService of its own: the unversioned class serves it, with its options
        $options = $reader->serviceOptions('articles', 'v2');
        $this->assertSame('CakeDC/Api.Json', $options['rendererClass']);
        $this->assertSame(25, $options['limit']);
    }

    public function testVersionWithItsOwnClassDoesNotReadTheUnversionedOptions(): void
    {
        // the test application has Service/v1/ArticlesService, and no Service/v2
        Configure::write('Api.useVersioning', true);
        Configure::write('Api.versionPrefix', 'v');
        $this->writeService([
            'default' => ['options' => ['limit' => 10]],
            'articles' => [
                'options' => ['limit' => 25, 'rendererClass' => 'CakeDC/Api.Json'],
                'Action' => ['Index' => ['Extension' => ['App.OwnerScope']]],
            ],
        ]);
        $reader = new ConfigReader();

        $options = $reader->serviceOptions('articles', 'v1');
        $this->assertArrayNotHasKey('rendererClass', $options);
        $this->assertSame(10, $options['limit']);
        $this->assertSame([], $reader->actionOptions('articles', 'index', 'v1'));

        // a version without its own class is served by the unversioned class, so it reads its options
        $options = $reader->serviceOptions('articles', 'v2');
        $this->assertSame('CakeDC/Api.Json', $options['rendererClass']);
        $this->assertSame(25, $options['limit']);
        $this->assertSame(['App.OwnerScope'], $reader->actionOptions('articles', 'index', 'v2')['Extension']);

        // the keys under the version win there too
        $this->writeService([
            'articles' => ['options' => ['limit' => 25, 'rendererClass' => 'CakeDC/Api.Json']],
            'v2' => ['articles' => ['options' => ['limit' => 100]]],
        ]);
        $options = $reader->serviceOptions('articles', 'v2');
        $this->assertSame(100, $options['limit']);
        $this->assertSame('CakeDC/Api.Json', $options['rendererClass']);
    }

    public function testDefaultVersionKeepsTheUnversionedActionOptions(): void
    {
        Configure::write('Api.useVersioning', true);
        Configure::write('Api.versionPrefix', 'v');
        Configure::write('Api.defaultVersion', '1');
        $this->writeService([
            'articles' => [
                'Action' => [
                    'default' => ['marker' => 'unversioned'],
                    'Index' => ['limit' => 5, 'Extension' => ['App.OwnerScope']],
                ],
            ],
            'v1' => ['articles' => ['Action' => ['Index' => ['limit' => 50]]]],
        ]);
        $reader = new ConfigReader();

        $options = $reader->actionOptions('articles', 'index', 'v1');
        $this->assertSame('unversioned', $options['marker']);
        $this->assertSame(['App.OwnerScope'], $options['Extension']);
        $this->assertSame(50, $options['limit']);

        // `v2` has no ArticlesService of its own, so it reads the unversioned keys and no `v1` key
        $options = $reader->actionOptions('articles', 'index', 'v2');
        $this->assertSame('unversioned', $options['marker']);
        $this->assertSame(['App.OwnerScope'], $options['Extension']);
        $this->assertSame(5, $options['limit']);
    }

    public function testDefaultVersionJoinsListsAndPrefersItsOwnDefaults(): void
    {
        Configure::write('Api.useVersioning', true);
        Configure::write('Api.versionPrefix', 'v');
        Configure::write('Api.defaultVersion', '1');
        $sort = 'CakeDC/Api.Sort';
        $this->writeService([
            'articles' => [
                'options' => ['rendererClass' => 'CakeDC/Api.Json'],
                'Action' => ['Index' => [
                    'limit' => 5,
                    'Extension' => [$sort => ['sortableFields' => ['id', 'title']]],
                ]],
            ],
            'v1' => [
                'default' => [
                    'options' => ['rendererClass' => 'CakeDC/Api.Xml'],
                    'Action' => ['default' => ['limit' => 100]],
                ],
                'articles' => ['Action' => ['Index' => [
                    'Extension' => [$sort => ['sortableFields' => ['created']]],
                ]]],
            ],
        ]);
        $reader = new ConfigReader();

        // the keys under the version win, also its defaults over an unversioned key of the service
        $this->assertSame('CakeDC/Api.Xml', $reader->serviceOptions('articles', 'v1')['rendererClass']);
        $options = $reader->actionOptions('articles', 'index', 'v1');
        $this->assertSame(100, $options['limit']);
        // list values are joined, not replaced
        $this->assertSame(['id', 'title', 'created'], $options['Extension'][$sort]['sortableFields']);
    }

    public function testDefaultVersionReplacesAServiceOptionListWhole(): void
    {
        Configure::write('Api.useVersioning', true);
        Configure::write('Api.versionPrefix', 'v');
        Configure::write('Api.defaultVersion', '1');
        $this->writeService([
            'articles' => ['options' => ['Extension' => ['App.OwnerScope'], 'limit' => 25]],
            'v1' => ['default' => ['options' => ['Extension' => ['CakeDC/Api.Log']]]],
        ]);
        $reader = new ConfigReader();

        // in service options a key under the version replaces the unversioned key, a list included
        $options = $reader->serviceOptions('articles', 'v1');
        $this->assertSame(['CakeDC/Api.Log'], $options['Extension']);
        // keys the version does not set still come from the unversioned service options
        $this->assertSame(25, $options['limit']);

        $this->writeService([
            'articles' => ['options' => ['Extension' => ['App.OwnerScope']]],
            'v1' => ['articles' => ['options' => ['Extension' => ['CakeDC/Api.Log']]]],
        ]);
        $this->assertSame(['CakeDC/Api.Log'], $reader->serviceOptions('articles', 'v1')['Extension']);
    }

    public function testActionNameIsCamelized(): void
    {
        $this->writeService([
            'articles' => [
                'Action' => [
                    'default' => ['auth' => true],
                    'Index' => ['limit' => 5],
                ],
            ],
        ]);
        $reader = new ConfigReader();
        $options = $reader->actionOptions('articles', 'index');
        $this->assertSame(5, $options['limit']);
    }
}
