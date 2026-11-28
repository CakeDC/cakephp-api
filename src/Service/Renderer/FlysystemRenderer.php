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

use Cake\Core\Configure;
use Cake\Http\Response;
use Cake\Log\LogTrait;
use Cake\Utility\Hash;
use CakeDC\Api\Service\Action\Result;
use Exception;
use Laminas\Diactoros\Stream;
use League\Flysystem\CorruptedPathDetected;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\PathTraversalDetected;
use League\Flysystem\UnableToRetrieveMetadata;
use Override;

/**
 * Class FlysystemRenderer to render file using Flysystem library
 */
class FlysystemRenderer extends FileRenderer
{
    use LogTrait;

    /**
     * Builds the HTTP response.
     *
     * @param \CakeDC\Api\Service\Action\Result $result The result object returned by the Service.
     * @return bool
     */
    #[Override]
    public function response(?Result $result = null): bool
    {
        $data = $result->getData();
        /** @var \League\Flysystem\FilesystemOperator $filesystem */
        $filesystem = Hash::get($data, 'filesystem');
        $path = (string)Hash::get($data, 'path');
        try {
            if (!$filesystem->fileExists($path)) {
                $this->notFound();

                return true;
            }
            $name = Hash::get($data, 'name');

            $this->service->setResponse(
                $this->deliverAsset($this->service->getResponse(), $filesystem, $path, $name),
            );
        } catch (PathTraversalDetected | CorruptedPathDetected) {
            // an invalid path cannot name an existing file; other storage errors (permissions,
            // an unreachable backend) are not a 404 and reach the service's error handling
            $this->notFound();
        }

        return true;
    }

    /**
     * Sets a 404 response.
     *
     * @return void
     */
    protected function notFound(): void
    {
        $response = $this->service->getResponse()
            ->withStatus(404);

        $this->service->setResponse($response);
    }

    /**
     * Deliver the asset stream in body
     *
     * @param \Cake\Http\Response $response service response
     * @param \League\Flysystem\FilesystemOperator $filesystem filesystem with the file
     * @param string $path path of file at filesystem
     * @param string|null $name file name shown to user
     * @return \Cake\Http\Response
     * @throws \League\Flysystem\FilesystemException
     */
    public function deliverAsset(
        Response $response,
        FilesystemOperator $filesystem,
        string $path,
        ?string $name,
    ): Response {
        try {
            $contentType = $filesystem->mimeType($path);
        } catch (UnableToRetrieveMetadata) {
            $contentType = 'application/octet-stream';
        }
        try {
            $modified = $filesystem->lastModified($path);
        } catch (UnableToRetrieveMetadata) {
            $modified = time();
        }
        $expire = strtotime((string)Configure::read('Api.Flysystem.expire')) ?: time();
        $maxAge = $expire - time();
        $stream = new Stream($filesystem->readStream($path));

        return $response->withBody($stream)
            // Content
            ->withHeader('Content-Type', $contentType)
            //Name
            ->withDownload((string)$name)
            // Cache
            ->withHeader('Cache-Control', 'public,max-age=' . $maxAge)
            ->withHeader('Date', gmdate('D, j M Y G:i:s \G\M\T', time()))
            ->withHeader('Last-Modified', gmdate('D, j M Y G:i:s \G\M\T', $modified))
            ->withHeader('Expires', gmdate('D, j M Y G:i:s \G\M\T', $expire));
    }

    /**
     * Handle error setting a response status
     *
     * @param \Exception $exception thrown at service or action
     * @return void
     */
    #[Override]
    public function error(Exception $exception): void
    {
        $code = $exception->getCode();
        $response = $this->service->getResponse()
            ->withStatus($code ?: 500);

        $this->log($exception->getMessage());
        $this->log($exception->getTraceAsString());

        $this->service->setResponse($response);
    }
}
