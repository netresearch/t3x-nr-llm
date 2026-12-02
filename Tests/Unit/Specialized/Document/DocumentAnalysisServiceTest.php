<?php

/*
 * Copyright (c) 2025-2026 Netresearch DTT GmbH
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Netresearch\NrLlm\Tests\Unit\Specialized\Document;

use Netresearch\NrLlm\Domain\Model\CompletionResponse;
use Netresearch\NrLlm\Domain\Model\LlmConfiguration;
use Netresearch\NrLlm\Domain\Model\Model;
use Netresearch\NrLlm\Domain\Model\Provider;
use Netresearch\NrLlm\Domain\Model\UsageStatistics;
use Netresearch\NrLlm\Domain\Model\VisionResponse;
use Netresearch\NrLlm\Domain\Repository\LlmConfigurationRepository;
use Netresearch\NrLlm\Domain\ValueObject\ModelResolution;
use Netresearch\NrLlm\Provider\Contract\DocumentCapableInterface;
use Netresearch\NrLlm\Provider\Contract\ProviderInterface;
use Netresearch\NrLlm\Provider\Exception\ProviderException;
use Netresearch\NrLlm\Provider\Middleware\ProviderOperation;
use Netresearch\NrLlm\Provider\ProviderAdapterRegistryInterface;
use Netresearch\NrLlm\Service\Budget\BackendUserContextResolverInterface;
use Netresearch\NrLlm\Service\ConfigurationResolver;
use Netresearch\NrLlm\Service\Feature\VisionServiceInterface;
use Netresearch\NrLlm\Service\LlmServiceManagerInterface;
use Netresearch\NrLlm\Service\ModelSelectionServiceInterface;
use Netresearch\NrLlm\Service\Option\ChatOptions;
use Netresearch\NrLlm\Service\Option\VisionOptions;
use Netresearch\NrLlm\Service\Site\SiteLlmSettings;
use Netresearch\NrLlm\Specialized\Document\DocumentAnalysisService;
use Netresearch\NrLlm\Specialized\Document\PdfRasterizerInterface;
use Netresearch\NrLlm\Specialized\Exception\ServiceUnavailableException;
use Netresearch\NrLlm\Specialized\Exception\UnsupportedFormatException;
use Netresearch\NrLlm\Tests\Unit\AbstractUnitTestCase;
use Netresearch\NrLlm\Tests\Unit\Service\Site\SiteLlmSettingsTest;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;

#[AllowMockObjectsWithoutExpectations]
#[CoversClass(DocumentAnalysisService::class)]
class DocumentAnalysisServiceTest extends AbstractUnitTestCase
{
    private const PDF = "%PDF-1.7\nfake-document-bytes";

    private const PROMPT = 'Summarize this document.';

    private LlmServiceManagerInterface&MockObject $llmManager;

    private VisionServiceInterface&MockObject $visionService;

    private PdfRasterizerInterface&MockObject $rasterizer;

    private DocumentAnalysisService $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->llmManager    = $this->createMock(LlmServiceManagerInterface::class);
        $this->visionService = $this->createMock(VisionServiceInterface::class);
        $this->rasterizer    = $this->createMock(PdfRasterizerInterface::class);
        $this->subject       = new DocumentAnalysisService(
            $this->llmManager,
            $this->visionService,
            $this->rasterizer,
        );
    }

    /**
     * @return (ProviderInterface&DocumentCapableInterface)&MockObject
     */
    private function createDocumentCapableProvider(
        string $identifier = 'gemini',
        bool $supportsDocuments = true,
    ): MockObject {
        $provider = $this->createMockForIntersectionOfInterfaces([
            ProviderInterface::class,
            DocumentCapableInterface::class,
        ]);
        $provider->method('getIdentifier')->willReturn($identifier);
        $provider->method('supportsDocuments')->willReturn($supportsDocuments);
        $provider->method('getSupportedDocumentFormats')->willReturn($supportsDocuments ? ['pdf'] : []);

        return $provider;
    }

    private function completionResponse(string $content, string $model = 'gemini-3-pro', string $provider = 'gemini'): CompletionResponse
    {
        return new CompletionResponse(
            content: $content,
            model: $model,
            usage: new UsageStatistics(10, 5, 15),
            provider: $provider,
        );
    }

    private function visionResponse(string $description): VisionResponse
    {
        return new VisionResponse(
            description: $description,
            model: 'gpt-5.2',
            usage: new UsageStatistics(10, 5, 15),
            provider: 'openai',
        );
    }

    #[Test]
    public function analyzeDocumentUsesNativePathWhenProviderIsDocumentCapable(): void
    {
        $this->llmManager->method('resolveEffectiveConfiguration')->willReturn(null);
        $this->llmManager->expects(self::once())->method('getProvider')->with(null)->willReturn($this->createDocumentCapableProvider());

        $capturedMessages = null;
        $capturedOptions  = null;
        $this->llmManager
            ->expects(self::once())
            ->method('chat')
            ->willReturnCallback(function (array $messages, ChatOptions $options) use (&$capturedMessages, &$capturedOptions): CompletionResponse {
                $capturedMessages = $messages;
                $capturedOptions  = $options;

                return $this->completionResponse('Whole-document summary');
            });

        $this->rasterizer->expects(self::never())->method('isAvailable');
        $this->rasterizer->expects(self::never())->method('renderDocument');
        $this->visionService->expects(self::never())->method('analyzeImageFull');

        $result = $this->subject->analyzeDocument(self::PDF, self::PROMPT);

        self::assertTrue($result->usedNativeDocumentPath);
        self::assertSame(0, $result->rasterizedPageCount);
        self::assertSame('Whole-document summary', $result->text);
        self::assertSame('gemini-3-pro', $result->model);
        self::assertSame('gemini', $result->provider);

        self::assertSame(
            [
                [
                    'role'    => 'user',
                    'content' => [
                        [
                            'type' => 'text',
                            'text' => self::PROMPT,
                        ],
                        [
                            'type'   => 'document',
                            'source' => [
                                'type'       => 'base64',
                                'media_type' => 'application/pdf',
                                'data'       => base64_encode(self::PDF),
                            ],
                        ],
                    ],
                ],
            ],
            $capturedMessages,
        );
        self::assertInstanceOf(ChatOptions::class, $capturedOptions);
        self::assertNull($capturedOptions->getProvider());
    }

    #[Test]
    public function analyzeDocumentPassesOptionsThroughOnNativePath(): void
    {
        $this->llmManager->expects(self::once())->method('getProvider')->with('gemini')->willReturn($this->createDocumentCapableProvider());

        $capturedOptions = null;
        $this->llmManager
            ->expects(self::once())
            ->method('chat')
            ->willReturnCallback(function (array $messages, ChatOptions $options) use (&$capturedOptions): CompletionResponse {
                $capturedOptions = $options;

                return $this->completionResponse('ok');
            });

        $options = new ChatOptions(
            temperature: 0.3,
            maxTokens: 512,
            provider: 'gemini',
            model: 'gemini-3-pro',
            beUserUid: 7,
            plannedCost: 0.5,
        );

        $this->subject->analyzeDocument(self::PDF, self::PROMPT, $options);

        self::assertInstanceOf(ChatOptions::class, $capturedOptions);
        self::assertSame(0.3, $capturedOptions->getTemperature());
        self::assertSame(512, $capturedOptions->getMaxTokens());
        self::assertSame('gemini', $capturedOptions->getProvider());
        self::assertSame('gemini-3-pro', $capturedOptions->getModel());
        self::assertSame(7, $capturedOptions->getBeUserUid());
        self::assertSame(0.5, $capturedOptions->getPlannedCost());
    }

    #[Test]
    public function analyzeDocumentProbesDefaultConfigurationProvider(): void
    {
        $configuration = self::createStub(LlmConfiguration::class);
        $configuration->method('getProviderType')->willReturn('claude');

        $this->llmManager->method('resolveEffectiveConfiguration')->willReturn($configuration);
        $this->llmManager
            ->expects(self::once())
            ->method('getProvider')
            ->with('claude')
            ->willReturn($this->createDocumentCapableProvider('claude'));
        $this->llmManager->method('chat')->willReturn($this->completionResponse('ok', 'claude-opus-4-5', 'claude'));

        $result = $this->subject->analyzeDocument(self::PDF, self::PROMPT);

        self::assertTrue($result->usedNativeDocumentPath);
    }

    /**
     * The probe asks the adapter the default configuration's model record
     * builds, as chat() then sends to. Its provider type is the ADAPTER TYPE
     * ('anthropic'), and the keyed registry behind getProvider() is keyed by
     * the adapter's own name ('claude'): handing it the adapter type made a
     * Claude default, one of the two document-capable providers, fail with
     * 'Provider "anthropic" not found'.
     */
    #[Test]
    public function theProbeAsksTheAdapterTheDefaultConfigurationsModelBuilds(): void
    {
        $providerRecord = self::createStub(Provider::class);
        $providerRecord->method('getAdapterType')->willReturn('anthropic');
        $model = self::createStub(Model::class);
        $model->method('getProvider')->willReturn($providerRecord);

        $configuration = self::createStub(LlmConfiguration::class);
        $configuration->method('getProviderType')->willReturn('anthropic');
        $configuration->method('getLlmModel')->willReturn($model);

        $this->llmManager->method('resolveEffectiveConfiguration')->willReturn($configuration);
        // What KeyedProviderRegistry answers for a key it does not hold.
        $this->llmManager->method('getProvider')->willReturnCallback(
            static fn (?string $key): never => throw new ProviderException(sprintf('Provider "%s" not found', (string) $key), 6273324883),
        );
        $this->llmManager->method('chat')->willReturn($this->completionResponse('ok', 'claude-opus-4-5', 'claude'));

        $adapterRegistry = $this->createMock(ProviderAdapterRegistryInterface::class);
        $adapterRegistry->expects(self::once())->method('createAdapterFromModel')->with($model)->willReturn($this->createDocumentCapableProvider('claude'));

        $subject = new DocumentAnalysisService(
            $this->llmManager,
            $this->visionService,
            $this->rasterizer,
            null,
            null,
            $adapterRegistry,
        );

        self::assertTrue($subject->analyzeDocument(self::PDF, self::PROMPT)->usedNativeDocumentPath);
    }

    /**
     * A call for a site probes the provider of the configuration the site
     * names, which is the one chat() then sends to (ADR-244).
     */
    #[Test]
    public function aCallForASiteProbesTheProviderOfTheSitesConfiguration(): void
    {
        $default = self::createStub(LlmConfiguration::class);
        $default->method('getProviderType')->willReturn('claude');
        $shop = self::createStub(LlmConfiguration::class);
        $shop->method('getProviderType')->willReturn('openai');
        $shop->method('isActive')->willReturn(true);

        $repository = self::createStub(LlmConfigurationRepository::class);
        $repository->method('findOneByIdentifier')->willReturn($shop);

        $this->llmManager->method('resolveEffectiveConfiguration')->willReturn($default);
        $this->llmManager
            ->expects(self::once())
            ->method('getProvider')
            ->with('openai')
            ->willReturn($this->createDocumentCapableProvider('openai'));
        $this->llmManager->method('chat')->willReturn($this->completionResponse('ok', 'gpt-5.2', 'openai'));

        $subject = new DocumentAnalysisService(
            $this->llmManager,
            $this->visionService,
            $this->rasterizer,
            configurationResolver: new ConfigurationResolver($repository, new SiteLlmSettings(SiteLlmSettingsTest::siteFinder(['shop' => ['nrllm.configuration' => 'shop-writer']]))),
        );

        $subject->analyzeDocument(self::PDF, self::PROMPT, (new ChatOptions())->withSite('shop'));
    }

    /**
     * A site may name a configuration in criteria mode, which names no model
     * of its own. The probe selects its model for the Chat operation, as
     * chat() does, and hands that selection to the send (ADR-332).
     */
    #[Test]
    public function aCriteriaModeConfigurationNamedByASiteIsProbedThroughItsSelectedModel(): void
    {
        $shop       = $this->criteriaModeConfiguration();
        $model      = $this->modelOnProvider('anthropic');
        $resolution = ModelResolution::withoutDecision($model);

        $modelSelection = $this->createMock(ModelSelectionServiceInterface::class);
        $modelSelection->expects(self::once())->method('resolveModelForCall')->with($shop, ProviderOperation::Chat)->willReturn($resolution);

        $adapterRegistry = $this->createMock(ProviderAdapterRegistryInterface::class);
        $adapterRegistry->expects(self::once())->method('createAdapterFromModel')->with($model)->willReturn($this->createDocumentCapableProvider('claude'));

        $this->llmManager->expects(self::never())->method('getProvider');
        $this->llmManager->expects(self::never())->method('chat');
        $this->llmManager
            ->expects(self::once())
            ->method('chatForConfiguration')
            ->with(self::anything(), self::identicalTo($shop), self::isInstanceOf(ChatOptions::class), self::identicalTo($resolution))
            ->willReturn($this->completionResponse('ok', 'claude-opus-4-5', 'claude'));

        $subject = new DocumentAnalysisService(
            $this->llmManager,
            $this->visionService,
            $this->rasterizer,
            null,
            $this->resolverNamingForShop($shop),
            $adapterRegistry,
            $modelSelection,
        );

        $result = $subject->analyzeDocument(self::PDF, self::PROMPT, (new ChatOptions())->withSite('shop'));

        self::assertTrue($result->usedNativeDocumentPath);
        self::assertSame('ok', $result->text);
    }

    /**
     * Without the selection service a criteria-mode configuration fails in the
     * probe as before: the keyed lookup gets no key.
     */
    #[Test]
    public function withoutTheSelectionServiceACriteriaModeConfigurationStillFailsInTheProbe(): void
    {
        $shop = $this->criteriaModeConfiguration();

        $adapterRegistry = $this->createMock(ProviderAdapterRegistryInterface::class);
        $adapterRegistry->expects(self::never())->method('createAdapterFromModel');

        // What KeyedProviderRegistry answers for a null key.
        $this->llmManager->expects(self::once())->method('getProvider')->with(null)->willThrowException(
            new ProviderException('No provider specified and no default provider configured.', 6273324884),
        );
        $this->llmManager->expects(self::never())->method('chat');
        $this->llmManager->expects(self::never())->method('chatForConfiguration');

        $subject = new DocumentAnalysisService(
            $this->llmManager,
            $this->visionService,
            $this->rasterizer,
            null,
            $this->resolverNamingForShop($shop),
            $adapterRegistry,
        );

        $this->expectException(ProviderException::class);
        $this->expectExceptionMessage('No provider specified');

        $subject->analyzeDocument(self::PDF, self::PROMPT, (new ChatOptions())->withSite('shop'));
    }

    /**
     * A configuration with its own model is probed through that model and sent
     * through chat(), as before; the selection service is not asked.
     */
    #[Test]
    public function aFixedModelConfigurationIsNotSelectedAgainAndIsSentThroughChat(): void
    {
        $model = $this->modelOnProvider('anthropic');
        $shop  = self::createStub(LlmConfiguration::class);
        $shop->method('isActive')->willReturn(true);
        $shop->method('getLlmModel')->willReturn($model);
        $shop->method('getProviderType')->willReturn('anthropic');

        $modelSelection = $this->createMock(ModelSelectionServiceInterface::class);
        $modelSelection->expects(self::never())->method('resolveModelForCall');

        $adapterRegistry = $this->createMock(ProviderAdapterRegistryInterface::class);
        $adapterRegistry->expects(self::once())->method('createAdapterFromModel')->with($model)->willReturn($this->createDocumentCapableProvider('claude'));

        $this->llmManager->expects(self::never())->method('chatForConfiguration');
        $this->llmManager->expects(self::once())->method('chat')->willReturn($this->completionResponse('ok', 'claude-opus-4-5', 'claude'));

        $subject = new DocumentAnalysisService(
            $this->llmManager,
            $this->visionService,
            $this->rasterizer,
            null,
            $this->resolverNamingForShop($shop),
            $adapterRegistry,
            $modelSelection,
        );

        self::assertTrue($subject->analyzeDocument(self::PDF, self::PROMPT, (new ChatOptions())->withSite('shop'))->usedNativeDocumentPath);
    }

    /**
     * Criteria that select no model fail the call with the send's message,
     * not with the keyed registry's "no default provider".
     */
    #[Test]
    public function criteriaThatSelectNoModelFailWithTheSendsMessage(): void
    {
        $shop = $this->criteriaModeConfiguration();

        $modelSelection = self::createStub(ModelSelectionServiceInterface::class);
        $modelSelection->method('resolveModelForCall')->willReturn(ModelResolution::withoutDecision(null));

        $this->llmManager->expects(self::never())->method('getProvider');
        $this->llmManager->expects(self::never())->method('chat');
        $this->llmManager->expects(self::never())->method('chatForConfiguration');

        $subject = new DocumentAnalysisService(
            $this->llmManager,
            $this->visionService,
            $this->rasterizer,
            null,
            $this->resolverNamingForShop($shop),
            self::createStub(ProviderAdapterRegistryInterface::class),
            $modelSelection,
        );

        $this->expectException(ProviderException::class);
        $this->expectExceptionCode(1796473301);

        $subject->analyzeDocument(self::PDF, self::PROMPT, (new ChatOptions())->withSite('shop'));
    }

    /**
     * A configuration switched from fixed to criteria mode keeps its stored
     * model relation: the backend form only hides the field. The probe asks
     * the model the criteria select, as chat() does, not the retained one.
     */
    #[Test]
    public function aCriteriaModeConfigurationWithARetainedModelIsProbedThroughItsSelectedModel(): void
    {
        $retained = $this->modelOnProvider('openai');
        $selected = $this->modelOnProvider('anthropic');
        $shop     = self::createStub(LlmConfiguration::class);
        $shop->method('isActive')->willReturn(true);
        $shop->method('usesCriteriaSelection')->willReturn(true);
        $shop->method('getLlmModel')->willReturn($retained);
        $shop->method('getProviderType')->willReturn('openai');
        $resolution = ModelResolution::withoutDecision($selected);

        $modelSelection = $this->createMock(ModelSelectionServiceInterface::class);
        $modelSelection->expects(self::once())->method('resolveModelForCall')->with($shop, ProviderOperation::Chat)->willReturn($resolution);

        $adapterRegistry = $this->createMock(ProviderAdapterRegistryInterface::class);
        $adapterRegistry->expects(self::once())->method('createAdapterFromModel')->with(self::identicalTo($selected))->willReturn($this->createDocumentCapableProvider('claude'));

        $this->llmManager->expects(self::never())->method('getProvider');
        $this->llmManager->expects(self::never())->method('chat');
        $this->llmManager
            ->expects(self::once())
            ->method('chatForConfiguration')
            ->with(self::anything(), self::identicalTo($shop), self::isInstanceOf(ChatOptions::class), self::identicalTo($resolution))
            ->willReturn($this->completionResponse('ok', 'claude-opus-4-5', 'claude'));

        $subject = new DocumentAnalysisService(
            $this->llmManager,
            $this->visionService,
            $this->rasterizer,
            null,
            $this->resolverNamingForShop($shop),
            $adapterRegistry,
            $modelSelection,
        );

        self::assertTrue($subject->analyzeDocument(self::PDF, self::PROMPT, (new ChatOptions())->withSite('shop'))->usedNativeDocumentPath);
    }

    /**
     * A fixed-mode configuration whose model record is gone fails with the
     * send's message, as criteria that select nothing do.
     */
    #[Test]
    public function aFixedModeConfigurationWithoutItsModelRecordFailsWithTheSendsMessage(): void
    {
        $shop = self::createStub(LlmConfiguration::class);
        $shop->method('isActive')->willReturn(true);
        $shop->method('usesCriteriaSelection')->willReturn(false);
        $shop->method('getLlmModel')->willReturn(null);
        $shop->method('getProviderType')->willReturn('');

        $modelSelection = self::createStub(ModelSelectionServiceInterface::class);
        $modelSelection->method('resolveModelForCall')->willReturn(ModelResolution::withoutDecision(null));

        $this->llmManager->expects(self::never())->method('getProvider');
        $this->llmManager->expects(self::never())->method('chat');
        $this->llmManager->expects(self::never())->method('chatForConfiguration');

        $subject = new DocumentAnalysisService(
            $this->llmManager,
            $this->visionService,
            $this->rasterizer,
            null,
            $this->resolverNamingForShop($shop),
            self::createStub(ProviderAdapterRegistryInterface::class),
            $modelSelection,
        );

        $this->expectException(ProviderException::class);
        $this->expectExceptionCode(1796473301);

        $subject->analyzeDocument(self::PDF, self::PROMPT, (new ChatOptions())->withSite('shop'));
    }

    /**
     * A criteria-mode configuration whose selected model reads no PDF does
     * not fall back to rasterization: vision() is not handed the probe's
     * selection (ADR-332, ADR-334).
     */
    #[Test]
    public function aCriteriaModeConfigurationWhoseSelectedModelReadsNoDocumentsRefusesTheRasterizationFallback(): void
    {
        $shop = self::createStub(LlmConfiguration::class);
        $shop->method('isActive')->willReturn(true);
        $shop->method('usesCriteriaSelection')->willReturn(true);
        $shop->method('getLlmModel')->willReturn(null);
        $shop->method('getProviderType')->willReturn('');
        $shop->method('getIdentifier')->willReturn('shop-writer');
        $model      = $this->modelOnProvider('openai');
        $resolution = ModelResolution::withoutDecision($model);

        $modelSelection = self::createStub(ModelSelectionServiceInterface::class);
        $modelSelection->method('resolveModelForCall')->willReturn($resolution);

        $noDocuments = self::createStub(ProviderInterface::class);
        $noDocuments->method('getIdentifier')->willReturn('openai');
        $adapterRegistry = self::createStub(ProviderAdapterRegistryInterface::class);
        $adapterRegistry->method('createAdapterFromModel')->willReturn($noDocuments);

        $this->rasterizer->method('isAvailable')->willReturn(true);
        $this->rasterizer->expects(self::never())->method('renderDocument');
        $this->visionService->expects(self::never())->method('analyzeImageFull');
        $this->llmManager->expects(self::never())->method('vision');
        $this->llmManager->expects(self::never())->method('chat');
        $this->llmManager->expects(self::never())->method('chatForConfiguration');

        $subject = new DocumentAnalysisService(
            $this->llmManager,
            $this->visionService,
            $this->rasterizer,
            null,
            $this->resolverNamingForShop($shop),
            $adapterRegistry,
            $modelSelection,
        );

        $this->expectException(ServiceUnavailableException::class);
        $this->expectExceptionCode(1796473302);
        $this->expectExceptionMessageMatches('/"shop-writer".*cannot read documents.*ignore/s');

        $subject->analyzeDocument(self::PDF, self::PROMPT, (new ChatOptions())->withSite('shop'));
    }

    /**
     * A model the caller names on the options would win the send over the one
     * the probe selected and checked, so on the criteria-selection path a
     * different named model is refused instead of sent unchecked (ADR-332).
     */
    #[Test]
    public function aCallerModelThatDiffersFromTheCriteriaSelectionIsRefused(): void
    {
        $shop = self::createStub(LlmConfiguration::class);
        $shop->method('isActive')->willReturn(true);
        $shop->method('usesCriteriaSelection')->willReturn(true);
        $shop->method('getLlmModel')->willReturn(null);
        $shop->method('getProviderType')->willReturn('');
        $shop->method('getIdentifier')->willReturn('shop-writer');

        $providerRecord = self::createStub(Provider::class);
        $providerRecord->method('getAdapterType')->willReturn('anthropic');
        $selected = self::createStub(Model::class);
        $selected->method('getProvider')->willReturn($providerRecord);
        $selected->method('getModelId')->willReturn('claude-opus-4-5');

        $modelSelection = self::createStub(ModelSelectionServiceInterface::class);
        $modelSelection->method('resolveModelForCall')->willReturn(ModelResolution::withoutDecision($selected));

        $adapterRegistry = self::createStub(ProviderAdapterRegistryInterface::class);
        $adapterRegistry->method('createAdapterFromModel')->willReturn($this->createDocumentCapableProvider('claude'));

        $this->llmManager->expects(self::never())->method('chat');
        $this->llmManager->expects(self::never())->method('chatForConfiguration');
        $this->rasterizer->expects(self::never())->method('renderDocument');
        $this->visionService->expects(self::never())->method('analyzeImageFull');

        $subject = new DocumentAnalysisService(
            $this->llmManager,
            $this->visionService,
            $this->rasterizer,
            null,
            $this->resolverNamingForShop($shop),
            $adapterRegistry,
            $modelSelection,
        );

        $this->expectException(ProviderException::class);
        $this->expectExceptionCode(1796473303);
        $this->expectExceptionMessageMatches('/"claude-haiku-4-5".*"shop-writer".*"claude-opus-4-5"/s');

        $subject->analyzeDocument(self::PDF, self::PROMPT, (new ChatOptions(model: 'claude-haiku-4-5'))->withSite('shop'));
    }

    /**
     * Naming the model the criteria select is no conflict: the send runs on
     * the model the probe checked.
     */
    #[Test]
    public function aCallerModelEqualToTheCriteriaSelectionIsSentThroughTheHandedOverSelection(): void
    {
        $shop = self::createStub(LlmConfiguration::class);
        $shop->method('isActive')->willReturn(true);
        $shop->method('usesCriteriaSelection')->willReturn(true);
        $shop->method('getLlmModel')->willReturn(null);
        $shop->method('getProviderType')->willReturn('');

        $providerRecord = self::createStub(Provider::class);
        $providerRecord->method('getAdapterType')->willReturn('anthropic');
        $selected = self::createStub(Model::class);
        $selected->method('getProvider')->willReturn($providerRecord);
        $selected->method('getModelId')->willReturn('claude-opus-4-5');
        $resolution = ModelResolution::withoutDecision($selected);

        $modelSelection = self::createStub(ModelSelectionServiceInterface::class);
        $modelSelection->method('resolveModelForCall')->willReturn($resolution);

        $adapterRegistry = self::createStub(ProviderAdapterRegistryInterface::class);
        $adapterRegistry->method('createAdapterFromModel')->willReturn($this->createDocumentCapableProvider('claude'));

        $this->llmManager
            ->expects(self::once())
            ->method('chatForConfiguration')
            ->with(self::anything(), self::identicalTo($shop), self::isInstanceOf(ChatOptions::class), self::identicalTo($resolution))
            ->willReturn($this->completionResponse('ok', 'claude-opus-4-5', 'claude'));

        $subject = new DocumentAnalysisService(
            $this->llmManager,
            $this->visionService,
            $this->rasterizer,
            null,
            $this->resolverNamingForShop($shop),
            $adapterRegistry,
            $modelSelection,
        );

        $result = $subject->analyzeDocument(self::PDF, self::PROMPT, (new ChatOptions(model: 'claude-opus-4-5'))->withSite('shop'));

        self::assertTrue($result->usedNativeDocumentPath);
    }

    private function criteriaModeConfiguration(): LlmConfiguration
    {
        $configuration = self::createStub(LlmConfiguration::class);
        $configuration->method('isActive')->willReturn(true);
        $configuration->method('usesCriteriaSelection')->willReturn(true);
        $configuration->method('getLlmModel')->willReturn(null);
        $configuration->method('getProviderType')->willReturn('');

        return $configuration;
    }

    private function modelOnProvider(string $adapterType): Model
    {
        $providerRecord = self::createStub(Provider::class);
        $providerRecord->method('getAdapterType')->willReturn($adapterType);
        $model = self::createStub(Model::class);
        $model->method('getProvider')->willReturn($providerRecord);

        return $model;
    }

    private function resolverNamingForShop(LlmConfiguration $configuration): ConfigurationResolver
    {
        $repository = self::createStub(LlmConfigurationRepository::class);
        $repository->method('findOneByIdentifier')->willReturn($configuration);

        return new ConfigurationResolver($repository, new SiteLlmSettings(SiteLlmSettingsTest::siteFinder(['shop' => ['nrllm.configuration' => 'shop-writer']])));
    }

    #[Test]
    public function analyzeDocumentDoesNotPinConfigurationResolvedProviderOnDispatch(): void
    {
        // The configuration-derived key is for the capability probe only. Pinning
        // it on dispatch would make chat() skip the default DB configuration
        // (ConfigurationResolver returns null for any pinned provider) and fall
        // to the ad-hoc registry without the record's credentials/model.
        $configuration = self::createStub(LlmConfiguration::class);
        $configuration->method('getProviderType')->willReturn('gemini');

        $this->llmManager->method('resolveEffectiveConfiguration')->willReturn($configuration);
        $this->llmManager->expects(self::once())->method('getProvider')->with('gemini')->willReturn($this->createDocumentCapableProvider());

        $capturedOptions = null;
        $this->llmManager
            ->expects(self::once())
            ->method('chat')
            ->willReturnCallback(function (array $messages, ChatOptions $options) use (&$capturedOptions): CompletionResponse {
                $capturedOptions = $options;

                return $this->completionResponse('ok');
            });

        $this->subject->analyzeDocument(self::PDF, self::PROMPT, new ChatOptions(maxTokens: 1024));

        self::assertInstanceOf(ChatOptions::class, $capturedOptions);
        self::assertNull($capturedOptions->getProvider());
        self::assertSame(1024, $capturedOptions->getMaxTokens());
    }

    #[Test]
    public function analyzeDocumentAutoPopulatesBeUserUidOnNativePath(): void
    {
        $resolver = self::createStub(BackendUserContextResolverInterface::class);
        $resolver->method('resolveBeUserUid')->willReturn(42);

        $llmManager = $this->createMock(LlmServiceManagerInterface::class);
        $llmManager->method('resolveEffectiveConfiguration')->willReturn(null);
        $llmManager->method('getProvider')->willReturn($this->createDocumentCapableProvider());

        $capturedOptions = null;
        $llmManager
            ->method('chat')
            ->willReturnCallback(function (array $messages, ChatOptions $options) use (&$capturedOptions): CompletionResponse {
                $capturedOptions = $options;

                return $this->completionResponse('ok');
            });

        $subject = new DocumentAnalysisService(
            $llmManager,
            $this->visionService,
            $this->rasterizer,
            $resolver,
        );

        $subject->analyzeDocument(self::PDF, self::PROMPT);

        self::assertInstanceOf(ChatOptions::class, $capturedOptions);
        self::assertSame(42, $capturedOptions->getBeUserUid());
    }

    #[Test]
    public function analyzeDocumentFallsBackToRasterizationForNonDocumentProvider(): void
    {
        $provider = self::createStub(ProviderInterface::class);
        $provider->method('getIdentifier')->willReturn('openai');

        $this->llmManager->method('resolveEffectiveConfiguration')->willReturn(null);
        $this->llmManager->method('getProvider')->willReturn($provider);
        $this->llmManager->expects(self::never())->method('chat');

        $this->rasterizer->method('isAvailable')->willReturn(true);
        $this->rasterizer
            ->expects(self::once())
            ->method('renderDocument')
            ->willReturnCallback(static function (string $path): array {
                // The temp file must carry the PDF bytes at rasterization time.
                self::assertSame(self::PDF, file_get_contents($path));

                return [1 => 'PNG-ONE', 2 => 'PNG-TWO'];
            });

        $capturedUris    = [];
        $capturedPrompts = [];
        $this->visionService
            ->expects(self::exactly(2))
            ->method('analyzeImageFull')
            ->willReturnCallback(function (string $imageUrl, string $prompt) use (&$capturedUris, &$capturedPrompts): VisionResponse {
                $capturedUris[]    = $imageUrl;
                $capturedPrompts[] = $prompt;

                return $this->visionResponse(sprintf('Answer for call %d', count($capturedUris)));
            });

        $result = $this->subject->analyzeDocument(self::PDF, self::PROMPT);

        self::assertFalse($result->usedNativeDocumentPath);
        self::assertSame(2, $result->rasterizedPageCount);
        self::assertSame("[Page 1]\nAnswer for call 1\n\n[Page 2]\nAnswer for call 2", $result->text);
        self::assertSame('gpt-5.2', $result->model);
        self::assertSame('openai', $result->provider);
        self::assertSame(
            [
                'data:image/png;base64,' . base64_encode('PNG-ONE'),
                'data:image/png;base64,' . base64_encode('PNG-TWO'),
            ],
            $capturedUris,
        );
        self::assertSame([self::PROMPT, self::PROMPT], $capturedPrompts);
    }

    #[Test]
    public function analyzeDocumentFallsBackWhenProviderDisablesDocumentSupport(): void
    {
        $this->llmManager->method('resolveEffectiveConfiguration')->willReturn(null);
        $this->llmManager->method('getProvider')->willReturn($this->createDocumentCapableProvider('gemini', false));
        $this->llmManager->expects(self::never())->method('chat');

        $this->rasterizer->method('isAvailable')->willReturn(true);
        $this->rasterizer->method('renderDocument')->willReturn([1 => 'PNG-ONE']);
        $this->visionService->method('analyzeImageFull')->willReturn($this->visionResponse('Page answer'));

        $result = $this->subject->analyzeDocument(self::PDF, self::PROMPT);

        self::assertFalse($result->usedNativeDocumentPath);
    }

    #[Test]
    public function analyzeDocumentThrowsTypedErrorWhenPopplerIsAbsent(): void
    {
        $provider = self::createStub(ProviderInterface::class);
        $provider->method('getIdentifier')->willReturn('openai');

        $this->llmManager->method('resolveEffectiveConfiguration')->willReturn(null);
        $this->llmManager->method('getProvider')->willReturn($provider);

        $this->rasterizer->method('isAvailable')->willReturn(false);
        $this->rasterizer->expects(self::never())->method('renderDocument');
        $this->visionService->expects(self::never())->method('analyzeImageFull');

        $this->expectException(ServiceUnavailableException::class);
        $this->expectExceptionCode(1784211009);
        $this->expectExceptionMessageMatches('/poppler/');

        $this->subject->analyzeDocument(self::PDF, self::PROMPT);
    }

    #[Test]
    public function analyzeDocumentPassesOptionsThroughToVisionFallback(): void
    {
        $provider = self::createStub(ProviderInterface::class);
        $provider->method('getIdentifier')->willReturn('openai');

        $this->llmManager->expects(self::once())->method('getProvider')->with('openai')->willReturn($provider);

        $this->rasterizer->method('isAvailable')->willReturn(true);
        $this->rasterizer->method('renderDocument')->willReturn([1 => 'PNG-ONE']);

        $capturedOptions = null;
        $this->visionService
            ->expects(self::once())
            ->method('analyzeImageFull')
            ->willReturnCallback(function (string $imageUrl, string $prompt, ?VisionOptions $options) use (&$capturedOptions): VisionResponse {
                $capturedOptions = $options;

                return $this->visionResponse('Page answer');
            });

        $options = new ChatOptions(
            temperature: 0.2,
            maxTokens: 256,
            provider: 'openai',
            model: 'gpt-5.2',
            beUserUid: 9,
            plannedCost: 1.25,
        );

        $this->subject->analyzeDocument(self::PDF, self::PROMPT, $options);

        self::assertInstanceOf(VisionOptions::class, $capturedOptions);
        self::assertSame(0.2, $capturedOptions->getTemperature());
        self::assertSame(256, $capturedOptions->getMaxTokens());
        self::assertSame('openai', $capturedOptions->getProvider());
        self::assertSame('gpt-5.2', $capturedOptions->getModel());
        self::assertSame(9, $capturedOptions->getBeUserUid());
        self::assertSame(1.25, $capturedOptions->getPlannedCost());
    }

    /**
     * A site whose fixed-mode configuration reads no PDF falls back to
     * rasterization, and the pages carry the site to vision() so they run on
     * the site's configuration (ADR-334).
     */
    #[Test]
    public function theRasterizationFallbackOfASiteCallPassesTheSite(): void
    {
        $shop = self::createStub(LlmConfiguration::class);
        $shop->method('getProviderType')->willReturn('openai');
        $shop->method('isActive')->willReturn(true);

        $repository = self::createStub(LlmConfigurationRepository::class);
        $repository->method('findOneByIdentifier')->willReturn($shop);

        $noDocuments = self::createStub(ProviderInterface::class);
        $noDocuments->method('getIdentifier')->willReturn('openai');
        $this->llmManager->method('getProvider')->willReturn($noDocuments);
        $this->llmManager->expects(self::never())->method('chat');

        $this->rasterizer->method('isAvailable')->willReturn(true);
        $this->rasterizer->method('renderDocument')->willReturn([1 => 'PNG-ONE']);

        $capturedOptions = null;
        $this->visionService
            ->expects(self::once())
            ->method('analyzeImageFull')
            ->willReturnCallback(function (string $imageUrl, string $prompt, ?VisionOptions $options) use (&$capturedOptions): VisionResponse {
                $capturedOptions = $options;

                return $this->visionResponse('Page answer');
            });

        $subject = new DocumentAnalysisService(
            $this->llmManager,
            $this->visionService,
            $this->rasterizer,
            configurationResolver: new ConfigurationResolver($repository, new SiteLlmSettings(SiteLlmSettingsTest::siteFinder(['shop' => ['nrllm.configuration' => 'shop-writer']]))),
        );

        $subject->analyzeDocument(self::PDF, self::PROMPT, (new ChatOptions())->withSite('shop'));

        self::assertInstanceOf(VisionOptions::class, $capturedOptions);
        self::assertSame('shop', $capturedOptions->getSite());
    }

    #[Test]
    public function analyzeDocumentRejectsNonPdfInput(): void
    {
        $this->llmManager->expects(self::never())->method('getProvider');
        $this->llmManager->expects(self::never())->method('chat');

        $this->expectException(UnsupportedFormatException::class);
        $this->expectExceptionCode(1784211010);

        $this->subject->analyzeDocument('not a pdf', self::PROMPT);
    }
}
