<?php

/*
 * Copyright (c) 2025-2026 Netresearch DTT GmbH
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Netresearch\NrLlm\Tests\Unit\Provider\Claude;

use Doctrine\DBAL\Result;
use Netresearch\NrLlm\Domain\Model\Model;
use Netresearch\NrLlm\Domain\Model\Provider;
use Netresearch\NrLlm\Provider\Claude\ClaudeSamplingProbe;
use Netresearch\NrLlm\Provider\Claude\SamplingProbeOutcome;
use Netresearch\NrLlm\Provider\ClaudeProvider;
use Netresearch\NrLlm\Provider\Contract\ProviderInterface;
use Netresearch\NrLlm\Provider\Exception\ProviderConfigurationException;
use Netresearch\NrLlm\Provider\ProviderAdapterRegistryInterface;
use Netresearch\NrLlm\Tests\Unit\AbstractUnitTestCase;
use Netresearch\NrVault\Http\VaultHttpClientInterface;
use Netresearch\NrVault\Service\VaultServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use RuntimeException;
use Symfony\Component\Clock\MockClock;
use Throwable;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Expression\ExpressionBuilder;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\Database\Query\Restriction\QueryRestrictionContainerInterface;

/**
 * What the probe stores, and when it stores nothing (ADR-330, spec 066 R3,
 * R4, R7).
 */
#[CoversClass(ClaudeSamplingProbe::class)]
final class ClaudeSamplingProbeTest extends AbstractUnitTestCase
{
    use ScriptedClaudeProviderTrait;

    private const NOW = '2026-11-29 12:00:00';

    /**
     * Each write: the fields set, the model row it names, and the provider row
     * that must still exist as measured.
     *
     * @var list<array{array<string, mixed>, array<string, mixed>, array<string, mixed>}>
     */
    private array $updates = [];

    private int $adapterRequests = 0;

    private MockClock $clock;

    private bool $updateFails = false;

    /** What the UPDATE reports as affected rows. */
    private int $affectedRows = 1;

    /** What the follow-up count finds. */
    private int $matchingRows = 0;

    /** @var list<array{array<string, mixed>, array<string, mixed>}> model and provider conditions of each count */
    private array $counts = [];

    #[Test]
    public function anAcceptedProbeStoresYesWithTheApiVersionAndTheTime(): void
    {
        $outcome = $this->probe($this->scriptedClaudeProvider([$this->messageResponse()]))->measure($this->claudeModel());

        self::assertSame(SamplingProbeOutcome::Accepted, $outcome);
        self::assertSame([[
            ['sampling_measured' => 'yes', 'sampling_api_version' => ClaudeProvider::API_VERSION, 'sampling_measured_at' => (new MockClock(self::NOW))->now()->getTimestamp()],
            ['uid' => 42, 'model_id' => 'claude-sonnet-5-5', 'provider_uid' => 7],
            ['uid' => 7, 'endpoint_url' => 'https://api.anthropic.com', 'adapter_type' => 'anthropic'],
        ]], $this->updates);
    }

    #[Test]
    public function aRejectedProbeStoresNo(): void
    {
        $provider = $this->scriptedClaudeProvider([$this->anthropicError(400, 'invalid_request_error', '`temperature` is deprecated for this model.')]);

        $outcome = $this->probe($provider)->measure($this->claudeModel());

        self::assertSame(SamplingProbeOutcome::Rejected, $outcome);
        self::assertCount(1, $this->updates);
        self::assertSame('no', $this->updates[0][0]['sampling_measured']);
    }

    /**
     * An answer that is no measurement keeps what was stored before (R3).
     */
    #[Test]
    public function anInconclusiveOrFailedProbeStoresNothing(): void
    {
        $inconclusive = $this->probe($this->scriptedClaudeProvider([$this->anthropicError(404, 'not_found_error', 'model: x')]))->measure($this->claudeModel());
        $failed       = $this->probe($this->scriptedClaudeProvider([$this->anthropicError(401, 'authentication_error', 'invalid x-api-key')]))->measure($this->claudeModel());

        self::assertSame(SamplingProbeOutcome::Inconclusive, $inconclusive);
        self::assertSame(SamplingProbeOutcome::ProviderFailed, $failed);
        self::assertSame([], $this->updates);
    }

    /**
     * A probe never fails its caller (R7): an adapter that cannot be built is
     * a provider failure, not an exception.
     */
    #[Test]
    public function anAdapterThatCannotBeBuiltIsAProviderFailure(): void
    {
        $outcome = $this->probe(new ProviderConfigurationException('No API key', 1764403200))->measure($this->claudeModel());

        self::assertSame(SamplingProbeOutcome::ProviderFailed, $outcome);
        self::assertSame([], $this->updates);
    }

    /**
     * A provider custom header replaces the adapter's `anthropic-version`;
     * the measurement is stored under the version actually sent.
     */
    #[Test]
    public function theMeasurementCarriesTheApiVersionTheRequestSent(): void
    {
        $provider = $this->scriptedClaudeProvider([$this->messageResponse()], 3, ['Anthropic-Version' => '2026-10-21']);

        $this->probe($provider)->measure($this->claudeModel());

        self::assertSame('2026-10-21', $this->updates[0][0]['sampling_api_version']);
    }

    /**
     * A measurement that cannot be stored never fails the save that
     * triggered it, and it does not pause the provider (CodeRabbit on #1491).
     */
    #[Test]
    public function aMeasurementThatCannotBeStoredIsReportedAsNone(): void
    {
        $probe             = $this->probe($this->scriptedClaudeProvider([$this->messageResponse(), $this->messageResponse()]));
        $this->updateFails = true;

        self::assertNull($probe->measure($this->claudeModel()));

        $this->updateFails = false;
        self::assertSame(SamplingProbeOutcome::Accepted, $probe->measure($this->claudeModel()));
        self::assertSame(2, $this->httpSends);
    }

    /**
     * A guarded write that changes no row, because the identity, the endpoint
     * or the adapter type changed meanwhile, is no measurement: no caller may
     * report one, and the provider is not paused for it (CodeRabbit on #1491).
     */
    #[Test]
    public function aWriteThatChangesNoRowIsReportedAsNone(): void
    {
        $probe              = $this->probe($this->scriptedClaudeProvider([$this->messageResponse(), $this->messageResponse()]));
        $this->affectedRows = 0;

        self::assertNull($probe->measure($this->claudeModel()));
        self::assertCount(1, $this->counts);

        $this->affectedRows = 1;
        self::assertSame(SamplingProbeOutcome::Accepted, $probe->measure($this->claudeModel()));
        self::assertSame(2, $this->httpSends);
    }

    /**
     * MySQL and MariaDB report changed rows, so a write of the values the
     * record already holds reports none. A count under the same conditions
     * and the written values then decides.
     */
    #[Test]
    public function aWriteOfTheValuesAlreadyStoredCountsAsStored(): void
    {
        $this->affectedRows = 0;
        $this->matchingRows = 1;

        $outcome = $this->probe($this->scriptedClaudeProvider([$this->messageResponse()]))->measure($this->claudeModel());

        self::assertSame(SamplingProbeOutcome::Accepted, $outcome);
        self::assertSame([[
            ['uid' => 42, 'model_id' => 'claude-sonnet-5-5', 'provider_uid' => 7, 'sampling_measured' => 'yes', 'sampling_api_version' => ClaudeProvider::API_VERSION, 'sampling_measured_at' => (new MockClock(self::NOW))->now()->getTimestamp()],
            ['uid' => 7, 'endpoint_url' => 'https://api.anthropic.com', 'adapter_type' => 'anthropic'],
        ]], $this->counts);
    }

    /**
     * Of two `anthropic-version` entries the request sends the last, so the
     * stored version is the last too.
     */
    #[Test]
    public function theLastVersionHeaderIsTheOneStored(): void
    {
        self::assertSame('2026-10-21', ClaudeProvider::apiVersionFor(['anthropic-version' => '2023-06-01', 'Anthropic-Version' => '2026-10-21']));
        self::assertSame(ClaudeProvider::API_VERSION, ClaudeProvider::apiVersionFor(['X-Other' => 'x']));
    }

    /**
     * The probe waits ten seconds at most (ADR-330 section 6). Observed on
     * the vault client the adapter builds, which is where the timeout lands.
     */
    #[Test]
    public function theProbeAsksTheHttpClientForTheTenSecondTimeout(): void
    {
        $timeouts = [];
        $client   = self::createStub(VaultHttpClientInterface::class);
        $client->method('withAuthentication')->willReturn($client);
        $client->method('withReason')->willReturn($client);
        $client->method('withTimeout')->willReturnCallback(static function (int $seconds) use ($client, &$timeouts): VaultHttpClientInterface {
            $timeouts[] = $seconds;

            return $client;
        });
        $client->method('sendRequest')->willReturn($this->messageResponse());

        $vault = self::createStub(VaultServiceInterface::class);
        $vault->method('http')->willReturn($client);

        $adapter = new ClaudeProvider(
            $this->createRequestFactoryMock(),
            $this->createStreamFactoryMock(),
            $this->createLoggerMock(),
            $vault,
            $this->createSecureHttpClientFactoryMock(),
        );
        $adapter->configure(['apiKeyIdentifier' => 'nr_claude', 'baseUrl' => '', 'timeout' => 120]);

        self::assertSame(SamplingProbeOutcome::Accepted, $this->probe($adapter)->measure($this->claudeModel()));
        self::assertSame([ClaudeSamplingProbe::TIMEOUT_SECONDS], $timeouts);
        self::assertSame(10, ClaudeSamplingProbe::TIMEOUT_SECONDS);
    }

    /**
     * After an answer about the provider, a batch of its models waits for one
     * timeout at most: the next probe of that provider sends nothing until the
     * pause has passed (ADR-330 section 6).
     */
    #[Test]
    public function aProviderThatDidNotAnswerIsLeftAloneForAMinute(): void
    {
        $probe = $this->probe($this->scriptedClaudeProvider([
            $this->anthropicError(401, 'authentication_error', 'invalid x-api-key'),
            $this->messageResponse(),
        ]));

        self::assertSame(SamplingProbeOutcome::ProviderFailed, $probe->measure($this->claudeModel()));
        self::assertSame(SamplingProbeOutcome::Paused, $probe->measure($this->claudeModel()));
        self::assertSame(1, $this->httpSends);

        $this->clock->sleep(ClaudeSamplingProbe::PROVIDER_COOLDOWN_SECONDS);

        self::assertSame(SamplingProbeOutcome::Accepted, $probe->measure($this->claudeModel()));
        self::assertSame(2, $this->httpSends);
    }

    /**
     * "Test model" is an operator's explicit request: it is sent even while
     * the provider is paused.
     */
    #[Test]
    public function anExplicitTestIsSentEvenWhileTheProviderIsPaused(): void
    {
        $probe = $this->probe($this->scriptedClaudeProvider([
            $this->anthropicError(401, 'authentication_error', 'invalid x-api-key'),
            $this->messageResponse(),
        ]));

        $probe->measure($this->claudeModel());

        self::assertSame(SamplingProbeOutcome::Accepted, $probe->measure($this->claudeModel(), true));
        self::assertSame(2, $this->httpSends);
    }

    /**
     * A 403 can mean that a gateway key may not use this one model; the
     * provider's other models are still probed.
     */
    #[Test]
    public function aForbiddenModelDoesNotPauseItsProvider(): void
    {
        $probe = $this->probe($this->scriptedClaudeProvider([
            $this->anthropicError(403, 'permission_error', 'Your API key does not have permission to use the specified resource.'),
            $this->messageResponse(),
        ]));

        self::assertSame(SamplingProbeOutcome::Inconclusive, $probe->measure($this->claudeModel()));
        self::assertSame(SamplingProbeOutcome::Accepted, $probe->measure($this->claudeModel()));
    }

    /**
     * The pause is per provider: another provider's models are still probed.
     */
    #[Test]
    public function thePauseHoldsForTheProviderThatFailedOnly(): void
    {
        $probe = $this->probe($this->scriptedClaudeProvider([
            $this->anthropicError(401, 'authentication_error', 'invalid x-api-key'),
            $this->messageResponse(),
        ]));
        $other = $this->claudeModel();
        $other->getProvider()?->_setProperty('uid', 8);

        $probe->measure($this->claudeModel());

        self::assertSame(SamplingProbeOutcome::Accepted, $probe->measure($other));
    }

    #[Test]
    public function aRecordOfAnotherAdapterTypeIsNotProbed(): void
    {
        $model = $this->claudeModel();
        $model->getProvider()?->setAdapterType('openrouter');

        self::assertNull($this->probe($this->scriptedClaudeProvider([]))->measure($model));
        self::assertSame(0, $this->adapterRequests);
    }

    #[Test]
    public function anUnsavedRecordOrOneWithoutModelIdIsNotProbed(): void
    {
        $unsaved = $this->claudeModel();
        $unsaved->_setProperty('uid', null);

        $noId = $this->claudeModel();
        $noId->setModelId('');

        $probe = $this->probe($this->scriptedClaudeProvider([]));

        self::assertNull($probe->measure($unsaved));
        self::assertNull($probe->measure($noId));
        self::assertSame(0, $this->adapterRequests);
    }

    #[Test]
    public function anAdapterOtherThanClaudeSendsNothing(): void
    {
        $outcome = $this->probe(self::createStub(ProviderInterface::class))->measure($this->claudeModel());

        self::assertNull($outcome);
        self::assertSame([], $this->updates);
    }

    private function probe(ProviderInterface|Throwable $adapter): ClaudeSamplingProbe
    {
        $registry = self::createStub(ProviderAdapterRegistryInterface::class);
        $registry->method('createAdapterFromModel')->willReturnCallback(
            function () use ($adapter): ProviderInterface {
                ++$this->adapterRequests;
                if ($adapter instanceof Throwable) {
                    throw $adapter;
                }

                return $adapter;
            },
        );

        $pool = self::createStub(ConnectionPool::class);
        $pool->method('getQueryBuilderForTable')->willReturnCallback(fn (string $table): QueryBuilder => $this->recordingQueryBuilder($table));

        $this->clock = new MockClock(self::NOW);

        return new ClaudeSamplingProbe($registry, $pool, $this->clock, new NullLogger());
    }

    /** @var array<string, mixed> placeholder => bound value, shared by a write and its subquery */
    private array $bound = [];

    /** @var array<string, array<string, mixed>> table => column => bound value */
    private array $conditions = [];

    /**
     * A query builder that records what the probe binds and compares, per
     * table, so the write can be read back as plain arrays.
     */
    private function recordingQueryBuilder(string $table): QueryBuilder
    {
        $expressions = self::createStub(ExpressionBuilder::class);
        $expressions->method('eq')->willReturnCallback(function (string $column, mixed $placeholder) use ($table): string {
            self::assertIsString($placeholder);
            $this->conditions[$table][$column] = $this->bound[$placeholder] ?? null;

            return $column . ' = ' . $placeholder;
        });

        $fields  = [];
        $builder = self::createStub(QueryBuilder::class);
        $builder->method('getRestrictions')->willReturn(self::createStub(QueryRestrictionContainerInterface::class));
        $builder->method('expr')->willReturn($expressions);
        $builder->method('createNamedParameter')->willReturnCallback(function (mixed $value): string {
            $placeholder               = ':dcValue' . (count($this->bound) + 1);
            $this->bound[$placeholder] = $value;

            return $placeholder;
        });
        foreach (['selectLiteral', 'count', 'from', 'where', 'update'] as $fluent) {
            $builder->method($fluent)->willReturnSelf();
        }
        $builder->method('set')->willReturnCallback(function (string $column, mixed $value) use ($builder, &$fields): QueryBuilder {
            $fields[$column] = $value;

            return $builder;
        });
        $builder->method('getSQL')->willReturn('SELECT 1 FROM ' . $table);
        $builder->method('executeStatement')->willReturnCallback(function () use ($table, &$fields): int {
            if ($this->updateFails) {
                throw new RuntimeException('Deadlock found when trying to get lock', 1764403300);
            }
            self::assertSame('tx_nrllm_model', $table);
            $this->updates[]  = [$fields, $this->conditions['tx_nrllm_model'] ?? [], $this->conditions['tx_nrllm_provider'] ?? []];
            $this->conditions = [];

            return $this->affectedRows;
        });
        $builder->method('executeQuery')->willReturnCallback(function () use ($table): Result {
            self::assertSame('tx_nrllm_model', $table);
            $this->counts[]   = [$this->conditions['tx_nrllm_model'] ?? [], $this->conditions['tx_nrllm_provider'] ?? []];
            $this->conditions = [];
            $result           = self::createStub(Result::class);
            $result->method('fetchOne')->willReturn($this->matchingRows);

            return $result;
        });

        return $builder;
    }

    private function claudeModel(): Model
    {
        $provider = new Provider();
        $provider->_setProperty('uid', 7);
        $provider->setAdapterType('anthropic');
        $provider->setEndpointUrl('https://api.anthropic.com');

        $model = new Model();
        $model->_setProperty('uid', 42);
        $model->setName('Sonnet');
        $model->setModelId('claude-sonnet-5-5');
        $model->setProvider($provider);

        return $model;
    }
}
