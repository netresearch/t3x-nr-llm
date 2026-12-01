<?php

/*
 * Copyright (c) 2025-2026 Netresearch DTT GmbH
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Netresearch\NrLlm\Tests\Unit\Service;

use ArrayObject;
use Exception;
use Generator;
use LogicException;
use Netresearch\NrLlm\Domain\DTO\BudgetCheckResult;
use Netresearch\NrLlm\Domain\DTO\FallbackChain;
use Netresearch\NrLlm\Domain\Enum\ModelCapability;
use Netresearch\NrLlm\Domain\Model\CompletionResponse;
use Netresearch\NrLlm\Domain\Model\EmbeddingResponse;
use Netresearch\NrLlm\Domain\Model\LlmConfiguration;
use Netresearch\NrLlm\Domain\Model\Model;
use Netresearch\NrLlm\Domain\Model\Provider;
use Netresearch\NrLlm\Domain\Model\UsageStatistics;
use Netresearch\NrLlm\Domain\Model\VisionResponse;
use Netresearch\NrLlm\Domain\Repository\LlmConfigurationRepository;
use Netresearch\NrLlm\Domain\ValueObject\AgentRunReference;
use Netresearch\NrLlm\Domain\ValueObject\ChatMessage;
use Netresearch\NrLlm\Domain\ValueObject\GuardrailResult;
use Netresearch\NrLlm\Domain\ValueObject\ModelResolution;
use Netresearch\NrLlm\Domain\ValueObject\ToolCall;
use Netresearch\NrLlm\Domain\ValueObject\ToolSpec;
use Netresearch\NrLlm\Domain\ValueObject\VisionContent;
use Netresearch\NrLlm\Exception\GuardrailViolationException;
use Netresearch\NrLlm\Provider\AbstractProvider;
use Netresearch\NrLlm\Provider\Contract\ProviderInterface;
use Netresearch\NrLlm\Provider\Contract\StreamingCapableInterface;
use Netresearch\NrLlm\Provider\Contract\ToolCapableInterface;
use Netresearch\NrLlm\Provider\Contract\VisionCapableInterface;
use Netresearch\NrLlm\Provider\Exception\ProviderException;
use Netresearch\NrLlm\Provider\Exception\UnsupportedFeatureException;
use Netresearch\NrLlm\Provider\Fallback\FallbackCandidateResolver;
use Netresearch\NrLlm\Provider\Middleware\BudgetMiddleware;
use Netresearch\NrLlm\Provider\Middleware\CacheMiddleware;
use Netresearch\NrLlm\Provider\Middleware\GuardrailMiddleware;
use Netresearch\NrLlm\Provider\Middleware\MiddlewarePipeline;
use Netresearch\NrLlm\Provider\Middleware\ProviderCallContext;
use Netresearch\NrLlm\Provider\Middleware\ProviderMiddlewareInterface;
use Netresearch\NrLlm\Provider\Middleware\ProviderOperation;
use Netresearch\NrLlm\Provider\Middleware\TelemetryMiddleware;
use Netresearch\NrLlm\Provider\Middleware\UsageMiddleware;
use Netresearch\NrLlm\Provider\ProviderAdapterRegistryInterface;
use Netresearch\NrLlm\Service\BudgetServiceInterface;
use Netresearch\NrLlm\Service\CacheManagerInterface;
use Netresearch\NrLlm\Service\CallMetadataFactory;
use Netresearch\NrLlm\Service\ConfigurationCallPlanner;
use Netresearch\NrLlm\Service\Guardrail\InputGuardrailInterface;
use Netresearch\NrLlm\Service\Guardrail\InputGuardrailScreener;
use Netresearch\NrLlm\Service\Guardrail\SecretRedactionInputGuardrail;
use Netresearch\NrLlm\Service\LlmServiceManager;
use Netresearch\NrLlm\Service\ModelSelectionServiceInterface;
use Netresearch\NrLlm\Service\Option\ChatOptions;
use Netresearch\NrLlm\Service\Option\EmbeddingOptions;
use Netresearch\NrLlm\Service\Option\ToolOptions;
use Netresearch\NrLlm\Service\Option\VisionOptions;
use Netresearch\NrLlm\Service\Privacy\RunProviderPrivacyInterface;
use Netresearch\NrLlm\Service\Streaming\StreamingDispatcher;
use Netresearch\NrLlm\Tests\Fixture\GuardrailIdentityDoubleTrait;
use Netresearch\NrLlm\Tests\LlmServiceManagerTestFactory;
use Netresearch\NrLlm\Tests\Unit\AbstractUnitTestCase;
use Netresearch\NrLlm\Tests\Unit\Fixture\InMemoryTelemetryRepository;
use Netresearch\NrLlm\Tests\Unit\Fixture\RecordingUsageTracker;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Context\AspectInterface;
use TYPO3\CMS\Core\Context\Context;

#[CoversClass(LlmServiceManager::class)]
#[CoversClass(CallMetadataFactory::class)]
#[CoversClass(ConfigurationCallPlanner::class)]
class LlmServiceManagerTest extends AbstractUnitTestCase
{
    use LlmServiceManagerTestFactory;

    private LlmServiceManager $subject;

    private ExtensionConfiguration $extensionConfigStub;

    private LoggerInterface $loggerStub;

    private ProviderAdapterRegistryInterface $adapterRegistryStub;

    private TestableProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extensionConfigStub = self::createStub(ExtensionConfiguration::class);
        $this->extensionConfigStub
            ->method('get')
            ->willReturn([
                'providers' => [],
            ]);

        $this->loggerStub          = self::createStub(LoggerInterface::class);
        $this->adapterRegistryStub = self::createStub(ProviderAdapterRegistryInterface::class);

        $this->subject = $this->createLlmServiceManager(
            $this->extensionConfigStub,
            $this->loggerStub,
            $this->adapterRegistryStub,
            $this->emptyMiddlewarePipeline(),
            self::createStub(CacheManagerInterface::class),
        );

        // Create and register a testable provider
        $this->provider = new TestableProvider();
        $this->subject->registerProvider($this->provider);
    }

    #[Test]
    public function registerProviderAddsProviderToRegistry(): void
    {
        $providers = $this->subject->getProviderList();

        self::assertArrayHasKey('openai', $providers);
        self::assertEquals('OpenAI', $providers['openai']);
    }

    #[Test]
    public function getProviderReturnsRegisteredProvider(): void
    {
        $provider = $this->subject->getProvider('openai');

        self::assertSame($this->provider, $provider);
    }

    #[Test]
    public function getProviderThrowsWhenProviderNotFound(): void
    {
        $this->expectException(ProviderException::class);
        $this->expectExceptionMessage('Provider "nonexistent" not found');

        $this->subject->getProvider('nonexistent');
    }

    /**
     * The boundary the conversion introduced: `adapterKey()` turns null AND a
     * blank string into null, so `getProvider('')` takes the no-default path
     * rather than looking up a provider named "". Untested, this reads as an
     * accident of the refactor; it is the intended behaviour, and the message
     * the caller sees is the one for a missing default, not "Provider … not
     * found" naming an empty string.
     */
    #[Test]
    #[DataProvider('blankIdentifiers')]
    public function aBlankIdentifierIsTreatedAsNoIdentifier(string $identifier): void
    {
        $extensionConfigStub = self::createStub(ExtensionConfiguration::class);
        $extensionConfigStub->method('get')->willReturn(['providers' => []]);

        $manager = $this->createLlmServiceManager($extensionConfigStub, $this->loggerStub, $this->adapterRegistryStub, $this->emptyMiddlewarePipeline(), self::createStub(CacheManagerInterface::class));

        $this->expectException(ProviderException::class);
        $this->expectExceptionMessage('No provider specified and no default provider configured');

        $manager->getProvider($identifier);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function blankIdentifiers(): iterable
    {
        yield 'empty' => [''];
        yield 'space' => [' '];
        yield 'whitespace' => ["\t\n "];
    }

    /**
     * A padded identifier names the adapter it is padded around. Before the key
     * normalized, this asked the registry for "openai " and got
     * "Provider … not found" for a provider that is registered.
     */
    #[Test]
    public function aPaddedIdentifierStillFindsItsProvider(): void
    {
        self::assertSame($this->provider, $this->subject->getProvider(' openai '));
    }

    #[Test]
    public function getProviderThrowsWhenNoDefaultConfigured(): void
    {
        // Create manager without default provider
        $extensionConfigStub = self::createStub(ExtensionConfiguration::class);
        $extensionConfigStub
            ->method('get')
            ->willReturn(['providers' => []]);

        $manager = $this->createLlmServiceManager($extensionConfigStub, $this->loggerStub, $this->adapterRegistryStub, $this->emptyMiddlewarePipeline(), self::createStub(CacheManagerInterface::class));

        $this->expectException(ProviderException::class);
        $this->expectExceptionMessage('No provider specified and no default provider configured');

        $manager->getProvider();
    }

    #[Test]
    public function chatDelegatesToProvider(): void
    {
        $messages = [['role' => 'user', 'content' => 'Hello']];
        $this->provider->setNextResponse(new CompletionResponse(
            content: 'Hi there',
            model: 'gpt-4o',
            usage: new UsageStatistics(10, 5, 15),
            finishReason: 'stop',
            provider: 'openai',
        ));

        $result = $this->subject->chat($messages, new ChatOptions(provider: 'openai'));

        self::assertInstanceOf(CompletionResponse::class, $result);
        self::assertEquals('Hi there', $result->content);
    }

    #[Test]
    public function completeDelegatesToProvider(): void
    {
        $prompt = 'Hello, how are you?';
        $this->provider->setNextResponse(new CompletionResponse(
            content: 'I am fine, thank you!',
            model: 'gpt-4o',
            usage: new UsageStatistics(10, 5, 15),
            finishReason: 'stop',
            provider: 'openai',
        ));

        $result = $this->subject->complete($prompt, new ChatOptions(provider: 'openai'));

        self::assertInstanceOf(CompletionResponse::class, $result);
        self::assertEquals('I am fine, thank you!', $result->content);
    }

    #[Test]
    public function embedDelegatesToProvider(): void
    {
        $text       = 'Sample text for embedding';
        $embeddings = [array_fill(0, 1536, 0.1)];

        $this->provider->setNextEmbeddingResponse(new EmbeddingResponse(
            embeddings: $embeddings,
            model: 'text-embedding-3-small',
            usage: new UsageStatistics(10, 0, 10),
            provider: 'openai',
        ));

        $result = $this->subject->embed($text, new EmbeddingOptions(provider: 'openai'));

        self::assertInstanceOf(EmbeddingResponse::class, $result);
        self::assertCount(1536, $result->embeddings[0]);
    }

    #[Test]
    public function getAvailableProvidersReturnsOnlyAvailable(): void
    {
        // Add an unavailable provider
        $unavailableProvider = new TestableProvider('claude', 'Claude', false);
        $this->subject->registerProvider($unavailableProvider);

        $result = $this->subject->getAvailableProviders();

        self::assertArrayHasKey('openai', $result);
        self::assertArrayNotHasKey('claude', $result);
    }

    #[Test]
    public function getProviderListReturnsAllProviders(): void
    {
        $claudeProvider = new TestableProvider('claude', 'Claude', false);
        $this->subject->registerProvider($claudeProvider);

        $result = $this->subject->getProviderList();

        self::assertCount(2, $result);
        self::assertEquals('OpenAI', $result['openai']);
        self::assertEquals('Claude', $result['claude']);
    }

    #[Test]
    public function supportsFeatureReturnsTrueWhenSupported(): void
    {
        self::assertTrue($this->subject->supportsFeature('chat', 'openai'));
    }

    #[Test]
    public function supportsFeatureReturnsFalseWhenNotSupported(): void
    {
        self::assertFalse($this->subject->supportsFeature('unknown_feature', 'openai'));
    }

    #[Test]
    public function supportsFeatureReturnsFalseForNonexistentProvider(): void
    {
        self::assertFalse($this->subject->supportsFeature('chat', 'nonexistent'));
    }

    #[Test]
    public function chatPassesOptionsToProvider(): void
    {
        $messages = [['role' => 'user', 'content' => 'Hello']];
        $options  = new ChatOptions(
            temperature: 0.7,
            maxTokens: 1000,
            provider: 'openai',
            model: 'gpt-4-turbo',
        );

        $this->provider->setNextResponse(new CompletionResponse(
            content: 'Response',
            model: 'gpt-4-turbo',
            usage: new UsageStatistics(10, 5, 15),
            finishReason: 'stop',
            provider: 'openai',
        ));

        $this->subject->chat($messages, $options);

        $passedOptions = $this->provider->getLastOptions();
        self::assertEquals(0.7, $passedOptions['temperature']);
        self::assertEquals(1000, $passedOptions['max_tokens']);
        self::assertEquals('gpt-4-turbo', $passedOptions['model']);
    }

    #[Test]
    public function getProviderConfigurationReturnsConfig(): void
    {
        $extensionConfigStub = self::createStub(ExtensionConfiguration::class);
        $extensionConfigStub
            ->method('get')
            ->willReturn([
                'providers' => [
                    'openai' => [
                        'apiKeyIdentifier' => 'sk-test',
                        'defaultModel'     => 'gpt-4o',
                    ],
                ],
            ]);

        $manager = $this->createLlmServiceManager($extensionConfigStub, $this->loggerStub, $this->adapterRegistryStub, $this->emptyMiddlewarePipeline(), self::createStub(CacheManagerInterface::class));
        $config  = $manager->getProviderConfiguration('openai');

        self::assertArrayHasKey('apiKeyIdentifier', $config);
        self::assertArrayHasKey('defaultModel', $config);
    }

    #[Test]
    public function getProviderConfigurationReturnsEmptyForUnknown(): void
    {
        $config = $this->subject->getProviderConfiguration('nonexistent');

        self::assertEmpty($config);
    }

    #[Test]
    public function configureProviderUpdatesConfig(): void
    {
        $newConfig = ['apiKeyIdentifier' => 'new-key', 'defaultModel' => 'new-model'];

        $this->subject->configureProvider('openai', $newConfig);

        self::assertEquals($newConfig, $this->provider->getLastConfiguration());
    }

    #[Test]
    public function configureProviderThrowsForNonexistent(): void
    {
        $this->expectException(ProviderException::class);
        $this->expectExceptionMessage('Provider "nonexistent" not found');

        $this->subject->configureProvider('nonexistent', ['key' => 'value']);
    }

    #[Test]
    public function hasAvailableProviderReturnsTrueWhenAvailable(): void
    {
        self::assertTrue($this->subject->hasAvailableProvider());
    }

    #[Test]
    public function hasAvailableProviderReturnsFalseWhenNoneAvailable(): void
    {
        // Create manager with only unavailable providers
        $extensionConfigStub = self::createStub(ExtensionConfiguration::class);
        $extensionConfigStub
            ->method('get')
            ->willReturn(['providers' => []]);

        $manager = $this->createLlmServiceManager($extensionConfigStub, $this->loggerStub, $this->adapterRegistryStub, $this->emptyMiddlewarePipeline(), self::createStub(CacheManagerInterface::class));

        // Register only an unavailable provider
        $unavailableProvider = new TestableProvider('test', 'Test', false);
        $manager->registerProvider($unavailableProvider);

        self::assertFalse($manager->hasAvailableProvider());
    }

    #[Test]
    public function visionDelegatesToProvider(): void
    {
        // Create vision-capable provider
        $visionProvider = new TestableVisionProvider();
        $visionProvider->setNextVisionResponse(new VisionResponse(
            description: 'Image shows a cat',
            model: 'gpt-5.2',
            usage: new UsageStatistics(100, 20, 120),
            provider: 'openai',
        ));
        $this->subject->registerProvider($visionProvider);

        $content = [
            ['type' => 'text', 'text' => 'Describe this image'],
            ['type' => 'image_url', 'image_url' => ['url' => 'https://example.com/image.jpg']],
        ];

        $result = $this->subject->vision($content, new VisionOptions(provider: 'openai-vision'));

        self::assertInstanceOf(VisionResponse::class, $result);
        self::assertEquals('Image shows a cat', $result->description);
    }

    #[Test]
    public function visionThrowsWhenProviderDoesNotSupportVision(): void
    {
        // Pin the registered provider (openai), which doesn't implement VisionCapableInterface
        $this->expectException(UnsupportedFeatureException::class);
        $this->expectExceptionMessage('does not support vision');

        $this->subject->vision([['type' => 'text', 'text' => 'test']], new VisionOptions(provider: 'openai'));
    }

    #[Test]
    public function streamChatDelegatesToProvider(): void
    {
        // Create streaming-capable provider
        $streamProvider = new TestableStreamingProvider();
        $this->subject->registerProvider($streamProvider);

        $messages = [['role' => 'user', 'content' => 'Hello']];
        $chunks   = [];
        foreach ($this->subject->streamChat($messages, new ChatOptions(provider: 'openai-stream')) as $chunk) {
            $chunks[] = $chunk;
        }

        self::assertEquals(['Hello', ' World'], $chunks);
    }

    #[Test]
    public function streamChatThrowsWhenProviderDoesNotSupportStreaming(): void
    {
        $this->expectException(UnsupportedFeatureException::class);
        $this->expectExceptionMessage('does not support streaming');

        iterator_to_array($this->subject->streamChat([['role' => 'user', 'content' => 'test']], new ChatOptions(provider: 'openai')));
    }

    #[Test]
    public function chatWithToolsDelegatesToProvider(): void
    {
        // Create tool-capable provider
        $toolProvider = new TestableToolProvider();
        $toolProvider->setNextResponse(new CompletionResponse(
            content: '',
            model: 'gpt-4o',
            usage: new UsageStatistics(20, 10, 30),
            finishReason: 'tool_calls',
            provider: 'openai',
            toolCalls: [
                ToolCall::function('call_1', 'get_weather', []),
            ],
        ));
        $this->subject->registerProvider($toolProvider);

        $messages = [['role' => 'user', 'content' => 'What is the weather?']];
        $tools    = [
            ToolSpec::fromArray(['type' => 'function', 'function' => ['name' => 'get_weather', 'description' => 'Get weather', 'parameters' => []]]),
        ];

        $result = $this->subject->chatWithTools($messages, $tools, new ToolOptions(provider: 'openai-tools'));

        self::assertNotNull($result->toolCalls);
        self::assertCount(1, $result->toolCalls);
    }

    #[Test]
    public function chatWithToolsAcceptsLegacyArrayShapedToolFixtures(): void
    {
        // Back-compat path: callers passing the pre-#158 array fixture
        // shape are normalised via ToolSpec::fromArray() inside
        // chatWithTools(). The provider sees only ToolSpec instances.
        $toolProvider = new TestableToolProvider();
        $toolProvider->setNextResponse(new CompletionResponse(
            content: '',
            model: 'gpt-4o',
            usage: new UsageStatistics(5, 5, 10),
            finishReason: 'tool_calls',
            provider: 'openai',
            toolCalls: [ToolCall::function('call_1', 'echo', [])],
        ));
        $this->subject->registerProvider($toolProvider);

        $messages    = [['role' => 'user', 'content' => 'echo back']];
        $legacyTools = [
            ['type' => 'function', 'function' => ['name' => 'echo', 'description' => 'echoes input', 'parameters' => []]],
        ];

        $result = $this->subject->chatWithTools($messages, $legacyTools, new ToolOptions(provider: 'openai-tools'));

        self::assertNotNull($result->toolCalls);
        self::assertCount(1, $result->toolCalls);
        self::assertSame('echo', $result->toolCalls[0]->name);

        // The provider must have received typed ToolSpec instances — otherwise
        // LlmServiceManager forwarded the legacy array shape unchanged and
        // the normalisation contract is broken.
        self::assertCount(1, $toolProvider->capturedTools);
        self::assertInstanceOf(ToolSpec::class, $toolProvider->capturedTools[0]);
        self::assertSame('echo', $toolProvider->capturedTools[0]->name);
        self::assertSame('echoes input', $toolProvider->capturedTools[0]->description);
    }

    #[Test]
    public function chatWithToolsThrowsWhenProviderDoesNotSupportTools(): void
    {
        $this->expectException(UnsupportedFeatureException::class);
        $this->expectExceptionMessage('does not support tool calling');

        $messages = [['role' => 'user', 'content' => 'test']];
        $tools    = [ToolSpec::fromArray(['type' => 'function', 'function' => ['name' => 'test', 'description' => 'test', 'parameters' => []]])];

        $this->subject->chatWithTools($messages, $tools, new ToolOptions(provider: 'openai'));
    }

    #[Test]
    public function getAdapterRegistryReturnsRegistry(): void
    {
        $registry = $this->subject->getAdapterRegistry();

        self::assertSame($this->adapterRegistryStub, $registry);
    }

    #[Test]
    public function loadConfigurationHandlesException(): void
    {
        $extensionConfigStub = self::createStub(ExtensionConfiguration::class);
        $extensionConfigStub
            ->method('get')
            ->willThrowException(new Exception('Config not found'));

        // Should not throw, but log warning
        $manager = $this->createLlmServiceManager($extensionConfigStub, $this->loggerStub, $this->adapterRegistryStub, $this->emptyMiddlewarePipeline(), self::createStub(CacheManagerInterface::class));

        // Manager should construct and operate without configuration: no
        // providers registered yet, so the provider list is empty.
        self::assertSame([], $manager->getProviderList());
    }

    #[Test]
    public function embedThrowsWhenProviderDoesNotSupportEmbeddings(): void
    {
        $this->expectException(UnsupportedFeatureException::class);
        $this->expectExceptionMessage('does not support embeddings');

        $limitedProvider = new TestableNoEmbeddingsProvider();
        $this->subject->registerProvider($limitedProvider);

        $this->subject->embed('test', new EmbeddingOptions(provider: 'limited'));
    }

    #[Test]
    public function registerProviderConfiguresFromExtensionConfiguration(): void
    {
        $extensionConfigStub = self::createStub(ExtensionConfiguration::class);
        $extensionConfigStub
            ->method('get')
            ->willReturn([
                'providers' => [
                    'configurable' => [
                        'apiKey' => 'test-key',
                        'model'  => 'test-model',
                    ],
                ],
            ]);

        $manager = $this->createLlmServiceManager($extensionConfigStub, $this->loggerStub, $this->adapterRegistryStub, $this->emptyMiddlewarePipeline(), self::createStub(CacheManagerInterface::class));

        $configurableProvider = new TestableProvider('configurable', 'Configurable', true);
        $manager->registerProvider($configurableProvider);

        // Provider should have been configured with the extension config
        $config = $configurableProvider->getLastConfiguration();
        self::assertEquals('test-key', $config['apiKey']);
        self::assertEquals('test-model', $config['model']);
    }

    #[Test]
    public function getAdapterFromModelDelegatesToRegistry(): void
    {
        $model       = self::createStub(Model::class);
        $mockAdapter = self::createStub(ProviderInterface::class);

        $registryMock = $this->createMock(ProviderAdapterRegistryInterface::class);
        $registryMock->expects(self::once())
            ->method('createAdapterFromModel')
            ->with($model)
            ->willReturn($mockAdapter);

        $manager = $this->createLlmServiceManager($this->extensionConfigStub, $this->loggerStub, $registryMock, $this->emptyMiddlewarePipeline(), self::createStub(CacheManagerInterface::class));

        $result = $manager->getAdapterFromModel($model);

        self::assertSame($mockAdapter, $result);
    }

    #[Test]
    public function getAdapterFromConfigurationDelegatesToRegistry(): void
    {
        $model  = self::createStub(Model::class);
        $config = self::createStub(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn($model);
        $config->method('getIdentifier')->willReturn('test-config');

        $mockAdapter = self::createStub(ProviderInterface::class);

        $registryMock = $this->createMock(ProviderAdapterRegistryInterface::class);
        $registryMock->expects(self::once())
            ->method('createAdapterFromModel')
            ->with($model)
            ->willReturn($mockAdapter);

        $manager = $this->createLlmServiceManager($this->extensionConfigStub, $this->loggerStub, $registryMock, $this->emptyMiddlewarePipeline(), self::createStub(CacheManagerInterface::class));

        $result = $manager->getAdapterFromConfiguration($config);

        self::assertSame($mockAdapter, $result);
    }

    #[Test]
    public function getAdapterFromConfigurationThrowsWhenNoModel(): void
    {
        $config = self::createStub(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn(null);
        $config->method('getIdentifier')->willReturn('orphan-config');

        $this->expectException(ProviderException::class);
        $this->expectExceptionMessage('has no model assigned');

        $this->subject->getAdapterFromConfiguration($config);
    }

    #[Test]
    public function getAdapterFromConfigurationResolvesCriteriaModeViaModelSelectionService(): void
    {
        // Criteria-mode configuration: no direct model relation. The concrete model
        // is picked from the criteria by ModelSelectionService. The configuration
        // entity must NOT be mutated (Extbase would persist the change).
        $resolvedModel = self::createStub(Model::class);
        $config        = $this->createMock(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn(null);
        $config->method('getIdentifier')->willReturn('nr_ai_search.embeddings');
        $config->expects(self::never())->method('setLlmModel');

        $selection = $this->createMock(ModelSelectionServiceInterface::class);
        $selection->expects(self::once())
            // The planner takes the resolution that carries its own reasoning,
            // so one evaluation answers both the model and the telemetry
            // question (ADR-156).
            ->method('resolveModelForCall')
            // The generic adapter lookup has no operation and must say so.
            ->with($config, null)
            ->willReturn(ModelResolution::withoutDecision($resolvedModel));

        $mockAdapter  = self::createStub(ProviderInterface::class);
        $registryMock = $this->createMock(ProviderAdapterRegistryInterface::class);
        $registryMock->expects(self::once())
            ->method('createAdapterFromModel')
            ->with($resolvedModel)
            ->willReturn($mockAdapter);

        $manager = $this->createLlmServiceManager($this->extensionConfigStub, $this->loggerStub, $registryMock, $this->emptyMiddlewarePipeline(), self::createStub(CacheManagerInterface::class), null, null, $selection);

        self::assertSame($mockAdapter, $manager->getAdapterFromConfiguration($config));
    }

    #[Test]
    public function getAdapterFromConfigurationThrowsWhenCriteriaResolvesToNoModel(): void
    {
        $config = self::createStub(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn(null);
        $config->method('getIdentifier')->willReturn('nr_ai_search.embeddings');

        $selection = self::createStub(ModelSelectionServiceInterface::class);
        $selection->method('resolveModelForCall')->willReturn(ModelResolution::withoutDecision(null));

        $manager = $this->createLlmServiceManager($this->extensionConfigStub, $this->loggerStub, $this->adapterRegistryStub, $this->emptyMiddlewarePipeline(), self::createStub(CacheManagerInterface::class), null, null, $selection);

        $this->expectException(ProviderException::class);
        $this->expectExceptionMessage('has no model assigned');

        $manager->getAdapterFromConfiguration($config);
    }

    #[Test]
    public function chatWithConfigurationUsesAdapter(): void
    {
        $model  = self::createStub(Model::class);
        $config = self::createStub(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn($model);
        $config->method('getIdentifier')->willReturn('test-config');
        $config->method('toOptionsArray')->willReturn(['temperature' => 0.7, 'provider' => 'test']);

        $expectedResponse = new CompletionResponse(
            content: 'Response from config',
            model: 'gpt-4o',
            usage: new UsageStatistics(10, 5, 15),
            finishReason: 'stop',
            provider: 'test',
        );

        $mockAdapter = $this->createMock(ProviderInterface::class);
        $mockAdapter->expects(self::once())
            ->method('chatCompletion')
            ->with(
                [ChatMessage::fromArray(['role' => 'user', 'content' => 'Hello'])],
                ['temperature' => 0.7],  // provider key should be removed
            )
            ->willReturn($expectedResponse);

        $registryMock = self::createStub(ProviderAdapterRegistryInterface::class);
        $registryMock->method('createAdapterFromModel')->willReturn($mockAdapter);

        $manager = $this->createLlmServiceManager($this->extensionConfigStub, $this->loggerStub, $registryMock, $this->emptyMiddlewarePipeline(), self::createStub(CacheManagerInterface::class));

        $result = $manager->chatWithConfiguration(
            [['role' => 'user', 'content' => 'Hello']],
            $config,
        );

        self::assertSame($expectedResponse, $result);
    }

    public function theRunsOwnUidOutranksCallerSuppliedAgentRunMetadata(): void
    {
        // ADR-153: `$metadata` on this @api entry point is arbitrary caller
        // input, and `+` keeps the LEFT operand. The runtime's own identity has
        // to be that left operand — otherwise a caller passing both a run and
        // its own `agentRunUid` makes the governance row name a run that did
        // not make the call.
        $config = self::createStub(LlmConfiguration::class);
        $config
            ->method('getLlmModel')
            ->willReturn(self::createStub(Model::class));
        $config->method('getIdentifier')->willReturn('test-config');
        $config->method('toOptionsArray')->willReturn([]);
        $config
            ->method('getFallbackChainDTO')
            ->willReturn(FallbackChain::fromArray([]));

        $adapter = self::createStub(ProviderInterface::class);
        $adapter
            ->method('chatCompletion')
            ->willReturn(new CompletionResponse('ok', 'gpt-4o', new UsageStatistics(1, 1, 2)));
        $registry = self::createStub(ProviderAdapterRegistryInterface::class);
        $registry->method('createAdapterFromModel')->willReturn($adapter);

        $spy     = new RecordingMiddleware();
        $manager = $this->createLlmServiceManager(
            $this->extensionConfigStub,
            $this->loggerStub,
            $registry,
            new MiddlewarePipeline([$spy]),
            self::createStub(CacheManagerInterface::class),
            runPrivacy: self::createStub(
                RunProviderPrivacyInterface::class,
            ),
        );

        $manager->chatWithConfiguration(
            [['role' => 'user', 'content' => 'Hi']],
            $config,
            [GuardrailMiddleware::METADATA_AGENT_RUN_UID => 999],
            [],
            new AgentRunReference(91, 'c0ffee00-0000-4000-8000-000000000042'),
        );

        self::assertCount(1, $spy->calls);
        self::assertSame(
            91,
            $spy->calls[0]['metadata'][GuardrailMiddleware::METADATA_AGENT_RUN_UID],
        );
    }

    #[Test]
    public function chatWithConfigurationRedactsSecretsFromTheOutgoingPromptViaInputGuardrails(): void
    {
        $model  = self::createStub(Model::class);
        $config = self::createStub(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn($model);
        $config->method('getIdentifier')->willReturn('test-config');
        $config->method('toOptionsArray')->willReturn([]);

        $received    = null;
        $mockAdapter = $this->createMock(ProviderInterface::class);
        $mockAdapter->method('chatCompletion')->willReturnCallback(
            function (array $messages) use (&$received): CompletionResponse {
                $received = $messages;

                return new CompletionResponse('ok', 'gpt-4o', new UsageStatistics(1, 1, 2));
            },
        );

        $registryMock = self::createStub(ProviderAdapterRegistryInterface::class);
        $registryMock->method('createAdapterFromModel')->willReturn($mockAdapter);

        // A real SecretRedactionInputGuardrail: the prompt secret must be masked
        // before the adapter is called (ADR-087).
        $screener = new InputGuardrailScreener([new SecretRedactionInputGuardrail()]);
        $manager  = $this->createLlmServiceManager(
            $this->extensionConfigStub,
            $this->loggerStub,
            $registryMock,
            $this->emptyMiddlewarePipeline(),
            self::createStub(CacheManagerInterface::class),
            null,
            null,
            null,
            null,
            $screener,
        );

        $manager->chatWithConfiguration(
            [['role' => 'user', 'content' => 'my key is sk-abcdef0123456789ABCDEF ok']],
            $config,
        );

        self::assertIsArray($received);
        $joined = implode("\n", array_map(static fn (ChatMessage $m): string => $m->content, $received));
        self::assertStringContainsString('sk-***', $joined);
        self::assertStringNotContainsString('sk-abcdef0123456789ABCDEF', $joined);
    }

    #[Test]
    public function completeWithConfigurationRedactsSecretsFromTheRawPromptViaInputGuardrails(): void
    {
        $model  = self::createStub(Model::class);
        $config = self::createStub(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn($model);
        $config->method('getIdentifier')->willReturn('test-config');
        $config->method('toOptionsArray')->willReturn([]);

        $received    = null;
        $mockAdapter = $this->createMock(ProviderInterface::class);
        $mockAdapter->method('complete')->willReturnCallback(
            function (string $prompt) use (&$received): CompletionResponse {
                $received = $prompt;

                return new CompletionResponse('ok', 'gpt-4o', new UsageStatistics(1, 1, 2));
            },
        );

        $registryMock = self::createStub(ProviderAdapterRegistryInterface::class);
        $registryMock->method('createAdapterFromModel')->willReturn($mockAdapter);

        // The raw-string completion path also screens input (ADR-087) — it does
        // not funnel through chatWithConfiguration.
        $screener = new InputGuardrailScreener([new SecretRedactionInputGuardrail()]);
        $manager  = $this->createLlmServiceManager(
            $this->extensionConfigStub,
            $this->loggerStub,
            $registryMock,
            $this->emptyMiddlewarePipeline(),
            self::createStub(CacheManagerInterface::class),
            null,
            null,
            null,
            null,
            $screener,
        );

        $manager->completeWithConfiguration('my key is sk-abcdef0123456789ABCDEF ok', $config);

        self::assertIsString($received);
        self::assertStringContainsString('sk-***', $received);
        self::assertStringNotContainsString('sk-abcdef0123456789ABCDEF', $received);
    }

    #[Test]
    public function embedScreensEveryTextThroughTheInputGuardrails(): void
    {
        $preview  = 'a1b2c3d4e5f60718293a4b5c6d7e8f90';
        $pat      = 'ghp_abcdefghijklmnopqrstuvwxyz0123456789';
        $provider = new TestableProvider();
        $manager  = $this->managerWithInputScreener($provider);

        $manager->embed(["index https://site.example/?ADMCMD_prev={$preview}", "and {$pat}", 'plain text'], new EmbeddingOptions(provider: 'openai'));

        $sent = $provider->capturedEmbeddingInput;
        self::assertIsArray($sent);
        self::assertCount(3, $sent);
        $joined = implode("\n", $sent);
        self::assertStringContainsString('https://site.example/', $joined);
        self::assertStringNotContainsString($preview, $joined);
        self::assertStringNotContainsString($pat, $joined);
        self::assertSame('plain text', $sent[2]);
    }

    #[Test]
    public function embedScreensASingleTextThroughTheInputGuardrails(): void
    {
        $pat      = 'ghp_abcdefghijklmnopqrstuvwxyz0123456789';
        $provider = new TestableProvider();
        $manager  = $this->managerWithInputScreener($provider);

        $manager->embed("token {$pat}", new EmbeddingOptions(provider: 'openai'));

        self::assertIsString($provider->capturedEmbeddingInput);
        self::assertStringNotContainsString($pat, $provider->capturedEmbeddingInput);
    }

    #[Test]
    public function embedForConfigurationScreensTheInputThroughTheInputGuardrails(): void
    {
        $preview = 'a1b2c3d4e5f60718293a4b5c6d7e8f90';
        $pat     = 'ghp_abcdefghijklmnopqrstuvwxyz0123456789';
        $model   = self::createStub(Model::class);
        $config  = self::createStub(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn($model);
        $config->method('getIdentifier')->willReturn('embed-config');
        $config->method('getModelId')->willReturn('text-embedding-3-small');
        $config->method('toOptionsArray')->willReturn(['model' => 'text-embedding-3-small', 'provider' => 'openai']);

        $sent        = null;
        $mockAdapter = $this->createMock(ProviderInterface::class);
        $mockAdapter->method('supportsFeature')->willReturnCallback(
            static fn (string $feature): bool => $feature === 'embeddings',
        );
        $mockAdapter->method('embeddings')->willReturnCallback(
            function (string|array $input) use (&$sent): EmbeddingResponse {
                $sent = array_values(array_filter((array) $input, is_string(...)));

                return new EmbeddingResponse([[0.1]], 'text-embedding-3-small', new UsageStatistics(1, 0, 1), 'openai');
            },
        );

        $registryMock = self::createStub(ProviderAdapterRegistryInterface::class);
        $registryMock->method('createAdapterFromModel')->willReturn($mockAdapter);

        $manager = $this->createLlmServiceManager(
            $this->extensionConfigStub,
            $this->loggerStub,
            $registryMock,
            $this->emptyMiddlewarePipeline(),
            self::createStub(CacheManagerInterface::class),
            null,
            null,
            null,
            null,
            new InputGuardrailScreener([new SecretRedactionInputGuardrail()]),
        );

        $manager->embedForConfiguration(["page https://site.example/?ADMCMD_prev={$preview}", "key {$pat}"], $config);

        self::assertIsArray($sent);
        $joined = implode("\n", $sent);
        self::assertStringContainsString('https://site.example/', $joined);
        self::assertStringNotContainsString($preview, $joined);
        self::assertStringNotContainsString($pat, $joined);
    }

    #[Test]
    public function embedForConfigurationRunsOnlyTheGuardrailsTheConfigurationSelects(): void
    {
        $model  = self::createStub(Model::class);
        $config = self::createStub(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn($model);
        $config->method('getIdentifier')->willReturn('embed-config');
        $config->method('getModelId')->willReturn('text-embedding-3-small');
        $config->method('toOptionsArray')->willReturn(['model' => 'text-embedding-3-small', 'provider' => 'openai']);
        // The denying guardrail below is not in the selection, so it must not run.
        $config->method('getAllowedGuardrailsList')->willReturn(['some-other-guardrail']);

        $mockAdapter = $this->createMock(ProviderInterface::class);
        $mockAdapter->method('supportsFeature')->willReturnCallback(
            static fn (string $feature): bool => $feature === 'embeddings',
        );
        $mockAdapter->expects(self::once())->method('embeddings')->willReturn(
            new EmbeddingResponse([[0.1]], 'text-embedding-3-small', new UsageStatistics(1, 0, 1), 'openai'),
        );

        $registryMock = self::createStub(ProviderAdapterRegistryInterface::class);
        $registryMock->method('createAdapterFromModel')->willReturn($mockAdapter);

        $manager = $this->createLlmServiceManager(
            $this->extensionConfigStub,
            $this->loggerStub,
            $registryMock,
            $this->emptyMiddlewarePipeline(),
            self::createStub(CacheManagerInterface::class),
            null,
            null,
            null,
            null,
            $this->denyingInputScreener('not selected'),
        );

        $manager->embedForConfiguration('plain text', $config);
    }

    #[Test]
    public function chatScreensInputOnTheAdHocProviderKeyPath(): void
    {
        $provider = new TestableProvider();
        $manager  = $this->managerWithInputScreener($provider);

        $manager->chat([['role' => 'user', 'content' => 'key sk-abcdef0123456789ABCDEF end']], new ChatOptions(provider: 'openai'));

        $joined = $this->joinContents($provider->capturedMessages);
        self::assertStringContainsString('sk-***', $joined);
        self::assertStringNotContainsString('sk-abcdef0123456789ABCDEF', $joined);
    }

    #[Test]
    public function completeScreensInputOnTheAdHocProviderKeyPath(): void
    {
        $provider = new TestableProvider();
        $manager  = $this->managerWithInputScreener($provider);

        $manager->complete('key sk-abcdef0123456789ABCDEF end', new ChatOptions(provider: 'openai'));

        $joined = $this->joinContents($provider->capturedMessages);
        self::assertStringContainsString('sk-***', $joined);
        self::assertStringNotContainsString('sk-abcdef0123456789ABCDEF', $joined);
    }

    #[Test]
    public function chatWithToolsScreensInputOnTheAdHocProviderKeyPath(): void
    {
        $provider = new TestableToolProvider();
        $manager  = $this->managerWithInputScreener($provider);

        $manager->chatWithTools(
            [['role' => 'user', 'content' => 'key sk-abcdef0123456789ABCDEF end']],
            [],
            new ToolOptions(provider: 'openai-tools'),
        );

        $joined = $this->joinContents($provider->capturedMessages);
        self::assertStringContainsString('sk-***', $joined);
        self::assertStringNotContainsString('sk-abcdef0123456789ABCDEF', $joined);
    }

    #[Test]
    public function streamChatScreensInputOnTheAdHocProviderKeyPath(): void
    {
        $provider = new StubStreamingProvider();
        $manager  = $this->managerWithInputScreener($provider);

        iterator_to_array($manager->streamChat(
            [['role' => 'user', 'content' => 'key sk-abcdef0123456789ABCDEF end']],
            new ChatOptions(provider: 'mock'),
        ));

        $joined = $this->joinContents($provider->capturedMessages);
        self::assertStringContainsString('sk-***', $joined);
        self::assertStringNotContainsString('sk-abcdef0123456789ABCDEF', $joined);
    }

    #[Test]
    public function chatBlocksAndDoesNotCallTheProviderWhenAnAdHocInputGuardrailDenies(): void
    {
        $provider = new TestableProvider();
        $manager  = $this->managerWithInputScreener($provider, $this->denyingInputScreener('blocked prompt'));

        try {
            $manager->chat([['role' => 'user', 'content' => 'anything']], new ChatOptions(provider: 'openai'));
            self::fail('Expected GuardrailViolationException.');
        } catch (GuardrailViolationException $e) {
            self::assertSame('blocked prompt', $e->getMessage());
        }

        self::assertSame([], $provider->capturedMessages, 'A denied prompt must never reach the provider.');
    }

    #[Test]
    public function streamChatThrowsAtCallTimeWhenAnAdHocInputGuardrailDenies(): void
    {
        $provider = new StubStreamingProvider();
        $manager  = $this->managerWithInputScreener($provider, $this->denyingInputScreener('blocked stream'));

        // The DENY must throw synchronously on the streamChat() call — screenInput
        // runs before the $open closure, so an over-policy prompt never opens a
        // stream. (No iterator_to_array: the throw is at call time, not on drain.)
        $this->expectException(GuardrailViolationException::class);
        $manager->streamChat([['role' => 'user', 'content' => 'anything']], new ChatOptions(provider: 'mock'));
    }

    #[Test]
    public function chatLeavesACleanAdHocPromptUnchanged(): void
    {
        $provider = new TestableProvider();
        $manager  = $this->managerWithInputScreener($provider);

        $manager->chat([['role' => 'user', 'content' => 'a perfectly normal question']], new ChatOptions(provider: 'openai'));

        self::assertStringContainsString('a perfectly normal question', $this->joinContents($provider->capturedMessages));
    }

    #[Test]
    public function screensASecretInTheSystemPrompt(): void
    {
        $provider = new TestableProvider();
        $manager  = $this->managerWithInputScreener($provider);

        // The system prompt is prepended after user-message screening; it must be
        // screened too (ADR-089), not only the user turns.
        $manager->chat(
            [['role' => 'user', 'content' => 'hello']],
            new ChatOptions(systemPrompt: 'You hold key sk-abcdef0123456789ABCDEF now', provider: 'openai'),
        );

        $joined = $this->joinContents($provider->capturedMessages);
        self::assertStringContainsString('sk-***', $joined);
        self::assertStringNotContainsString('sk-abcdef0123456789ABCDEF', $joined);
    }

    #[Test]
    public function chatWithConfigurationScreensASecretInTheSystemPrompt(): void
    {
        $model  = self::createStub(Model::class);
        $config = self::createStub(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn($model);
        $config->method('getIdentifier')->willReturn('test-config');
        $config->method('toOptionsArray')->willReturn([]);

        $received    = null;
        $mockAdapter = $this->createMock(ProviderInterface::class);
        $mockAdapter->method('chatCompletion')->willReturnCallback(
            function (array $messages) use (&$received): CompletionResponse {
                $received = $messages;

                return new CompletionResponse('ok', 'gpt-4o', new UsageStatistics(1, 1, 2));
            },
        );
        $registryMock = self::createStub(ProviderAdapterRegistryInterface::class);
        $registryMock->method('createAdapterFromModel')->willReturn($mockAdapter);

        $screener = new InputGuardrailScreener([new SecretRedactionInputGuardrail()]);
        $manager  = $this->createLlmServiceManager(
            $this->extensionConfigStub,
            $this->loggerStub,
            $registryMock,
            $this->emptyMiddlewarePipeline(),
            self::createStub(CacheManagerInterface::class),
            null,
            null,
            null,
            null,
            $screener,
        );

        // The configuration-driven path (the dominant production path) must screen
        // the system prompt too, not only user turns (ADR-089).
        $manager->chatWithConfiguration(
            [['role' => 'user', 'content' => 'hello']],
            $config,
            [],
            ['system_prompt' => 'You hold key sk-abcdef0123456789ABCDEF now'],
        );

        self::assertIsArray($received);
        $joined = implode("\n", array_map(static fn (ChatMessage $m): string => $m->content, $received));
        self::assertStringContainsString('sk-***', $joined);
        self::assertStringNotContainsString('sk-abcdef0123456789ABCDEF', $joined);
    }

    #[Test]
    public function screensASecretInTheVisionTextPrompt(): void
    {
        $provider = new TestableVisionProvider();
        $manager  = $this->managerWithInputScreener($provider);

        $manager->vision(
            [
                VisionContent::text('describe this using key sk-abcdef0123456789ABCDEF'),
                VisionContent::imageUrl('https://example.com/x.png'),
            ],
            new VisionOptions(provider: 'openai-vision'),
        );

        $texts = array_map(
            static fn (VisionContent $c): string => $c->text ?? '',
            array_values(array_filter(
                $provider->capturedContent,
                static fn (VisionContent|array $c): bool => $c instanceof VisionContent && $c->isText(),
            )),
        );
        $joined = implode("\n", $texts);
        self::assertStringContainsString('sk-***', $joined);
        self::assertStringNotContainsString('sk-abcdef0123456789ABCDEF', $joined);

        // Non-text items pass through untouched (redaction must not drop the image).
        $images = array_values(array_filter(
            $provider->capturedContent,
            static fn (VisionContent|array $c): bool => $c instanceof VisionContent && !$c->isText(),
        ));
        self::assertCount(1, $images);
        self::assertSame('https://example.com/x.png', $images[0]->imageUrl);
    }

    private function managerWithInputScreener(TestableProvider $provider, ?InputGuardrailScreener $screener = null): LlmServiceManager
    {
        $manager = $this->createLlmServiceManager(
            $this->extensionConfigStub,
            $this->loggerStub,
            $this->adapterRegistryStub,
            $this->emptyMiddlewarePipeline(),
            self::createStub(CacheManagerInterface::class),
            null,
            null,
            null,
            null,
            $screener ?? new InputGuardrailScreener([new SecretRedactionInputGuardrail()]),
        );
        $manager->registerProvider($provider);

        return $manager;
    }

    private function denyingInputScreener(string $reason): InputGuardrailScreener
    {
        return new InputGuardrailScreener([
            new class ($reason) implements InputGuardrailInterface {
                use GuardrailIdentityDoubleTrait;

                public function __construct(private readonly string $reason) {}

                public function checkInput(string $text): GuardrailResult
                {
                    return GuardrailResult::deny($this->reason);
                }
            },
        ]);
    }

    /**
     * @param list<ChatMessage|array<string, mixed>> $messages
     */
    private function joinContents(array $messages): string
    {
        return implode("\n", array_map(
            static fn (ChatMessage|array $m): string => match (true) {
                $m instanceof ChatMessage        => $m->content,
                is_string($m['content'] ?? null) => $m['content'],
                default                          => '',
            },
            $messages,
        ));
    }

    /**
     * completeForConfiguration() takes chat()'s configuration route: it builds a
     * leading system message from the option's system prompt and a trailing user
     * message from the prompt, then dispatches through the chat adapter — not the
     * raw ``complete`` provider operation.
     */
    #[Test]
    public function completeForConfigurationBuildsChatMessagesAndReturnsAdapterResponse(): void
    {
        $model  = self::createStub(Model::class);
        $config = self::createStub(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn($model);
        $config->method('getIdentifier')->willReturn('test-config');
        $config->method('toOptionsArray')->willReturn([]);

        $expectedResponse = new CompletionResponse(
            content: 'Configured completion',
            model: 'gpt-4o',
            usage: new UsageStatistics(10, 5, 15),
            finishReason: 'stop',
            provider: 'test',
        );

        $mockAdapter = $this->createMock(ProviderInterface::class);
        $mockAdapter->expects(self::once())
            ->method('chatCompletion')
            ->with(
                self::callback(static function (array $messages): bool {
                    $first = $messages[0] ?? null;
                    $last  = $messages[array_key_last($messages)] ?? null;

                    return $first instanceof ChatMessage
                        && $first->isSystem()
                        && $first->content === 'Sys prompt'
                        && $last instanceof ChatMessage
                        && $last->isUser()
                        && $last->content === 'Do the thing';
                }),
                self::anything(),
            )
            ->willReturn($expectedResponse);

        $registryMock = self::createStub(ProviderAdapterRegistryInterface::class);
        $registryMock->method('createAdapterFromModel')->willReturn($mockAdapter);

        $manager = $this->createLlmServiceManager($this->extensionConfigStub, $this->loggerStub, $registryMock, $this->emptyMiddlewarePipeline(), self::createStub(CacheManagerInterface::class));

        $result = $manager->completeForConfiguration('Do the thing', $config, new ChatOptions(systemPrompt: 'Sys prompt'));

        self::assertSame($expectedResponse, $result);
    }

    /**
     * A configuration's stored system prompt must reach the adapter as a
     * leading system message — the adapters read the system instruction from
     * the message list, not from options['system_prompt'].
     */
    #[Test]
    public function chatWithConfigurationInjectsConfiguredSystemPrompt(): void
    {
        $model  = self::createStub(Model::class);
        $config = self::createStub(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn($model);
        $config->method('getIdentifier')->willReturn('test-config');
        $config->method('toOptionsArray')->willReturn(['temperature' => 0.7, 'system_prompt' => 'You are helpful']);

        $expectedResponse = new CompletionResponse(
            content: 'ok',
            model: 'gpt-4o',
            usage: new UsageStatistics(10, 5, 15),
            finishReason: 'stop',
            provider: 'test',
        );

        $mockAdapter = $this->createMock(ProviderInterface::class);
        $mockAdapter->expects(self::once())
            ->method('chatCompletion')
            ->with(
                [
                    ChatMessage::system('You are helpful'),
                    ChatMessage::fromArray(['role' => 'user', 'content' => 'Hello']),
                ],
                ['temperature' => 0.7, 'system_prompt' => 'You are helpful'],
            )
            ->willReturn($expectedResponse);

        $registryMock = self::createStub(ProviderAdapterRegistryInterface::class);
        $registryMock->method('createAdapterFromModel')->willReturn($mockAdapter);

        $manager = $this->createLlmServiceManager($this->extensionConfigStub, $this->loggerStub, $registryMock, $this->emptyMiddlewarePipeline(), self::createStub(CacheManagerInterface::class));

        $manager->chatWithConfiguration([['role' => 'user', 'content' => 'Hello']], $config);
    }

    /**
     * An explicit system message supplied by the caller wins over the
     * configuration's stored system prompt (per-call precedence).
     */
    #[Test]
    public function chatWithConfigurationKeepsExplicitSystemMessageOverConfigPrompt(): void
    {
        $model  = self::createStub(Model::class);
        $config = self::createStub(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn($model);
        $config->method('getIdentifier')->willReturn('test-config');
        $config->method('toOptionsArray')->willReturn(['system_prompt' => 'Config prompt']);

        $expectedResponse = new CompletionResponse(
            content: 'ok',
            model: 'gpt-4o',
            usage: new UsageStatistics(10, 5, 15),
            finishReason: 'stop',
            provider: 'test',
        );

        $mockAdapter = $this->createMock(ProviderInterface::class);
        $mockAdapter->expects(self::once())
            ->method('chatCompletion')
            ->with(
                [
                    ChatMessage::fromArray(['role' => 'system', 'content' => 'Caller prompt']),
                    ChatMessage::fromArray(['role' => 'user', 'content' => 'Hello']),
                ],
                ['system_prompt' => 'Config prompt'],
            )
            ->willReturn($expectedResponse);

        $registryMock = self::createStub(ProviderAdapterRegistryInterface::class);
        $registryMock->method('createAdapterFromModel')->willReturn($mockAdapter);

        $manager = $this->createLlmServiceManager($this->extensionConfigStub, $this->loggerStub, $registryMock, $this->emptyMiddlewarePipeline(), self::createStub(CacheManagerInterface::class));

        $manager->chatWithConfiguration(
            [
                ['role' => 'system', 'content' => 'Caller prompt'],
                ['role' => 'user', 'content' => 'Hello'],
            ],
            $config,
        );
    }

    /**
     * When the configuration emits no max_tokens (stored value 0 = unset),
     * the resolved model's max_output_tokens fills the gap (#390).
     */
    #[Test]
    public function chatWithConfigurationUsesModelMaxOutputTokensWhenConfigurationUnset(): void
    {
        $model = self::createStub(Model::class);
        $model->method('getMaxOutputTokens')->willReturn(8192);
        $config = self::createStub(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn($model);
        $config->method('getIdentifier')->willReturn('test-config');
        $config->method('toOptionsArray')->willReturn(['temperature' => 0.7]);

        $expectedResponse = new CompletionResponse(
            content: 'ok',
            model: 'gpt-4o',
            usage: new UsageStatistics(10, 5, 15),
            finishReason: 'stop',
            provider: 'test',
        );

        $mockAdapter = $this->createMock(ProviderInterface::class);
        $mockAdapter->expects(self::once())
            ->method('chatCompletion')
            ->with(
                [ChatMessage::fromArray(['role' => 'user', 'content' => 'Hello'])],
                ['temperature' => 0.7, 'max_tokens' => 8192],
            )
            ->willReturn($expectedResponse);

        $registryMock = self::createStub(ProviderAdapterRegistryInterface::class);
        $registryMock->method('createAdapterFromModel')->willReturn($mockAdapter);

        $manager = $this->createLlmServiceManager($this->extensionConfigStub, $this->loggerStub, $registryMock, $this->emptyMiddlewarePipeline(), self::createStub(CacheManagerInterface::class));

        $manager->chatWithConfiguration([['role' => 'user', 'content' => 'Hello']], $config);
    }

    /**
     * A configuration's stored max_tokens (> 0) wins over the model's
     * max_output_tokens (#390 precedence, tier 2 over tier 3).
     */
    #[Test]
    public function chatWithConfigurationConfigurationMaxTokensWinsOverModelDefault(): void
    {
        $model = self::createStub(Model::class);
        $model->method('getMaxOutputTokens')->willReturn(8192);
        $config = self::createStub(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn($model);
        $config->method('getIdentifier')->willReturn('test-config');
        $config->method('toOptionsArray')->willReturn(['max_tokens' => 2000]);

        $expectedResponse = new CompletionResponse(
            content: 'ok',
            model: 'gpt-4o',
            usage: new UsageStatistics(10, 5, 15),
            finishReason: 'stop',
            provider: 'test',
        );

        $mockAdapter = $this->createMock(ProviderInterface::class);
        $mockAdapter->expects(self::once())
            ->method('chatCompletion')
            ->with(
                [ChatMessage::fromArray(['role' => 'user', 'content' => 'Hello'])],
                ['max_tokens' => 2000],
            )
            ->willReturn($expectedResponse);

        $registryMock = self::createStub(ProviderAdapterRegistryInterface::class);
        $registryMock->method('createAdapterFromModel')->willReturn($mockAdapter);

        $manager = $this->createLlmServiceManager($this->extensionConfigStub, $this->loggerStub, $registryMock, $this->emptyMiddlewarePipeline(), self::createStub(CacheManagerInterface::class));

        $manager->chatWithConfiguration([['role' => 'user', 'content' => 'Hello']], $config);
    }

    /**
     * An explicit per-call max_tokens override wins over both the
     * configuration and the model (#390 precedence, tier 1).
     */
    #[Test]
    public function chatWithConfigurationExplicitOverrideWinsOverConfigurationAndModel(): void
    {
        $model = self::createStub(Model::class);
        $model->method('getMaxOutputTokens')->willReturn(8192);
        $config = self::createStub(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn($model);
        $config->method('getIdentifier')->willReturn('test-config');
        $config->method('toOptionsArray')->willReturn(['max_tokens' => 2000]);

        $expectedResponse = new CompletionResponse(
            content: 'ok',
            model: 'gpt-4o',
            usage: new UsageStatistics(10, 5, 15),
            finishReason: 'stop',
            provider: 'test',
        );

        $mockAdapter = $this->createMock(ProviderInterface::class);
        $mockAdapter->expects(self::once())
            ->method('chatCompletion')
            ->with(
                [ChatMessage::fromArray(['role' => 'user', 'content' => 'Hello'])],
                ['max_tokens' => 500],
            )
            ->willReturn($expectedResponse);

        $registryMock = self::createStub(ProviderAdapterRegistryInterface::class);
        $registryMock->method('createAdapterFromModel')->willReturn($mockAdapter);

        $manager = $this->createLlmServiceManager($this->extensionConfigStub, $this->loggerStub, $registryMock, $this->emptyMiddlewarePipeline(), self::createStub(CacheManagerInterface::class));

        $manager->chatWithConfiguration([['role' => 'user', 'content' => 'Hello']], $config, [], ['max_tokens' => 500]);
    }

    /**
     * An explicit max_tokens above what the model can produce is capped at the
     * model's max_output_tokens: the provider would refuse it (ADR-209).
     */
    #[Test]
    public function chatWithConfigurationCapsAnExplicitOverrideAtTheModelLimit(): void
    {
        $model = self::createStub(Model::class);
        $model->method('getMaxOutputTokens')->willReturn(8192);
        $config = self::createStub(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn($model);
        $config->method('getIdentifier')->willReturn('test-config');
        $config->method('toOptionsArray')->willReturn([]);

        $expectedResponse = new CompletionResponse(
            content: 'ok',
            model: 'gpt-4o',
            usage: new UsageStatistics(10, 5, 15),
            finishReason: 'stop',
            provider: 'test',
        );

        $mockAdapter = $this->createMock(ProviderInterface::class);
        $mockAdapter->expects(self::once())
            ->method('chatCompletion')
            ->with(
                [ChatMessage::fromArray(['role' => 'user', 'content' => 'Hello'])],
                ['max_tokens' => 8192],
            )
            ->willReturn($expectedResponse);

        $registryMock = self::createStub(ProviderAdapterRegistryInterface::class);
        $registryMock->method('createAdapterFromModel')->willReturn($mockAdapter);

        $manager = $this->createLlmServiceManager($this->extensionConfigStub, $this->loggerStub, $registryMock, $this->emptyMiddlewarePipeline(), self::createStub(CacheManagerInterface::class));

        $manager->chatWithConfiguration([['role' => 'user', 'content' => 'Hello']], $config, [], ['max_tokens' => 9000]);
    }

    /**
     * With the model's limit unknown (0) nothing is capped.
     */
    #[Test]
    public function chatWithConfigurationKeepsAnExplicitOverrideWhenTheModelLimitIsUnknown(): void
    {
        $model = self::createStub(Model::class);
        $model->method('getMaxOutputTokens')->willReturn(0);
        $config = self::createStub(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn($model);
        $config->method('getIdentifier')->willReturn('test-config');
        $config->method('toOptionsArray')->willReturn([]);

        $expectedResponse = new CompletionResponse(
            content: 'ok',
            model: 'gpt-4o',
            usage: new UsageStatistics(10, 5, 15),
            finishReason: 'stop',
            provider: 'test',
        );

        $mockAdapter = $this->createMock(ProviderInterface::class);
        $mockAdapter->expects(self::once())
            ->method('chatCompletion')
            ->with(
                [ChatMessage::fromArray(['role' => 'user', 'content' => 'Hello'])],
                ['max_tokens' => 9000],
            )
            ->willReturn($expectedResponse);

        $registryMock = self::createStub(ProviderAdapterRegistryInterface::class);
        $registryMock->method('createAdapterFromModel')->willReturn($mockAdapter);

        $manager = $this->createLlmServiceManager($this->extensionConfigStub, $this->loggerStub, $registryMock, $this->emptyMiddlewarePipeline(), self::createStub(CacheManagerInterface::class));

        $manager->chatWithConfiguration([['role' => 'user', 'content' => 'Hello']], $config, [], ['max_tokens' => 9000]);
    }

    /**
     * An explicit per-call max_tokens of 0 means "unset" like everywhere
     * else in the #390 contract — it must fall through to the model default
     * instead of sending a 0 the provider API would reject.
     */
    #[Test]
    public function chatWithConfigurationZeroOverrideFallsBackToModelDefault(): void
    {
        $model = self::createStub(Model::class);
        $model->method('getMaxOutputTokens')->willReturn(8192);
        $config = self::createStub(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn($model);
        $config->method('getIdentifier')->willReturn('test-config');
        $config->method('toOptionsArray')->willReturn(['max_tokens' => 2000]);

        $expectedResponse = new CompletionResponse(
            content: 'ok',
            model: 'gpt-4o',
            usage: new UsageStatistics(10, 5, 15),
            finishReason: 'stop',
            provider: 'test',
        );

        $mockAdapter = $this->createMock(ProviderInterface::class);
        $mockAdapter->expects(self::once())
            ->method('chatCompletion')
            ->with(
                [ChatMessage::fromArray(['role' => 'user', 'content' => 'Hello'])],
                ['max_tokens' => 8192],
            )
            ->willReturn($expectedResponse);

        $registryMock = self::createStub(ProviderAdapterRegistryInterface::class);
        $registryMock->method('createAdapterFromModel')->willReturn($mockAdapter);

        $manager = $this->createLlmServiceManager($this->extensionConfigStub, $this->loggerStub, $registryMock, $this->emptyMiddlewarePipeline(), self::createStub(CacheManagerInterface::class));

        $manager->chatWithConfiguration([['role' => 'user', 'content' => 'Hello']], $config, [], ['max_tokens' => 0]);
    }

    /**
     * Neither configuration nor model define a cap → no max_tokens key is
     * sent, so the provider's own hardcoded default applies (#390 tier 4).
     */
    #[Test]
    public function chatWithConfigurationSendsNoMaxTokensWhenNothingConfigured(): void
    {
        $model = self::createStub(Model::class);
        $model->method('getMaxOutputTokens')->willReturn(0);
        $config = self::createStub(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn($model);
        $config->method('getIdentifier')->willReturn('test-config');
        $config->method('toOptionsArray')->willReturn(['temperature' => 0.7]);

        $expectedResponse = new CompletionResponse(
            content: 'ok',
            model: 'gpt-4o',
            usage: new UsageStatistics(10, 5, 15),
            finishReason: 'stop',
            provider: 'test',
        );

        $mockAdapter = $this->createMock(ProviderInterface::class);
        $mockAdapter->expects(self::once())
            ->method('chatCompletion')
            ->with(
                [ChatMessage::fromArray(['role' => 'user', 'content' => 'Hello'])],
                ['temperature' => 0.7],
            )
            ->willReturn($expectedResponse);

        $registryMock = self::createStub(ProviderAdapterRegistryInterface::class);
        $registryMock->method('createAdapterFromModel')->willReturn($mockAdapter);

        $manager = $this->createLlmServiceManager($this->extensionConfigStub, $this->loggerStub, $registryMock, $this->emptyMiddlewarePipeline(), self::createStub(CacheManagerInterface::class));

        $manager->chatWithConfiguration([['role' => 'user', 'content' => 'Hello']], $config);
    }

    /**
     * The tool-calling closure applies the same model default (#390).
     */
    #[Test]
    public function chatWithToolsForConfigurationUsesModelMaxOutputTokensWhenConfigurationUnset(): void
    {
        $model = self::createStub(Model::class);
        $model->method('getMaxOutputTokens')->willReturn(8192);
        $config = self::createStub(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn($model);
        $config->method('getIdentifier')->willReturn('test-config');
        $config->method('toOptionsArray')->willReturn(['temperature' => 0.7]);

        $toolProvider = new TestableToolProvider();
        $registryMock = self::createStub(ProviderAdapterRegistryInterface::class);
        $registryMock->method('createAdapterFromModel')->willReturn($toolProvider);

        $manager = $this->createLlmServiceManager($this->extensionConfigStub, $this->loggerStub, $registryMock, $this->emptyMiddlewarePipeline(), self::createStub(CacheManagerInterface::class));

        $manager->chatWithToolsForConfiguration(
            [['role' => 'user', 'content' => 'Hello']],
            [new ToolSpec(name: 'echo', description: 'echoes input', parameters: [])],
            $config,
        );

        self::assertSame(8192, $toolProvider->getLastOptions()['max_tokens']);
    }

    #[Test]
    public function completeWithConfigurationUsesAdapter(): void
    {
        $model  = self::createStub(Model::class);
        $config = self::createStub(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn($model);
        $config->method('getIdentifier')->willReturn('test-config');
        $config->method('toOptionsArray')->willReturn(['temperature' => 0.5]);

        $expectedResponse = new CompletionResponse(
            content: 'Completed text',
            model: 'gpt-4o',
            usage: new UsageStatistics(10, 5, 15),
            finishReason: 'stop',
            provider: 'test',
        );

        $mockAdapter = $this->createMock(ProviderInterface::class);
        $mockAdapter->expects(self::once())
            ->method('complete')
            ->with('Test prompt', ['temperature' => 0.5])
            ->willReturn($expectedResponse);

        $registryMock = self::createStub(ProviderAdapterRegistryInterface::class);
        $registryMock->method('createAdapterFromModel')->willReturn($mockAdapter);

        $manager = $this->createLlmServiceManager($this->extensionConfigStub, $this->loggerStub, $registryMock, $this->emptyMiddlewarePipeline(), self::createStub(CacheManagerInterface::class));

        $result = $manager->completeWithConfiguration('Test prompt', $config);

        self::assertSame($expectedResponse, $result);
    }

    #[Test]
    public function embedForConfigurationUsesAdapterWithConfigurationModel(): void
    {
        $model  = self::createStub(Model::class);
        $config = self::createStub(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn($model);
        $config->method('getIdentifier')->willReturn('embed-config');
        $config->method('getModelId')->willReturn('text-embedding-3-small');
        $config->method('toOptionsArray')->willReturn(['model' => 'text-embedding-3-small', 'provider' => 'openai']);

        $providerResponse = new EmbeddingResponse(
            embeddings: [[0.1, 0.2, 0.3]],
            model: 'text-embedding-3-small',
            usage: new UsageStatistics(5, 0, 5),
            provider: 'openai',
        );

        $capturedOptions = [];
        $mockAdapter     = $this->createMock(ProviderInterface::class);
        $mockAdapter->method('supportsFeature')->willReturnCallback(
            static fn (string $feature): bool => $feature === 'embeddings',
        );
        $mockAdapter->expects(self::once())
            ->method('embeddings')
            ->willReturnCallback(
                function (string|array $input, array $options) use (&$capturedOptions, $providerResponse): EmbeddingResponse {
                    self::assertSame('Some text', $input);
                    $capturedOptions = $options;

                    return $providerResponse;
                },
            );

        $registryMock = self::createStub(ProviderAdapterRegistryInterface::class);
        $registryMock->method('createAdapterFromModel')->willReturn($mockAdapter);

        $manager = $this->createLlmServiceManager($this->extensionConfigStub, $this->loggerStub, $registryMock, $this->emptyMiddlewarePipeline(), self::createStub(CacheManagerInterface::class));

        $result = $manager->embedForConfiguration('Some text', $config);

        // Typed response is reconstructed from the array-shaped pipeline
        // payload (cache round-trip contract) — compare values, not identity.
        self::assertSame([[0.1, 0.2, 0.3]], $result->embeddings);
        self::assertSame('text-embedding-3-small', $result->model);
        // Configuration's model drives the call when the options carry none;
        // the provider key is stripped before dispatch.
        self::assertSame('text-embedding-3-small', $capturedOptions['model']);
        self::assertArrayNotHasKey('provider', $capturedOptions);
    }

    #[Test]
    public function embedForConfigurationHonoursOptionsModelOverride(): void
    {
        $model  = self::createStub(Model::class);
        $config = self::createStub(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn($model);
        $config->method('getIdentifier')->willReturn('embed-config');
        $config->method('getModelId')->willReturn('config-model');
        $config->method('toOptionsArray')->willReturn(['model' => 'config-model']);

        $capturedOptions = [];
        $mockAdapter     = $this->createMock(ProviderInterface::class);
        $mockAdapter->method('supportsFeature')->willReturnCallback(
            static fn (string $feature): bool => $feature === 'embeddings',
        );
        $mockAdapter->method('embeddings')->willReturnCallback(
            function (string|array $input, array $options) use (&$capturedOptions): EmbeddingResponse {
                $capturedOptions = $options;

                return new EmbeddingResponse(
                    embeddings: [[0.4]],
                    model: 'override-model',
                    usage: new UsageStatistics(1, 0, 1),
                    provider: 'openai',
                );
            },
        );

        $registryMock = self::createStub(ProviderAdapterRegistryInterface::class);
        $registryMock->method('createAdapterFromModel')->willReturn($mockAdapter);

        $manager = $this->createLlmServiceManager($this->extensionConfigStub, $this->loggerStub, $registryMock, $this->emptyMiddlewarePipeline(), self::createStub(CacheManagerInterface::class));

        $manager->embedForConfiguration('text', $config, (new EmbeddingOptions())->withModel('override-model'));

        // Per-call options win over the configuration's stored model id.
        self::assertSame('override-model', $capturedOptions['model']);
    }

    /**
     * A cache hit never reaches the terminal. The resolution made for the
     * cache key is the only one of the call, so it must land on the call's
     * telemetry signals, or the row of a criteria-mode configuration names no
     * model.
     */
    #[Test]
    public function embedForConfigurationRecordsTheCacheKeyResolutionForACacheHit(): void
    {
        $embeddingModel = self::createStub(Model::class);
        $embeddingModel->method('getModelId')->willReturn('embedding-model');

        $config = self::createStub(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn(null);
        $config->method('getIdentifier')->willReturn('nr_ai_search.embeddings');
        $config->method('getModelId')->willReturn('');
        $config->method('toOptionsArray')->willReturn([]);

        $selection = self::createStub(ModelSelectionServiceInterface::class);
        $selection->method('resolveModelForCall')->willReturn(ModelResolution::withoutDecision($embeddingModel));

        /** @var ArrayObject<int, ProviderCallContext> $seen */
        $seen = new ArrayObject();
        $hit  = new class ($seen) implements ProviderMiddlewareInterface {
            /**
             * @param ArrayObject<int, ProviderCallContext> $seen
             */
            public function __construct(private readonly ArrayObject $seen) {}

            public function handle(ProviderCallContext $context, callable $next): mixed
            {
                $this->seen->append($context);

                return (new EmbeddingResponse([[0.1]], 'embedding-model', new UsageStatistics(1, 0, 1), 'openai'))->toArray();
            }
        };

        $registryStub = self::createStub(ProviderAdapterRegistryInterface::class);
        $manager      = $this->createLlmServiceManager($this->extensionConfigStub, $this->loggerStub, $registryStub, new MiddlewarePipeline([$hit]), self::createStub(CacheManagerInterface::class), null, null, $selection);

        $manager->embedForConfiguration('text', $config, new EmbeddingOptions(cacheTtl: 600));

        self::assertCount(1, $seen);
        $context = $seen->getArrayCopy()[0];
        self::assertSame('embedding-model', $context->telemetrySignals->resolvedModelOf('nr_ai_search.embeddings'));
        // The record itself goes along: it prices a criteria-mode call (ADR-256).
        self::assertSame($embeddingModel, $context->telemetrySignals->resolvedModelRecordOf('nr_ai_search.embeddings'));
    }

    #[Test]
    public function embedForConfigurationResolvesTheSameModelForTheCacheKeyAndTheCall(): void
    {
        // A criteria-mode configuration is resolved TWICE per embedding call:
        // once outside the pipeline to build the cache key, once inside the
        // terminal to pick the adapter. Both must pass the same operation —
        // if they could disagree, entries stored under model A would be served
        // to a call that ran against model B (ADR-138).
        $embeddingModel = self::createStub(Model::class);
        $embeddingModel->method('getModelId')->willReturn('embedding-model');
        $otherModel = self::createStub(Model::class);
        $otherModel->method('getModelId')->willReturn('some-other-model');

        $config = self::createStub(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn(null);
        $config->method('getIdentifier')->willReturn('nr_ai_search.embeddings');
        // Criteria mode carries no model relation, so the cache key has to
        // resolve rather than read the id off the configuration.
        $config->method('getModelId')->willReturn('');
        $config->method('toOptionsArray')->willReturn([]);

        $resolutions = [];
        $selection   = self::createStub(ModelSelectionServiceInterface::class);
        $selection->method('resolveModelForCall')->willReturnCallback(
            static function (LlmConfiguration $configuration, ?ProviderOperation $operation) use (
                &$resolutions,
                $embeddingModel,
                $otherModel,
            ): ModelResolution {
                // Distinct models per operation, so a site that forgets to pass
                // the operation resolves visibly differently.
                $model         = $operation === ProviderOperation::Embedding ? $embeddingModel : $otherModel;
                $resolutions[] = ['operation' => $operation, 'model' => $model];

                return ModelResolution::withoutDecision($model);
            },
        );

        $adapterModels = [];
        $mockAdapter   = $this->createMock(ProviderInterface::class);
        $mockAdapter->method('supportsFeature')->willReturnCallback(
            static fn (string $feature): bool => $feature === 'embeddings',
        );
        $mockAdapter->method('embeddings')->willReturn(new EmbeddingResponse(
            embeddings: [[0.1]],
            model: 'embedding-model',
            usage: new UsageStatistics(1, 0, 1),
            provider: 'openai',
        ));

        $registryStub = self::createStub(ProviderAdapterRegistryInterface::class);
        $registryStub->method('createAdapterFromModel')->willReturnCallback(
            static function (Model $model) use (&$adapterModels, $mockAdapter): ProviderInterface {
                $adapterModels[] = $model;

                return $mockAdapter;
            },
        );

        $manager = $this->createLlmServiceManager($this->extensionConfigStub, $this->loggerStub, $registryStub, $this->emptyMiddlewarePipeline(), self::createStub(CacheManagerInterface::class), null, null, $selection);

        $manager->embedForConfiguration('text', $config, new EmbeddingOptions(cacheTtl: 600));

        // One resolution: the terminal takes over the one the cache key was
        // built from (ADR-256), so the two cannot disagree.
        self::assertCount(1, $resolutions, 'Expected the cache-key resolution only.');
        self::assertSame(
            ProviderOperation::Embedding,
            $resolutions[0]['operation'],
            'The cache-key resolution ran without the operation.',
        );
        self::assertSame([$embeddingModel], $adapterModels);
    }

    #[Test]
    public function embedForConfigurationRunsTheModelItsCacheKeyNames(): void
    {
        // A selection that answers differently on its second call — the call
        // history or provider health changed in between.
        $first = self::createStub(Model::class);
        $first->method('getModelId')->willReturn('first');
        $second = self::createStub(Model::class);
        $second->method('getModelId')->willReturn('second');

        $config = self::createStub(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn(null);
        $config->method('getIdentifier')->willReturn('routed.embeddings');
        $config->method('getModelId')->willReturn('');
        $config->method('toOptionsArray')->willReturn([]);

        $answers   = [$first, $second];
        $selection = self::createStub(ModelSelectionServiceInterface::class);
        $selection->method('resolveModelForCall')->willReturnCallback(
            static function () use (&$answers): ModelResolution {
                return ModelResolution::withoutDecision(array_shift($answers) ?? throw new LogicException('resolved too often', 8981134196));
            },
        );

        $adapter = $this->createMock(ProviderInterface::class);
        $adapter->method('supportsFeature')->willReturn(true);
        $adapter->method('embeddings')->willReturn(new EmbeddingResponse([[0.1]], 'first', new UsageStatistics(1, 0, 1), 'openai'));

        $adapterModels = [];
        $registry      = self::createStub(ProviderAdapterRegistryInterface::class);
        $registry->method('createAdapterFromModel')->willReturnCallback(
            static function (Model $model) use (&$adapterModels, $adapter): ProviderInterface {
                $adapterModels[] = $model;

                return $adapter;
            },
        );

        $manager = $this->createLlmServiceManager($this->extensionConfigStub, $this->loggerStub, $registry, $this->emptyMiddlewarePipeline(), self::createStub(CacheManagerInterface::class), null, null, $selection);
        $manager->embedForConfiguration('text', $config, new EmbeddingOptions(cacheTtl: 600));

        self::assertSame([$first], $adapterModels);
    }

    /**
     * A criteria-mode configuration can keep its model relation: the backend
     * form only hides model_uid in criteria mode, and switching the mode does
     * not clear it. The call runs on the model the criteria select, so the
     * cache key and the call options must name that model, not the retained
     * one; otherwise one model's vectors are stored and served under another
     * model's key (ADR-138).
     */
    #[Test]
    public function embedForConfigurationRunsTheSelectedModelOfACriteriaModeConfigurationWithARetainedRelation(): void
    {
        $selected = self::createStub(Model::class);
        $selected->method('getModelId')->willReturn('model-b');

        $run = $this->runCriteriaModeEmbedding(true, $selected);

        self::assertSame(1, $run['resolutions'], 'Expected the cache-key resolution only.');
        self::assertSame([$selected], $run['adapterModels']);
        self::assertSame('model-b', $run['keyModel']);
        self::assertSame('model-b', $run['callOptions']['model'] ?? null);
    }

    #[Test]
    public function embedForConfigurationKeysACriteriaModeConfigurationByTheSelectedModelNotTheRetainedRelation(): void
    {
        $modelB = self::createStub(Model::class);
        $modelB->method('getModelId')->willReturn('model-b');
        $modelC = self::createStub(Model::class);
        $modelC->method('getModelId')->willReturn('model-c');

        $retainedB = $this->runCriteriaModeEmbedding(true, $modelB)['cacheKey'];
        $retainedC = $this->runCriteriaModeEmbedding(true, $modelC)['cacheKey'];
        $withoutB  = $this->runCriteriaModeEmbedding(false, $modelB)['cacheKey'];

        self::assertNotSame($retainedB, $retainedC, 'The key must change with the selected model.');
        self::assertSame($withoutB, $retainedB, 'A retained relation must not change the key.');
    }

    /**
     * @return array{cacheKey: string, keyModel: mixed, resolutions: int, adapterModels: list<Model>, callOptions: array<mixed>}
     */
    private function runCriteriaModeEmbedding(bool $retainedRelation, Model $selected): array
    {
        $retained = self::createStub(Model::class);
        $retained->method('getModelId')->willReturn('model-a');

        $config = self::createStub(LlmConfiguration::class);
        $config->method('usesCriteriaSelection')->willReturn(true);
        $config->method('getIdentifier')->willReturn('routed.embeddings');
        $config->method('getLlmModel')->willReturn($retainedRelation ? $retained : null);
        $config->method('getModelId')->willReturn($retainedRelation ? 'model-a' : '');
        $config->method('toOptionsArray')->willReturn($retainedRelation ? ['model' => 'model-a'] : []);
        $config->method('getFallbackChainDTO')->willReturn(FallbackChain::fromArray([]));

        $resolutions = 0;
        $selection   = self::createStub(ModelSelectionServiceInterface::class);
        $selection->method('resolveModelForCall')->willReturnCallback(
            static function () use (&$resolutions, $selected): ModelResolution {
                ++$resolutions;

                return ModelResolution::withoutDecision($selected);
            },
        );

        $callOptions = [];
        $adapter     = self::createStub(ProviderInterface::class);
        $adapter->method('supportsFeature')->willReturn(true);
        $adapter->method('embeddings')->willReturnCallback(
            static function (string|array $input, array $options) use (&$callOptions): EmbeddingResponse {
                $callOptions = $options;

                return new EmbeddingResponse([[0.1]], 'any', new UsageStatistics(1, 0, 1), 'openai');
            },
        );

        $adapterModels = [];
        $registry      = self::createStub(ProviderAdapterRegistryInterface::class);
        $registry->method('createAdapterFromModel')->willReturnCallback(
            static function (Model $model) use (&$adapterModels, $adapter): ProviderInterface {
                $adapterModels[] = $model;

                return $adapter;
            },
        );

        // The key is the JSON of its payload, so it differs exactly when the
        // payload does.
        $keyModel = null;
        $cache    = self::createStub(CacheManagerInterface::class);
        $cache->method('generateCacheKey')->willReturnCallback(
            static function (string $namespace, string $operation, array $payload) use (&$keyModel): string {
                $keyModel = $payload['model'] ?? null;

                return $namespace . '|' . $operation . '|' . json_encode($payload, JSON_THROW_ON_ERROR);
            },
        );
        $cache->method('sanitizeCacheTag')->willReturnArgument(0);

        $spy     = new RecordingMiddleware();
        $manager = $this->createLlmServiceManager($this->extensionConfigStub, $this->loggerStub, $registry, new MiddlewarePipeline([$spy]), $cache, null, null, $selection);
        $manager->embedForConfiguration('text', $config, new EmbeddingOptions(cacheTtl: 600));

        $cacheKey = $spy->calls[0]['metadata'][CacheMiddleware::METADATA_CACHE_KEY] ?? null;
        self::assertIsString($cacheKey);

        return [
            'cacheKey'      => $cacheKey,
            'keyModel'      => $keyModel,
            'resolutions'   => $resolutions,
            'adapterModels' => $adapterModels,
            'callOptions'   => $callOptions,
        ];
    }

    /**
     * When the caller's EmbeddingOptions leave dimensions unset, the resolved
     * model's dimensions fill the gap (#390).
     */
    #[Test]
    public function embedForConfigurationUsesModelDimensionsWhenOptionsUnset(): void
    {
        $model = self::createStub(Model::class);
        $model->method('getDimensions')->willReturn(1024);
        $config = self::createStub(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn($model);
        $config->method('getIdentifier')->willReturn('embed-config');
        $config->method('getModelId')->willReturn('text-embedding-3-small');
        $config->method('toOptionsArray')->willReturn(['model' => 'text-embedding-3-small']);

        $capturedOptions = [];
        $mockAdapter     = $this->createMock(ProviderInterface::class);
        $mockAdapter->method('supportsFeature')->willReturnCallback(
            static fn (string $feature): bool => $feature === 'embeddings',
        );
        $mockAdapter->method('embeddings')->willReturnCallback(
            function (string|array $input, array $options) use (&$capturedOptions): EmbeddingResponse {
                $capturedOptions = $options;

                return new EmbeddingResponse(
                    embeddings: [[0.1]],
                    model: 'text-embedding-3-small',
                    usage: new UsageStatistics(1, 0, 1),
                    provider: 'openai',
                );
            },
        );

        $registryMock = self::createStub(ProviderAdapterRegistryInterface::class);
        $registryMock->method('createAdapterFromModel')->willReturn($mockAdapter);

        $manager = $this->createLlmServiceManager($this->extensionConfigStub, $this->loggerStub, $registryMock, $this->emptyMiddlewarePipeline(), self::createStub(CacheManagerInterface::class));

        $manager->embedForConfiguration('text', $config);

        self::assertSame(1024, $capturedOptions['dimensions']);
    }

    /**
     * Explicit per-call dimensions win over the model's dimensions (#390).
     */
    #[Test]
    public function embedForConfigurationExplicitDimensionsWinOverModel(): void
    {
        $model = self::createStub(Model::class);
        $model->method('getDimensions')->willReturn(1024);
        $config = self::createStub(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn($model);
        $config->method('getIdentifier')->willReturn('embed-config');
        $config->method('getModelId')->willReturn('text-embedding-3-small');
        $config->method('toOptionsArray')->willReturn(['model' => 'text-embedding-3-small']);

        $capturedOptions = [];
        $mockAdapter     = $this->createMock(ProviderInterface::class);
        $mockAdapter->method('supportsFeature')->willReturnCallback(
            static fn (string $feature): bool => $feature === 'embeddings',
        );
        $mockAdapter->method('embeddings')->willReturnCallback(
            function (string|array $input, array $options) use (&$capturedOptions): EmbeddingResponse {
                $capturedOptions = $options;

                return new EmbeddingResponse(
                    embeddings: [[0.1]],
                    model: 'text-embedding-3-small',
                    usage: new UsageStatistics(1, 0, 1),
                    provider: 'openai',
                );
            },
        );

        $registryMock = self::createStub(ProviderAdapterRegistryInterface::class);
        $registryMock->method('createAdapterFromModel')->willReturn($mockAdapter);

        $manager = $this->createLlmServiceManager($this->extensionConfigStub, $this->loggerStub, $registryMock, $this->emptyMiddlewarePipeline(), self::createStub(CacheManagerInterface::class));

        $manager->embedForConfiguration('text', $config, new EmbeddingOptions(dimensions: 256));

        self::assertSame(256, $capturedOptions['dimensions']);
    }

    /**
     * No per-call dimensions and no model dimensions (0 = unknown) → the key
     * stays absent so the provider/model native default applies (#390).
     */
    #[Test]
    public function embedForConfigurationOmitsDimensionsWhenModelUnset(): void
    {
        $model = self::createStub(Model::class);
        $model->method('getDimensions')->willReturn(0);
        $config = self::createStub(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn($model);
        $config->method('getIdentifier')->willReturn('embed-config');
        $config->method('getModelId')->willReturn('text-embedding-3-small');
        $config->method('toOptionsArray')->willReturn(['model' => 'text-embedding-3-small']);

        $capturedOptions = [];
        $mockAdapter     = $this->createMock(ProviderInterface::class);
        $mockAdapter->method('supportsFeature')->willReturnCallback(
            static fn (string $feature): bool => $feature === 'embeddings',
        );
        $mockAdapter->method('embeddings')->willReturnCallback(
            function (string|array $input, array $options) use (&$capturedOptions): EmbeddingResponse {
                $capturedOptions = $options;

                return new EmbeddingResponse(
                    embeddings: [[0.1]],
                    model: 'text-embedding-3-small',
                    usage: new UsageStatistics(1, 0, 1),
                    provider: 'openai',
                );
            },
        );

        $registryMock = self::createStub(ProviderAdapterRegistryInterface::class);
        $registryMock->method('createAdapterFromModel')->willReturn($mockAdapter);

        $manager = $this->createLlmServiceManager($this->extensionConfigStub, $this->loggerStub, $registryMock, $this->emptyMiddlewarePipeline(), self::createStub(CacheManagerInterface::class));

        $manager->embedForConfiguration('text', $config);

        self::assertArrayNotHasKey('dimensions', $capturedOptions);
    }

    #[Test]
    public function embedForConfigurationThrowsWhenEmbeddingsUnsupported(): void
    {
        $model  = self::createStub(Model::class);
        $config = self::createStub(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn($model);
        $config->method('getIdentifier')->willReturn('chat-only-config');
        $config->method('toOptionsArray')->willReturn([]);

        $mockAdapter = self::createStub(ProviderInterface::class);
        $mockAdapter->method('supportsFeature')->willReturn(false);
        $mockAdapter->method('getIdentifier')->willReturn('chat-only');

        $registryMock = self::createStub(ProviderAdapterRegistryInterface::class);
        $registryMock->method('createAdapterFromModel')->willReturn($mockAdapter);

        $manager = $this->createLlmServiceManager($this->extensionConfigStub, $this->loggerStub, $registryMock, $this->emptyMiddlewarePipeline(), self::createStub(CacheManagerInterface::class));

        $this->expectException(UnsupportedFeatureException::class);
        $this->expectExceptionMessage('Provider "chat-only" does not support embeddings');

        $manager->embedForConfiguration('text', $config);
    }

    #[Test]
    public function embedForConfigurationPlumbsBudgetAndCacheMetadata(): void
    {
        $spy     = new RecordingMiddleware();
        $manager = $this->buildManagerForEmbedConfiguration([$spy]);
        $config  = $this->buildEmbeddingConfigurationStub();

        $options = (new EmbeddingOptions())
            ->withBeUserUid(7)
            ->withPlannedCost(0.42);

        $manager->embedForConfiguration('hello', $config, $options);

        self::assertCount(1, $spy->calls);
        self::assertSame(ProviderOperation::Embedding, $spy->calls[0]['operation']);
        // The pipeline sees the real configuration, not an ad-hoc transient.
        self::assertSame('embed-config', $spy->calls[0]['identifier']);
        $metadata = $spy->calls[0]['metadata'];
        self::assertSame(7, $metadata[BudgetMiddleware::METADATA_BE_USER_UID]);
        self::assertSame(0.42, $metadata[BudgetMiddleware::METADATA_PLANNED_COST]);
        // EmbeddingOptions defaults to cacheTtl = 86400, so cache metadata
        // coexists with the budget keys.
        self::assertArrayHasKey(CacheMiddleware::METADATA_CACHE_KEY, $metadata);
        self::assertSame(86400, $metadata[CacheMiddleware::METADATA_CACHE_TTL]);
    }

    #[Test]
    public function chatThreadsSuppressRequestCountIntoPipelineMetadata(): void
    {
        // #473: ChatOptions::suppressRequestCount must reach the pipeline as the
        // UsageMiddleware skip-request-count metadata key, so a sub-call's request
        // is recorded (tokens/cost) without being counted.
        $spy     = new RecordingMiddleware();
        $manager = $this->createLlmServiceManager(
            $this->extensionConfigStub,
            $this->loggerStub,
            $this->adapterRegistryStub,
            new MiddlewarePipeline([$spy]),
            self::createStub(CacheManagerInterface::class),
        );
        $manager->registerProvider(new TestableProvider());

        $manager->chat(
            [['role' => 'user', 'content' => 'Hi']],
            (new ChatOptions(provider: 'openai'))->withSuppressRequestCount(true),
        );

        self::assertCount(1, $spy->calls);
        self::assertArrayHasKey(UsageMiddleware::METADATA_SKIP_REQUEST_COUNT, $spy->calls[0]['metadata']);
        self::assertTrue($spy->calls[0]['metadata'][UsageMiddleware::METADATA_SKIP_REQUEST_COUNT]);
    }

    /**
     * The configuration-path counterpart of chat()'s skip-request-count
     * metadata: a caller handing over its configuration (DocumentAnalysisService
     * on a criteria-mode configuration, ADR-332) keeps the flag.
     */
    #[Test]
    public function chatForConfigurationThreadsSuppressRequestCountIntoPipelineMetadata(): void
    {
        $spy     = new RecordingMiddleware();
        $manager = $this->createLlmServiceManager(
            $this->extensionConfigStub,
            $this->loggerStub,
            $this->chatAdapterRegistryStub(),
            new MiddlewarePipeline([$spy]),
            self::createStub(CacheManagerInterface::class),
        );

        $manager->chatForConfiguration(
            [['role' => 'user', 'content' => 'Hi']],
            $this->chatConfigurationStub(),
            (new ChatOptions())->withSuppressRequestCount(true),
        );

        self::assertCount(1, $spy->calls);
        self::assertArrayHasKey(UsageMiddleware::METADATA_SKIP_REQUEST_COUNT, $spy->calls[0]['metadata']);
        self::assertTrue($spy->calls[0]['metadata'][UsageMiddleware::METADATA_SKIP_REQUEST_COUNT]);
    }

    #[Test]
    public function chatForConfigurationOmitsSkipRequestCountMetadataByDefault(): void
    {
        $spy     = new RecordingMiddleware();
        $manager = $this->createLlmServiceManager(
            $this->extensionConfigStub,
            $this->loggerStub,
            $this->chatAdapterRegistryStub(),
            new MiddlewarePipeline([$spy]),
            self::createStub(CacheManagerInterface::class),
        );

        $manager->chatForConfiguration(
            [['role' => 'user', 'content' => 'Hi']],
            $this->chatConfigurationStub(),
            new ChatOptions(),
        );

        self::assertCount(1, $spy->calls);
        self::assertArrayNotHasKey(UsageMiddleware::METADATA_SKIP_REQUEST_COUNT, $spy->calls[0]['metadata']);
    }

    private function chatConfigurationStub(): LlmConfiguration
    {
        $config = self::createStub(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn(self::createStub(Model::class));
        $config->method('getIdentifier')->willReturn('chat-config');
        $config->method('toOptionsArray')->willReturn([]);
        $config->method('getFallbackChainDTO')->willReturn(FallbackChain::fromArray([]));

        return $config;
    }

    private function chatAdapterRegistryStub(): ProviderAdapterRegistryInterface
    {
        $adapter = self::createStub(ProviderInterface::class);
        $adapter->method('chatCompletion')->willReturn(new CompletionResponse(
            content: 'ok',
            model: 'gpt-4o',
            usage: new UsageStatistics(1, 1, 2),
            finishReason: 'stop',
            provider: 'test',
        ));

        $registry = self::createStub(ProviderAdapterRegistryInterface::class);
        $registry->method('createAdapterFromModel')->willReturn($adapter);

        return $registry;
    }

    #[Test]
    public function chatOmitsSkipRequestCountMetadataByDefault(): void
    {
        $spy     = new RecordingMiddleware();
        $manager = $this->createLlmServiceManager(
            $this->extensionConfigStub,
            $this->loggerStub,
            $this->adapterRegistryStub,
            new MiddlewarePipeline([$spy]),
            self::createStub(CacheManagerInterface::class),
        );
        $manager->registerProvider(new TestableProvider());

        $manager->chat(
            [['role' => 'user', 'content' => 'Hi']],
            new ChatOptions(provider: 'openai'),
        );

        self::assertCount(1, $spy->calls);
        self::assertArrayNotHasKey(UsageMiddleware::METADATA_SKIP_REQUEST_COUNT, $spy->calls[0]['metadata']);
    }

    #[Test]
    public function embedForConfigurationOmitsCacheMetadataWhenTtlZero(): void
    {
        $spy     = new RecordingMiddleware();
        $manager = $this->buildManagerForEmbedConfiguration([$spy]);
        $config  = $this->buildEmbeddingConfigurationStub();

        $manager->embedForConfiguration('hello', $config, EmbeddingOptions::noCache());

        self::assertCount(1, $spy->calls);
        $metadata = $spy->calls[0]['metadata'];
        self::assertArrayNotHasKey(CacheMiddleware::METADATA_CACHE_KEY, $metadata);
        self::assertArrayNotHasKey(BudgetMiddleware::METADATA_BE_USER_UID, $metadata);
    }

    #[Test]
    public function embedForConfigurationRoutesTheConfigurationCacheTagThroughTheSanitizer(): void
    {
        // A dotted configuration identifier (the preset naming scheme) must not reach
        // the cache frontend verbatim in a tag — it is rejected as an invalid tag.
        $spy     = new RecordingMiddleware();
        $adapter = self::createStub(ProviderInterface::class);
        $adapter->method('supportsFeature')->willReturn(true);
        $adapter->method('embeddings')->willReturn(new EmbeddingResponse(
            embeddings: [[0.1, 0.2]],
            model: 'text-embedding-3-small',
            usage: new UsageStatistics(1, 0, 1),
            provider: 'openai',
        ));
        $registry = self::createStub(ProviderAdapterRegistryInterface::class);
        $registry->method('createAdapterFromModel')->willReturn($adapter);

        $cacheStub = self::createStub(CacheManagerInterface::class);
        $cacheStub->method('generateCacheKey')->willReturn('cache-key');
        $cacheStub->method('sanitizeCacheTag')->willReturnCallback(
            static fn (string $value): string => preg_replace('/\W/', '_', $value) ?? '',
        );

        $manager = $this->createLlmServiceManager($this->extensionConfigStub, $this->loggerStub, $registry, new MiddlewarePipeline([$spy]), $cacheStub);

        $config = self::createStub(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn(self::createStub(Model::class));
        $config->method('getIdentifier')->willReturn('nr_ai_search.embeddings');
        $config->method('getModelId')->willReturn('text-embedding-3-small');
        $config->method('toOptionsArray')->willReturn(['model' => 'text-embedding-3-small']);
        $config->method('getFallbackChainDTO')->willReturn(FallbackChain::fromArray([]));

        // Default EmbeddingOptions keeps cacheTtl = 86400 > 0, so cache tags are built.
        $manager->embedForConfiguration('hello', $config, new EmbeddingOptions());

        $tags = $spy->calls[0]['metadata'][CacheMiddleware::METADATA_CACHE_TAGS];
        self::assertContains('nrllm_configuration_nr_ai_search_embeddings', $tags);
        foreach ($tags as $tag) {
            self::assertMatchesRegularExpression('/^[a-zA-Z0-9_%\-&]{1,250}$/', $tag);
        }
    }

    /**
     * Build a manager whose registry resolves an embeddings-capable adapter,
     * wrapped in the given middleware stack — for embedForConfiguration()
     * metadata-plumbing assertions.
     *
     * @param list<ProviderMiddlewareInterface> $middleware
     */
    private function buildManagerForEmbedConfiguration(array $middleware): LlmServiceManager
    {
        $adapter = self::createStub(ProviderInterface::class);
        $adapter->method('supportsFeature')->willReturn(true);
        $adapter->method('embeddings')->willReturn(new EmbeddingResponse(
            embeddings: [[0.1, 0.2]],
            model: 'text-embedding-3-small',
            usage: new UsageStatistics(1, 0, 1),
            provider: 'openai',
        ));

        $registry = self::createStub(ProviderAdapterRegistryInterface::class);
        $registry->method('createAdapterFromModel')->willReturn($adapter);

        return $this->createLlmServiceManager(
            $this->extensionConfigStub,
            $this->loggerStub,
            $registry,
            new MiddlewarePipeline($middleware),
            self::createStub(CacheManagerInterface::class),
        );
    }

    private function buildEmbeddingConfigurationStub(): LlmConfiguration
    {
        $model  = self::createStub(Model::class);
        $config = self::createStub(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn($model);
        $config->method('getIdentifier')->willReturn('embed-config');
        $config->method('getModelId')->willReturn('text-embedding-3-small');
        $config->method('toOptionsArray')->willReturn(['model' => 'text-embedding-3-small']);
        // FallbackChain is final (not doubleable): RecordingMiddleware reads
        // getFallbackChainDTO(), so the stub must return a real instance.
        $config->method('getFallbackChainDTO')->willReturn(FallbackChain::fromArray([]));

        return $config;
    }

    #[Test]
    public function chatRoutesThroughDefaultConfigurationWhenNoProviderPinned(): void
    {
        $model  = self::createStub(Model::class);
        $config = self::createStub(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn($model);
        $config->method('getIdentifier')->willReturn('nr_repurpose');
        $config->method('toOptionsArray')->willReturn([
            'temperature' => 0.7,
            'max_tokens'  => 4096,
            'model'       => 'gpt-4o',
            'provider'    => 'openai',
        ]);

        $expectedResponse = new CompletionResponse(
            content: '{"ok":true}',
            model: 'gpt-4o',
            usage: new UsageStatistics(1, 1, 2),
            finishReason: 'stop',
            provider: 'openai',
        );

        $captured = [];
        $adapter  = $this->createMock(ProviderInterface::class);
        $adapter->method('chatCompletion')->willReturnCallback(
            function (array $messages, array $options) use (&$captured, $expectedResponse): CompletionResponse {
                $captured = $options;

                return $expectedResponse;
            },
        );

        $registryStub = self::createStub(ProviderAdapterRegistryInterface::class);
        $registryStub->method('createAdapterFromModel')->willReturn($adapter);

        $configRepo = $this->createMock(LlmConfigurationRepository::class);
        $configRepo->method('findDefault')->willReturn($config);

        $manager = $this->createLlmServiceManager(
            $this->extensionConfigStub,
            $this->loggerStub,
            $registryStub,
            $this->emptyMiddlewarePipeline(),
            self::createStub(CacheManagerInterface::class),
            $configRepo,
        );

        $result = $manager->chat(
            [['role' => 'user', 'content' => 'Hello']],
            (new ChatOptions(temperature: 0.3))->withResponseFormat('json'),
        );

        self::assertSame($expectedResponse, $result);
        // Per-call options override the configuration's stored defaults.
        self::assertSame(0.3, $captured['temperature']);
        self::assertSame('json', $captured['response_format']);
        // Configuration-only defaults survive the merge.
        self::assertSame(4096, $captured['max_tokens']);
        self::assertSame('gpt-4o', $captured['model']);
        // The provider key is never forwarded to the adapter.
        self::assertArrayNotHasKey('provider', $captured);
    }

    #[Test]
    public function chatBypassesDefaultConfigurationWhenProviderPinned(): void
    {
        $configRepo = $this->createMock(LlmConfigurationRepository::class);
        // A pinned provider must short-circuit before the default-config lookup.
        $configRepo->expects(self::never())->method('findDefault');

        $manager = $this->createLlmServiceManager(
            $this->extensionConfigStub,
            $this->loggerStub,
            $this->adapterRegistryStub,
            $this->emptyMiddlewarePipeline(),
            self::createStub(CacheManagerInterface::class),
            $configRepo,
        );
        $manager->registerProvider($this->provider);

        $result = $manager->chat(
            [['role' => 'user', 'content' => 'Hello']],
            new ChatOptions(provider: 'openai'),
        );

        self::assertInstanceOf(CompletionResponse::class, $result);
    }

    #[Test]
    public function visionUsesTheDefaultConfigurationWhenNoProviderIsPinned(): void
    {
        // The regression this exists for: a caller that names no provider —
        // which is what the feature services invite, since model selection is
        // nr-llm's job — used to hand null to the provider registry and get
        // "No provider specified and no default provider configured" on an
        // installation that has a perfectly good default. nr-llm-compat's
        // ai_filemetadata bridge is that caller, and an image upload on a site
        // running it answered HTTP 500.
        $provider = new TestableVisionProvider();

        $providerRecord = self::createStub(Provider::class);
        // Neither the row identifier nor the adapter type names a keyed
        // adapter: #873 handed the keyed registry the row id, and the adapter
        // type differs from the adapter's own name for anthropic, custom,
        // together, fireworks and perplexity. The adapter comes from the
        // model record instead, as on chat().
        $providerRecord->method('getIdentifier')->willReturn('openai-vision-7f3a1c');
        $providerRecord->method('getAdapterType')->willReturn('openai-vision');

        $model = self::createStub(Model::class);
        $model->method('getProvider')->willReturn($providerRecord);
        $model->method('getModelId')->willReturn('gpt-5.2-vision');

        $config = self::createStub(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn($model);
        $config->method('hasAccessRestrictions')->willReturn(false);

        $configRepo = $this->createMock(LlmConfigurationRepository::class);
        $configRepo->method('findDefault')->willReturn($config);

        $adapterRegistry = self::createStub(ProviderAdapterRegistryInterface::class);
        $adapterRegistry->method('createAdapterFromModel')->willReturn($provider);

        $manager = $this->createLlmServiceManager(
            $this->extensionConfigStub,
            $this->loggerStub,
            $adapterRegistry,
            $this->emptyMiddlewarePipeline(),
            self::createStub(CacheManagerInterface::class),
            $configRepo,
        );

        $result = $manager->vision([['type' => 'text', 'text' => 'What is on this image?']]);

        self::assertInstanceOf(VisionResponse::class, $result);

        // The configuration drives the call rather than merely unblocking it:
        // its model reaches the provider, which would otherwise fall back to
        // its own hardcoded default.
        self::assertSame('gpt-5.2-vision', $provider->capturedVisionOptions['model'] ?? null);
    }

    /**
     * The default configuration names its provider by ADAPTER TYPE
     * ('anthropic'), and the adapter registered for that type calls itself
     * 'claude'. The two strings differ for anthropic, custom, together,
     * fireworks and perplexity, so the adapter type is no key into the keyed
     * registry: a vision() call with no pinned provider on an installation
     * whose default configuration runs on Claude failed with
     * 'Provider "anthropic" not found'.
     */
    #[Test]
    public function visionWithoutAPinnedProviderRunsOnTheDefaultConfigurationsAnthropicAdapter(): void
    {
        $adapter = new TestableVisionProvider();

        $manager = $this->managerWithDefaultOn(
            'anthropic',
            'claude-sonnet-4-5',
            $adapter,
            new TestableProvider('claude', 'Claude'),
        );

        $result = $manager->vision([['type' => 'text', 'text' => 'What is on this image?']]);

        self::assertInstanceOf(VisionResponse::class, $result);
        self::assertSame('claude-sonnet-4-5', $adapter->capturedVisionOptions['model'] ?? null);
    }

    /**
     * A 'custom' provider record runs on the OpenAI-compatible adapter, which
     * calls itself 'openai' and supports embeddings (Claude has none). An
     * embed() call with no pinned provider on such a default configuration
     * failed with 'Provider "custom" not found'.
     */
    #[Test]
    public function embedWithoutAPinnedProviderRunsOnTheDefaultConfigurationsCustomAdapter(): void
    {
        $adapter = new TestableProvider('openai', 'OpenAI');

        $manager = $this->managerWithDefaultOn(
            'custom',
            'text-embedding-3-small',
            $adapter,
            new TestableProvider('openai', 'OpenAI'),
        );

        $result = $manager->embed('hello');

        self::assertInstanceOf(EmbeddingResponse::class, $result);
        self::assertSame('hello', $adapter->capturedEmbeddingInput);
    }

    /**
     * A manager whose default configuration runs on a model of a provider
     * record with the given adapter type, the shape the setup wizard writes,
     * with the adapter the registry builds for that record and a keyed adapter
     * registered under its own identifier, never under the adapter type.
     */
    private function managerWithDefaultOn(
        string $adapterType,
        string $modelId,
        ProviderInterface $adapter,
        ProviderInterface $keyedAdapter,
    ): LlmServiceManager {
        $providerRecord = self::createStub(Provider::class);
        $providerRecord->method('getIdentifier')->willReturn($adapterType . '-4b1e9d');
        $providerRecord->method('getAdapterType')->willReturn($adapterType);

        $model = self::createStub(Model::class);
        $model->method('getProvider')->willReturn($providerRecord);
        $model->method('getModelId')->willReturn($modelId);

        $config = self::createStub(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn($model);
        $config->method('getIdentifier')->willReturn('default-' . $adapterType);
        $config->method('hasAccessRestrictions')->willReturn(false);
        $config->method('toOptionsArray')->willReturn([]);

        $configRepo = $this->createMock(LlmConfigurationRepository::class);
        $configRepo->method('findDefault')->willReturn($config);

        $adapterRegistry = self::createStub(ProviderAdapterRegistryInterface::class);
        $adapterRegistry->method('createAdapterFromModel')->willReturn($adapter);

        $manager = $this->createLlmServiceManager(
            $this->extensionConfigStub,
            $this->loggerStub,
            $adapterRegistry,
            $this->emptyMiddlewarePipeline(),
            self::createStub(CacheManagerInterface::class),
            $configRepo,
        );
        $manager->registerProvider($keyedAdapter);

        return $manager;
    }

    #[Test]
    public function visionKeepsAModelTheCallerNamedItself(): void
    {
        $provider = new TestableVisionProvider();

        $providerRecord = self::createStub(Provider::class);
        // Neither the row identifier nor the adapter type names a keyed
        // adapter: #873 handed the keyed registry the row id, and the adapter
        // type differs from the adapter's own name for anthropic, custom,
        // together, fireworks and perplexity. The adapter comes from the
        // model record instead, as on chat().
        $providerRecord->method('getIdentifier')->willReturn('openai-vision-7f3a1c');
        $providerRecord->method('getAdapterType')->willReturn('openai-vision');

        $model = self::createStub(Model::class);
        $model->method('getProvider')->willReturn($providerRecord);
        $model->method('getModelId')->willReturn('gpt-5.2-vision');

        $config = self::createStub(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn($model);
        $config->method('hasAccessRestrictions')->willReturn(false);

        $configRepo = $this->createMock(LlmConfigurationRepository::class);
        $configRepo->method('findDefault')->willReturn($config);

        $adapterRegistry = self::createStub(ProviderAdapterRegistryInterface::class);
        $adapterRegistry->method('createAdapterFromModel')->willReturn($provider);

        $manager = $this->createLlmServiceManager(
            $this->extensionConfigStub,
            $this->loggerStub,
            $adapterRegistry,
            $this->emptyMiddlewarePipeline(),
            self::createStub(CacheManagerInterface::class),
            $configRepo,
        );

        $manager->vision(
            [['type' => 'text', 'text' => 'What is on this image?']],
            new VisionOptions(model: 'a-model-the-caller-picked'),
        );

        self::assertSame('a-model-the-caller-picked', $provider->capturedVisionOptions['model'] ?? null);
    }

    #[Test]
    public function visionStillThrowsWhenThereIsNoDefaultConfigurationEither(): void
    {
        // The fallback resolves a default, it does not invent one: with no
        // default configuration and no pinned provider the call must still say
        // so rather than picking a provider silently (ADR-034).
        $configRepo = $this->createMock(LlmConfigurationRepository::class);
        $configRepo->method('findDefault')->willReturn(null);

        $manager = $this->createLlmServiceManager(
            $this->extensionConfigStub,
            $this->loggerStub,
            $this->adapterRegistryStub,
            $this->emptyMiddlewarePipeline(),
            self::createStub(CacheManagerInterface::class),
            $configRepo,
        );
        $manager->registerProvider($this->provider);

        $this->expectException(ProviderException::class);
        $this->expectExceptionMessage('No provider specified and no default provider configured');

        $manager->vision([['type' => 'text', 'text' => 'test']]);
    }

    #[Test]
    public function chatThrowsWhenNoDefaultConfigurationAndNoProviderPinned(): void
    {
        $configRepo = $this->createMock(LlmConfigurationRepository::class);
        $configRepo->method('findDefault')->willReturn(null);

        $manager = $this->createLlmServiceManager(
            $this->extensionConfigStub,
            $this->loggerStub,
            $this->adapterRegistryStub,
            $this->emptyMiddlewarePipeline(),
            self::createStub(CacheManagerInterface::class),
            $configRepo,
        );
        $manager->registerProvider($this->provider);

        // No active default configuration and no per-call provider: with the
        // extension-config default-provider fallback removed, the generic path
        // must throw rather than silently pick a provider.
        $this->expectException(ProviderException::class);
        $this->expectExceptionMessage('No provider specified and no default provider configured');

        $manager->chat([['role' => 'user', 'content' => 'Hello']]);
    }

    /**
     * A criteria-mode default stores no model (ADR-333) and serves an unnamed
     * call through the model its criteria select (#1507).
     */
    #[Test]
    public function chatRoutesACriteriaModeDefaultWithoutAModelThroughTheSelectedModel(): void
    {
        $config = self::createStub(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn(null);
        $config->method('usesCriteriaSelection')->willReturn(true);
        $config->method('getIdentifier')->willReturn('criteria-default');
        $config->method('toOptionsArray')->willReturn([]);
        $config->method('getFallbackChainDTO')->willReturn(FallbackChain::fromArray([]));

        $selected = self::createStub(Model::class);
        $selected->method('getModelId')->willReturn('selected-model');

        $selection = self::createStub(ModelSelectionServiceInterface::class);
        $selection->method('resolveModelForCall')->willReturn(ModelResolution::withoutDecision($selected));

        $expectedResponse = new CompletionResponse(
            content: 'ok',
            model: 'selected-model',
            usage: new UsageStatistics(1, 1, 2),
            finishReason: 'stop',
            provider: 'openai',
        );
        $adapter = self::createStub(ProviderInterface::class);
        $adapter->method('chatCompletion')->willReturn($expectedResponse);

        $registry = $this->createMock(ProviderAdapterRegistryInterface::class);
        $registry->expects(self::atLeastOnce())
            ->method('createAdapterFromModel')
            ->with($selected)
            ->willReturn($adapter);

        $configRepo = self::createStub(LlmConfigurationRepository::class);
        $configRepo->method('findDefault')->willReturn($config);

        $manager = $this->createLlmServiceManager(
            $this->extensionConfigStub,
            $this->loggerStub,
            $registry,
            $this->emptyMiddlewarePipeline(),
            self::createStub(CacheManagerInterface::class),
            $configRepo,
            null,
            $selection,
        );

        self::assertSame($expectedResponse, $manager->chat([['role' => 'user', 'content' => 'Hello']]));
    }

    #[Test]
    public function chatThrowsWhenDefaultConfigurationHasNoModelAndNoProviderPinned(): void
    {
        $config = self::createStub(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn(null);
        $config->method('usesCriteriaSelection')->willReturn(false);

        $configRepo = $this->createMock(LlmConfigurationRepository::class);
        $configRepo->method('findDefault')->willReturn($config);

        $manager = $this->createLlmServiceManager(
            $this->extensionConfigStub,
            $this->loggerStub,
            $this->adapterRegistryStub,
            $this->emptyMiddlewarePipeline(),
            self::createStub(CacheManagerInterface::class),
            $configRepo,
        );
        $manager->registerProvider($this->provider);

        // A model-less default config must not route into *WithConfiguration()
        // (which would throw a different "no model" error): resolveDefaultConfiguration()
        // returns null, so with no pinned provider the generic path throws the
        // no-provider error — asserting that distinguishes the gate from a misroute.
        $this->expectException(ProviderException::class);
        $this->expectExceptionMessage('No provider specified and no default provider configured');

        $manager->chat([['role' => 'user', 'content' => 'Hello']]);
    }

    #[Test]
    public function chatThrowsWhenDefaultConfigurationIsAccessRestrictedAndNoProviderPinned(): void
    {
        $model  = self::createStub(Model::class);
        $config = self::createStub(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn($model);
        $config->method('hasAccessRestrictions')->willReturn(true);

        $configRepo = $this->createMock(LlmConfigurationRepository::class);
        $configRepo->method('findDefault')->willReturn($config);

        $manager = $this->createLlmServiceManager(
            $this->extensionConfigStub,
            $this->loggerStub,
            $this->adapterRegistryStub,
            $this->emptyMiddlewarePipeline(),
            self::createStub(CacheManagerInterface::class),
            $configRepo,
        );
        $manager->registerProvider($this->provider);

        // A group-restricted default must not be auto-applied without a BE-user
        // context to enforce membership: resolveDefaultConfiguration() returns
        // null, so with no pinned provider the generic path throws.
        $this->expectException(ProviderException::class);
        $this->expectExceptionMessage('No provider specified and no default provider configured');

        $manager->chat([['role' => 'user', 'content' => 'Hello']]);
    }

    #[Test]
    public function completeRoutesThroughDefaultConfigurationWhenNoProviderPinned(): void
    {
        $model  = self::createStub(Model::class);
        $config = self::createStub(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn($model);
        $config->method('getIdentifier')->willReturn('nr_repurpose');
        $config->method('toOptionsArray')->willReturn([
            'temperature' => 0.7,
            'model'       => 'gpt-4o',
            'provider'    => 'openai',
        ]);

        $expectedResponse = new CompletionResponse(
            content: 'text',
            model: 'gpt-4o',
            usage: new UsageStatistics(1, 1, 2),
            finishReason: 'stop',
            provider: 'openai',
        );

        $captured = [];
        $adapter  = $this->createMock(ProviderInterface::class);
        $adapter->method('complete')->willReturnCallback(
            function (string $prompt, array $options) use (&$captured, $expectedResponse): CompletionResponse {
                $captured = $options;

                return $expectedResponse;
            },
        );

        $registryStub = self::createStub(ProviderAdapterRegistryInterface::class);
        $registryStub->method('createAdapterFromModel')->willReturn($adapter);

        $configRepo = $this->createMock(LlmConfigurationRepository::class);
        $configRepo->method('findDefault')->willReturn($config);

        $manager = $this->createLlmServiceManager(
            $this->extensionConfigStub,
            $this->loggerStub,
            $registryStub,
            $this->emptyMiddlewarePipeline(),
            self::createStub(CacheManagerInterface::class),
            $configRepo,
        );

        $result = $manager->complete('Prompt', new ChatOptions(temperature: 0.2));

        self::assertSame($expectedResponse, $result);
        self::assertSame(0.2, $captured['temperature']);
        self::assertSame('gpt-4o', $captured['model']);
        self::assertArrayNotHasKey('provider', $captured);
    }

    #[Test]
    public function completeBypassesDefaultConfigurationWhenProviderPinned(): void
    {
        $configRepo = $this->createMock(LlmConfigurationRepository::class);
        $configRepo->expects(self::never())->method('findDefault');

        $manager = $this->createLlmServiceManager(
            $this->extensionConfigStub,
            $this->loggerStub,
            $this->adapterRegistryStub,
            $this->emptyMiddlewarePipeline(),
            self::createStub(CacheManagerInterface::class),
            $configRepo,
        );
        $manager->registerProvider($this->provider);

        $result = $manager->complete('Prompt', new ChatOptions(provider: 'openai'));

        self::assertInstanceOf(CompletionResponse::class, $result);
    }

    #[Test]
    public function completeThrowsWhenNoDefaultConfigurationAndNoProviderPinned(): void
    {
        $configRepo = $this->createMock(LlmConfigurationRepository::class);
        $configRepo->method('findDefault')->willReturn(null);

        $manager = $this->createLlmServiceManager(
            $this->extensionConfigStub,
            $this->loggerStub,
            $this->adapterRegistryStub,
            $this->emptyMiddlewarePipeline(),
            self::createStub(CacheManagerInterface::class),
            $configRepo,
        );
        $manager->registerProvider($this->provider);

        // Mirror of the chat() no-fallback contract for the complete() entry point.
        $this->expectException(ProviderException::class);
        $this->expectExceptionMessage('No provider specified and no default provider configured');

        $manager->complete('Prompt');
    }

    #[Test]
    public function streamChatWithConfigurationUsesAdapter(): void
    {
        $model  = self::createStub(Model::class);
        $config = self::createStub(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn($model);
        $config->method('getIdentifier')->willReturn('test-config');
        $config->method('toOptionsArray')->willReturn(['temperature' => 0.5]);

        $mockAdapter = new StubStreamingProvider();

        $registryMock = self::createStub(ProviderAdapterRegistryInterface::class);
        $registryMock->method('createAdapterFromModel')->willReturn($mockAdapter);

        $manager = $this->createLlmServiceManager($this->extensionConfigStub, $this->loggerStub, $registryMock, $this->emptyMiddlewarePipeline(), self::createStub(CacheManagerInterface::class));

        $chunks = [];
        foreach ($manager->streamChatWithConfiguration([['role' => 'user', 'content' => 'Hello']], $config) as $chunk) {
            $chunks[] = $chunk;
        }

        self::assertEquals(['Streaming', ' response'], $chunks);
    }

    /**
     * The streaming path must apply the configuration's system prompt too —
     * the adapters read the system instruction from the message list.
     */
    #[Test]
    public function streamChatWithConfigurationInjectsConfiguredSystemPrompt(): void
    {
        $model  = self::createStub(Model::class);
        $config = self::createStub(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn($model);
        $config->method('getIdentifier')->willReturn('test-config');
        $config->method('toOptionsArray')->willReturn(['system_prompt' => 'You are helpful']);

        $adapter      = new StubStreamingProvider();
        $registryMock = self::createStub(ProviderAdapterRegistryInterface::class);
        $registryMock->method('createAdapterFromModel')->willReturn($adapter);

        $manager = $this->createLlmServiceManager($this->extensionConfigStub, $this->loggerStub, $registryMock, $this->emptyMiddlewarePipeline(), self::createStub(CacheManagerInterface::class));

        iterator_to_array($manager->streamChatWithConfiguration([['role' => 'user', 'content' => 'Hello']], $config));

        self::assertEquals(
            [
                ChatMessage::system('You are helpful'),
                ChatMessage::fromArray(['role' => 'user', 'content' => 'Hello']),
            ],
            $adapter->capturedMessages,
        );
    }

    /**
     * The streaming opener applies the same model max_tokens default (#390).
     */
    #[Test]
    public function streamChatWithConfigurationUsesModelMaxOutputTokensWhenConfigurationUnset(): void
    {
        $model = self::createStub(Model::class);
        $model->method('getMaxOutputTokens')->willReturn(8192);
        $config = self::createStub(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn($model);
        $config->method('getIdentifier')->willReturn('test-config');
        $config->method('toOptionsArray')->willReturn(['temperature' => 0.5]);

        $adapter      = new StubStreamingProvider();
        $registryMock = self::createStub(ProviderAdapterRegistryInterface::class);
        $registryMock->method('createAdapterFromModel')->willReturn($adapter);

        $manager = $this->createLlmServiceManager($this->extensionConfigStub, $this->loggerStub, $registryMock, $this->emptyMiddlewarePipeline(), self::createStub(CacheManagerInterface::class));

        iterator_to_array($manager->streamChatWithConfiguration([['role' => 'user', 'content' => 'Hello']], $config));

        self::assertSame(8192, $adapter->capturedOptions['max_tokens']);
    }

    #[Test]
    public function streamChatRoutesThroughDefaultConfigurationWithOptionOverrides(): void
    {
        $model  = self::createStub(Model::class);
        $config = self::createStub(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn($model);
        $config->method('hasAccessRestrictions')->willReturn(false);
        $config->method('toOptionsArray')->willReturn([
            'temperature' => 0.7,
            'max_tokens'  => 4096,
            'model'       => 'gpt-4o',
            'provider'    => 'openai',
        ]);

        $adapter      = new StubStreamingProvider();
        $registryStub = self::createStub(ProviderAdapterRegistryInterface::class);
        $registryStub->method('createAdapterFromModel')->willReturn($adapter);

        $configRepo = $this->createMock(LlmConfigurationRepository::class);
        $configRepo->method('findDefault')->willReturn($config);

        $manager = $this->createLlmServiceManager(
            $this->extensionConfigStub,
            $this->loggerStub,
            $registryStub,
            $this->emptyMiddlewarePipeline(),
            self::createStub(CacheManagerInterface::class),
            $configRepo,
        );

        $chunks = [];
        foreach ($manager->streamChat([['role' => 'user', 'content' => 'Hello']], (new ChatOptions(temperature: 0.3))->withResponseFormat('json')) as $chunk) {
            $chunks[] = $chunk;
        }

        self::assertEquals(['Streaming', ' response'], $chunks);
        // Per-call options override config defaults; config-only defaults survive; provider stripped.
        self::assertSame(0.3, $adapter->capturedOptions['temperature']);
        self::assertSame('json', $adapter->capturedOptions['response_format']);
        self::assertSame(4096, $adapter->capturedOptions['max_tokens']);
        self::assertSame('gpt-4o', $adapter->capturedOptions['model']);
        self::assertArrayNotHasKey('provider', $adapter->capturedOptions);
    }

    #[Test]
    public function streamChatWithConfigurationThrowsWhenNotSupported(): void
    {
        $model  = self::createStub(Model::class);
        $config = self::createStub(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn($model);
        $config->method('getIdentifier')->willReturn('test-config');
        $config->method('toOptionsArray')->willReturn([]);

        // Create a non-streaming mock adapter
        $mockAdapter = self::createStub(ProviderInterface::class);
        $mockAdapter->method('getIdentifier')->willReturn('non-streaming');

        $registryMock = self::createStub(ProviderAdapterRegistryInterface::class);
        $registryMock->method('createAdapterFromModel')->willReturn($mockAdapter);

        $manager = $this->createLlmServiceManager($this->extensionConfigStub, $this->loggerStub, $registryMock, $this->emptyMiddlewarePipeline(), self::createStub(CacheManagerInterface::class));

        $this->expectException(UnsupportedFeatureException::class);
        $this->expectExceptionMessage('does not support streaming');

        iterator_to_array($manager->streamChatWithConfiguration([['role' => 'user', 'content' => 'Hello']], $config));
    }

    /**
     * When a StreamingDispatcher is wired the manager routes streamChat through
     * it, so a streamed call lands in the usage and telemetry tables just like a
     * non-streaming call (ADR-062). The unwired constructions in the other
     * streaming tests keep the legacy raw-generator path.
     */
    #[Test]
    public function streamChatRoutesThroughTheStreamingLifecycleWhenWired(): void
    {
        $usage     = new RecordingUsageTracker();
        $telemetry = new InMemoryTelemetryRepository();

        $manager = $this->createLlmServiceManager(
            $this->extensionConfigStub,
            $this->loggerStub,
            $this->adapterRegistryStub,
            $this->emptyMiddlewarePipeline(),
            self::createStub(CacheManagerInterface::class),
            null,
            null,
            null,
            $this->streamingDispatcher($usage, $telemetry),
        );
        $manager->registerProvider(new TestableStreamingProvider());

        $chunks = iterator_to_array($manager->streamChat(
            [['role' => 'user', 'content' => 'Hi']],
            new ChatOptions(provider: 'openai-stream'),
        ));

        self::assertSame(['Hello', ' World'], $chunks);

        self::assertCount(1, $usage->calls);
        self::assertSame('stream', $usage->calls[0]['serviceType']);
        self::assertSame('openai-stream', $usage->calls[0]['provider']);

        self::assertCount(1, $telemetry->records);
        self::assertSame('stream', $telemetry->records[0]->operation);
        self::assertTrue($telemetry->records[0]->success);
    }

    /**
     * The capability check must fire eagerly (at call time), not lazily on the
     * first iteration, even in the wired path — consistent with the legacy path
     * and non-streaming calls (ADR-062 review finding 3).
     */
    #[Test]
    public function streamChatWithConfigurationRejectsANonStreamingProviderEagerlyWhenWired(): void
    {
        $model  = self::createStub(Model::class);
        $config = self::createStub(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn($model);
        $config->method('getIdentifier')->willReturn('test-config');
        $config->method('toOptionsArray')->willReturn([]);

        $nonStreaming = self::createStub(ProviderInterface::class);
        $nonStreaming->method('getIdentifier')->willReturn('non-streaming');
        $registry = self::createStub(ProviderAdapterRegistryInterface::class);
        $registry->method('createAdapterFromModel')->willReturn($nonStreaming);

        $manager = $this->createLlmServiceManager(
            $this->extensionConfigStub,
            $this->loggerStub,
            $registry,
            $this->emptyMiddlewarePipeline(),
            self::createStub(CacheManagerInterface::class),
            null,
            null,
            null,
            $this->streamingDispatcher(new RecordingUsageTracker(), new InMemoryTelemetryRepository()),
        );

        $this->expectException(UnsupportedFeatureException::class);
        $this->expectExceptionMessage('does not support streaming');

        // No iteration: the throw must come from the call itself, proving the
        // check is eager rather than deferred into the dispatcher generator.
        $manager->streamChatWithConfiguration([['role' => 'user', 'content' => 'Hi']], $config);
    }

    private function streamingDispatcher(
        RecordingUsageTracker $usage,
        InMemoryTelemetryRepository $telemetry,
    ): StreamingDispatcher {
        $budget = self::createStub(BudgetServiceInterface::class);
        $budget->method('check')->willReturn(BudgetCheckResult::allowed());

        $aspect = self::createStub(AspectInterface::class);
        $aspect->method('get')->willReturn(0);
        $context = self::createStub(Context::class);
        $context->method('getAspect')->willReturn($aspect);

        $extensionConfiguration = self::createStub(ExtensionConfiguration::class);
        $extensionConfiguration->method('get')->willReturn(['telemetry' => ['enabled' => '1']]);

        return new StreamingDispatcher(
            $budget,
            $usage,
            $telemetry,
            new FallbackCandidateResolver(self::createStub(LlmConfigurationRepository::class)),
            new NullLogger(),
            $context,
            $extensionConfiguration,
        );
    }

    // ====================================================================
    // Middleware pipeline wiring for direct (ad-hoc) calls — ADR-026 FU-5
    // ====================================================================

    #[Test]
    public function directChatRoutesThroughMiddlewarePipeline(): void
    {
        $spy     = new RecordingMiddleware();
        $manager = $this->buildManagerWithMiddleware([$spy]);

        $manager->chat([['role' => 'user', 'content' => 'Hello']], new ChatOptions(provider: 'openai'));

        self::assertCount(1, $spy->calls);
        self::assertSame(ProviderOperation::Chat, $spy->calls[0]['operation']);
        self::assertTrue($spy->calls[0]['fallbackChainEmpty'], 'Ad-hoc call has empty fallback chain');
        self::assertNull($spy->calls[0]['uid'], 'Synthesized configuration is unpersisted (uid = null)');
        self::assertStringStartsWith('ad-hoc:chat:', $spy->calls[0]['identifier']);
    }

    #[Test]
    public function directCompleteRoutesThroughMiddlewarePipeline(): void
    {
        $spy     = new RecordingMiddleware();
        $manager = $this->buildManagerWithMiddleware([$spy]);

        $manager->complete('prompt', new ChatOptions(provider: 'openai'));

        self::assertCount(1, $spy->calls);
        self::assertSame(ProviderOperation::Completion, $spy->calls[0]['operation']);
    }

    #[Test]
    public function directEmbedRoutesThroughMiddlewarePipeline(): void
    {
        $spy     = new RecordingMiddleware();
        $manager = $this->buildManagerWithMiddleware([$spy]);

        $manager->embed('text', new EmbeddingOptions(provider: 'openai'));

        self::assertCount(1, $spy->calls);
        self::assertSame(ProviderOperation::Embedding, $spy->calls[0]['operation']);
    }

    #[Test]
    public function directVisionRoutesThroughMiddlewarePipeline(): void
    {
        $spy      = new RecordingMiddleware();
        $provider = new TestableVisionProvider();
        $manager  = $this->buildManagerWithMiddleware([$spy], $provider);

        $manager->vision([
            ['type' => 'image_url', 'image_url' => ['url' => 'https://example.test/i.png']],
        ], new VisionOptions(provider: 'openai-vision'));

        self::assertCount(1, $spy->calls);
        self::assertSame(ProviderOperation::Vision, $spy->calls[0]['operation']);
    }

    #[Test]
    public function directChatWithToolsRoutesThroughMiddlewarePipeline(): void
    {
        $spy      = new RecordingMiddleware();
        $provider = new TestableToolProvider();
        $manager  = $this->buildManagerWithMiddleware([$spy], $provider);

        $manager->chatWithTools(
            [['role' => 'user', 'content' => 'hi']],
            [ToolSpec::fromArray(['type' => 'function', 'function' => ['name' => 'noop', 'description' => '', 'parameters' => []]])],
            new ToolOptions(provider: 'openai-tools'),
        );

        self::assertCount(1, $spy->calls);
        self::assertSame(ProviderOperation::Tools, $spy->calls[0]['operation']);
    }

    #[Test]
    public function embedPlumbsCacheMetadataWhenTtlPositive(): void
    {
        $spy     = new RecordingMiddleware();
        $manager = $this->buildManagerWithMiddleware([$spy]);

        // EmbeddingOptions defaults to cacheTtl = 86400, so cache metadata
        // should be set on the ProviderCallContext the middleware sees.
        $manager->embed('text', new EmbeddingOptions(provider: 'openai'));

        self::assertCount(1, $spy->calls);
        $metadata = $spy->calls[0]['metadata'];
        self::assertArrayHasKey(CacheMiddleware::METADATA_CACHE_KEY, $metadata);
        self::assertArrayHasKey(CacheMiddleware::METADATA_CACHE_TTL, $metadata);
        self::assertSame(86400, $metadata[CacheMiddleware::METADATA_CACHE_TTL]);
    }

    #[Test]
    public function embedOmitsCacheMetadataWhenTtlZero(): void
    {
        $spy     = new RecordingMiddleware();
        $manager = $this->buildManagerWithMiddleware([$spy]);

        $manager->embed('text', EmbeddingOptions::noCache()->withProvider('openai'));

        self::assertCount(1, $spy->calls);
        $metadata = $spy->calls[0]['metadata'];
        self::assertArrayNotHasKey(CacheMiddleware::METADATA_CACHE_KEY, $metadata);
    }

    #[Test]
    public function chatPlumbsBudgetMetadataFromOptions(): void
    {
        // REC #4 slice 15a — the manager translates the typed
        // ChatOptions::beUserUid / plannedCost fields into the metadata
        // keys that BudgetMiddleware reads from the ProviderCallContext.
        $spy     = new RecordingMiddleware();
        $manager = $this->buildManagerWithMiddleware([$spy]);

        $options = (new ChatOptions())
            ->withProvider('openai')
            ->withBeUserUid(7)
            ->withPlannedCost(0.42);

        $manager->chat([['role' => 'user', 'content' => 'hi']], $options);

        self::assertCount(1, $spy->calls);
        $metadata = $spy->calls[0]['metadata'];
        self::assertSame(7, $metadata[BudgetMiddleware::METADATA_BE_USER_UID]);
        self::assertSame(0.42, $metadata[BudgetMiddleware::METADATA_PLANNED_COST]);
    }

    #[Test]
    public function chatOmitsBudgetMetadataWhenOptionsAreUnset(): void
    {
        // Default ChatOptions leave both fields null — the manager must
        // not fabricate keys for them. BudgetMiddleware then takes its
        // documented "skip the check" branch.
        $spy     = new RecordingMiddleware();
        $manager = $this->buildManagerWithMiddleware([$spy]);

        $manager->chat([['role' => 'user', 'content' => 'hi']], new ChatOptions(provider: 'openai'));

        self::assertCount(1, $spy->calls);
        $metadata = $spy->calls[0]['metadata'];
        self::assertArrayNotHasKey(BudgetMiddleware::METADATA_BE_USER_UID, $metadata);
        self::assertArrayNotHasKey(BudgetMiddleware::METADATA_PLANNED_COST, $metadata);
    }

    #[Test]
    public function chatPlumbsCallerSourceMetadataFromOptions(): void
    {
        // ADR-177 — the manager translates the caller identity on the
        // options object into the metadata keys TelemetryMiddleware
        // persists as source_extension / source_operation.
        $spy     = new RecordingMiddleware();
        $manager = $this->buildManagerWithMiddleware([$spy]);

        $options = (new ChatOptions())
            ->withProvider('openai')
            ->withCallerSource('ai_seo_helper', 'requestAi');

        $manager->chat([['role' => 'user', 'content' => 'hi']], $options);

        self::assertCount(1, $spy->calls);
        $metadata = $spy->calls[0]['metadata'];
        self::assertSame('ai_seo_helper', $metadata[TelemetryMiddleware::METADATA_SOURCE_EXTENSION]);
        self::assertSame('requestAi', $metadata[TelemetryMiddleware::METADATA_SOURCE_OPERATION]);
    }

    #[Test]
    public function chatOmitsCallerSourceMetadataWhenOptionsAreUnannotated(): void
    {
        $spy     = new RecordingMiddleware();
        $manager = $this->buildManagerWithMiddleware([$spy]);

        $manager->chat([['role' => 'user', 'content' => 'hi']], new ChatOptions(provider: 'openai'));

        self::assertCount(1, $spy->calls);
        $metadata = $spy->calls[0]['metadata'];
        self::assertArrayNotHasKey(TelemetryMiddleware::METADATA_SOURCE_EXTENSION, $metadata);
        self::assertArrayNotHasKey(TelemetryMiddleware::METADATA_SOURCE_OPERATION, $metadata);
    }

    #[Test]
    public function completePlumbsBudgetMetadataFromOptions(): void
    {
        // Mirror of chatPlumbsBudgetMetadataFromOptions for the
        // complete() entry point — closes the metadata-bypass that
        // PR #177 review (Copilot) found in slice 15a where only
        // chat() carried the metadata.
        $spy     = new RecordingMiddleware();
        $manager = $this->buildManagerWithMiddleware([$spy]);

        $options = (new ChatOptions())
            ->withProvider('openai')
            ->withBeUserUid(13)
            ->withPlannedCost(0.17);

        $manager->complete('hello', $options);

        self::assertCount(1, $spy->calls);
        $metadata = $spy->calls[0]['metadata'];
        self::assertSame(13, $metadata[BudgetMiddleware::METADATA_BE_USER_UID]);
        self::assertSame(0.17, $metadata[BudgetMiddleware::METADATA_PLANNED_COST]);
    }

    #[Test]
    public function chatWithToolsPlumbsBudgetMetadataFromOptions(): void
    {
        // ToolOptions extends ChatOptions, so the typed budget fields
        // are already present on the subclass — just need to be plumbed
        // through the chatWithTools() entrypoint identically to chat().
        $spy      = new RecordingMiddleware();
        $provider = new TestableToolProvider();
        $manager  = $this->buildManagerWithMiddleware([$spy], $provider);

        $options = new ToolOptions(
            provider: 'openai-tools',
            beUserUid: 21,
            plannedCost: 0.05,
        );

        $manager->chatWithTools(
            [['role' => 'user', 'content' => 'hi']],
            [ToolSpec::fromArray(['type' => 'function', 'function' => ['name' => 'noop', 'description' => '', 'parameters' => []]])],
            $options,
        );

        self::assertCount(1, $spy->calls);
        $metadata = $spy->calls[0]['metadata'];
        self::assertSame(21, $metadata[BudgetMiddleware::METADATA_BE_USER_UID]);
        self::assertSame(0.05, $metadata[BudgetMiddleware::METADATA_PLANNED_COST]);
    }

    #[Test]
    public function embedPlumbsBudgetMetadataFromOptions(): void
    {
        // REC #4 slice 15b — same wiring as chat()/complete() but
        // through the embed() entry point, which already maintained
        // its own metadata array (cache keys). Budget keys must
        // coexist with cache keys without overwriting them.
        $spy     = new RecordingMiddleware();
        $manager = $this->buildManagerWithMiddleware([$spy]);

        $options = (new EmbeddingOptions(cacheTtl: 0))
            ->withProvider('openai')
            ->withBeUserUid(7)
            ->withPlannedCost(0.42);

        $manager->embed('hello', $options);

        self::assertCount(1, $spy->calls);
        $metadata = $spy->calls[0]['metadata'];
        self::assertSame(7, $metadata[BudgetMiddleware::METADATA_BE_USER_UID]);
        self::assertSame(0.42, $metadata[BudgetMiddleware::METADATA_PLANNED_COST]);
    }

    #[Test]
    public function embedKeepsBudgetAndCacheMetadataTogether(): void
    {
        // Budget metadata must not collide with cache metadata in the
        // embed() pipeline — both must reach the middleware so
        // BudgetMiddleware AND CacheMiddleware can both do their job.
        $spy     = new RecordingMiddleware();
        $manager = $this->buildManagerWithMiddleware([$spy]);

        $options = (new EmbeddingOptions())
            ->withProvider('openai')
            ->withBeUserUid(11)
            ->withPlannedCost(0.05);

        $manager->embed('hello', $options);

        self::assertCount(1, $spy->calls);
        $metadata = $spy->calls[0]['metadata'];
        self::assertSame(11, $metadata[BudgetMiddleware::METADATA_BE_USER_UID]);
        self::assertSame(0.05, $metadata[BudgetMiddleware::METADATA_PLANNED_COST]);
        self::assertArrayHasKey(CacheMiddleware::METADATA_CACHE_KEY, $metadata);
        self::assertArrayHasKey(CacheMiddleware::METADATA_CACHE_TTL, $metadata);
    }

    #[Test]
    public function visionPlumbsBudgetMetadataFromOptions(): void
    {
        $spy      = new RecordingMiddleware();
        $provider = new TestableVisionProvider();
        $manager  = $this->buildManagerWithMiddleware([$spy], $provider);

        $options = (new VisionOptions())
            ->withProvider('openai-vision')
            ->withBeUserUid(21)
            ->withPlannedCost(0.10);

        $manager->vision(
            [['type' => 'image_url', 'image_url' => ['url' => 'https://example.test/i.png']]],
            $options,
        );

        self::assertCount(1, $spy->calls);
        $metadata = $spy->calls[0]['metadata'];
        self::assertSame(21, $metadata[BudgetMiddleware::METADATA_BE_USER_UID]);
        self::assertSame(0.10, $metadata[BudgetMiddleware::METADATA_PLANNED_COST]);
    }

    #[Test]
    public function chatPlumbsOnlyBeUserUidWhenPlannedCostUnset(): void
    {
        // Each field is independently optional — a uid-only call (the
        // common "I know who but not the cost" shape from CompletionService
        // auto-populate) must not leak a planned_cost: 0.0 entry that
        // would change BudgetMiddleware behaviour vs. the absent-key path.
        $spy     = new RecordingMiddleware();
        $manager = $this->buildManagerWithMiddleware([$spy]);

        $options = (new ChatOptions())->withProvider('openai')->withBeUserUid(11);

        $manager->chat([['role' => 'user', 'content' => 'hi']], $options);

        self::assertCount(1, $spy->calls);
        $metadata = $spy->calls[0]['metadata'];
        self::assertSame(11, $metadata[BudgetMiddleware::METADATA_BE_USER_UID]);
        self::assertArrayNotHasKey(BudgetMiddleware::METADATA_PLANNED_COST, $metadata);
    }

    /**
     * Build a fresh LlmServiceManager pre-configured with the given middleware
     * and (optionally) a non-default TestableProvider. Separate setup from the
     * default subject so ad-hoc tests can inspect a specific middleware stack.
     *
     * @param list<ProviderMiddlewareInterface> $middleware
     */
    private function buildManagerWithMiddleware(
        array $middleware,
        ?TestableProvider $provider = null,
    ): LlmServiceManager {
        $manager = $this->createLlmServiceManager(
            $this->extensionConfigStub,
            $this->loggerStub,
            $this->adapterRegistryStub,
            new MiddlewarePipeline($middleware),
            self::createStub(CacheManagerInterface::class),
        );
        $testProvider = $provider ?? new TestableProvider();
        $testProvider->setNextResponse(new CompletionResponse(
            content: 'stub',
            model: 'stub',
            usage: new UsageStatistics(1, 1, 2),
            finishReason: 'stop',
            provider: $testProvider->getIdentifier(),
        ));
        $testProvider->setNextEmbeddingResponse(new EmbeddingResponse(
            embeddings: [[0.1, 0.2]],
            model: 'stub',
            usage: new UsageStatistics(1, 0, 1),
            provider: $testProvider->getIdentifier(),
        ));
        if ($testProvider instanceof TestableVisionProvider) {
            $testProvider->setNextVisionResponse(new VisionResponse(
                description: 'stub',
                model: 'stub',
                usage: new UsageStatistics(1, 1, 2),
                provider: $testProvider->getIdentifier(),
            ));
        }

        $manager->registerProvider($testProvider);

        return $manager;
    }

    /**
     * completeForConfiguration() and complete() carry the caller's
     * skip-request-count flag to the pipeline, as chat() does (#473), so a
     * sub-call's request is recorded without being counted.
     */
    #[Test]
    public function completeForConfigurationThreadsSuppressRequestCountIntoPipelineMetadata(): void
    {
        $spy = $this->runCompleteForConfiguration((new ChatOptions())->withSuppressRequestCount(true));

        self::assertCount(1, $spy->calls);
        self::assertArrayHasKey(UsageMiddleware::METADATA_SKIP_REQUEST_COUNT, $spy->calls[0]['metadata']);
        self::assertTrue($spy->calls[0]['metadata'][UsageMiddleware::METADATA_SKIP_REQUEST_COUNT]);
    }

    #[Test]
    public function completeForConfigurationOmitsSkipRequestCountMetadataByDefault(): void
    {
        $spy = $this->runCompleteForConfiguration(new ChatOptions());

        self::assertCount(1, $spy->calls);
        self::assertArrayNotHasKey(UsageMiddleware::METADATA_SKIP_REQUEST_COUNT, $spy->calls[0]['metadata']);
    }

    #[Test]
    public function completeThreadsSuppressRequestCountThroughTheDefaultConfiguration(): void
    {
        $spy = $this->runCompleteOnDefaultConfiguration((new ChatOptions())->withSuppressRequestCount(true));

        self::assertCount(1, $spy->calls);
        self::assertArrayHasKey(UsageMiddleware::METADATA_SKIP_REQUEST_COUNT, $spy->calls[0]['metadata']);
        self::assertTrue($spy->calls[0]['metadata'][UsageMiddleware::METADATA_SKIP_REQUEST_COUNT]);
    }

    #[Test]
    public function completeOmitsSkipRequestCountMetadataOnTheDefaultConfigurationByDefault(): void
    {
        $spy = $this->runCompleteOnDefaultConfiguration(new ChatOptions());

        self::assertCount(1, $spy->calls);
        self::assertArrayNotHasKey(UsageMiddleware::METADATA_SKIP_REQUEST_COUNT, $spy->calls[0]['metadata']);
    }

    #[Test]
    public function completeThreadsSuppressRequestCountOnAPinnedProvider(): void
    {
        $spy = $this->runCompleteOnPinnedProvider((new ChatOptions(provider: 'openai'))->withSuppressRequestCount(true));

        self::assertCount(1, $spy->calls);
        self::assertArrayHasKey(UsageMiddleware::METADATA_SKIP_REQUEST_COUNT, $spy->calls[0]['metadata']);
        self::assertTrue($spy->calls[0]['metadata'][UsageMiddleware::METADATA_SKIP_REQUEST_COUNT]);
    }

    #[Test]
    public function completeOmitsSkipRequestCountMetadataOnAPinnedProviderByDefault(): void
    {
        $spy = $this->runCompleteOnPinnedProvider(new ChatOptions(provider: 'openai'));

        self::assertCount(1, $spy->calls);
        self::assertArrayNotHasKey(UsageMiddleware::METADATA_SKIP_REQUEST_COUNT, $spy->calls[0]['metadata']);
    }

    private function runCompleteForConfiguration(ChatOptions $options): RecordingMiddleware
    {
        $spy     = new RecordingMiddleware();
        $manager = $this->createLlmServiceManager(
            $this->extensionConfigStub,
            $this->loggerStub,
            $this->requestCountAdapterRegistry(),
            new MiddlewarePipeline([$spy]),
            self::createStub(CacheManagerInterface::class),
        );

        $manager->completeForConfiguration('Hi', $this->requestCountConfiguration(), $options);

        return $spy;
    }

    private function runCompleteOnDefaultConfiguration(ChatOptions $options): RecordingMiddleware
    {
        $configRepo = self::createStub(LlmConfigurationRepository::class);
        $configRepo->method('findDefault')->willReturn($this->requestCountConfiguration());

        $spy     = new RecordingMiddleware();
        $manager = $this->createLlmServiceManager(
            $this->extensionConfigStub,
            $this->loggerStub,
            $this->requestCountAdapterRegistry(),
            new MiddlewarePipeline([$spy]),
            self::createStub(CacheManagerInterface::class),
            $configRepo,
        );

        $manager->complete('Hi', $options);

        return $spy;
    }

    private function runCompleteOnPinnedProvider(ChatOptions $options): RecordingMiddleware
    {
        $spy     = new RecordingMiddleware();
        $manager = $this->createLlmServiceManager(
            $this->extensionConfigStub,
            $this->loggerStub,
            $this->adapterRegistryStub,
            new MiddlewarePipeline([$spy]),
            self::createStub(CacheManagerInterface::class),
        );
        $manager->registerProvider(new TestableProvider());

        $manager->complete('Hi', $options);

        return $spy;
    }

    private function requestCountConfiguration(): LlmConfiguration
    {
        $config = self::createStub(LlmConfiguration::class);
        $config->method('getLlmModel')->willReturn(self::createStub(Model::class));
        $config->method('getIdentifier')->willReturn('request-count-config');
        $config->method('toOptionsArray')->willReturn([]);
        $config->method('getFallbackChainDTO')->willReturn(FallbackChain::fromArray([]));

        return $config;
    }

    private function requestCountAdapterRegistry(): ProviderAdapterRegistryInterface
    {
        $response = new CompletionResponse(
            content: 'ok',
            model: 'gpt-4o',
            usage: new UsageStatistics(1, 1, 2),
            finishReason: 'stop',
            provider: 'test',
        );
        $adapter = self::createStub(ProviderInterface::class);
        $adapter->method('chatCompletion')->willReturn($response);
        $adapter->method('complete')->willReturn($response);

        $registry = self::createStub(ProviderAdapterRegistryInterface::class);
        $registry->method('createAdapterFromModel')->willReturn($adapter);

        return $registry;
    }
}

/**
 * Middleware that captures every invocation's configuration + operation for
 * assertions without wrapping or transforming behaviour.
 */
final class RecordingMiddleware implements ProviderMiddlewareInterface
{
    /** @var list<array{operation: ProviderOperation, identifier: string, fallbackChainEmpty: bool, uid: ?int, metadata: array<string, mixed>}> */
    public array $calls = [];

    public function handle(
        ProviderCallContext $context,
        callable $next,
    ): mixed {
        $configuration = $context->configuration;
        assert($configuration instanceof LlmConfiguration);

        $this->calls[] = [
            'operation'          => $context->operation,
            'identifier'         => $configuration->getIdentifier(),
            'fallbackChainEmpty' => $configuration->getFallbackChainDTO()->isEmpty(),
            'uid'                => $configuration->getUid(),
            'metadata'           => $context->metadata,
        ];

        return $next($context);
    }
}

/**
 * Testable provider implementation for unit testing.
 */
class TestableProvider extends AbstractProvider
{
    private ?CompletionResponse $nextResponse = null;

    private ?EmbeddingResponse $nextEmbeddingResponse = null;

    /** @var array<string, mixed> */
    private array $lastOptions = [];

    /** @var array<string, mixed> */
    private array $lastConfiguration = [];

    /**
     * Messages the provider last received (for asserting input screening on the
     * ad-hoc provider-key path, ADR-087).
     *
     * @var list<ChatMessage|array<string, mixed>>
     */
    public array $capturedMessages = [];

    /**
     * The input the provider last embedded (for asserting input screening on
     * the embedding paths).
     *
     * @var string|array<int, string>
     */
    public string|array $capturedEmbeddingInput = '';

    /**
     * The options the last analyzeImage() call was handed — the caller's own,
     * plus whatever the manager resolved on their behalf.
     *
     * @var array<string, mixed>
     */
    public array $capturedVisionOptions = [];

    public function __construct(
        private readonly string $id = 'openai',
        private readonly string $providerName = 'OpenAI',
        private readonly bool $available = true,
    ) {
        // Skip parent constructor as it requires dependencies
    }

    public function getName(): string
    {
        return $this->providerName;
    }

    public function getIdentifier(): string
    {
        return $this->id;
    }

    public function isAvailable(): bool
    {
        return $this->available;
    }

    public function supportsFeature(string|ModelCapability $feature): bool
    {
        $featureValue = $feature instanceof ModelCapability ? $feature->value : $feature;

        return in_array($featureValue, ['chat', 'embeddings', 'vision'], true);
    }

    public function chatCompletion(array $messages, array $options = []): CompletionResponse
    {
        $this->lastOptions      = $options;
        $this->capturedMessages = $messages;

        return $this->nextResponse ?? new CompletionResponse(
            content: 'Default response',
            model: 'gpt-4o',
            usage: new UsageStatistics(0, 0, 0),
            finishReason: 'stop',
            provider: $this->id,
        );
    }

    public function complete(string $prompt, array $options = []): CompletionResponse
    {
        return $this->chatCompletion([['role' => 'user', 'content' => $prompt]], $options);
    }

    public function embeddings(string|array $input, array $options = []): EmbeddingResponse
    {
        $this->lastOptions            = $options;
        $this->capturedEmbeddingInput = $input;

        return $this->nextEmbeddingResponse ?? new EmbeddingResponse(
            embeddings: [array_fill(0, 1536, 0.0)],
            model: 'text-embedding-3-small',
            usage: new UsageStatistics(0, 0, 0),
            provider: $this->id,
        );
    }

    public function getAvailableModels(): array
    {
        return ['gpt-4o' => 'GPT-4o', 'gpt-4o-mini' => 'GPT-4o Mini'];
    }

    public function getDefaultModel(): string
    {
        return 'gpt-4o';
    }

    public function configure(array $config): void
    {
        $this->lastConfiguration = $config;
    }

    protected function getDefaultBaseUrl(): string
    {
        return 'https://api.openai.com/v1';
    }

    public function setNextResponse(CompletionResponse $response): void
    {
        $this->nextResponse = $response;
    }

    public function setNextEmbeddingResponse(EmbeddingResponse $response): void
    {
        $this->nextEmbeddingResponse = $response;
    }

    /**
     * @return array<string, mixed>
     */
    public function getLastOptions(): array
    {
        return $this->lastOptions;
    }

    /**
     * @return array<string, mixed>
     */
    public function getLastConfiguration(): array
    {
        return $this->lastConfiguration;
    }
}

/**
 * Testable provider that supports vision capabilities.
 */
class TestableVisionProvider extends TestableProvider implements VisionCapableInterface
{
    private ?VisionResponse $nextVisionResponse = null;

    /** @var list<VisionContent|array<string, mixed>> */
    public array $capturedContent = [];

    public function __construct()
    {
        parent::__construct('openai-vision', 'OpenAI Vision');
    }

    public function setNextVisionResponse(VisionResponse $response): void
    {
        $this->nextVisionResponse = $response;
    }

    public function analyzeImage(array $content, array $options = []): VisionResponse
    {
        $this->capturedContent       = $content;
        $this->capturedVisionOptions = $options;

        return $this->nextVisionResponse ?? new VisionResponse(
            description: 'Default description',
            model: 'gpt-4o',
            usage: new UsageStatistics(0, 0, 0),
            provider: $this->getIdentifier(),
        );
    }

    public function supportsVision(): bool
    {
        return true;
    }

    public function getSupportedImageFormats(): array
    {
        return ['jpeg', 'png', 'gif', 'webp'];
    }

    public function getMaxImageSize(): int
    {
        return 20 * 1024 * 1024;
    }
}

/**
 * Testable provider that supports streaming capabilities.
 */
class TestableStreamingProvider extends TestableProvider implements StreamingCapableInterface
{
    public function __construct()
    {
        parent::__construct('openai-stream', 'OpenAI Stream');
    }

    public function streamChatCompletion(array $messages, array $options = []): Generator
    {
        yield 'Hello';
        yield ' World';
    }

    public function supportsStreaming(): bool
    {
        return true;
    }
}

/**
 * Streaming-capable provider stub that records the options it received — shared by the
 * streaming tests so the throw-stubs live in one place (avoids duplicated fixtures).
 */
class StubStreamingProvider extends TestableProvider implements StreamingCapableInterface
{
    /** @var array<string, mixed> */
    public array $capturedOptions = [];

    /** @var list<ChatMessage|array<string, mixed>> */
    public array $capturedMessages = [];

    public function __construct()
    {
        parent::__construct('mock', 'Mock');
    }

    public function streamChatCompletion(array $messages, array $options = []): Generator
    {
        $this->capturedMessages = $messages;
        $this->capturedOptions  = $options;
        yield 'Streaming';
        yield ' response';
    }

    public function supportsStreaming(): bool
    {
        return true;
    }
}

/**
 * Testable provider that supports tool calling capabilities.
 */
class TestableToolProvider extends TestableProvider implements ToolCapableInterface
{
    /** @var list<ToolSpec> */
    public array $capturedTools = [];

    public function __construct()
    {
        parent::__construct('openai-tools', 'OpenAI Tools');
    }

    public function chatCompletionWithTools(array $messages, array $tools, array $options = []): CompletionResponse
    {
        // Capture so tests can assert that LlmServiceManager normalised
        // legacy array fixtures into typed ToolSpec instances before forwarding.
        $this->capturedTools = $tools;

        return $this->chatCompletion($messages, $options);
    }

    public function supportsTools(): bool
    {
        return true;
    }
}

/**
 * Testable provider that does not support embeddings.
 */
class TestableNoEmbeddingsProvider extends TestableProvider
{
    public function __construct()
    {
        parent::__construct('limited', 'Limited Provider');
    }

    public function supportsFeature(string|ModelCapability $feature): bool
    {
        $featureValue = $feature instanceof ModelCapability ? $feature->value : $feature;

        // Does NOT support embeddings
        return $featureValue === 'chat';
    }

    public function embeddings(string|array $input, array $options = []): EmbeddingResponse
    {
        throw new UnsupportedFeatureException('Provider "limited" does not support embeddings', 4932152837);
    }
}
