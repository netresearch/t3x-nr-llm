<?php

/*
 * Copyright (c) 2025-2026 Netresearch DTT GmbH
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Netresearch\NrLlm\Tests\Functional\Repository;

use Netresearch\NrLlm\Domain\Model\Model;
use Netresearch\NrLlm\Domain\Repository\ModelRepository;
use Netresearch\NrLlm\Tests\Functional\AbstractFunctionalTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;

/**
 * The sampling columns (ADR-330) through the real schema and Extbase: their
 * defaults on a record written before they existed (spec 066 R9), and the
 * stored measurement as the entity reads it (R4).
 */
#[CoversNothing] // Domain/Model excluded from coverage in phpunit.xml
final class ModelSamplingMeasurementPersistenceTest extends AbstractFunctionalTestCase
{
    private ModelRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();

        $this->importFixture('Providers.csv');
        $this->importFixture('Models.csv');

        $repository = $this->get(ModelRepository::class);
        self::assertInstanceOf(ModelRepository::class, $repository);
        $this->repository = $repository;
    }

    /**
     * The fixture predates the columns, so every value read here is the
     * schema default: "not measured", which leaves the decision to the table.
     */
    #[Test]
    public function aRecordWrittenWithoutTheColumnsIsUnmeasured(): void
    {
        $row = $this->getConnectionPool()->getConnectionForTable('tx_nrllm_model')
            ->select(['*'], 'tx_nrllm_model', ['uid' => 1])->fetchAssociative();
        self::assertIsArray($row);
        self::assertSame('', $row['sampling_measured']);
        self::assertSame('', $row['sampling_api_version']);
        self::assertSame(0, (int) $row['sampling_measured_at']);

        $model = $this->repository->findByUid(1);
        self::assertInstanceOf(Model::class, $model);
        self::assertNull($model->getSamplingMeasuredFlag());
        self::assertSame('', $model->getSamplingApiVersion());
        self::assertNull($model->getSamplingMeasuredDate());
    }

    #[Test]
    public function theEntityReadsAStoredMeasurement(): void
    {
        $this->getConnectionPool()->getConnectionForTable('tx_nrllm_model')->update(
            'tx_nrllm_model',
            ['sampling_measured' => 'no', 'sampling_api_version' => '2023-06-01', 'sampling_measured_at' => 1764403200],
            ['uid' => 1],
        );

        $model = $this->repository->findByUid(1);
        self::assertInstanceOf(Model::class, $model);
        self::assertFalse($model->getSamplingMeasuredFlag());
        self::assertSame('2023-06-01', $model->getSamplingApiVersion());
        self::assertSame(1764403200, $model->getSamplingMeasuredDate()?->getTimestamp());
    }
}
