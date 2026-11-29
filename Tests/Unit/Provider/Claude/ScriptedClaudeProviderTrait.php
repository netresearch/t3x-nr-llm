<?php

/*
 * Copyright (c) 2025-2026 Netresearch DTT GmbH
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Netresearch\NrLlm\Tests\Unit\Provider\Claude;

use Netresearch\NrLlm\Provider\ClaudeProvider;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;
use Throwable;

/**
 * A ClaudeProvider whose HTTP client answers from a script, recording every
 * payload it sends, for the sampling-probe tests (ADR-330).
 *
 * For a class extending {@see \Netresearch\NrLlm\Tests\Unit\AbstractUnitTestCase}.
 */
trait ScriptedClaudeProviderTrait
{
    /**
     * The request bodies the provider built. A retry sends the same request
     * again without building a new body, so count retries with
     * {@see self::$httpSends}.
     *
     * @var list<array<string, mixed>>
     */
    private array $sentPayloads = [];

    /** How often the HTTP client was asked to send, retries included. */
    private int $httpSends = 0;

    /**
     * @param list<ResponseInterface|Throwable> $answers one per request, in order
     */
    private function scriptedClaudeProvider(array $answers, int $maxRetries = 3): ClaudeProvider
    {
        $this->sentPayloads = [];
        $this->httpSends    = 0;

        $streamFactory = self::createStub(StreamFactoryInterface::class);
        $streamFactory->method('createStream')->willReturnCallback(
            function (string $content): StreamInterface {
                /** @var array<string, mixed> $decoded */
                $decoded              = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
                $this->sentPayloads[] = $decoded;

                $stream = self::createStub(StreamInterface::class);
                $stream->method('__toString')->willReturn($content);
                $stream->method('getContents')->willReturn($content);

                return $stream;
            },
        );

        $provider = new ClaudeProvider(
            $this->createRequestFactoryMock(),
            $streamFactory,
            $this->createLoggerMock(),
            $this->createVaultServiceMock(),
            $this->createSecureHttpClientFactoryMock(),
        );
        $provider->configure([
            'apiKeyIdentifier' => $this->randomApiKey(),
            'defaultModel'     => 'claude-sonnet-4-5-20250929',
            'baseUrl'          => '',
            'timeout'          => 30,
            'maxRetries'       => $maxRetries,
        ]);

        $httpClient = self::createStub(ClientInterface::class);
        $httpClient->method('sendRequest')->willReturnCallback(
            function () use (&$answers): ResponseInterface {
                ++$this->httpSends;
                $answer = array_shift($answers);
                if ($answer instanceof Throwable) {
                    throw $answer;
                }
                self::assertInstanceOf(ResponseInterface::class, $answer, 'The provider sent more requests than the script answers.');

                return $answer;
            },
        );
        // After configure(), which resets the client.
        $provider->setHttpClient($httpClient);

        return $provider;
    }

    /**
     * A Messages API answer, as Anthropic returns it for `max_tokens: 1`.
     */
    private function messageResponse(): ResponseInterface
    {
        return $this->createJsonResponseMock([
            'id'          => 'msg_probe',
            'type'        => 'message',
            'role'        => 'assistant',
            'content'     => [['type' => 'text', 'text' => 'Hi']],
            'model'       => 'claude-sonnet-5-5',
            'stop_reason' => 'max_tokens',
            'usage'       => ['input_tokens' => 8, 'output_tokens' => 1],
        ]);
    }

    /**
     * An Anthropic error body: `{"type":"error","error":{"type":…,"message":…}}`.
     */
    private function anthropicError(int $status, string $type, string $message): ResponseInterface
    {
        return $this->createHttpResponseMock(
            $status,
            json_encode(['type' => 'error', 'error' => ['type' => $type, 'message' => $message]], JSON_THROW_ON_ERROR),
            ['Content-Type' => ['application/json']],
        );
    }
}
