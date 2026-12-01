<?php

/*
 * Copyright (c) 2025-2026 Netresearch DTT GmbH
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Netresearch\NrLlm\Provider\Claude;

use Netresearch\NrLlm\Domain\Model\Model;
use Netresearch\NrLlm\Provider\ClaudeProvider;
use Netresearch\NrLlm\Provider\ProviderAdapterRegistryInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Throwable;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;

/**
 * Measures whether a Claude model record accepts `temperature` and stores
 * the answer on the record (ADR-330).
 *
 * The probe never fails its caller: every error becomes an outcome that
 * stores nothing, so a save that triggered it stays committed.
 *
 * After an answer about the provider rather than the model (an
 * authentication error, a rate limit, a timeout) the probe sends nothing to
 * that provider for {@see self::PROVIDER_COOLDOWN_SECONDS}. A batch of saves
 * of one provider's models (the setup wizard, a copy or an import of many
 * records) then waits for one timeout at most. The service is shared, so the
 * pause holds for every caller in the same process.
 *
 * @internal not part of the @api surface; may change without notice (ADR-127)
 */
final class ClaudeSamplingProbe
{
    /** The longest a probe may delay the save that triggered it (ADR-330). */
    public const TIMEOUT_SECONDS = 10;

    /** How long a provider that did not answer is left alone (ADR-330). */
    public const PROVIDER_COOLDOWN_SECONDS = 60;

    private const TABLE = 'tx_nrllm_model';

    private const PROVIDER_TABLE = 'tx_nrllm_provider';

    /** @var array<int, int> provider uid => when it last did not answer */
    private array $providerFailedAt = [];

    public function __construct(
        private readonly ProviderAdapterRegistryInterface $adapterRegistry,
        private readonly ConnectionPool $connectionPool,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * Probe `$model` and store a measurement on its record.
     *
     * Returns null when the record is no persisted Claude model with a model
     * id, so nothing was sent, and when the measurement could not be stored. `$evenWhilePaused` sends even to a provider
     * that did not answer within the cooldown: an operator who asks for a
     * test gets one.
     */
    public function measure(Model $model, bool $evenWhilePaused = false): ?SamplingProbeOutcome
    {
        $uid = $model->getUid();
        if ($uid === null || $model->getModelId() === '' || !ClaudeSamplingResolver::appliesTo($model)) {
            return null;
        }

        $provider    = $model->getProvider();
        $providerUid = $provider?->getUid() ?? 0;
        if (!$evenWhilePaused && $this->isPaused($providerUid)) {
            $this->logger->info('Claude sampling probe skipped: the provider did not answer a moment ago', [
                'model_uid'    => $uid,
                'provider_uid' => $providerUid,
            ]);

            return SamplingProbeOutcome::Paused;
        }

        try {
            $adapter = $this->adapterRegistry->createAdapterFromModel($model, false);
        } catch (Throwable $e) {
            $this->logger->warning('Claude sampling probe: no adapter for the model record', [
                'model_uid' => $uid,
                'exception' => $e,
            ]);

            return $this->remember($providerUid, SamplingProbeOutcome::ProviderFailed);
        }

        if (!$adapter instanceof ClaudeProvider) {
            return null;
        }

        $outcome = $adapter->probeSamplingSupport($model->getModelId(), self::TIMEOUT_SECONDS);

        if ($outcome->isMeasurement()) {
            try {
                $stored = $this->store(
                    $uid,
                    $model->getModelId(),
                    $providerUid,
                    // What the adapter was built from, so what the probe asked.
                    $provider?->getEndpointUrl() ?? '',
                    $provider?->getAdapterType() ?? '',
                    [
                        'sampling_measured'    => $outcome === SamplingProbeOutcome::Accepted ? 'yes' : 'no',
                        'sampling_api_version' => $adapter->sentApiVersion(),
                        'sampling_measured_at' => $this->clock->now()->getTimestamp(),
                    ],
                );
            } catch (Throwable $e) {
                // The save is committed; a measurement that cannot be stored
                // is reported as none, and the provider is not paused for it.
                $this->logger->error('Claude sampling probe: the measurement could not be stored', [
                    'model_uid' => $uid,
                    'exception' => $e,
                ]);

                return null;
            }

            if (!$stored) {
                // A save of another identity or endpoint overlapped the probe:
                // the record does not hold this answer, so none is reported,
                // and the provider, which did answer, is not paused.
                $this->logger->info('Claude sampling probe: the record changed while it was measured; nothing stored', [
                    'model_uid' => $uid,
                ]);

                return null;
            }
        }

        $this->logger->info('Claude sampling probe finished', [
            'model_uid' => $uid,
            'model'     => $model->getModelId(),
            'outcome'   => $outcome->value,
        ]);

        return $this->remember($providerUid, $outcome);
    }

    /**
     * Writes the measurement only while the record still names the model id
     * and provider measured, and that provider still has the endpoint URL and
     * adapter type the probe used: a save of another identity, or of another
     * endpoint, that overlapped this probe wins (ADR-330 section 5). One
     * statement, so nothing can change between the check and the write.
     *
     * Returns whether the record now holds the measurement. MySQL and MariaDB
     * count changed rows, so a write of the values already stored reports
     * none; a count under the same conditions and the written values decides.
     *
     * @param array{sampling_measured: string, sampling_api_version: string, sampling_measured_at: int} $fields
     */
    private function store(int $uid, string $modelId, int $providerUid, string $endpointUrl, string $adapterType, array $fields): bool
    {
        $update = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        $update->update(self::TABLE)
            ->set('sampling_measured', $fields['sampling_measured'])
            ->set('sampling_api_version', $fields['sampling_api_version'])
            ->set('sampling_measured_at', $fields['sampling_measured_at'], true, Connection::PARAM_INT)
            ->where(...$this->measuredConditions($update, $uid, $modelId, $providerUid, $endpointUrl, $adapterType));
        if ($update->executeStatement() > 0) {
            return true;
        }

        $count = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        $count->getRestrictions()->removeAll();

        $matching = $count->count('uid')
            ->from(self::TABLE)
            ->where(
                ...$this->measuredConditions($count, $uid, $modelId, $providerUid, $endpointUrl, $adapterType),
                ...[
                    $count->expr()->eq('sampling_measured', $count->createNamedParameter($fields['sampling_measured'])),
                    $count->expr()->eq('sampling_api_version', $count->createNamedParameter($fields['sampling_api_version'])),
                    $count->expr()->eq('sampling_measured_at', $count->createNamedParameter($fields['sampling_measured_at'], Connection::PARAM_INT)),
                ],
            )
            ->executeQuery()
            ->fetchOne();

        return is_numeric($matching) && (int) $matching > 0;
    }

    /**
     * The record still names the measured model id and provider, and that
     * provider still has the endpoint URL and adapter type the probe used.
     *
     * @return list<string>
     */
    private function measuredConditions(QueryBuilder $query, int $uid, string $modelId, int $providerUid, string $endpointUrl, string $adapterType): array
    {
        $provider = $this->connectionPool->getQueryBuilderForTable(self::PROVIDER_TABLE);
        $provider->getRestrictions()->removeAll();
        $provider->selectLiteral('1')
            ->from(self::PROVIDER_TABLE)
            ->where(
                $provider->expr()->eq('uid', $query->createNamedParameter($providerUid, Connection::PARAM_INT)),
                $provider->expr()->eq('endpoint_url', $query->createNamedParameter($endpointUrl)),
                $provider->expr()->eq('adapter_type', $query->createNamedParameter($adapterType)),
            );

        return [
            $query->expr()->eq('uid', $query->createNamedParameter($uid, Connection::PARAM_INT)),
            $query->expr()->eq('model_id', $query->createNamedParameter($modelId)),
            $query->expr()->eq('provider_uid', $query->createNamedParameter($providerUid, Connection::PARAM_INT)),
            'EXISTS (' . $provider->getSQL() . ')',
        ];
    }

    private function isPaused(int $providerUid): bool
    {
        $failedAt = $this->providerFailedAt[$providerUid] ?? null;

        return $failedAt !== null
            && $this->clock->now()->getTimestamp() - $failedAt < self::PROVIDER_COOLDOWN_SECONDS;
    }

    private function remember(int $providerUid, SamplingProbeOutcome $outcome): SamplingProbeOutcome
    {
        if ($outcome === SamplingProbeOutcome::ProviderFailed) {
            $this->providerFailedAt[$providerUid] = $this->clock->now()->getTimestamp();
        } else {
            unset($this->providerFailedAt[$providerUid]);
        }

        return $outcome;
    }
}
