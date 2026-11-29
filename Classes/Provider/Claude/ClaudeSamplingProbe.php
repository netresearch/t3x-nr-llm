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
use TYPO3\CMS\Core\Database\ConnectionPool;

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

        $providerUid = $model->getProvider()?->getUid() ?? 0;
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
                $this->connectionPool->getConnectionForTable(self::TABLE)->update(
                    self::TABLE,
                    [
                        'sampling_measured'    => $outcome === SamplingProbeOutcome::Accepted ? 'yes' : 'no',
                        'sampling_api_version' => $adapter->sentApiVersion(),
                        'sampling_measured_at' => $this->clock->now()->getTimestamp(),
                    ],
                    // Only while the record still names what was measured: a save
                    // of another identity that overlapped this probe wins (ADR-330).
                    ['uid' => $uid, 'model_id' => $model->getModelId(), 'provider_uid' => $providerUid],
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
        }

        $this->logger->info('Claude sampling probe finished', [
            'model_uid' => $uid,
            'model'     => $model->getModelId(),
            'outcome'   => $outcome->value,
        ]);

        return $this->remember($providerUid, $outcome);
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
