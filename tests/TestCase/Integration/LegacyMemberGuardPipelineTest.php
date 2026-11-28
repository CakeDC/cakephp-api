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

namespace CakeDC\Api\Test\TestCase\Integration;

use Cake\Core\Configure;
use Cake\Core\Exception\CakeException;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use CakeDC\Api\Middleware\ParseApiRequestMiddleware;
use CakeDC\Api\Service\ServiceRegistry;
use CakeDC\Api\Test\ConfigTrait;
use CakeDC\Api\Test\Settings;
use CakeDC\Api\TestSuite\IntegrationTestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * A service that cannot be built must not end as a blank response: the reason has to reach the
 * application's error handling, where a developer who upgrades can read it.
 */
class LegacyMemberGuardPipelineTest extends IntegrationTestCase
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

    public function testServiceWithALegacyMemberIsReportedWithItsMembers(): void
    {
        Configure::delete('Test.Api.Config');
        $config = require CONFIG . 'api.php';
        $config['Api']['ServiceFallback'] = LegacyFallbackService::class;
        Configure::write('Test.Api.Config', $config);

        // `tags` has no service class, so the fallback service of the application serves it
        $this->sendRequest('/tags', 'GET');

        // the application's error handling answers, not a blank 400
        $this->assertResponseCode(500);
        $this->assertNotSame('', (string)$this->_response->getBody());

        // and what it gets from the plugin is the exception that names the members to rename
        ServiceRegistry::getServiceLocator()->clear();
        $handler = new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Response();
            }
        };
        $this->expectException(CakeException::class);
        $this->expectExceptionMessage('LegacyFallbackService::_actionOptions() (now actionOptions())');
        (new ParseApiRequestMiddleware())->process(new ServerRequest(['url' => '/api/tags']), $handler);
    }

    public function testServiceOfTheApplicationStillAnswers(): void
    {
        // the same request with the plugin's fallback service is a normal API answer
        $this->sendRequest('/articles', 'GET');

        $this->assertResponseCode(200);
        $this->assertSuccess($this->getJsonResponse());
    }
}
