<?php

/*
 * Copyright (c) 2025-2026 Netresearch DTT GmbH
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Netresearch\NrLlm\Tests\Functional\Repository;

use Netresearch\NrLlm\Domain\Enum\ModelSelectionMode;
use Netresearch\NrLlm\Domain\Model\LlmConfiguration;
use Netresearch\NrLlm\Domain\Repository\LlmConfigurationRepository;
use Netresearch\NrLlm\Tests\Functional\AbstractFunctionalTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Extbase\Persistence\Generic\PersistenceManager;

/**
 * A configuration switched to criteria mode through Extbase stores no model
 * (#1505, ADR-333): the setter drops the relation, and Extbase writes 0 for
 * the emptied relation.
 *
 * #[CoversNothing] because `Classes/Domain/Model/` is outside the coverage
 * source set, as in LlmConfigurationFallbackChainTest.
 */
#[CoversNothing]
final class LlmConfigurationSelectionModePersistenceTest extends AbstractFunctionalTestCase
{
    #[Test]
    public function switchingAPersistedConfigurationToCriteriaStoresNoModel(): void
    {
        $this->importFixture('Providers.csv');
        $this->importFixture('Models.csv');

        /** @var LlmConfigurationRepository $repository */
        $repository = $this->get(LlmConfigurationRepository::class);
        /** @var PersistenceManager $persistenceManager */
        $persistenceManager = $this->get(PersistenceManager::class);

        $connection = $this->getConnectionPool()->getConnectionForTable('tx_nrllm_configuration');
        $modelUid   = (int) $this->getConnectionPool()->getConnectionForTable('tx_nrllm_model')
            ->select(['uid'], 'tx_nrllm_model', [], [], ['uid' => 'ASC'], 1)
            ->fetchOne();
        self::assertGreaterThan(0, $modelUid);
        $connection->insert('tx_nrllm_configuration', [
            'pid'                  => 0,
            'identifier'           => 'switch-to-criteria',
            'name'                 => 'Switch to criteria',
            'model_selection_mode' => 'fixed',
            'model_uid'            => $modelUid,
            'is_active'            => 1,
        ]);
        $uid = (int) $connection->lastInsertId();

        $configuration = $repository->findByUid($uid);
        self::assertInstanceOf(LlmConfiguration::class, $configuration);
        self::assertTrue($configuration->hasLlmModel());

        $configuration->setModelSelectionMode(ModelSelectionMode::CRITERIA->value);
        $repository->update($configuration);
        $persistenceManager->persistAll();

        $row = $connection->select(['model_selection_mode', 'model_uid'], 'tx_nrllm_configuration', ['uid' => $uid])->fetchAssociative();
        self::assertIsArray($row);
        self::assertSame('criteria', $row['model_selection_mode']);
        self::assertSame(0, (int) $row['model_uid']);
    }
}
