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

namespace CakeDC\Api\Test\TestCase\Service\Renderer;

use Cake\Collection\Collection;
use Cake\Core\Configure;
use Cake\Http\Response;
use Cake\I18n\Date;
use Cake\I18n\DateTime;
use Cake\I18n\Time;
use Cake\ORM\Entity;
use CakeDC\Api\Exception\UnauthenticatedException;
use CakeDC\Api\Exception\ValidationException;
use CakeDC\Api\Service\Action\Result;
use CakeDC\Api\Service\FallbackService;
use CakeDC\Api\Service\Renderer\XmlRenderer;
use CakeDC\Api\Test\ConfigTrait;
use CakeDC\Api\TestSuite\TestCase;
use DateTime as NativeDateTime;
use DateTimeImmutable;
use Exception;
use stdClass;

class XmlRendererTest extends TestCase
{
    use ConfigTrait;

    public $Action;

    public $request;

    public ?FallbackService $Service = null;

    protected array $fixtures = [
        'plugin.CakeDC/Api.Articles',
    ];

    /**
     * setUp method
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->_initializeRequest();
    }

    /**
     * tearDown method
     *
     * @return void
     */
    protected function tearDown(): void
    {
        unset($this->Action);
        parent::tearDown();
    }

    /**
     * Test initialize
     *
     * @return void
     */
    public function testRendererInitializeByClassName(): void
    {
        $response = $this->createStub(Response::class);

        $this->_initializeRequest([], 'GET', ['response' => $response]);
        $serviceOptions = [
            'version' => null,
            'request' => $this->request,
            'response' => $response,
            'rendererClass' => 'CakeDC/Api.Xml',
        ];
        $this->Service = new FallbackService($serviceOptions);
        $renderer = $this->Service->getRenderer();
        $this->assertTrue($renderer instanceof XmlRenderer);
    }

    /**
     * Test render response
     *
     * @return void
     */
    public function testRendererSuccess(): void
    {
        $response = $this
            ->getMockBuilder(Response::class)
            ->onlyMethods(['withStatus', 'withType', 'withStringBody'])
            ->getMock();

        $this->_initializeRequest([], 'GET', ['response' => $response]);
        $serviceOptions = [
            'version' => null,
            'request' => $this->request,
            'response' => $response,
            'rendererClass' => 'CakeDC/Api.Xml',
        ];
        $this->Service = new FallbackService($serviceOptions);

        $result = new Result();
        $statusCode = 200;
        $result->setCode($statusCode);
        $data = 'Updated!';
        $result->setData($data);
        $renderer = $this->Service->getRenderer();

        $response->expects($this->once())
                 ->method('withStatus')
                 ->with($statusCode)
                 ->willReturn($response);
        $response->expects($this->once())
                ->method('withStringBody')
                ->with($this->_xmlMessage('<data><value>Updated!</value></data>'))
                ->willReturn($response);
        $response->expects($this->once())
                 ->method('withType')
                 ->with('application/xml')
                ->willReturn($response);

        $renderer->response($result);
    }

    /**
     * Test render error
     *
     * @return void
     */
    public function testRendererError(): void
    {
        $response = $this
            ->getMockBuilder(Response::class)
            ->onlyMethods(['withStatus', 'withType', 'withStringBody'])
            ->getMock();

        $this->_initializeRequest([], 'GET', ['response' => $response]);
        $serviceOptions = [
            'version' => null,
            'request' => $this->request,
            'response' => $response,
            'rendererClass' => 'CakeDC/Api.Xml',
        ];
        $this->Service = new FallbackService($serviceOptions);

        Configure::write('debug', false);
        $error = new UnauthenticatedException();
        $renderer = $this->Service->getRenderer();

        $response->expects($this->once())
                ->method('withStringBody')
                ->with($this->_xmlMessage('<error><code>401</code><message>Unauthenticated</message></error>'))
                ->willReturn($response);
        $response->expects($this->once())
                 ->method('withType')
                 ->with('application/xml')
                ->willReturn($response);

        $renderer->error($error);
    }

    /**
     * Renders data through a real response and returns the body without the XML declaration.
     *
     * @param mixed $data Result data.
     * @param int $code Result code.
     * @return string
     */
    protected function render(mixed $data, int $code = 200): string
    {
        $this->Service = new FallbackService([
            'request' => $this->request,
            'rendererClass' => 'CakeDC/Api.Xml',
        ]);
        $result = new Result();
        $result->setCode($code);
        $result->setData($data);

        $this->assertTrue($this->Service->getRenderer()->response($result));

        $response = $this->Service->getResponse();
        $this->assertSame($code, $response->getStatusCode());
        $this->assertSame('application/xml', $response->getType());
        $body = (string)$response->getBody();
        $this->assertStringStartsWith('<?xml version="1.0" encoding="UTF-8"?>' . "\n", $body);

        return trim(substr($body, strlen('<?xml version="1.0" encoding="UTF-8"?>')));
    }

    /**
     * Renders an exception and returns the body without the XML declaration.
     *
     * @param \Exception $exception Exception.
     * @return string
     */
    protected function renderError(Exception $exception): string
    {
        $this->Service = new FallbackService([
            'request' => $this->request,
            'rendererClass' => 'CakeDC/Api.Xml',
        ]);
        $this->Service->getRenderer()->error($exception);

        $response = $this->Service->getResponse();
        $this->assertSame('application/xml', $response->getType());

        return trim(substr((string)$response->getBody(), strlen('<?xml version="1.0" encoding="UTF-8"?>')));
    }

    public function testResponseScalarAndNull(): void
    {
        $this->assertSame('<data><value>5</value></data>', $this->render(5));
        $this->assertSame('<data><value/></data>', $this->render(null));
    }

    public function testResponseStatusCode(): void
    {
        $this->assertSame('<data><value>created</value></data>', $this->render('created', 201));
    }

    public function testResponseList(): void
    {
        // booleans are cast to string, so false renders like null
        $this->assertSame(
            '<data><array><row key="0">1</row><row key="1">two</row><row key="2"/>'
            . '<row key="3">1</row><row key="4"/></array></data>',
            $this->render([1, 'two', null, true, false]),
        );
    }

    public function testResponseNestedArray(): void
    {
        $this->assertSame(
            '<data><array><row key="a">1</row><row key="b"><array><row key="c">2</row>'
            . '<row key="d"><array><row key="0">3</row><row key="1">4</row></array></row>'
            . '</array></row></array></data>',
            $this->render(['a' => 1, 'b' => ['c' => 2, 'd' => [3, 4]]]),
        );
    }

    public function testResponseEmptyArray(): void
    {
        // an empty array still renders one row element, without a key
        $this->assertSame('<data><array><row/></array></data>', $this->render([]));
        $this->assertSame(
            '<data><array><row key="a"><array><row/></array></row></array></data>',
            $this->render(['a' => []]),
        );
    }

    public function testResponseEscapesValuesAndKeys(): void
    {
        $this->assertSame(
            '<data><array><row key="a &quot;b&quot;">&lt;&amp;&gt;</row><row key="é">ü</row></array></data>',
            $this->render(['a "b"' => '<&>', 'é' => 'ü']),
        );
    }

    public function testResponseObject(): void
    {
        $object = new stdClass();
        $object->a = 1;
        $object->b = null;
        $object->c = ['x' => 1];
        $object->d = new stdClass();
        $object->d->e = 'f';

        $this->assertSame(
            '<data><object><property name="a">1</property><property name="b"/>'
            . '<property name="c"><array><row key="x">1</row></array></property>'
            . '<property name="d"><object><property name="e">f</property></object></property>'
            . '</object></data>',
            $this->render($object),
        );
    }

    public function testResponseEntity(): void
    {
        $entity = new Entity([
            'id' => 1,
            'title' => 'T',
            'tags' => [new Entity(['id' => 2])],
            'author' => new Entity(['name' => 'N']),
        ]);

        // nested entities are converted by Entity::toArray(), so they render as arrays
        $this->assertSame(
            '<data><object><property name="id">1</property><property name="title">T</property>'
            . '<property name="tags"><array><row key="0"><array><row key="id">2</row></array></row></array></property>'
            . '<property name="author"><array><row key="name">N</row></array></property>'
            . '</object></data>',
            $this->render($entity),
        );
    }

    public function testResponseEntityHiddenFields(): void
    {
        $entity = new Entity(['id' => 1, 'password' => 'secret']);
        $entity->setHidden(['password']);

        $this->assertSame(
            '<data><object><property name="id">1</property></object></data>',
            $this->render($entity),
        );
    }

    public function testResponseListOfEntities(): void
    {
        $this->assertSame(
            '<data><array><row key="0"><object><property name="id">1</property></object></row>'
            . '<row key="1"><object><property name="id">2</property></object></row></array></data>',
            $this->render([new Entity(['id' => 1]), new Entity(['id' => 2])]),
        );
    }

    public function testResponseCollection(): void
    {
        $this->assertSame(
            '<data><array><row key="a">1</row><row key="b">2</row></array></data>',
            $this->render(new Collection(['a' => 1, 'b' => 2])),
        );
    }

    public function testResponseResultSet(): void
    {
        $articles = $this->fetchTable('Articles')
            ->find()
            ->select(['id', 'title'])
            ->orderBy(['id' => 'ASC'])
            ->limit(2)
            ->all();

        $this->assertSame(
            '<data><array><row key="0"><object><property name="id">1</property>'
            . '<property name="title">First Article</property></object></row>'
            . '<row key="1"><object><property name="id">2</property>'
            . '<property name="title">Second Article</property></object></row></array></data>',
            $this->render($articles),
        );
    }

    public function testResponseDatesInObject(): void
    {
        $entity = new Entity([
            'cake' => new DateTime('2026-01-02 03:04:05'),
            'native' => new NativeDateTime('2026-01-02 03:04:05'),
            'immutable' => new DateTimeImmutable('2026-01-02 03:04:05'),
            'date' => new Date('2026-01-02'),
            'time' => new Time('03:04:05'),
        ]);

        $this->assertSame(
            '<data><object><property name="cake">2026-01-02T03:04:05+00:00</property>'
            . '<property name="native">2026-01-02T03:04:05+00:00</property>'
            . '<property name="immutable">2026-01-02T03:04:05+00:00</property>'
            . '<property name="date">2026-01-02</property>'
            . '<property name="time">03:04:05</property></object></data>',
            $this->render($entity),
        );
    }

    public function testResponseDatesInArray(): void
    {
        $this->assertSame(
            '<data><array><row key="cake">2026-01-02T03:04:05+00:00</row>'
            . '<row key="native">2026-01-02T03:04:05+00:00</row>'
            . '<row key="date">2026-01-02</row></array></data>',
            $this->render([
                'cake' => new DateTime('2026-01-02 03:04:05'),
                'native' => new NativeDateTime('2026-01-02 03:04:05'),
                'date' => new Date('2026-01-02'),
            ]),
        );
    }

    public function testResponseDate(): void
    {
        $this->assertSame(
            '<data><value>2026-01-02T03:04:05+00:00</value></data>',
            $this->render(new DateTime('2026-01-02 03:04:05')),
        );
    }

    public function testErrorValidation(): void
    {
        Configure::write('debug', false);
        $exception = new ValidationException('Validation failed', 0, null, ['title' => ['_empty' => 'Required']]);

        $this->assertSame(
            '<error><code>422</code><message>Validation failed</message>'
            . '<validation><title><_empty>Required</_empty></title></validation></error>',
            $this->renderError($exception),
        );
    }

    public function testErrorDebugIncludesLocationAndTrace(): void
    {
        Configure::write('debug', true);
        $exception = new Exception('Boom', 500);

        $body = $this->renderError($exception);

        $this->assertStringStartsWith(
            '<error><code>500</code><message>Boom on line ' . $exception->getLine() . ' in ' . __FILE__ . '</message><trace>',
            $body,
        );
        $this->assertStringContainsString('<function>' . __FUNCTION__ . '</function>', $body);
        // arguments are stripped from the trace
        $this->assertStringNotContainsString('<args>', $body);
    }

    protected function _xmlMessage($text): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . $text . "\n";
    }
}
