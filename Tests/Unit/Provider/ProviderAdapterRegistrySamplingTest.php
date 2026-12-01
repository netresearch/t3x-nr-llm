<?php

/*
 * Copyright (c) 2025-2026 Netresearch DTT GmbH
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Netresearch\NrLlm\Tests\Unit\Provider;

use Netresearch\NrLlm\Domain\Model\Model;
use Netresearch\NrLlm\Domain\Model\Provider;
use Netresearch\NrLlm\Provider\ClaudeProvider;
use Netresearch\NrLlm\Provider\ProviderAdapterRegistry;
use Netresearch\NrLlm\Tests\Unit\AbstractUnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;

/**
 * The registry hands a Claude adapter the sampling decision of the record it
 * was created from, and takes it back when it hands the cached adapter out
 * without a record (ADR-330, spec 066 R5).
 */
#[CoversClass(ProviderAdapterRegistry::class)]
final class ProviderAdapterRegistrySamplingTest extends AbstractUnitTestCase
{
    /** @var list<array<string, mixed>> */
    private array $payloads = [];

    #[Test]
    public function aMeasuredGatewayNameIsSentTemperature(): void
    {
        $registry = $this->registry();

        $adapter = $registry->createAdapterFromModel($this->measuredModel($this->provider(21), 'my-claude-sonnet-4-5', 'yes'));
        $this->chat($adapter, 'my-claude-sonnet-4-5');

        self::assertSame(0.3, $this->payloads[0]['temperature'] ?? null);
    }

    #[Test]
    public function theCachedAdapterForgetsTheRecordWhenHandedOutWithoutOne(): void
    {
        $registry = $this->registry();
        $provider = $this->provider(22);

        $registry->createAdapterFromModel($this->measuredModel($provider, 'my-claude-sonnet-4-5', 'yes'));
        $adapter = $registry->createAdapterFromProvider($provider);
        $this->chat($adapter, 'my-claude-sonnet-4-5');

        self::assertArrayNotHasKey('temperature', $this->payloads[0]);
    }

    private function registry(): ProviderAdapterRegistry
    {
        $streamFactory = self::createStub(StreamFactoryInterface::class);
        $streamFactory->method('createStream')->willReturnCallback(function (string $content): StreamInterface {
            /** @var array<string, mixed> $decoded */
            $decoded          = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
            $this->payloads[] = $decoded;

            $stream = self::createStub(StreamInterface::class);
            $stream->method('__toString')->willReturn($content);

            return $stream;
        });

        return new ProviderAdapterRegistry(
            $this->createRequestFactoryMock(),
            $streamFactory,
            $this->createLoggerMock(),
            $this->createVaultServiceMock(),
            $this->createSecureHttpClientFactoryMock(),
        );
    }

    private function chat(object $adapter, string $modelId): void
    {
        self::assertInstanceOf(ClaudeProvider::class, $adapter);

        $client = self::createStub(ClientInterface::class);
        $client->method('sendRequest')->willReturn($this->createJsonResponseMock([
            'id'          => 'msg_1',
            'type'        => 'message',
            'content'     => [['type' => 'text', 'text' => 'ok']],
            'stop_reason' => 'end_turn',
            'usage'       => ['input_tokens' => 1, 'output_tokens' => 1],
        ]));
        $adapter->setHttpClient($client);

        $adapter->chatCompletion([['role' => 'user', 'content' => 'hi']], ['model' => $modelId, 'temperature' => 0.3]);
    }

    private function provider(int $uid): Provider
    {
        $provider = new Provider();
        $provider->_setProperty('uid', $uid);
        $provider->setIdentifier('claude-' . $uid);
        $provider->setAdapterType('anthropic');
        $provider->setApiKey('nr_claude_sampling_test');

        return $provider;
    }

    private function measuredModel(Provider $provider, string $modelId, string $measured): Model
    {
        $model = new Model();
        $model->_setProperty('uid', 1);
        $model->setModelId($modelId);
        $model->setProvider($provider);
        $model->_setProperty('samplingMeasured', $measured);
        $model->_setProperty('samplingApiVersion', ClaudeProvider::API_VERSION);
        $model->_setProperty('samplingMeasuredAt', 1764403200);

        return $model;
    }
}
