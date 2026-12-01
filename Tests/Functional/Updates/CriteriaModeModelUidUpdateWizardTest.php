<?php

/*
 * Copyright (c) 2025-2026 Netresearch DTT GmbH
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Netresearch\NrLlm\Tests\Functional\Updates;

use Netresearch\NrLlm\Tests\Functional\AbstractFunctionalTestCase;
use Netresearch\NrLlm\Updates\CriteriaModeModelUidUpdateWizard;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\ReferenceIndex;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Configurations switched to criteria mode before #1505 still carry the model
 * they had in fixed mode. The wizard clears it (ADR-333).
 */
#[CoversClass(CriteriaModeModelUidUpdateWizard::class)]
final class CriteriaModeModelUidUpdateWizardTest extends AbstractFunctionalTestCase
{
    private const TABLE = 'tx_nrllm_configuration';

    #[Test]
    public function updateIsNecessaryForACriteriaModeConfigurationWithAModel(): void
    {
        $this->insert('criteria-retained', 'criteria', 7);

        self::assertTrue($this->wizard()->updateNecessary());
    }

    #[Test]
    public function updateIsNotNecessaryWhenNoCriteriaModeConfigurationHasAModel(): void
    {
        $this->insert('fixed-with-model', 'fixed', 7);
        $this->insert('criteria-clean', 'criteria', 0);

        self::assertFalse($this->wizard()->updateNecessary());
    }

    #[Test]
    public function executeUpdateClearsOnlyCriteriaModeConfigurations(): void
    {
        $this->insert('criteria-retained', 'criteria', 7);
        $this->insert('fixed-with-model', 'fixed', 8);
        $this->insert('criteria-clean', 'criteria', 0);
        // Hidden and deleted rows too, so a later restore stays consistent.
        $this->insert('criteria-deleted', 'criteria', 9, ['hidden' => 1, 'deleted' => 1]);

        $wizard = $this->wizard();
        self::assertTrue($wizard->executeUpdate());

        self::assertSame(0, $this->modelOf('criteria-retained'));
        self::assertSame(8, $this->modelOf('fixed-with-model'));
        self::assertSame(0, $this->modelOf('criteria-clean'));
        self::assertSame(0, $this->modelOf('criteria-deleted'));
        self::assertFalse($wizard->updateNecessary());
    }

    #[Test]
    public function executeUpdateIsIdempotent(): void
    {
        $this->insert('criteria-retained', 'criteria', 7);
        $this->insert('fixed-with-model', 'fixed', 8);

        $wizard = $this->wizard();
        self::assertTrue($wizard->executeUpdate());
        self::assertTrue($wizard->executeUpdate());

        self::assertSame(0, $this->modelOf('criteria-retained'));
        self::assertSame(8, $this->modelOf('fixed-with-model'));
        self::assertFalse($wizard->updateNecessary());
    }

    #[Test]
    public function executeUpdateRemovesTheReferenceIndexRowOfTheClearedRelation(): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_nrllm_model');
        $connection->insert('tx_nrllm_model', ['pid' => 0, 'identifier' => 'indexed-model', 'name' => 'Indexed', 'model_id' => 'gpt-6-sol']);

        $model = (int) $connection->lastInsertId();
        $this->insert('criteria-indexed', 'criteria', $model);
        $this->insert('fixed-indexed', 'fixed', $model);
        $criteriaUid = $this->uidOf('criteria-indexed');
        $fixedUid    = $this->uidOf('fixed-indexed');

        $referenceIndex = GeneralUtility::makeInstance(ReferenceIndex::class);
        $referenceIndex->updateRefIndexTable(self::TABLE, $criteriaUid);
        $referenceIndex->updateRefIndexTable(self::TABLE, $fixedUid);
        self::assertSame(1, $this->modelReferences($criteriaUid), 'the relation must be indexed before the update');

        self::assertTrue($this->wizard()->executeUpdate());

        self::assertSame(0, $this->modelReferences($criteriaUid));
        self::assertSame(1, $this->modelReferences($fixedUid));
    }

    private function wizard(): CriteriaModeModelUidUpdateWizard
    {
        return new CriteriaModeModelUidUpdateWizard($this->getConnectionPool(), GeneralUtility::makeInstance(ReferenceIndex::class));
    }

    private function uidOf(string $identifier): int
    {
        $queryBuilder = $this->getConnectionPool()->getQueryBuilderForTable(self::TABLE);
        $queryBuilder->getRestrictions()->removeAll();

        return (int) $queryBuilder
            ->select('uid')
            ->from(self::TABLE)
            ->where($queryBuilder->expr()->eq('identifier', $queryBuilder->createNamedParameter($identifier)))
            ->executeQuery()
            ->fetchOne();
    }

    private function modelReferences(int $uid): int
    {
        return $this->getConnectionPool()->getConnectionForTable('sys_refindex')->count('*', 'sys_refindex', [
            'tablename' => self::TABLE,
            'recuid'    => $uid,
            'field'     => 'model_uid',
            'ref_table' => 'tx_nrllm_model',
        ]);
    }

    /**
     * @param array<string, int> $extra
     */
    private function insert(string $identifier, string $mode, int $model, array $extra = []): void
    {
        $this->getConnectionPool()->getConnectionForTable(self::TABLE)->insert(self::TABLE, [
            'pid'                  => 0,
            'identifier'           => $identifier,
            'name'                 => $identifier,
            'model_selection_mode' => $mode,
            'model_uid'            => $model,
        ] + $extra);
    }

    private function modelOf(string $identifier): int
    {
        $queryBuilder = $this->getConnectionPool()->getQueryBuilderForTable(self::TABLE);
        $queryBuilder->getRestrictions()->removeAll();
        $value = $queryBuilder
            ->select('model_uid')
            ->from(self::TABLE)
            ->where($queryBuilder->expr()->eq('identifier', $queryBuilder->createNamedParameter($identifier)))
            ->executeQuery()
            ->fetchOne();

        return (int) $value;
    }
}
