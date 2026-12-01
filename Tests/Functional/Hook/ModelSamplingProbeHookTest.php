<?php

/*
 * Copyright (c) 2025-2026 Netresearch DTT GmbH
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Netresearch\NrLlm\Tests\Functional\Hook;

use Closure;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Response;
use Netresearch\NrLlm\Domain\Model\Model;
use Netresearch\NrLlm\Domain\Repository\ModelRepository;
use Netresearch\NrLlm\Hook\ModelSamplingProbeHook;
use Netresearch\NrLlm\Provider\Claude\ClaudeSamplingProbe;
use Netresearch\NrLlm\Provider\Claude\SamplingProbeOutcome;
use Netresearch\NrLlm\Provider\ClaudeProvider;
use Netresearch\NrLlm\Provider\Contract\ProviderInterface;
use Netresearch\NrLlm\Provider\ProviderAdapterRegistryInterface;
use Netresearch\NrLlm\Service\Model\SamplingProbeMessage;
use Netresearch\NrLlm\Tests\Functional\AbstractFunctionalTestCase;
use Netresearch\NrVault\Http\SecureHttpClientFactory;
use Netresearch\NrVault\Service\VaultServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\ContainerInterface as SymfonyContainerInterface;
use TYPO3\CMS\Core\Authentication\CommandLineUserAuthentication;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * A Claude model record measures its sampling parameters when it is created
 * or changes its identity through DataHandler, and never otherwise (ADR-330,
 * spec 066 R1, R4, R6, R7).
 *
 * The hook is rebuilt around a probe whose adapter answers from a script, so
 * no request leaves the test.
 */
#[CoversClass(ModelSamplingProbeHook::class)]
#[CoversClass(ClaudeSamplingProbe::class)]
final class ModelSamplingProbeHookTest extends AbstractFunctionalTestCase
{
    private const TABLE = 'tx_nrllm_model';

    /** @var list<ResponseInterface> */
    private array $answers = [];

    /** @var list<array<string, mixed>> */
    private array $sent = [];

    /** @var (Closure(): mixed)|null runs while the probe's request is in flight, before its answer arrives */
    private ?Closure $whileInFlight = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->importFixture('BeUsers.csv');
        $this->setUpBackendUser(1);

        $modelRepository = $this->get(ModelRepository::class);
        self::assertInstanceOf(ModelRepository::class, $modelRepository);
        $flashMessageService = $this->get(FlashMessageService::class);
        self::assertInstanceOf(FlashMessageService::class, $flashMessageService);

        // DataHandler fetches the hook from the container (it is public).
        $container = $this->getContainer();
        self::assertInstanceOf(SymfonyContainerInterface::class, $container);
        $container->set(ModelSamplingProbeHook::class, new ModelSamplingProbeHook(
            $modelRepository,
            new ClaudeSamplingProbe(
                $this->scriptedRegistry(),
                GeneralUtility::makeInstance(ConnectionPool::class),
                new MockClock('2026-11-29 12:00:00'),
                new NullLogger(),
            ),
            new SamplingProbeMessage(),
            $flashMessageService,
            new NullLogger(),
        ));
    }

    #[Test]
    public function creatingAClaudeModelMeasuresItOnce(): void
    {
        $this->answers = [$this->messageResponse()];

        $uid = $this->create($this->provider('anthropic'), 'claude-sonnet-5-5');

        self::assertCount(1, $this->sent);
        self::assertSame(0.5, $this->sent[0]['temperature'] ?? null);
        $row = $this->row($uid);
        self::assertSame('yes', $row['sampling_measured']);
        self::assertSame(ClaudeProvider::API_VERSION, $row['sampling_api_version']);
        self::assertSame((new MockClock('2026-11-29 12:00:00'))->now()->getTimestamp(), (int) $row['sampling_measured_at']);
    }

    #[Test]
    public function theOutcomeIsQueuedForTheRecordForm(): void
    {
        $this->answers = [$this->messageResponse()];

        $this->create($this->provider('anthropic'), 'claude-sonnet-5-5');

        $flashMessageService = $this->get(FlashMessageService::class);
        self::assertInstanceOf(FlashMessageService::class, $flashMessageService);
        $messages = $flashMessageService->getMessageQueueByIdentifier()->getAllMessages();
        self::assertCount(1, $messages);
        self::assertStringContainsString('accepts temperature', $messages[0]->getMessage());
    }

    #[Test]
    public function aSaveThatKeepsTheIdentitySendsNothing(): void
    {
        $provider = $this->provider('anthropic');
        $uid      = $this->measuredModel($provider, 'claude-sonnet-5-5', 'yes');

        $this->save($uid, ['name' => 'Renamed', 'model_id' => 'claude-sonnet-5-5', 'provider_uid' => $provider]);

        self::assertSame([], $this->sent);
        self::assertSame('yes', $this->row($uid)['sampling_measured']);
    }

    #[Test]
    public function changingTheModelIdMeasuresTheNewId(): void
    {
        $uid           = $this->measuredModel($this->provider('anthropic'), 'claude-sonnet-4-5', 'yes');
        $this->answers = [$this->anthropicError(400, '`temperature` is deprecated for this model.')];

        $this->save($uid, ['model_id' => 'claude-sonnet-5-5']);

        self::assertCount(1, $this->sent);
        self::assertSame('claude-sonnet-5-5', $this->sent[0]['model']);
        self::assertSame('no', $this->row($uid)['sampling_measured']);
    }

    #[Test]
    public function movingTheRecordToAnotherProviderMeasuresItThere(): void
    {
        $uid           = $this->measuredModel($this->provider('anthropic'), 'my-claude-sonnet-4-5', 'no');
        $other         = $this->provider('anthropic');
        $this->answers = [$this->messageResponse()];

        $this->save($uid, ['provider_uid' => $other]);

        self::assertCount(1, $this->sent);
        self::assertSame('yes', $this->row($uid)['sampling_measured']);
    }

    /**
     * A command-line user (an import, a scheduler task) has no session to keep
     * the flash message in; the save must still go through (R7).
     */
    #[Test]
    public function aCommandLineSaveIsMeasuredWithoutASession(): void
    {
        $cliUser = GeneralUtility::makeInstance(CommandLineUserAuthentication::class);
        $cliUser->authenticate();
        $GLOBALS['BE_USER'] = $cliUser;
        $this->answers      = [$this->messageResponse()];

        $uid = $this->create($this->provider('anthropic'), 'claude-sonnet-5-5');

        self::assertSame('yes', $this->row($uid)['sampling_measured']);
        // Kept for this process instead of a session the CLI user lacks.
        $flashMessageService = $this->get(FlashMessageService::class);
        self::assertInstanceOf(FlashMessageService::class, $flashMessageService);
        self::assertCount(1, $flashMessageService->getMessageQueueByIdentifier()->getAllMessages());
    }

    /**
     * The old measurement is cleared before the probe runs, so an answer that
     * measures nothing leaves the new identity unmeasured (R6).
     */
    #[Test]
    public function anIdentityChangeWithoutAMeasurementLeavesTheRecordUnmeasured(): void
    {
        $uid           = $this->measuredModel($this->provider('anthropic'), 'claude-sonnet-4-5', 'yes');
        $this->answers = [$this->anthropicError(404, 'model: claude-sonnet-5-5')];

        $this->save($uid, ['model_id' => 'claude-sonnet-5-5']);

        $row = $this->row($uid);
        self::assertSame('', $row['sampling_measured']);
        self::assertSame('', $row['sampling_api_version']);
        self::assertSame(0, (int) $row['sampling_measured_at']);
    }

    /**
     * A probe that a save of another identity overlapped stores nothing: the
     * write names the measured model id (ADR-330 section 5).
     */
    #[Test]
    public function aProbeOfASupersededIdentityStoresNothing(): void
    {
        $provider = $this->provider('anthropic');
        $uid      = $this->measuredModel($provider, 'claude-sonnet-5-5', 'no');
        $model    = $this->get(ModelRepository::class)->findOneByUid($uid);
        self::assertInstanceOf(Model::class, $model);
        // Another save moves the record on while this probe is in flight.
        GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable(self::TABLE)
            ->update(self::TABLE, ['model_id' => 'claude-opus-5-5'], ['uid' => $uid]);
        $this->answers = [$this->messageResponse()];

        $probe = new ClaudeSamplingProbe($this->scriptedRegistry(), GeneralUtility::makeInstance(ConnectionPool::class), new MockClock(), new NullLogger());

        // The record does not hold the answer, so no caller may report it.
        self::assertNull($probe->measure($model));
        self::assertSame('no', $this->row($uid)['sampling_measured']);
    }

    /**
     * A probe that a provider save changing the endpoint URL overlapped
     * stores nothing: the write names the endpoint the probe asked
     * (ADR-330 section 5).
     */
    #[Test]
    public function aProbeWhoseProviderChangedItsEndpointStoresNothing(): void
    {
        $provider            = $this->provider('anthropic', 'https://api.anthropic.com');
        $uid                 = $this->measuredModel($provider, 'claude-sonnet-5-5', 'no');
        $this->whileInFlight = fn (): int => $this->updateProvider($provider, ['endpoint_url' => 'https://gateway.example/v1']);
        $this->answers       = [$this->messageResponse()];

        self::assertNull($this->probeDirectly($uid));
        self::assertSame('no', $this->row($uid)['sampling_measured']);
    }

    /**
     * The same for a provider save that changes the adapter type.
     */
    #[Test]
    public function aProbeWhoseProviderChangedItsAdapterTypeStoresNothing(): void
    {
        $provider            = $this->provider('anthropic', 'https://api.anthropic.com');
        $uid                 = $this->measuredModel($provider, 'claude-sonnet-5-5', 'no');
        $this->whileInFlight = fn (): int => $this->updateProvider($provider, ['adapter_type' => 'openai']);
        $this->answers       = [$this->messageResponse()];

        self::assertNull($this->probeDirectly($uid));
        self::assertSame('no', $this->row($uid)['sampling_measured']);
    }

    /**
     * The control for the two cases above: with the provider unchanged, the
     * same probe stores its answer.
     */
    #[Test]
    public function aProbeOfAnUnchangedProviderStoresItsAnswer(): void
    {
        $provider      = $this->provider('anthropic', 'https://api.anthropic.com');
        $uid           = $this->measuredModel($provider, 'claude-sonnet-5-5', 'no');
        $this->answers = [$this->messageResponse()];

        self::assertSame(SamplingProbeOutcome::Accepted, $this->probeDirectly($uid));
        self::assertSame('yes', $this->row($uid)['sampling_measured']);
    }

    /**
     * A probe failure never fails the save (R7).
     */
    #[Test]
    public function aFailedProbeLeavesTheSaveCommitted(): void
    {
        $this->answers = [$this->anthropicError(401, 'invalid x-api-key')];

        $uid = $this->create($this->provider('anthropic'), 'claude-sonnet-5-5');

        $row = $this->row($uid);
        self::assertSame('claude-sonnet-5-5', $row['model_id']);
        self::assertSame('', $row['sampling_measured']);
    }

    #[Test]
    public function aModelOfAnotherAdapterTypeIsNotProbed(): void
    {
        $this->create($this->provider('openai'), 'gpt-6');

        self::assertSame([], $this->sent);
    }

    private function scriptedRegistry(): ProviderAdapterRegistryInterface
    {
        $registry = self::createStub(ProviderAdapterRegistryInterface::class);
        $registry->method('createAdapterFromModel')->willReturnCallback(fn (): ProviderInterface => $this->scriptedAdapter());

        return $registry;
    }

    private function scriptedAdapter(): ClaudeProvider
    {
        $factory = new HttpFactory();
        $adapter = new ClaudeProvider(
            $factory,
            $factory,
            new NullLogger(),
            self::createStub(VaultServiceInterface::class),
            new SecureHttpClientFactory(),
        );
        $adapter->configure(['apiKeyIdentifier' => 'vault-uuid', 'baseUrl' => '', 'timeout' => 10]);

        $client = self::createStub(ClientInterface::class);
        $client->method('sendRequest')->willReturnCallback(function (RequestInterface $request): ResponseInterface {
            /** @var array<string, mixed> $payload */
            $payload      = json_decode((string) $request->getBody(), true, 512, JSON_THROW_ON_ERROR);
            $this->sent[] = $payload;
            if ($this->whileInFlight instanceof Closure) {
                ($this->whileInFlight)();
            }
            $answer = array_shift($this->answers);
            self::assertInstanceOf(ResponseInterface::class, $answer, 'The probe sent more requests than the test scripted.');

            return $answer;
        });
        $adapter->setHttpClient($client);

        return $adapter;
    }

    private function messageResponse(): ResponseInterface
    {
        return new Response(200, ['Content-Type' => 'application/json'], json_encode([
            'id'          => 'msg_probe',
            'type'        => 'message',
            'role'        => 'assistant',
            'content'     => [['type' => 'text', 'text' => 'Hi']],
            'stop_reason' => 'max_tokens',
            'usage'       => ['input_tokens' => 8, 'output_tokens' => 1],
        ], JSON_THROW_ON_ERROR));
    }

    private function anthropicError(int $status, string $message): ResponseInterface
    {
        return new Response($status, ['Content-Type' => 'application/json'], json_encode([
            'type'  => 'error',
            'error' => ['type' => 'invalid_request_error', 'message' => $message],
        ], JSON_THROW_ON_ERROR));
    }

    private function provider(string $adapterType, string $endpointUrl = ''): int
    {
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_nrllm_provider');
        $connection->insert('tx_nrllm_provider', [
            'pid'          => 0,
            'identifier'   => 'provider-' . bin2hex(random_bytes(4)),
            'name'         => 'Provider',
            'adapter_type' => $adapterType,
            'endpoint_url' => $endpointUrl,
            'api_key'      => 'vault-uuid',
        ]);

        return (int) $connection->lastInsertId();
    }

    /**
     * Another save of the provider, written past DataHandler so that no hook
     * clears anything on its behalf.
     *
     * @param array<string, string> $fields
     */
    private function updateProvider(int $provider, array $fields): int
    {
        return GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_nrllm_provider')
            ->update('tx_nrllm_provider', $fields, ['uid' => $provider]);
    }

    private function probeDirectly(int $uid): ?SamplingProbeOutcome
    {
        $model = $this->get(ModelRepository::class)->findOneByUid($uid);
        self::assertInstanceOf(Model::class, $model);

        return (new ClaudeSamplingProbe($this->scriptedRegistry(), GeneralUtility::makeInstance(ConnectionPool::class), new MockClock(), new NullLogger()))
            ->measure($model);
    }

    private function measuredModel(int $provider, string $modelId, string $measured): int
    {
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable(self::TABLE);
        $connection->insert(self::TABLE, [
            'pid'                  => 0,
            'identifier'           => 'model-' . bin2hex(random_bytes(4)),
            'name'                 => 'Model',
            'provider_uid'         => $provider,
            'model_id'             => $modelId,
            'sampling_measured'    => $measured,
            'sampling_api_version' => ClaudeProvider::API_VERSION,
            'sampling_measured_at' => 1764400000,
        ]);

        return (int) $connection->lastInsertId();
    }

    private function create(int $provider, string $modelId): int
    {
        $dataHandler = $this->process([self::TABLE => ['NEW1' => [
            'pid'          => 0,
            'identifier'   => 'model' . bin2hex(random_bytes(4)),
            'name'         => 'Model',
            'provider_uid' => $provider,
            'model_id'     => $modelId,
        ]]]);

        $uid = $dataHandler->substNEWwithIDs['NEW1'] ?? null;
        self::assertIsInt($uid);

        return $uid;
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function save(int $uid, array $fields): void
    {
        $this->process([self::TABLE => [$uid => $fields]]);
    }

    /**
     * @param array<string, array<int|string, array<string, mixed>>> $data
     */
    private function process(array $data): DataHandler
    {
        $dataHandler          = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->BE_USER = $GLOBALS['BE_USER'];
        $dataHandler->start($data, []);
        $dataHandler->process_datamap();

        self::assertSame([], $dataHandler->errorLog);

        return $dataHandler;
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
