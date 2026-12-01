<?php

/*
 * Copyright (c) 2025-2026 Netresearch DTT GmbH
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Netresearch\NrLlm\Tests\Unit\Provider\Claude;

use Netresearch\NrLlm\Provider\ClaudeProvider;
use PHPUnit\Framework\Attributes\After;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;
use RuntimeException;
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
     * Set when the provider sent more requests than the script answers. The
     * provider catches whatever the HTTP client throws, so the overrun is
     * asserted after the test instead of inside the client.
     */
    private bool $scriptOverrun = false;

    #[After]
    protected function assertTheScriptWasNotOverrun(): void
    {
        self::assertFalse($this->scriptOverrun, 'The provider sent more requests than the script answers.');
    }

    /**
     * @param list<ResponseInterface|Throwable> $answers       one per request, in order
     * @param array<string, string>             $customHeaders the provider options' `customHeaders`
     */
    private function scriptedClaudeProvider(array $answers, int $maxRetries = 3, array $customHeaders = []): ClaudeProvider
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
            'customHeaders'    => $customHeaders,
        ]);

        $httpClient = self::createStub(ClientInterface::class);
        $httpClient->method('sendRequest')->willReturnCallback(
            function () use (&$answers): ResponseInterface {
                ++$this->httpSends;
                $answer = array_shift($answers);
                if ($answer instanceof Throwable) {
                    throw $answer;
                }
                if (!$answer instanceof ResponseInterface) {
                    $this->scriptOverrun = true;

                    throw new RuntimeException('The provider sent more requests than the script answers.', 4048635550);
                }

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
