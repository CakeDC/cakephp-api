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

use Cake\Event\Event;
use Cake\Http\ServerRequest;
use CakeDC\Api\Service\Exception\MissingExtensionException;
use CakeDC\Api\Service\Extension\LogExtension;
use CakeDC\Api\Service\Extension\OptionsHandlerExtension;
use CakeDC\Api\Service\ExtensionRegistry;
use CakeDC\Api\Service\FallbackService;
use CakeDC\Api\Service\Service;
use CakeDC\Api\Test\App\Service\Extension\CoreProbeExtension;
use CakeDC\Api\TestSuite\TestCase;

/**
 * Tests the service level extension registry.
 */
class ExtensionRegistryTest extends TestCase
{
    protected Service $service;

    protected ExtensionRegistry $registry;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new FallbackService([
            'service' => 'articles',
            'request' => new ServerRequest(),
        ]);
        $this->registry = new ExtensionRegistry($this->service);
    }

    protected function tearDown(): void
    {
        unset($this->registry, $this->service);
        parent::tearDown();
    }

    /**
     * A plugin qualified name resolves to the plugin extension.
     */
    public function testLoadPluginExtension(): void
    {
        $extension = $this->registry->load('CakeDC/Api.OptionsHandler');
        $this->assertInstanceOf(OptionsHandlerExtension::class, $extension);
        $this->assertTrue($this->registry->has('OptionsHandler'));
        $this->assertSame($extension, $this->registry->get('OptionsHandler'));
    }

    /**
     * A short name falls back to the plugin namespace when the application has no such extension.
     */
    public function testLoadShortNameFallsBackToPlugin(): void
    {
        $this->assertInstanceOf(LogExtension::class, $this->registry->load('Log'));
    }

    /**
     * A short name resolves to the application extension first.
     */
    public function testLoadApplicationExtension(): void
    {
        $extension = $this->registry->load('CoreProbe');
        $this->assertInstanceOf(CoreProbeExtension::class, $extension);
        $this->assertSame($this->registry, $extension->getRegistry());
    }

    /**
     * The registry service is injected into the extension config unless one is given.
     */
    public function testCreateInjectsService(): void
    {
        $extension = $this->registry->load('CoreProbe', ['option' => 'value']);
        $this->assertSame($this->service, $extension->getConfig('service'));
        $this->assertSame('value', $extension->getConfig('option'));

        $other = new FallbackService(['service' => 'authors', 'request' => new ServerRequest()]);
        $extension = $this->registry->load('Custom', ['className' => 'CoreProbe', 'service' => $other]);
        $this->assertInstanceOf(CoreProbeExtension::class, $extension);
        $this->assertSame($other, $extension->getConfig('service'));
    }

    /**
     * A registry without a service leaves the service config empty.
     */
    public function testCreateWithoutService(): void
    {
        $extension = (new ExtensionRegistry())->load('CoreProbe');
        $this->assertNull($extension->getConfig('service'));
    }

    /**
     * Created extensions are attached to the registry event manager.
     */
    public function testCreateAttachesListener(): void
    {
        $extension = $this->registry->load('CoreProbe');
        $this->registry->getEventManager()->dispatch(new Event('Service.beforeDispatch', $this->service));
        $this->assertSame(1, $extension->calls);
    }

    /**
     * An unknown short name is reported with the Extension suffix and no plugin.
     */
    public function testLoadUnknownExtension(): void
    {
        try {
            $this->registry->load('Unknown');
            $this->fail('MissingExtensionException was not thrown');
        } catch (MissingExtensionException $missingExtensionException) {
            $this->assertSame(
                'Extension class UnknownExtension could not be found.',
                $missingExtensionException->getMessage(),
            );
            $this->assertSame(
                ['class' => 'UnknownExtension', 'plugin' => null],
                $missingExtensionException->getAttributes(),
            );
        }
    }

    /**
     * A misspelled plugin qualified name is reported with its plugin and is not retried elsewhere.
     */
    public function testLoadMisspelledPluginExtension(): void
    {
        try {
            $this->registry->load('CakeDC/Api.OptionHandler');
            $this->fail('MissingExtensionException was not thrown');
        } catch (MissingExtensionException $missingExtensionException) {
            $this->assertSame(
                'Extension class OptionHandlerExtension could not be found.',
                $missingExtensionException->getMessage(),
            );
            $this->assertSame(
                ['class' => 'OptionHandlerExtension', 'plugin' => 'CakeDC/Api'],
                $missingExtensionException->getAttributes(),
            );
        }
    }
}
