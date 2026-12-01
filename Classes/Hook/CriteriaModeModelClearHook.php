<?php

/*
 * Copyright (c) 2025-2026 Netresearch DTT GmbH
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Netresearch\NrLlm\Hook;

use Netresearch\NrLlm\Domain\Enum\ModelSelectionMode;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Utility\MathUtility;

/**
 * Stores no model relation on a configuration saved in criteria mode
 * (ADR-333, #1505).
 *
 * A criteria-mode configuration selects its model per call (ADR-066). The
 * backend form only hides the model field in that mode, so the relation a
 * record had in fixed mode stayed stored, and every reader of
 * ``getLlmModel()`` took it for the configuration's model: usage cost,
 * telemetry and estimates named a model the criteria did not select.
 *
 * The hook runs on ``processDatamap_postProcessFieldArray``: by then a new
 * record carries its defaults, a ``TCAdefaults`` line in TSconfig included,
 * which DataHandler applies only after the incoming fields passed the earlier
 * hooks. The mode and the model that count are the ones the record has after
 * the save: the values being written, else the stored ones. It still runs
 * before DataHandler writes, so the reference index and the history record the
 * cleared relation like any other change.
 *
 * @internal not part of the @api surface; may change without notice (ADR-127)
 */
final class CriteriaModeModelClearHook
{
    private const TABLE = 'tx_nrllm_configuration';

    /**
     * @param array<string, mixed> $fieldArray the values being written (mutated in place): all
     *                                         fields of a new record, the changed ones of an update
     * @param int|string           $id         record uid, or a "NEW..." placeholder for new records
     */
    public function processDatamap_postProcessFieldArray(
        string $status,
        string $table,
        int|string $id,
        array &$fieldArray,
    ): void {
        if ($table !== self::TABLE) {
            return;
        }

        $stored = $status === 'update' && MathUtility::canBeInterpretedAsInteger($id)
            ? BackendUtility::getRecord(self::TABLE, (int) $id, 'model_selection_mode,model_uid')
            : null;

        $mode  = $fieldArray['model_selection_mode'] ?? $stored['model_selection_mode'] ?? null;
        $model = $fieldArray['model_uid'] ?? $stored['model_uid'] ?? 0;
        if ($mode !== ModelSelectionMode::CRITERIA->value || !is_numeric($model) || (int) $model === 0) {
            return;
        }

        $fieldArray['model_uid'] = 0;
    }
}
