<?php

/*
 * Copyright (c) 2025-2026 Netresearch DTT GmbH
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Netresearch\NrLlm\Updates;

use Netresearch\NrLlm\Domain\Enum\ModelSelectionMode;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\Database\ReferenceIndex;
use TYPO3\CMS\Install\Attribute\UpgradeWizard;
use TYPO3\CMS\Install\Updates\DatabaseUpdatedPrerequisite;
use TYPO3\CMS\Install\Updates\UpgradeWizardInterface;

/**
 * Clears the model relation that configurations switched to criteria mode
 * kept from fixed mode (ADR-333, #1505).
 *
 * Until {@see \Netresearch\NrLlm\Hook\CriteriaModeModelClearHook}, the backend
 * form only hid the model field in criteria mode, so the relation stayed stored
 * and was read as the configuration's model. A criteria-mode configuration
 * selects its model per call and needs none. Fixed-mode records are left as
 * they are. The bulk update bypasses DataHandler, so each cleared record is
 * indexed again and the reference index drops the old relation.
 *
 * @internal not part of the @api surface; may change without notice (ADR-127)
 */
#[UpgradeWizard('nrLlm_clearCriteriaModeModelUid')]
final readonly class CriteriaModeModelUidUpdateWizard implements UpgradeWizardInterface
{
    private const TABLE = 'tx_nrllm_configuration';

    public function __construct(
        private ConnectionPool $connectionPool,
        private ReferenceIndex $referenceIndex,
    ) {}

    public function getTitle(): string
    {
        return 'Clear the model of LLM configurations in criteria mode';
    }

    public function getDescription(): string
    {
        return 'An LLM configuration switched from fixed to criteria model selection kept the model it had in '
            . 'fixed mode, and usage cost, telemetry and estimates were recorded under that model instead of the '
            . 'one the criteria selected. This wizard sets model_uid to 0 on every configuration in criteria mode. '
            . 'Configurations in fixed mode keep their model. Saving a configuration in criteria mode now clears '
            . 'the model as well.';
    }

    public function executeUpdate(): bool
    {
        $queryBuilder = $this->queryBuilder();
        $uids         = $queryBuilder
            ->select('uid')
            ->from(self::TABLE)
            ->where(...$this->retainedModel($queryBuilder))
            ->executeQuery()
            ->fetchFirstColumn();

        $queryBuilder = $this->queryBuilder();
        $queryBuilder
            ->update(self::TABLE)
            ->set('model_uid', 0, true, Connection::PARAM_INT)
            ->where(...$this->retainedModel($queryBuilder))
            ->executeStatement();

        // The bulk update bypasses DataHandler, so the reference index still
        // lists the cleared relation until each record is indexed again.
        foreach ($uids as $uid) {
            if (is_numeric($uid)) {
                $this->referenceIndex->updateRefIndexTable(self::TABLE, (int) $uid);
            }
        }

        return true;
    }

    public function updateNecessary(): bool
    {
        $queryBuilder = $this->queryBuilder();
        $count        = $queryBuilder
            ->count('uid')
            ->from(self::TABLE)
            ->where(...$this->retainedModel($queryBuilder))
            ->executeQuery()
            ->fetchOne();

        return is_numeric($count) && (int) $count > 0;
    }

    /**
     * @return array<int, class-string>
     */
    public function getPrerequisites(): array
    {
        return [
            DatabaseUpdatedPrerequisite::class,
        ];
    }

    private function queryBuilder(): QueryBuilder
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        // Include hidden and deleted rows so a later restore stays consistent.
        $queryBuilder->getRestrictions()->removeAll();

        return $queryBuilder;
    }

    /**
     * @return list<string>
     */
    private function retainedModel(QueryBuilder $queryBuilder): array
    {
        return [
            $queryBuilder->expr()->eq(
                'model_selection_mode',
                $queryBuilder->createNamedParameter(ModelSelectionMode::CRITERIA->value),
            ),
            $queryBuilder->expr()->gt(
                'model_uid',
                $queryBuilder->createNamedParameter(0, Connection::PARAM_INT),
            ),
        ];
    }
}
