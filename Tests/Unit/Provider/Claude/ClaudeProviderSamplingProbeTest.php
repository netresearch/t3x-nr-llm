<?php

/*
 * Copyright (c) 2025-2026 Netresearch DTT GmbH
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Netresearch\NrLlm\Tests\Unit\Provider\Claude;

use Netresearch\NrLlm\Provider\Claude\SamplingProbeOutcome;
use Netresearch\NrLlm\Provider\ClaudeProvider;
use Netresearch\NrLlm\Tests\Unit\AbstractUnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Throwable;

/**
 * The sampling probe of the Claude adapter and the record decision it feeds
 * (ADR-330, spec 066 R2, R3, R5).
 */
#[CoversClass(ClaudeProvider::class)]
#[CoversClass(SamplingProbeOutcome::class)]
final class ClaudeProviderSamplingProbeTest extends AbstractUnitTestCase
{
    use ScriptedClaudeProviderTrait;

    /**
     * The 400 of issue #1484. Its message is copied from the issue; the
     * envelope around it is Anthropic's documented error shape.
     */
    private const DEPRECATED_TEMPERATURE = '`temperature` is deprecated for this model.';

    #[Test]
    public function theProbeSendsANonDefaultTemperatureAndOneOutputToken(): void
    {
        $provider = $this->scriptedClaudeProvider([$this->messageResponse()]);

        $provider->probeSamplingSupport('my-claude-sonnet-4-5', 10);

        self::assertCount(1, $this->sentPayloads);
        $payload = $this->sentPayloads[0];
        self::assertSame('my-claude-sonnet-4-5', $payload['model']);
        self::assertSame(1, $payload['max_tokens']);
        self::assertSame(0.5, $payload['temperature']);
        self::assertSame([['role' => 'user', 'content' => 'Hi']], $payload['messages']);
    }

    /**
     * The chat path strips `temperature` for an id the table refuses; the
     * probe must send it anyway, or it measures nothing.
     */
    #[Test]
    public function theProbeSendsTemperatureToAnIdTheTableRefuses(): void
    {
        $provider = $this->scriptedClaudeProvider([$this->messageResponse()]);

        $provider->probeSamplingSupport('claude-sonnet-5-5', 10);

        self::assertSame(0.5, $this->sentPayloads[0]['temperature'] ?? null);
    }

    /**
     * The answer by name (built in {@see self::answer()}, which needs the
     * test case's mock factories) and the outcome it must produce.
     *
     * @return iterable<string, array{string, SamplingProbeOutcome}>
     */
    public static function answers(): iterable
    {
        yield '200 message' => ['message', SamplingProbeOutcome::Accepted];
        yield '400 naming temperature (#1484)' => ['400-temperature', SamplingProbeOutcome::Rejected];
        yield '400 about another field' => ['400-other', SamplingProbeOutcome::Inconclusive];
        yield '404 unknown model' => ['404', SamplingProbeOutcome::Inconclusive];
        yield '401 bad key' => ['401', SamplingProbeOutcome::ProviderFailed];
        // A gateway key can be limited to some models, so a 403 is about the model.
        yield '403 forbidden' => ['403', SamplingProbeOutcome::Inconclusive];
        yield '429 rate limit' => ['429', SamplingProbeOutcome::ProviderFailed];
        yield '500 server error' => ['500', SamplingProbeOutcome::ProviderFailed];
        yield 'transport error' => ['transport', SamplingProbeOutcome::ProviderFailed];
        yield '200 that is no message' => ['200-other', SamplingProbeOutcome::Inconclusive];
    }

    #[Test]
    #[DataProvider('answers')]
    public function eachAnswerClassHasItsOutcome(string $answer, SamplingProbeOutcome $expected): void
    {
        $provider = $this->scriptedClaudeProvider([$this->answer($answer)]);

        self::assertSame($expected, $provider->probeSamplingSupport('claude-sonnet-5-5', 10));
    }

    /**
     * Only an accepted and a rejected answer are stored (spec 066 R3).
     */
    #[Test]
    public function onlyAcceptedAndRejectedAreMeasurements(): void
    {
        self::assertTrue(SamplingProbeOutcome::Accepted->isMeasurement());
        self::assertTrue(SamplingProbeOutcome::Rejected->isMeasurement());
        self::assertFalse(SamplingProbeOutcome::Inconclusive->isMeasurement());
        self::assertFalse(SamplingProbeOutcome::ProviderFailed->isMeasurement());
        self::assertFalse(SamplingProbeOutcome::Paused->isMeasurement());
    }

    /**
     * A request that outlives the probe's timeout is a provider failure. The
     * adapter tells a timeout from a refused connection by the elapsed time,
     * so the client here fails after the one-second limit has passed.
     */
    #[Test]
    public function aTimeoutIsAProviderFailure(): void
    {
        $provider = $this->scriptedClaudeProvider([]);
        $client   = self::createStub(ClientInterface::class);
        $client->method('sendRequest')->willReturnCallback(static function (): never {
            usleep(600_000);

            throw new RuntimeException('cURL error 28: Operation timed out', 4335171869);
        });
        $provider->setHttpClient($client);

        self::assertSame(SamplingProbeOutcome::ProviderFailed, $provider->probeSamplingSupport('claude-sonnet-5-5', 1));
    }

    /**
     * The adapter retries a server error; the probe must not, or its timeout
     * multiplies (ADR-330 section 2).
     */
    #[Test]
    public function theProbeSendsExactlyOneAttempt(): void
    {
        $provider = $this->scriptedClaudeProvider([
            $this->anthropicError(500, 'api_error', 'Internal server error'),
        ], 3);

        self::assertSame(SamplingProbeOutcome::ProviderFailed, $provider->probeSamplingSupport('claude-sonnet-5-5', 10));
        self::assertSame(1, $this->httpSends);
    }

    /**
     * The single attempt is the probe's own: the adapter's retries come back
     * for the next request.
     */
    #[Test]
    public function theProbeRestoresTheRetriesOfTheAdapter(): void
    {
        $provider = $this->scriptedClaudeProvider([
            $this->anthropicError(500, 'api_error', 'Internal server error'),
            $this->anthropicError(500, 'api_error', 'Internal server error'),
            $this->messageResponse(),
        ], 1);

        $provider->probeSamplingSupport('claude-sonnet-5-5', 10);
        $provider->chatCompletion([['role' => 'user', 'content' => 'Hello']], ['model' => 'claude-sonnet-5-5']);

        // One probe attempt, then the chat request and its one retry.
        self::assertSame(3, $this->httpSends);
    }

    #[Test]
    public function aRecordThatAcceptsSamplingIsSentTemperatureForItsOwnModelId(): void
    {
        $provider = $this->scriptedClaudeProvider([$this->messageResponse()]);
        $provider->useRecordSampling('my-claude-sonnet-4-5', true);

        $provider->chatCompletion([['role' => 'user', 'content' => 'Hello']], ['model' => 'my-claude-sonnet-4-5', 'temperature' => 0.3]);

        self::assertSame(0.3, $this->sentPayloads[0]['temperature'] ?? null);
    }

    #[Test]
    public function aRecordThatRefusesSamplingIsSentNoTemperatureForItsOwnModelId(): void
    {
        $provider = $this->scriptedClaudeProvider([$this->messageResponse()]);
        $provider->useRecordSampling('claude-sonnet-4-5-20250929', false);

        $provider->chatCompletion([['role' => 'user', 'content' => 'Hello']], ['model' => 'claude-sonnet-4-5-20250929', 'temperature' => 0.3, 'top_p' => 0.9]);

        self::assertArrayNotHasKey('temperature', $this->sentPayloads[0]);
        self::assertArrayNotHasKey('top_p', $this->sentPayloads[0]);
    }

    /**
     * The record's decision is for its own model id only; a request naming
     * another id goes by the table (ADR-330 section 4).
     */
    #[Test]
    public function aRequestForAnotherModelIdGoesByTheTable(): void
    {
        $provider = $this->scriptedClaudeProvider([$this->messageResponse()]);
        $provider->useRecordSampling('my-claude-sonnet-4-5', true);

        $provider->chatCompletion([['role' => 'user', 'content' => 'Hello']], ['model' => 'claude-sonnet-5-5', 'temperature' => 0.3]);

        self::assertArrayNotHasKey('temperature', $this->sentPayloads[0]);
    }

    #[Test]
    public function aClearedAdapterGoesByTheTableAgain(): void
    {
        $provider = $this->scriptedClaudeProvider([$this->messageResponse()]);
        $provider->useRecordSampling('my-claude-sonnet-4-5', true);
        $provider->clearRecordSampling();

        $provider->chatCompletion([['role' => 'user', 'content' => 'Hello']], ['model' => 'my-claude-sonnet-4-5', 'temperature' => 0.3]);

        self::assertArrayNotHasKey('temperature', $this->sentPayloads[0]);
    }

    private function answer(string $name): ResponseInterface|Throwable
    {
        return match ($name) {
            'message'         => $this->messageResponse(),
            '400-temperature' => $this->anthropicError(400, 'invalid_request_error', self::DEPRECATED_TEMPERATURE),
            '400-other'       => $this->anthropicError(400, 'invalid_request_error', 'messages: at least one message is required'),
            '404'             => $this->anthropicError(404, 'not_found_error', 'model: my-claude-sonnet-4-5'),
            '401'             => $this->anthropicError(401, 'authentication_error', 'invalid x-api-key'),
            '403'             => $this->anthropicError(403, 'permission_error', 'Your API key does not have permission to use the specified resource.'),
            '429'             => $this->anthropicError(429, 'rate_limit_error', 'Number of request tokens has exceeded your per-minute rate limit'),
            '500'             => $this->anthropicError(500, 'api_error', 'Internal server error'),
            '200-other'       => $this->createJsonResponseMock(['unexpected' => true]),
            default           => new RuntimeException('cURL error 7: Failed to connect'),
        };
    }
}
