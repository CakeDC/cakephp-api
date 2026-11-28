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

namespace CakeDC\Api\Service\Renderer;

use Cake\Chronos\Chronos;
use Cake\Chronos\ChronosDate;
use Cake\Chronos\ChronosTime;
use Cake\Collection\Collection;
use Cake\Core\Configure;
use Cake\Datasource\EntityInterface;
use Cake\Datasource\ResultSetInterface;
use Cake\Utility\Xml;
use CakeDC\Api\Exception\ValidationException;
use CakeDC\Api\Service\Action\Result;
use DateTimeInterface;
use Exception;

/**
 * Class XmlRenderer
 * XML content negotiation Renderer.
 *
 * @package CakeDC\Api\Service\Renderer
 */
class XmlRenderer extends BaseRenderer
{
    /**
     * Builds the HTTP response.
     *
     * @param \CakeDC\Api\Service\Action\Result $result The result object returned by the Service.
     * @return bool
     */
    public function response(?Result $result = null): bool
    {
        $response = $this->service->getResponse();
        $xml = $this->format($result->getData());
        $this->service->setResponse($response->withStringBody($this->encode($xml))->withType('application/xml')
            ->withStatus($result->getCode()));

        return true;
    }

    /**
     * Processes an exception thrown while processing the request.
     *
     * @param \Exception $exception The exception object.
     * @return void
     */
    public function error(Exception $exception): void
    {
        $response = $this->service->getResponse();
        $data = [
            'error' => [
                'code' => $exception->getCode(),
                'message' => $this->buildMessage($exception),
            ],
        ];
        if (Configure::read('debug')) {
            $data['error']['trace'] = $this->stackTrace($exception);
        }
        if ($exception instanceof ValidationException) {
            $data['error']['validation'] = $exception->getValidationErrors();
        }
        $this->service->setResponse($response->withStringBody($this->encode($data))->withType('application/xml'));
    }

    /**
     * Formats a response as an XML structure.
     *
     * @param mixed $content The content to process.
     * @return array
     */
    protected function format($content = null): array
    {
        if (is_array($content) || $content instanceof Collection || $content instanceof ResultSetInterface) {
            $data = $this->array($content);
        } elseif ($this->formatDate($content) !== null) {
            $data = ['value' => $this->formatDate($content)];
        } elseif (is_object($content)) {
            $data = $this->object($content);
        } else {
            $data = ['value' => $content];
        }

        return [
            'data' => $data,
        ];
    }

    /**
     * Formats an object as an XML node.
     *
     * @param object $data The object to process.
     * @return array
     */
    protected function object(object $data): array
    {
        $xml = [];
        if ($data instanceof EntityInterface) {
            $data = $data->toArray();
        }
        foreach ($data as $name => $value) {
            $date = $this->formatDate($value);
            if ($date !== null) {
                $property = [];
                $property['@'] = $date;
            } elseif (is_object($value)) {
                $property = $this->object($value);
            } elseif (is_array($value)) {
                    $property = $this->array($value);
            } else {
                $property = [];
                $property['@'] = $value ?? '';
            }
            $property['@name'] = $name;
            $xml['property'][] = $property;
        }

        return [
            'object' => $xml,
        ];
    }

    /**
     * Formats an array as an XML node.
     *
     * @param \Cake\Collection\Collection|array $data The array to process.
     * @return array
     */
    protected function array($data): array
    {
        $xml = [];
        $items = [];
        if ($data instanceof Collection) {
            $data = $data->toArray();
        }
        foreach ($data as $name => $value) {
            $item = [];
            $item['@key'] = $name;
            $date = $this->formatDate($value);
            if ($date !== null) {
                $item = [];
                $item['@'] = $date;
            } elseif (is_object($value)) {
                $item = $this->object($value);
            } elseif (is_array($value)) {
                $item = $this->array($value);
            } else {
                $item = [];
                $item['@'] = $value ?? '';
            }
            $item['@key'] = $name;
            $items[] = $item;
        }
        $xml['array']['row'] = $items;

        return $xml;
    }

    /**
     * Formats a date or time value as a string.
     *
     * @param mixed $value The value to process.
     * @return string|null The formatted value, or null when the value is not a date or time.
     */
    protected function formatDate(mixed $value): ?string
    {
        if ($value instanceof Chronos) {
            return $value->toIso8601String();
        }
        if ($value instanceof DateTimeInterface) {
            return $value->format(DateTimeInterface::ATOM);
        }
        if ($value instanceof ChronosDate) {
            return $value->format('Y-m-d');
        }
        if ($value instanceof ChronosTime) {
            return $value->format('H:i:s');
        }

        return null;
    }

    /**
     * Encoded object as xml.
     *
     * @param object|array $data Encoded data.
     * @return string
     */
    protected function encode(object|array $data): string
    {
        $xmlObject = Xml::fromArray($data, ['format' => 'tags']);

        return $xmlObject->asXML();
    }
}
