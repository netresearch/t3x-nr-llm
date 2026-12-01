<?php

/*
 * Copyright (c) 2025-2026 Netresearch DTT GmbH
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Netresearch\NrLlm\Tests\Unit\Controller\Backend;

use Netresearch\NrLlm\Controller\Backend\ModelTestController;
use Netresearch\NrLlm\Domain\Model\Model;
use Netresearch\NrLlm\Domain\Model\Provider;
use Netresearch\NrLlm\Domain\Repository\ModelRepository;
use Netresearch\NrLlm\Provider\Claude\ClaudeSamplingProbe;
use Netresearch\NrLlm\Provider\Claude\SamplingProbeOutcome;
use Netresearch\NrLlm\Provider\Contract\ProviderInterface;
use Netresearch\NrLlm\Provider\Exception\ProviderConfigurationException;
use Netresearch\NrLlm\Provider\ProviderAdapterRegistryInterface;
use Netresearch\NrLlm\Service\Model\SamplingProbeMessage;
use Netresearch\NrLlm\Service\TestPromptResolverInterface;
use Netresearch\NrLlm\Tests\Unit\AbstractUnitTestCase;
use Netresearch\NrLlm\Tests\Unit\Provider\Claude\ScriptedClaudeProviderTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use ReflectionClass;
use Symfony\Component\Clock\MockClock;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\Http\ServerRequest;

/**
 * "Test model" measures a Claude record's sampling parameters again after
 * its chat request (ADR-330 section 1, spec 066 R1).
 */
// Backend controllers are outside the unit suite's coverage source; their
// coverage comes from the functional suite (codecov.yml).
#[CoversClass(SamplingProbeMessage::class)]
final class ModelTestControllerSamplingProbeTest extends AbstractUnitTestCase
{
    use ScriptedClaudeProviderTrait;

    private mixed $previousBeUser;

    private int $adapterCreations = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->previousBeUser = $GLOBALS['BE_USER'] ?? null;
        $backendUser          = new BackendUserAuthentication();
        $backendUser->user    = ['uid' => 1, 'admin' => 1];
        $GLOBALS['BE_USER']   = $backendUser;
    }

    protected function tearDown(): void
    {
        if ($this->previousBeUser === null) {
            unset($GLOBALS['BE_USER']);
        } else {
            $GLOBALS['BE_USER'] = $this->previousBeUser;
        }

        parent::tearDown();
    }

    #[Test]
    public function aSuccessfulChatTestIsFollowedByTheProbe(): void
    {
        $adapter = $this->scriptedClaudeProvider([$this->messageResponse(), $this->messageResponse()]);

        $message = $this->testModel($adapter, $this->claudeModel(1, 'claude-sonnet-5-5'));

        self::assertCount(2, $this->sentPayloads);
        self::assertSame(0.5, $this->sentPayloads[1]['temperature'] ?? null);
        self::assertStringEndsWith('Model "claude-sonnet-5-5" accepts temperature, so nr_llm sends it.', $message);
    }

    #[Test]
    public function aFailedChatTestIsFollowedByTheProbe(): void
    {
        $adapter = $this->scriptedClaudeProvider([
            $this->anthropicError(401, 'authentication_error', 'invalid x-api-key'),
            $this->anthropicError(401, 'authentication_error', 'invalid x-api-key'),
        ]);

        $message = $this->testModel($adapter, $this->claudeModel(1, 'claude-sonnet-5-5'));

        self::assertCount(2, $this->sentPayloads);
        self::assertStringContainsString('did not answer the test request', $message);
    }

    /**
     * No chat request, no probe: an adapter that cannot be built sent none.
     */
    #[Test]
    public function noProbeFollowsWhenTheAdapterCannotBeBuilt(): void
    {
        $message = $this->testModel(new ProviderConfigurationException('No API key', 1764403201), $this->claudeModel(1, 'claude-sonnet-5-5'));

        // The chat test's own attempt only; a probe would build a second one.
        self::assertSame(1, $this->adapterCreations);
        self::assertSame('LLM provider rejected the test request. See system log for details.', $message);
    }

    /**
     * A failing embeddings probe lands in the same catch block as a failing
     * chat request; it must not be followed by a sampling probe.
     */
    #[Test]
    public function noProbeFollowsAFailingEmbeddingsProbe(): void
    {
        $adapter = $this->scriptedClaudeProvider([]);
        $model   = $this->claudeModel(1, 'claude-sonnet-5-5');
        $model->setCapabilities('embeddings');

        $message = $this->testModel($adapter, $model);

        self::assertSame([], $this->sentPayloads);
        self::assertStringNotContainsString('temperature', $message);
    }

    /**
     * "Test model" is an explicit request: it measures even while an earlier
     * provider failure has paused the probe for that provider.
     */
    #[Test]
    public function theTestMeasuresEvenWhileTheProviderIsPaused(): void
    {
        $adapter = $this->scriptedClaudeProvider([
            $this->anthropicError(401, 'authentication_error', 'invalid x-api-key'),
            $this->messageResponse(),
            $this->messageResponse(),
        ]);

        $message = $this->testModel($adapter, $this->claudeModel(1, 'claude-sonnet-5-5'), pauseFirst: true);

        self::assertSame(3, $this->httpSends);
        self::assertStringEndsWith('accepts temperature, so nr_llm sends it.', $message);
    }

    /**
     * A skipped probe says that nothing was sent, not that the provider
     * failed to answer.
     */
    #[Test]
    public function thePausedOutcomeSaysThatNothingWasSent(): void
    {
        $model = $this->claudeModel(1, 'claude-sonnet-5-5');

        self::assertSame(
            'nr_llm sent no test request for model "claude-sonnet-5-5", because its provider did not answer one a moment ago. nr_llm keeps the earlier result; without one, the table in code decides.',
            (new SamplingProbeMessage())->describe($model, SamplingProbeOutcome::Paused),
        );
    }

    /**
     * @param bool $pauseFirst run one failing probe first, which pauses the provider
     *
     * @return string the answer's message
     */
    private function testModel(ProviderInterface|ProviderConfigurationException $adapter, Model $model, bool $pauseFirst = false): string
    {
        $registry = self::createStub(ProviderAdapterRegistryInterface::class);
        $registry->method('createAdapterFromModel')->willReturnCallback(
            function () use ($adapter): ProviderInterface {
                ++$this->adapterCreations;
                if ($adapter instanceof ProviderConfigurationException) {
                    throw $adapter;
                }

                return $adapter;
            },
        );

        $repository = self::createStub(ModelRepository::class);
        $repository->method('findByUid')->willReturn($model);

        $prompt = self::createStub(TestPromptResolverInterface::class);
        $prompt->method('resolve')->willReturn('Hello');

        $pool  = self::createStub(ConnectionPool::class);
        $write = self::createStub(QueryBuilder::class);
        $write->method('executeStatement')->willReturn(1);
        $pool->method('getQueryBuilderForTable')->willReturn($write);

        $controller = (new ReflectionClass(ModelTestController::class))->newInstanceWithoutConstructor();
        $this->setPrivateProperty($controller, 'modelRepository', $repository);
        $this->setPrivateProperty($controller, 'providerAdapterRegistry', $registry);
        $this->setPrivateProperty($controller, 'testPromptResolver', $prompt);
        $this->setPrivateProperty($controller, 'logger', new NullLogger());
        $probe = new ClaudeSamplingProbe($registry, $pool, new MockClock('2026-11-29 12:00:00'), new NullLogger());
        if ($pauseFirst) {
            $probe->measure($model);
        }
        $this->setPrivateProperty($controller, 'samplingProbe', $probe);
        $this->setPrivateProperty($controller, 'samplingProbeMessage', new SamplingProbeMessage());

        $response = $controller->testModelAction((new ServerRequest('/ajax/test', 'POST'))->withParsedBody(['uid' => 1]));
        $data     = json_decode((string) $response->getBody(), true);
        self::assertIsArray($data);
        self::assertIsString($data['message'] ?? null);

        return $data['message'];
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
