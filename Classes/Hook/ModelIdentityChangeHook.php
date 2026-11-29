<?php

/*
 * Copyright (c) 2025-2026 Netresearch DTT GmbH
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Netresearch\NrLlm\Hook;

use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\MathUtility;

/**
 * Forgets what was measured or discovered for a model record when the record
 * stops naming the model it was measured for.
 *
 * The discovered reasoning profile (ADR-275) and the sampling measurement
 * (ADR-330) describe one model id on one provider. An edit that changes either
 * would otherwise hand the old answer to the new model, and the adapter would
 * strip or send sampling parameters, send an effort scale or raise the output
 * floor for a model nobody measured. The operator fields stay: they are the
 * operator's statement about the record, not a measurement.
 *
 * A provider save that changes the endpoint URL or the adapter type forgets
 * the sampling measurement of every model of that provider (ADR-330): a "yes"
 * measured on the old endpoint would outrank a table that says "no".
 *
 * DataHandler passes only the fields that actually changed to this hook, so
 * a save that leaves the id and the provider as they were clears nothing.
 *
 * @internal not part of the @api surface; may change without notice (ADR-127)
 */
final readonly class ModelIdentityChangeHook
{
    private const TABLE = 'tx_nrllm_model';

    private const PROVIDER_TABLE = 'tx_nrllm_provider';

    private const SAMPLING_CLEARED = [
        'sampling_measured'    => '',
        'sampling_api_version' => '',
        'sampling_measured_at' => 0,
    ];

    public function __construct(private ConnectionPool $connectionPool) {}

    /**
     * @param array<string, mixed> $fieldArray the changed fields only
     */
    public function processDatamap_afterDatabaseOperations(
        string $status,
        string $table,
        string|int $id,
        array $fieldArray,
    ): void {
        if ($status !== 'update' || !MathUtility::canBeInterpretedAsInteger($id)) {
            return;
        }

        if ($table === self::TABLE
            && (array_key_exists('model_id', $fieldArray) || array_key_exists('provider_uid', $fieldArray))) {
            $this->connectionPool
                ->getConnectionForTable(self::TABLE)
                ->update(
                    self::TABLE,
                    [
                        'reasoning_discovered'         => '',
                        'reasoning_efforts_discovered' => '',
                        'reasoning_source'             => '',
                        'reasoning_confirmed_at'       => 0,
                        ...self::SAMPLING_CLEARED,
                    ],
                    ['uid' => (int) $id],
                );

            return;
        }

        if ($table === self::PROVIDER_TABLE
            && (array_key_exists('endpoint_url', $fieldArray) || array_key_exists('adapter_type', $fieldArray))) {
            $this->connectionPool
                ->getConnectionForTable(self::TABLE)
                ->update(self::TABLE, self::SAMPLING_CLEARED, ['provider_uid' => (int) $id]);
        }
    }
}
