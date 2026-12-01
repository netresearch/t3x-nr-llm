<?php

/*
 * Copyright (c) 2025-2026 Netresearch DTT GmbH
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Netresearch\NrLlm\Tests\Unit\Controller\Backend;

use Netresearch\NrLlm\Controller\Backend\SetupWizardController;
use Netresearch\NrLlm\Domain\Model\Model;
use Netresearch\NrLlm\Domain\Model\Provider;
use Netresearch\NrLlm\Provider\Claude\ClaudeSamplingProbe;
use Netresearch\NrLlm\Provider\Contract\ProviderInterface;
use Netresearch\NrLlm\Provider\ProviderAdapterRegistryInterface;
use Netresearch\NrLlm\Tests\Unit\AbstractUnitTestCase;
use Netresearch\NrLlm\Tests\Unit\Provider\Claude\ScriptedClaudeProviderTrait;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use ReflectionClass;
use Symfony\Component\Clock\MockClock;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;

/**
 * The wizard saves several models of one provider in one request; an
 * unreachable provider may delay it by one probe timeout at most (ADR-330
 * section 6, spec 066 R7).
 */
// Backend controllers are outside the unit suite's coverage source; their
// coverage comes from the functional suite (codecov.yml).
#[CoversNothing]
final class SetupWizardSamplingProbeTest extends AbstractUnitTestCase
{
    use ScriptedClaudeProviderTrait;

    #[Test]
    public function theBatchStopsAfterTheFirstProviderFailure(): void
    {
        $adapter = $this->scriptedClaudeProvider([
            $this->anthropicError(401, 'authentication_error', 'invalid x-api-key'),
        ]);

        $this->probeSampling($adapter, [
            'claude-sonnet-5-5' => $this->claudeModel(1, 'claude-sonnet-5-5'),
            'claude-haiku-5-5'  => $this->claudeModel(2, 'claude-haiku-5-5'),
        ]);

        self::assertSame(1, $this->httpSends);
    }

    /**
     * An answer about one model says nothing about the next, so the batch
     * goes on.
     */
    #[Test]
    public function theBatchGoesOnAfterAnAnswerAboutTheModel(): void
    {
        $adapter = $this->scriptedClaudeProvider([
            $this->anthropicError(404, 'not_found_error', 'model: claude-sonnet-5-5'),
            $this->messageResponse(),
        ]);

        $this->probeSampling($adapter, [
            'claude-sonnet-5-5' => $this->claudeModel(1, 'claude-sonnet-5-5'),
            'claude-haiku-5-5'  => $this->claudeModel(2, 'claude-haiku-5-5'),
        ]);

        self::assertCount(2, $this->sentPayloads);
        self::assertSame('claude-haiku-5-5', $this->sentPayloads[1]['model']);
    }

    /**
     * @param array<string, Model> $models
     */
    private function probeSampling(ProviderInterface $adapter, array $models): void
    {
        $controller = (new ReflectionClass(SetupWizardController::class))->newInstanceWithoutConstructor();
        $this->setPrivateProperty($controller, 'samplingProbe', $this->samplingProbe($adapter));
        $this->setPrivateProperty($controller, 'logger', new NullLogger());

        (new ReflectionClass($controller))->getMethod('probeSampling')->invoke($controller, $models);
    }

    private function samplingProbe(ProviderInterface $adapter): ClaudeSamplingProbe
    {
        $registry = self::createStub(ProviderAdapterRegistryInterface::class);
        $registry->method('createAdapterFromModel')->willReturn($adapter);

        $pool  = self::createStub(ConnectionPool::class);
        $write = self::createStub(QueryBuilder::class);
        $write->method('executeStatement')->willReturn(1);
        $pool->method('getQueryBuilderForTable')->willReturn($write);

        return new ClaudeSamplingProbe($registry, $pool, new MockClock('2026-11-29 12:00:00'), new NullLogger());
    }

    private function claudeModel(int $uid, string $modelId): Model
    {
        $provider = new Provider();
        $provider->setAdapterType('anthropic');

        $model = new Model();
        $model->_setProperty('uid', $uid);
        $model->setName($modelId);
        $model->setModelId($modelId);
        $model->setProvider($provider);

        return $model;
    }

    private function setPrivateProperty(object $object, string $property, mixed $value): void
    {
        (new ReflectionClass($object))->getProperty($property)->setValue($object, $value);
    }
}
