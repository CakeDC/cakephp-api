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

namespace CakeDC\Api\Test\TestCase\Integration\Service\Extension;

use Cake\Core\Configure;
use Cake\Http\ServerRequest;
use Cake\ORM\TableRegistry;
use Cake\Utility\Hash;
use CakeDC\Api\Service\Action\Collection\AddEditAction;
use CakeDC\Api\Service\Action\Collection\DeleteAction;
use CakeDC\Api\Service\Action\DummyAction;
use CakeDC\Api\Service\FallbackService;
use CakeDC\Api\Test\ConfigTrait;
use CakeDC\Api\Test\Settings;
use CakeDC\Api\TestSuite\IntegrationTestCase;

class CollectionExtensionTest extends IntegrationTestCase
{
    use ConfigTrait;

    protected function setUp(): void
    {
        parent::setUp();
        Configure::write('App.fullBaseUrl', 'http://example.com');
        $this->_tokenAccess();
        $this->getDefaultUser(Settings::USER1);
        $this->_addSettingByPath('Service.articles.options.Extension', ['CakeDC/Api.Collection']);
    }

    /**
     * Sends a bulk delete request.
     *
     * FormParser reads DELETE parameters from the query string, not the body, and every
     * query parameter is taken as an item, so the request is sent without the auth token
     * (the test permissions bypass auth).
     *
     * @param array $items Items to delete.
     * @return void
     */
    protected function sendBulkDelete(array $items): void
    {
        $this->defaultUserId = null;
        $this->sendRequest('/articles/bulk?' . http_build_query($items), 'DELETE');
    }

    public function testBeforeDispatchMapsBulkActions(): void
    {
        Configure::load('api');
        $service = new FallbackService([
            'service' => 'articles',
            'request' => new ServerRequest(['environment' => ['REQUEST_METHOD' => 'GET']]),
            'Extension' => ['CakeDC/Api.Collection'],
        ]);
        $this->assertArrayNotHasKey('bulkAdd', $service->getActionsClassMap());

        $service->triggerBeforeDispatch();

        $map = $service->getActionsClassMap();
        $this->assertSame(AddEditAction::class, $map['bulkAdd']);
        $this->assertSame(AddEditAction::class, $map['bulkEdit']);
        $this->assertSame(DeleteAction::class, $map['bulkDelete']);
        $this->assertSame(DummyAction::class, $map['bulkAdd_cors']);
        $this->assertSame(DummyAction::class, $map['bulkEdit_cors']);
        $this->assertSame(DummyAction::class, $map['bulkDelete_cors']);
    }

    public function testBulkAdd(): void
    {
        $articles = TableRegistry::getTableLocator()->get('Articles');
        $before = $articles->find()->count();

        $this->sendRequest('/articles/bulk', 'POST', [
            ['title' => 'Bulk 1'],
            ['title' => 'Bulk 2'],
        ]);

        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertSame(['Bulk 1', 'Bulk 2'], Hash::extract($result['data'], '{n}.title'));
        $this->assertCount(2, Hash::extract($result['data'], '{n}.id'));
        $this->assertSame($before + 2, $articles->find()->count());
    }

    public function testBulkAddValidationError(): void
    {
        $articles = TableRegistry::getTableLocator()->get('Articles');
        $before = $articles->find()->count();

        $this->sendRequest('/articles/bulk', 'POST', [
            ['title' => 'Bulk 1'],
            ['body' => 'no title'],
        ]);

        $result = $this->getJsonResponse();
        $this->assertError($result, 422);
        $this->assertArrayHasKey('title', $result['data'][1]);
        $this->assertSame($before, $articles->find()->count());
    }

    public function testBulkAddRejectsSingleItem(): void
    {
        $this->sendRequest('/articles/bulk', 'POST', ['title' => 'Not a list']);

        $result = $this->getJsonResponse();
        $this->assertError($result, 422);
        $this->assertErrorMessage($result, 'Validation failed, POST data is not an array of items');
    }

    public function testBulkEdit(): void
    {
        $articles = TableRegistry::getTableLocator()->get('Articles');
        $before = $articles->find()->count();

        $this->sendRequest('/articles/bulk', 'PUT', [
            ['id' => 1, 'title' => 'Edited 1'],
            ['id' => 2, 'title' => 'Edited 2'],
        ]);

        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertSame('Edited 1', $articles->get(1)->title);
        $this->assertSame('Edited 2', $articles->get(2)->title);
        $this->assertSame($before, $articles->find()->count());
    }

    public function testBulkDelete(): void
    {
        $articles = TableRegistry::getTableLocator()->get('Articles');
        $before = $articles->find()->count();

        $this->sendBulkDelete([['id' => 1], ['id' => 2]]);

        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertEquals([1, 2], $result['data']);
        $this->assertSame($before - 2, $articles->find()->count());
        $this->assertFalse($articles->exists(['id' => 1]));
        $this->assertFalse($articles->exists(['id' => 2]));
    }

    public function testBulkDeleteMissingId(): void
    {
        $this->sendBulkDelete([['id' => 1], ['title' => 'no id']]);

        $result = $this->getJsonResponse();
        $this->assertError($result, 422);
        $this->assertSame(['id' => ['_empty' => 'Missing id']], $result['data'][1]);
        $this->assertTrue(TableRegistry::getTableLocator()->get('Articles')->exists(['id' => 1]));
    }

    public function testBulkOptionsRoute(): void
    {
        $this->sendRequest('/articles/bulk', 'OPTIONS');

        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertNull($result['data']);
    }

    public function testBulkRouteHasNoGet(): void
    {
        $this->sendRequest('/articles/bulk', 'GET');

        $this->assertError($this->getJsonResponse(), 404);
    }

    public function testCrudRoutesStillWork(): void
    {
        $this->sendRequest('/articles/1', 'GET');

        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertSame(1, $result['data']['id']);
    }

    public function testBulkRoutesNeedTheExtension(): void
    {
        Configure::delete('Test.Api.Service.articles');

        $this->sendRequest('/articles/bulk', 'POST', [['title' => 'Bulk 1']]);

        $this->assertError($this->getJsonResponse(), 404);
    }
}
