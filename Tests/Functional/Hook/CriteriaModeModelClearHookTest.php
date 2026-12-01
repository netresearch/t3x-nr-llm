<?php

/*
 * Copyright (c) 2025-2026 Netresearch DTT GmbH
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Netresearch\NrLlm\Tests\Functional\Hook;

use Netresearch\NrLlm\Hook\CriteriaModeModelClearHook;
use Netresearch\NrLlm\Tests\Functional\AbstractFunctionalTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * A configuration in criteria mode selects its model per call, so a saved
 * criteria-mode record keeps no model relation (#1505, ADR-333). The backend
 * form only hides the model field in criteria mode, so the relation a record
 * had in fixed mode would otherwise stay stored and be read as its model.
 */
#[CoversClass(CriteriaModeModelClearHook::class)]
final class CriteriaModeModelClearHookTest extends AbstractFunctionalTestCase
{
    private const TABLE = 'tx_nrllm_configuration';

    protected function setUp(): void
    {
        parent::setUp();
        $this->importFixture('BeUsers.csv');
        $this->setUpBackendUser(1);
    }

    #[Test]
    public function creatingACriteriaModeConfigurationStoresNoModel(): void
    {
        $model = $this->model();

        $uid = $this->create([
            'model_selection_mode' => 'criteria',
            'model_uid'            => $model,
        ]);

        self::assertSame('criteria', $this->row($uid)['model_selection_mode']);
        self::assertSame(0, (int) $this->row($uid)['model_uid']);
    }

    #[Test]
    public function savingAFixedModeConfigurationKeepsItsModel(): void
    {
        $model = $this->model();
        $uid   = $this->stored('fixed', $model);

        $this->save($uid, ['name' => 'Renamed', 'model_selection_mode' => 'fixed', 'model_uid' => $model]);

        $row = $this->row($uid);
        self::assertSame('Renamed', $row['name']);
        self::assertSame($model, (int) $row['model_uid']);
    }

    #[Test]
    public function switchingFromFixedToCriteriaClearsTheModel(): void
    {
        $uid = $this->stored('fixed', $this->model());

        // The form does not submit model_uid in criteria mode: the field is
        // hidden by its displayCond.
        $this->save($uid, ['model_selection_mode' => 'criteria']);

        $row = $this->row($uid);
        self::assertSame('criteria', $row['model_selection_mode']);
        self::assertSame(0, (int) $row['model_uid']);
    }

    #[Test]
    public function savingAStoredCriteriaModeConfigurationClearsARetainedModel(): void
    {
        // A record switched before this fix still carries its fixed-mode model.
        $uid = $this->stored('criteria', $this->model());

        $this->save($uid, ['name' => 'Renamed']);

        $row = $this->row($uid);
        self::assertSame('Renamed', $row['name']);
        self::assertSame(0, (int) $row['model_uid']);
    }

    #[Test]
    public function switchingFromCriteriaToFixedKeepsTheNewModel(): void
    {
        $uid   = $this->stored('criteria', 0);
        $model = $this->model();

        $this->save($uid, ['model_selection_mode' => 'fixed', 'model_uid' => $model]);

        $row = $this->row($uid);
        self::assertSame('fixed', $row['model_selection_mode']);
        self::assertSame($model, (int) $row['model_uid']);
    }

    /**
     * A TCAdefaults line in user TSconfig makes criteria the mode of a new
     * record. The form then sends no mode, and DataHandler applies the default
     * only after the incoming fields were handed to the hooks.
     */
    #[Test]
    public function aNewRecordInCriteriaModeByUserTsconfigDefaultStoresNoModel(): void
    {
        GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('be_users')->insert('be_users', [
            'uid'      => 3,
            'pid'      => 0,
            'username' => 'criteria-default',
            'password' => 'x',
            'admin'    => 1,
            'TSconfig' => 'TCAdefaults.tx_nrllm_configuration.model_selection_mode = criteria',
        ]);
        $this->setUpBackendUser(3);
        $model = $this->model();

        $uid = $this->create(['model_uid' => $model]);

        $row = $this->row($uid);
        self::assertSame('criteria', $row['model_selection_mode'], 'the TSconfig default must have applied');
        self::assertSame(0, (int) $row['model_uid']);
    }

    private function model(): int
    {
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_nrllm_model');
        $connection->insert('tx_nrllm_model', [
            'pid'        => 0,
            'identifier' => 'model-' . bin2hex(random_bytes(4)),
            'name'       => 'Model',
            'model_id'   => 'gpt-6-sol',
        ]);

        return (int) $connection->lastInsertId();
    }

    private function stored(string $mode, int $model): int
    {
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable(self::TABLE);
        $connection->insert(self::TABLE, [
            'pid'                  => 0,
            'identifier'           => 'configuration-' . bin2hex(random_bytes(4)),
            'name'                 => 'Configuration',
            'model_selection_mode' => $mode,
            'model_uid'            => $model,
        ]);

        return (int) $connection->lastInsertId();
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function create(array $fields): int
    {
        $dataHandler          = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->BE_USER = $GLOBALS['BE_USER'];
        $dataHandler->start(
            [self::TABLE => ['NEW1' => ['pid' => 0, 'identifier' => 'configuration-new', 'name' => 'New'] + $fields]],
            [],
        );
        $dataHandler->process_datamap();

        self::assertSame([], $dataHandler->errorLog);
        $uid = $dataHandler->substNEWwithIDs['NEW1'] ?? null;
        self::assertNotNull($uid, 'DataHandler must have created the configuration record');

        return (int) $uid;
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function save(int $uid, array $fields): void
    {
        $dataHandler          = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->BE_USER = $GLOBALS['BE_USER'];
        $dataHandler->start([self::TABLE => [$uid => $fields]], []);
        $dataHandler->process_datamap();

        self::assertSame([], $dataHandler->errorLog);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(int $uid): array
    {
        $row = GeneralUtility::makeInstance(ConnectionPool::class)
            ->getConnectionForTable(self::TABLE)
            ->select(['*'], self::TABLE, ['uid' => $uid])
            ->fetchAssociative();
        self::assertIsArray($row);

        return $row;
    }
}
