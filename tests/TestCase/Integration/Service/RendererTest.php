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

namespace CakeDC\Api\Test\TestCase\Integration\Service;

use Cake\Core\Configure;
use Cake\Utility\Hash;
use Cake\Utility\Xml;
use CakeDC\Api\Test\App\Service\Action\FilesStoredAction;
use CakeDC\Api\Test\App\Service\Action\FilesTextAction;
use CakeDC\Api\Test\ConfigTrait;
use CakeDC\Api\Test\Settings;
use CakeDC\Api\TestSuite\IntegrationTestCase;

/**
 * Renders real requests through the test app with each non-JSend renderer.
 *
 * The renderer is chosen per test with the `rendererClass` service option
 * (`Api.Service.<service>.options.rendererClass`) or the global `Api.renderer`.
 */
class RendererTest extends IntegrationTestCase
{
    use ConfigTrait;

    protected array $fixtures = [
        'plugin.CakeDC/Api.Users',
        'plugin.CakeDC/Api.Articles',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Configure::write('App.fullBaseUrl', 'http://example.com');
        $this->_tokenAccess();
        $this->getDefaultUser(Settings::USER1);
    }

    protected function tearDown(): void
    {
        Configure::delete('Test.Api');
        parent::tearDown();
    }

    /**
     * Selects the renderer of one service through its `rendererClass` option.
     *
     * @param string $service Service name.
     * @param string $renderer Renderer name.
     * @return void
     */
    protected function useServiceRenderer(string $service, string $renderer): void
    {
        $this->_addSettingByPath('Service.' . $service . '.options.rendererClass', $renderer);
    }

    /**
     * Replaces the global `Api.renderer` of the test app config.
     *
     * @param string $renderer Renderer name.
     * @return void
     */
    protected function useGlobalRenderer(string $renderer): void
    {
        Configure::delete('Test.Api.Config');
        $config = require CONFIG . 'api.php';
        Configure::write('Test.Api.Config', Hash::insert($config, 'Api.renderer', $renderer));
    }

    public function testJsonIndex(): void
    {
        $this->useServiceRenderer('articles', 'CakeDC/Api.Json');
        $this->sendRequest('/articles', 'GET');

        $this->assertResponseCode(200);
        $this->assertContentType('application/json');
        $result = $this->getJsonResponse();
        $this->assertTrue(array_is_list($result));
        $this->assertCount(15, $result);
        $this->assertSame(range(1, 15), Hash::extract($result, '{n}.id'));
        $this->assertArrayNotHasKey('status', $result);
    }

    public function testJsonView(): void
    {
        $this->useServiceRenderer('articles', 'CakeDC/Api.Json');
        $this->sendRequest('/articles/1', 'GET');

        $this->assertResponseCode(200);
        $this->assertContentType('application/json');
        $this->assertSame([
            'id' => 1,
            'author_id' => 1,
            'title' => 'First Article',
            'body' => 'First Article Body',
            'published' => 'Y',
        ], $this->getJsonResponse());
    }

    public function testJsonMissingRecord(): void
    {
        $this->useServiceRenderer('articles', 'CakeDC/Api.Json');
        $this->sendRequest('/articles/999', 'GET');

        $this->assertResponseCode(404);
        $this->assertContentType('application/json');
        $result = $this->getJsonResponse();
        $this->assertSame(['error'], array_keys($result));
        $this->assertSame(404, $result['error']['code']);
        $this->assertStringStartsWith('Record not found in table `articles`', $result['error']['message']);
        // debug is on in the test app, so the trace is included
        $this->assertIsArray($result['error']['trace']);
    }

    public function testJsonDatesAndGlobalRenderer(): void
    {
        $this->useGlobalRenderer('CakeDC/Api.Json');
        $this->sendRequest('/files/stamp', 'GET');

        $this->assertResponseCode(200);
        $this->assertContentType('application/json');
        $this->assertSame([
            'title' => 'Stamp',
            'created' => '2026-01-02T03:04:05+00:00',
            'day' => '2026-01-02',
        ], $this->getJsonResponse());
    }

    public function testServiceRendererOverridesGlobalRenderer(): void
    {
        $this->useGlobalRenderer('CakeDC/Api.Json');
        $this->useServiceRenderer('files', 'CakeDC/Api.Raw');
        $this->sendRequest('/files/text', 'GET');

        $this->assertResponseCode(200);
        $this->assertContentType('text/plain');
        $this->assertSame(FilesTextAction::TEXT, (string)$this->_response->getBody());

        // other services keep the global renderer
        $this->sendRequest('/articles/1', 'GET');
        $this->assertContentType('application/json');
        $this->assertSame('First Article', $this->getJsonResponse()['title']);
    }

    public function testXmlIndex(): void
    {
        $this->useServiceRenderer('articles', 'CakeDC/Api.Xml');
        $this->sendRequest('/articles', 'GET');

        $this->assertResponseCode(200);
        $this->assertContentType('application/xml');
        $xml = Xml::build((string)$this->_response->getBody());
        $this->assertSame('data', $xml->getName());
        $rows = $xml->xpath('/data/array/row');
        $this->assertCount(15, $rows);
        $this->assertSame('0', (string)$rows[0]['key']);
        $this->assertSame(
            ['First Article'],
            array_map(strval(...), $rows[0]->xpath('object/property[@name="title"]')),
        );
    }

    public function testXmlView(): void
    {
        $this->useServiceRenderer('articles', 'CakeDC/Api.Xml');
        $this->sendRequest('/articles/1', 'GET');

        $this->assertResponseCode(200);
        $this->assertContentType('application/xml');
        $xml = Xml::build((string)$this->_response->getBody());
        $properties = [];
        foreach ($xml->xpath('/data/object/property') as $property) {
            $properties[(string)$property['name']] = (string)$property;
        }
        $this->assertSame([
            'id' => '1',
            'author_id' => '1',
            'title' => 'First Article',
            'body' => 'First Article Body',
            'published' => 'Y',
        ], $properties);
    }

    public function testXmlDates(): void
    {
        $this->useServiceRenderer('files', 'CakeDC/Api.Xml');
        $this->sendRequest('/files/stamp', 'GET');

        $this->assertResponseCode(200);
        $this->assertContentType('application/xml');
        $xml = Xml::build((string)$this->_response->getBody());
        $values = [];
        foreach ($xml->xpath('/data/array/row') as $row) {
            $values[(string)$row['key']] = (string)$row;
        }
        // DateTime is a Chronos: ISO 8601; Date is a ChronosDate: Y-m-d
        $this->assertSame([
            'title' => 'Stamp',
            'created' => '2026-01-02T03:04:05+00:00',
            'day' => '2026-01-02',
        ], $values);
    }

    public function testXmlMissingRecord(): void
    {
        $this->useServiceRenderer('articles', 'CakeDC/Api.Xml');
        $this->sendRequest('/articles/999', 'GET');

        $this->assertResponseCode(404);
        $this->assertContentType('application/xml');
        $xml = Xml::build((string)$this->_response->getBody());
        $this->assertSame('error', $xml->getName());
        $this->assertSame('404', (string)$xml->code);
        $this->assertStringStartsWith('Record not found in table `articles`', (string)$xml->message);
    }

    public function testRawString(): void
    {
        $this->useServiceRenderer('files', 'CakeDC/Api.Raw');
        $this->sendRequest('/files/text', 'GET');

        $this->assertResponseCode(200);
        $this->assertContentType('text/plain');
        $this->assertSame(FilesTextAction::TEXT, (string)$this->_response->getBody());
    }

    public function testRawMissingRecord(): void
    {
        $this->useServiceRenderer('articles', 'CakeDC/Api.Raw');
        $this->sendRequest('/articles/999', 'GET');

        $this->assertResponseCode(404);
        $this->assertContentType('text/plain');
        $this->assertResponseContains('Record not found in table `articles`');
    }

    public function testFileDownload(): void
    {
        $this->useServiceRenderer('files', 'CakeDC/Api.File');
        $this->sendRequest('/files/download', 'GET');

        $this->assertResponseCode(200);
        $this->assertContentType('text/csv');
        $this->assertSame(
            file_get_contents(ROOT . DS . 'tests' . DS . 'Fixture' . DS . 'files' . DS . 'report.csv'),
            (string)$this->_response->getBody(),
        );
    }

    public function testFileMissing(): void
    {
        $this->useServiceRenderer('files', 'CakeDC/Api.File');
        Configure::write('debug', false);
        $this->sendRequest('/files/download', 'GET', ['file' => 'missing.csv']);

        // with debug off the message does not name the path
        $this->assertResponseCode(404);
        $this->assertContentType('application/json');
        $this->assertSame([
            'error' => [
                'code' => 404,
                'message' => 'The requested file was not found',
            ],
        ], $this->getJsonResponse());
    }

    public function testFlysystemDownload(): void
    {
        $this->useServiceRenderer('files', 'CakeDC/Api.Flysystem');
        $this->sendRequest('/files/stored', 'GET');

        $this->assertResponseCode(200);
        $this->assertContentType('text/csv');
        $this->assertSame(FilesStoredAction::CONTENTS, (string)$this->_response->getBody());
        $this->assertHeader('Content-Disposition', 'attachment; filename="report.csv"');
    }

    public function testFlysystemMissingPath(): void
    {
        $this->useServiceRenderer('files', 'CakeDC/Api.Flysystem');
        $this->sendRequest('/files/stored', 'GET', ['path' => 'docs/missing.csv']);

        $this->assertResponseCode(404);
        $this->assertSame('', (string)$this->_response->getBody());
    }

    public function testFlysystemPathTraversal(): void
    {
        $this->useServiceRenderer('files', 'CakeDC/Api.Flysystem');
        $this->sendRequest('/files/stored', 'GET', ['path' => '../../etc/passwd']);

        $this->assertResponseCode(404);
        $this->assertSame('', (string)$this->_response->getBody());
    }
}
