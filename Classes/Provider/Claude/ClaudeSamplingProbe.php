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
 * @internal not part of the @api surface; may change without notice (ADR-127)
 */
final readonly class ClaudeSamplingProbe
{
    /** The longest a probe may delay the save that triggered it (ADR-330). */
    public const TIMEOUT_SECONDS = 10;

    private const TABLE = 'tx_nrllm_model';

    public function __construct(
        private ProviderAdapterRegistryInterface $adapterRegistry,
        private ConnectionPool $connectionPool,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {}

    /**
     * Probe `$model` and store a measurement on its record.
     *
     * Returns null when the record is no persisted Claude model with a model
     * id, so nothing was sent.
     */
    public function measure(Model $model): ?SamplingProbeOutcome
    {
        $uid = $model->getUid();
        if ($uid === null || $model->getModelId() === '' || !ClaudeSamplingResolver::appliesTo($model)) {
            return null;
        }

        try {
            $adapter = $this->adapterRegistry->createAdapterFromModel($model, false);
        } catch (Throwable $e) {
            $this->logger->warning('Claude sampling probe: no adapter for the model record', [
                'model_uid' => $uid,
                'exception' => $e,
            ]);

            return SamplingProbeOutcome::ProviderFailed;
        }

        if (!$adapter instanceof ClaudeProvider) {
            return null;
        }

        $outcome = $adapter->probeSamplingSupport($model->getModelId(), self::TIMEOUT_SECONDS);

        if ($outcome->isMeasurement()) {
            $this->connectionPool->getConnectionForTable(self::TABLE)->update(
                self::TABLE,
                [
                    'sampling_measured'    => $outcome === SamplingProbeOutcome::Accepted ? 'yes' : 'no',
                    'sampling_api_version' => ClaudeProvider::API_VERSION,
                    'sampling_measured_at' => $this->clock->now()->getTimestamp(),
                ],
                ['uid' => $uid],
            );
        }

        $this->logger->info('Claude sampling probe finished', [
            'model_uid' => $uid,
            'model'     => $model->getModelId(),
            'outcome'   => $outcome->value,
        ]);

        return $outcome;
    }
}
