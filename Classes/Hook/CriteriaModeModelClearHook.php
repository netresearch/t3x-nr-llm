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
 * The mode that counts is the one the record has after the save: the incoming
 * value, else the stored one, else the TCA default. The form never submits
 * ``model_uid`` in criteria mode, so the hook writes the 0 itself. It runs
 * before DataHandler writes, so the reference index and the history record the
 * cleared relation like any other change.
 *
 * @internal not part of the @api surface; may change without notice (ADR-127)
 */
final class CriteriaModeModelClearHook
{
    private const TABLE = 'tx_nrllm_configuration';

    /**
     * @param array<string, mixed> $fieldArray incoming field values (mutated in place)
     * @param int|string           $id         record uid, or a "NEW..." placeholder for new records
     */
    public function processDatamap_preProcessFieldArray(
        array &$fieldArray,
        string $table,
        int|string $id,
    ): void {
        if ($table !== self::TABLE) {
            return;
        }

        if ($this->resolveMode($fieldArray, $id) !== ModelSelectionMode::CRITERIA->value) {
            return;
        }

        $fieldArray['model_uid'] = 0;
    }

    /**
     * @param array<string, mixed> $fieldArray
     */
    private function resolveMode(array $fieldArray, int|string $id): string
    {
        if (isset($fieldArray['model_selection_mode']) && is_string($fieldArray['model_selection_mode'])) {
            return $fieldArray['model_selection_mode'];
        }

        if (MathUtility::canBeInterpretedAsInteger($id)) {
            $record = BackendUtility::getRecord(self::TABLE, (int) $id, 'model_selection_mode');
            $stored = is_array($record) ? ($record['model_selection_mode'] ?? null) : null;
            if (is_string($stored)) {
                return $stored;
            }
        }

        return ModelSelectionMode::FIXED->value;
    }
}
