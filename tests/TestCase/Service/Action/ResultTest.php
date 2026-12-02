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

namespace CakeDC\Api\Test\TestCase\Service\Action;

use CakeDC\Api\Service\Action\Result;
use CakeDC\Api\TestSuite\TestCase;
use RuntimeException;

class ResultTest extends TestCase
{
    /**
     * Defaults: code 200, no data, empty payload, no exception.
     */
    public function testDefaults(): void
    {
        $result = new Result();
        $this->assertSame(200, $result->getCode());
        $this->assertNull($result->getData());
        $this->assertSame([], $result->getPayload());
        $this->assertNull($result->getException());
    }

    /**
     * Constructor arguments set data and code.
     */
    public function testConstructorSetsDataAndCode(): void
    {
        $result = new Result(['id' => 1], 201);
        $this->assertSame(['id' => 1], $result->getData());
        $this->assertSame(201, $result->getCode());
    }

    /**
     * setPayload replaces the whole payload, appendPayload adds a key, getPayload reads one key.
     */
    public function testPayload(): void
    {
        $result = new Result();
        $result->appendPayload('links', ['self']);
        $this->assertSame($result, $result->setPayload(['pagination' => ['page' => 1]]));
        $this->assertSame(['pagination' => ['page' => 1]], $result->getPayload());
        $this->assertNull($result->getPayload('links'));

        $result->appendPayload('links', ['self']);
        $this->assertSame(['self'], $result->getPayload('links'));
        $this->assertSame(['page' => 1], $result->getPayload('pagination'));
        $this->assertNull($result->getPayload('missing'));
    }

    /**
     * toArray and __debugInfo expose code, data and payload, without exception keys when none is set.
     */
    public function testToArrayWithoutException(): void
    {
        $result = new Result(['id' => 1], 202);
        $result->setPayload(['meta' => true]);

        $expected = [
            'code' => 202,
            'data' => ['id' => 1],
            'payload' => ['meta' => true],
        ];
        $this->assertSame($expected, $result->toArray());
        $this->assertSame($expected, $result->__debugInfo());
    }

    /**
     * toArray adds the exception message and stack trace when an exception is set.
     */
    public function testToArrayWithException(): void
    {
        $exception = new RuntimeException('Something failed');
        $result = new Result();
        $this->assertSame($result, $result->setException($exception));
        $this->assertSame($exception, $result->getException());

        $info = $result->toArray();
        $this->assertSame(['code', 'data', 'payload', 'exception', 'exceptionStack'], array_keys($info));
        $this->assertSame('Something failed', $info['exception']);
        $this->assertSame($exception->getTraceAsString(), $info['exceptionStack']);
        $this->assertSame($info, $result->__debugInfo());
    }
}
