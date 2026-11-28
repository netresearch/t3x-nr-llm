<?php

/*
 * Copyright (c) 2025-2026 Netresearch DTT GmbH
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Netresearch\NrLlm\Controller\Backend;

use DateTimeImmutable;
use Doctrine\DBAL\Exception as DbalException;
use Netresearch\NrLlm\Controller\Backend\Response\ErrorResponse;
use Netresearch\NrLlm\Controller\Backend\Response\ProviderModelsResponse;
use Netresearch\NrLlm\Controller\Backend\Response\SuccessResponse;
use Netresearch\NrLlm\Controller\Backend\Response\TestConfigurationResponse;
use Netresearch\NrLlm\Controller\Backend\Response\ToggleActiveResponse;
use Netresearch\NrLlm\Domain\Model\DecisionResponse;
use Netresearch\NrLlm\Domain\Model\LlmConfiguration;
use Netresearch\NrLlm\Domain\Model\Model;
use Netresearch\NrLlm\Domain\Model\Provider;
use Netresearch\NrLlm\Domain\Repository\LlmConfigurationRepository;
use Netresearch\NrLlm\Domain\Repository\ModelRepository;
use Netresearch\NrLlm\Exception\GuardrailPolicyException;
use Netresearch\NrLlm\Provider\Claude\ClaudeSamplingSupport;
use Netresearch\NrLlm\Provider\Contract\DecisionCapableInterface;
use Netresearch\NrLlm\Provider\Exception\ProviderException;
use Netresearch\NrLlm\Provider\Exception\ProviderResponseException;
use Netresearch\NrLlm\Provider\Exception\UnsupportedFeatureException;
use Netresearch\NrLlm\Provider\Middleware\ProviderOperation;
use Netresearch\NrLlm\Provider\OpenAi\ModelRecordProfileResolver;
use Netresearch\NrLlm\Provider\OpenAi\OpenAiModelProfiles;
use Netresearch\NrLlm\Provider\ProviderAdapterRegistryInterface;
use Netresearch\NrLlm\Service\Analytics\AnalyticsPeriod;
use Netresearch\NrLlm\Service\Analytics\UsageReportShaper;
use Netresearch\NrLlm\Service\Formatting\LocalizedNumberFormatter;
use Netresearch\NrLlm\Service\LlmConfigurationServiceInterface;
use Netresearch\NrLlm\Service\LlmServiceManagerInterface;
use Netresearch\NrLlm\Service\ModelSelectionServiceInterface;
use Netresearch\NrLlm\Service\Preset\ConfigurationPresetImportService;
use Netresearch\NrLlm\Service\Preset\ConfigurationPresetRegistry;
use Netresearch\NrLlm\Service\TestPromptResolverInterface;
use Netresearch\NrLlm\Service\UsageAnalyticsServiceInterface;
use Netresearch\NrLlm\Service\WizardGeneratorService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Throwable;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Routing\UriBuilder as BackendUriBuilder;
use TYPO3\CMS\Backend\Template\Components\ButtonBar;
use TYPO3\CMS\Backend\Template\ModuleTemplate;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Imaging\IconSize;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Extbase\Mvc\Controller\ActionController;

/**
 * Backend controller for LLM configuration management.
 *
 * Uses TYPO3 FormEngine for record editing (TCA-based forms).
 * Custom actions for AJAX operations (toggle active, set default, test).
 *
 * @internal not part of the @api surface; may change without notice (ADR-127)
 */
#[AsController]
final class ConfigurationController extends ActionController
{
    use DecisionProbeTrait;
    use DefensiveLocalizationTrait;
    use ModuleChromeTrait;
    use RequiresBackendAdminTrait;

    private const TABLE_NAME = 'tx_nrllm_configuration';

    private const ERROR_NO_UID = 'No configuration UID specified';

    private const ERROR_NOT_FOUND = 'Configuration not found';

    private ModuleTemplate $moduleTemplate;

    public function __construct(
        private readonly ModuleTemplateFactory $moduleTemplateFactory,
        private readonly IconFactory $iconFactory,
        private readonly LlmConfigurationServiceInterface $configurationService,
        private readonly LlmConfigurationRepository $configurationRepository,
        private readonly ModelRepository $modelRepository,
        private readonly LlmServiceManagerInterface $llmServiceManager,
        private readonly ProviderAdapterRegistryInterface $providerAdapterRegistry,
        private readonly WizardGeneratorService $wizardGeneratorService,
        private readonly PageRenderer $pageRenderer,
        private readonly BackendUriBuilder $backendUriBuilder,
        private readonly TestPromptResolverInterface $testPromptResolver,
        private readonly UsageAnalyticsServiceInterface $analytics,
        private readonly LoggerInterface $logger,
        private readonly ConfigurationPresetRegistry $presetRegistry,
        private readonly ConfigurationPresetImportService $presetImportService,
        private readonly ModelSelectionServiceInterface $modelSelectionService,
    ) {}

    protected function initializeAction(): void
    {
        $this->moduleTemplate = $this->moduleTemplateFactory->create($this->request);
        $this->moduleTemplate->setFlashMessageQueue($this->getFlashMessageQueue());

        // Add module menu dropdown to docheader (shows all LLM sub-modules)
        $this->applyModuleChrome($this->moduleTemplate, $this->request);

        // Register AJAX URLs for JavaScript
        $this->pageRenderer->addInlineSettingArray('ajaxUrls', [
            'nrllm_config_toggle_active' => (string) $this->backendUriBuilder->buildUriFromRoute('ajax_nrllm_config_toggle_active'),
            'nrllm_config_set_default'   => (string) $this->backendUriBuilder->buildUriFromRoute('ajax_nrllm_config_set_default'),
            'nrllm_config_test'          => (string) $this->backendUriBuilder->buildUriFromRoute('ajax_nrllm_config_test'),
            'nrllm_preset_import'        => (string) $this->backendUriBuilder->buildUriFromRoute('ajax_nrllm_preset_import'),
            'nrllm_preset_diff'          => (string) $this->backendUriBuilder->buildUriFromRoute('ajax_nrllm_preset_diff'),
            'nrllm_preset_update'        => (string) $this->backendUriBuilder->buildUriFromRoute('ajax_nrllm_preset_update'),
        ]);

        // Load JavaScript for configuration list actions (ES6 module)
        $this->pageRenderer->loadJavaScriptModule('@netresearch/nr-llm/Backend/ConfigurationList.js');
    }

    /**
     * List all LLM configurations.
     */
    public function listAction(): ResponseInterface
    {
        $configurations = $this->configurationRepository->findAll();

        // Build FormEngine URLs for each configuration
        /** @var array<int, string> $editUrls */
        $editUrls = [];
        foreach ($configurations as $config) {
            /** @var LlmConfiguration $config */
            $uid = $config->getUid();
            if ($uid === null) {
                continue;
            }

            $editUrls[$uid] = $this->buildEditUrl($uid);
        }

        $period = AnalyticsPeriod::fromPreset('30d', new DateTimeImmutable());
        $usage  = UsageReportShaper::formatUsageColumns(
            $this->analytics->getTotalsGroupedBy('configuration_uid', $period->from, $period->to),
            LocalizedNumberFormatter::forBackendUser(),
        );

        $this->moduleTemplate->assignMultiple([
            'configurations'     => $configurations,
            'providers'          => $this->getProviderOptions(),
            'editUrls'           => $editUrls,
            'newUrl'             => $this->buildNewUrl(),
            'wizardUrl'          => (string) $this->backendUriBuilder->buildUriFromRoute('nrllm_wizard'),
            'costByConfig'       => $usage['cost'],
            'reqByConfig'        => $usage['requests'],
            'tokByConfig'        => $usage['tokens'],
            'pendingPresets'     => $this->buildPendingPresetRows(),
            'driftedIdentifiers' => $this->buildDriftedIdentifierMap(),
        ]);

        if (method_exists($this->moduleTemplate->getDocHeaderComponent(), 'setShortcutContext')) {
            $this->moduleTemplate->getDocHeaderComponent()->setShortcutContext(
                routeIdentifier: 'nrllm_configurations',
                displayName: 'LLM - Configurations',
            );
        }

        // Add "New Configuration" and "Create with AI" buttons to docheader
        $buttonBar    = $this->moduleTemplate->getDocHeaderComponent()->getButtonBar();
        $createButton = $buttonBar->makeLinkButton()
            ->setIcon($this->iconFactory->getIcon('actions-plus', IconSize::SMALL))
            ->setTitle($this->localize('LLL:EXT:nr_llm/Resources/Private/Language/locallang.xlf:btn.configuration.new', 'New Configuration'))
            ->setShowLabelText(true)
            ->setHref($this->buildNewUrl());
        $buttonBar->addButton($createButton);

        $aiButton = $buttonBar->makeLinkButton()
            ->setIcon($this->iconFactory->getIcon('actions-bolt', IconSize::SMALL))
            ->setTitle($this->localize('LLL:EXT:nr_llm/Resources/Private/Language/locallang.xlf:taskAi.createWithAi', 'Create with AI'))
            ->setShowLabelText(true)
            ->setHref($this->uriBuilder->reset()->uriFor('wizardForm'));
        $buttonBar->addButton($aiButton, ButtonBar::BUTTON_POSITION_LEFT, 2);

        return $this->moduleTemplate->renderResponse('Backend/Configuration/List');
    }

    /**
     * Show the "Create with AI" wizard form for configurations.
     */
    public function wizardFormAction(): ResponseInterface
    {
        $this->pageRenderer->loadJavaScriptModule('@netresearch/nr-llm/Backend/WizardFormLoading.js');

        $availableConfigs = $this->configurationRepository->findActive();
        $resolvedConfig   = $this->wizardGeneratorService->resolveConfiguration();

        $this->moduleTemplate->assignMultiple([
            'wizardType'       => 'configuration',
            'availableConfigs' => $availableConfigs,
            'resolvedConfig'   => $resolvedConfig,
        ]);

        return $this->moduleTemplate->renderResponse('Backend/Configuration/WizardForm');
    }

    /**
     * Generate configuration from description and show preview.
     */
    public function wizardGenerateAction(string $description = '', int $configurationUid = 0): ResponseInterface
    {
        $description = trim($description);
        if ($description === '') {
            $this->addFlashMessage(
                $this->localize('LLL:EXT:nr_llm/Resources/Private/Language/locallang.xlf:flash.configuration.missingDescription.body', 'Please describe what this configuration should do.'),
                $this->localize('LLL:EXT:nr_llm/Resources/Private/Language/locallang.xlf:flash.configuration.missingDescription.title', 'Missing description'),
                ContextualFeedbackSeverity::WARNING,
            );

            return $this->redirect('wizardForm');
        }

        if (mb_strlen($description) > 2000) {
            $description = mb_substr($description, 0, 2000);
        }

        try {
            $config = $this->wizardGeneratorService->resolveConfiguration(
                $configurationUid > 0 ? $configurationUid : null,
            );
            $result = $this->wizardGeneratorService->generateConfiguration($description, $config);
            $this->moduleTemplate->assignMultiple([
                'wizardType'       => 'configuration',
                'description'      => $description,
                'generated'        => $result,
                'newUrl'           => $this->buildNewUrlWithDefaults('configuration', $result),
                'usedConfig'       => $config,
                'configurationUid' => $configurationUid,
            ]);

            return $this->moduleTemplate->renderResponse('Backend/Configuration/WizardPreview');
        } catch (GuardrailPolicyException $e) {
            // Written for the person who asked (ADR-238).
            $this->addFlashMessage(
                $e->getMessage(),
                '',
                ContextualFeedbackSeverity::WARNING,
            );
        } catch (ProviderException $e) {
            $this->logger->error('Configuration wizard: provider error', ['exception' => $e]);
            $this->addFlashMessage(
                $this->localize('LLL:EXT:nr_llm/Resources/Private/Language/locallang.xlf:flash.configuration.generationFailed.provider', 'Generation failed (LLM provider error). See system log for details.'),
                $this->localize('LLL:EXT:nr_llm/Resources/Private/Language/locallang.xlf:error', 'Error'),
                ContextualFeedbackSeverity::ERROR,
            );
        } catch (Throwable $e) {
            $this->logger->error('Configuration wizard: unexpected error', ['exception' => $e]);
            $this->addFlashMessage(
                $this->localize('LLL:EXT:nr_llm/Resources/Private/Language/locallang.xlf:flash.configuration.generationFailed.generic', 'Generation failed. See system log for details.'),
                $this->localize('LLL:EXT:nr_llm/Resources/Private/Language/locallang.xlf:error', 'Error'),
                ContextualFeedbackSeverity::ERROR,
            );
        }

        return $this->redirect('wizardForm');
    }

    /**
     * AJAX: Toggle active status.
     */
    public function toggleActiveAction(ServerRequestInterface $request): ResponseInterface
    {
        if (($deny = $this->denyNonAdmin()) instanceof ResponseInterface) {
            return $deny;
        }

        $body = $request->getParsedBody();
        $uid  = $this->extractIntFromBody($body, 'uid');

        $configuration = $this->resolveConfiguration($uid);
        if ($configuration instanceof ResponseInterface) {
            return $configuration;
        }

        try {
            $this->configurationService->toggleActive($configuration);

            return new JsonResponse((new ToggleActiveResponse(
                success: true,
                isActive: $configuration->isActive(),
            ))->jsonSerialize());
        } catch (DbalException $e) {
            $this->logger->error('Configuration toggleActive: persistence failed', ['exception' => $e, 'config_uid' => $uid]);
            $message = $this->localize('LLL:EXT:nr_llm/Resources/Private/Language/locallang.xlf:error.config.toggleDbError', 'Database error while toggling configuration status.');
        } catch (Throwable $e) {
            $this->logger->error('Configuration toggleActive: unexpected error', ['exception' => $e, 'config_uid' => $uid]);
            $message = $this->localize('LLL:EXT:nr_llm/Resources/Private/Language/locallang.xlf:error.config.toggleFailed', 'Failed to toggle configuration status. See system log for details.');
        }

        return new JsonResponse((new ErrorResponse($message))->jsonSerialize(), 500);
    }

    /**
     * AJAX: Set configuration as default.
     */
    public function setDefaultAction(ServerRequestInterface $request): ResponseInterface
    {
        if (($deny = $this->denyNonAdmin()) instanceof ResponseInterface) {
            return $deny;
        }

        $body = $request->getParsedBody();
        $uid  = $this->extractIntFromBody($body, 'uid');

        $configuration = $this->resolveConfiguration($uid);
        if ($configuration instanceof ResponseInterface) {
            return $configuration;
        }

        try {
            $this->configurationService->setAsDefault($configuration);

            return new JsonResponse((new SuccessResponse())->jsonSerialize());
        } catch (DbalException $e) {
            $this->logger->error('Configuration setDefault: persistence failed', ['exception' => $e, 'config_uid' => $uid]);
            $message = $this->localize('LLL:EXT:nr_llm/Resources/Private/Language/locallang.xlf:error.config.setDefaultDbError', 'Database error while setting default configuration.');
        } catch (Throwable $e) {
            $this->logger->error('Configuration setDefault: unexpected error', ['exception' => $e, 'config_uid' => $uid]);
            $message = $this->localize('LLL:EXT:nr_llm/Resources/Private/Language/locallang.xlf:error.config.setDefaultFailed', 'Failed to set default configuration. See system log for details.');
        }

        return new JsonResponse((new ErrorResponse($message))->jsonSerialize(), 500);
    }

    /**
     * AJAX: Get available models for a provider.
     */
    public function getModelsAction(ServerRequestInterface $request): ResponseInterface
    {
        if (($deny = $this->denyNonAdmin()) instanceof ResponseInterface) {
            return $deny;
        }

        $body        = $request->getParsedBody();
        $providerKey = $this->extractStringFromBody($body, 'provider');

        if ($providerKey === '') {
            return new JsonResponse((new ErrorResponse($this->localize('LLL:EXT:nr_llm/Resources/Private/Language/locallang.xlf:error.config.noProvider', 'No provider specified')))->jsonSerialize(), 400);
        }

        try {
            $providers = $this->llmServiceManager->getAvailableProviders();
            if (!isset($providers[$providerKey])) {
                $response = new JsonResponse((new ErrorResponse($this->localize('LLL:EXT:nr_llm/Resources/Private/Language/locallang.xlf:error.config.providerNotAvailable', 'Provider not available')))->jsonSerialize(), 404);
            } else {
                $provider     = $providers[$providerKey];
                $models       = $provider->getAvailableModels();
                $defaultModel = $provider->getDefaultModel();

                $response = new JsonResponse((new ProviderModelsResponse(
                    success: true,
                    models: $models,
                    defaultModel: $defaultModel,
                ))->jsonSerialize());
            }
        } catch (ProviderException $e) {
            $this->logger->warning('Configuration getModels: provider error', ['exception' => $e, 'provider' => $providerKey]);
            $response = new JsonResponse(
                (new ErrorResponse($this->localize('LLL:EXT:nr_llm/Resources/Private/Language/locallang.xlf:error.config.modelsProviderError', 'LLM provider error while listing models. See system log for details.')))->jsonSerialize(),
                502,
            );
        } catch (Throwable $e) {
            $this->logger->error('Configuration getModels: unexpected error', ['exception' => $e, 'provider' => $providerKey]);
            $response = new JsonResponse(
                (new ErrorResponse($this->localize('LLL:EXT:nr_llm/Resources/Private/Language/locallang.xlf:error.config.modelsFailed', 'Failed to load models. See system log for details.')))->jsonSerialize(),
                500,
            );
        }

        return $response;
    }

    /**
     * AJAX: Test configuration.
     */
    public function testConfigurationAction(ServerRequestInterface $request): ResponseInterface
    {
        if (($deny = $this->denyNonAdmin()) instanceof ResponseInterface) {
            return $deny;
        }

        $body = $request->getParsedBody();
        $uid  = $this->extractIntFromBody($body, 'uid');

        $configuration = $this->resolveConfiguration($uid);
        if ($configuration instanceof ResponseInterface) {
            return $configuration;
        }

        try {
            // Criteria-mode configurations carry no direct model relation
            // (model_uid = 0) — their model is chosen at call time from the
            // stored criteria. Resolving through ModelSelectionService, which
            // returns the directly configured model unchanged for fixed-mode
            // records, is what the runtime does; testing only getLlmModel()
            // reported "has no model assigned" for a configuration that works.
            // The resolution is scoped to the operation the test dispatches
            // (ADR-138), so a criteria-mode configuration is tested with the
            // model that operation would actually pick.
            $model = $this->resolveTestModel($configuration);
            if (!$model instanceof Model || !$model->getProvider() instanceof Provider) {
                $response = new JsonResponse((new ErrorResponse($this->localize('LLL:EXT:nr_llm/Resources/Private/Language/locallang.xlf:error.config.noModel', 'Configuration has no model assigned')))->jsonSerialize(), 400);
            } else {
                $testPrompt = $this->testPromptResolver->resolve();
                $adapter    = $this->providerAdapterRegistry->createAdapterFromModel($model);
                $options    = $configuration->toOptionsArray();

                // A decision model takes typed questions, no prompt (ADR-211).
                // On a provider that cannot decide it would pass a chat test
                // and fail every decision, so the test says so instead.
                if ($model->supportsDecision() && !$adapter instanceof DecisionCapableInterface) {
                    $response = new JsonResponse((new ErrorResponse(sprintf(
                        $this->localize(
                            'LLL:EXT:nr_llm/Resources/Private/Language/locallang.xlf:config.test.decisionUnsupported',
                            'Model "%s" declares decisions, but its provider cannot make any.',
                        ),
                        $model->getModelId(),
                    )))->jsonSerialize(), 400);
                } elseif ($model->supportsDecision() && $adapter instanceof DecisionCapableInterface) {
                    $response = new JsonResponse($this->decisionTestResponse(
                        $this->probeDecision($adapter, $testPrompt, ['model' => $model->getModelId()] + $options),
                    )->jsonSerialize());
                } else {
                    $response = new JsonResponse(TestConfigurationResponse::fromCompletionResponse($adapter->complete($testPrompt, $options))->jsonSerialize());
                }
            }
        } catch (ProviderResponseException $e) {
            // Provider returned a typed error response. Surface the actual
            // upstream HTTP status so the JS frontend can distinguish
            // "your API key is wrong" (401), "your prompt was rejected"
            // (400), and "the model is overloaded" (5xx). The message is
            // already sanitised (`AbstractProvider::sanitizeErrorMessage()`
            // strips API keys from URLs) so it's safe to surface.
            $this->logger->warning('Configuration test: provider returned an error', [
                'exception'   => $e,
                'http_status' => $e->httpStatus,
                'endpoint'    => $e->endpoint,
                'config_uid'  => $uid,
            ]);
            $response = new JsonResponse(
                (new ErrorResponse($e->getMessage()))->jsonSerialize(),
                $e->httpStatus >= 400 && $e->httpStatus < 600 ? $e->httpStatus : 500,
            );
        } catch (ProviderException $e) {
            $this->logger->error('Configuration test: provider error', ['exception' => $e, 'config_uid' => $uid]);
            $response = new JsonResponse(
                (new ErrorResponse($this->localize('LLL:EXT:nr_llm/Resources/Private/Language/locallang.xlf:error.config.testProviderError', 'LLM provider error during configuration test. See system log for details.')))->jsonSerialize(),
                502,
            );
        } catch (Throwable $e) {
            $this->logger->error('Configuration test: unexpected error', ['exception' => $e, 'config_uid' => $uid]);
            $response = new JsonResponse(
                (new ErrorResponse($this->localize('LLL:EXT:nr_llm/Resources/Private/Language/locallang.xlf:error.config.testFailed', 'Configuration test failed. See system log for details.')))->jsonSerialize(),
                500,
            );
        }

        return $response;
    }

    /**
     * The model the test asks: a decision model where the configuration
     * resolves to one — the service asks such a model natively — otherwise
     * the model a completion call would pick.
     */
    private function resolveTestModel(LlmConfiguration $configuration): ?Model
    {
        try {
            $model = $this->modelSelectionService->resolveModel($configuration, ProviderOperation::Decision);
        } catch (UnsupportedFeatureException) {
            $model = null;
        }

        return $model instanceof Model && $model->supportsDecision()
            ? $model
            : $this->modelSelectionService->resolveModel($configuration, ProviderOperation::Completion);
    }

    private function decisionTestResponse(DecisionResponse $response): TestConfigurationResponse
    {
        return TestConfigurationResponse::fromDecisionResponse(
            $response,
            sprintf(
                $this->localize(
                    'LLL:EXT:nr_llm/Resources/Private/Language/locallang.xlf:config.test.decided',
                    'The model answered a yes/no probe with %.2f for yes.',
                ),
                $this->decisionProbeYes($response),
            ),
        );
    }

    /**
     * AJAX: Get parameter constraints for a specific model.
     *
     * Returns information about which parameters are supported, fixed, or
     * have different ranges for the selected model based on its provider's
     * adapter type and model characteristics (e.g., reasoning models).
     */
    public function getModelConstraintsAction(ServerRequestInterface $request): ResponseInterface
    {
        if (($deny = $this->denyNonAdmin()) instanceof ResponseInterface) {
            return $deny;
        }

        $body     = $request->getParsedBody();
        $modelUid = $this->extractIntFromBody($body, 'modelUid');

        if ($modelUid === 0) {
            return new JsonResponse(['success' => true, 'constraints' => $this->getDefaultConstraints()]);
        }

        $model = $this->modelRepository->findByUid($modelUid);
        if ($model === null) {
            return new JsonResponse(['success' => true, 'constraints' => $this->getDefaultConstraints()]);
        }

        $constraints = $this->buildConstraints($model);

        return new JsonResponse(['success' => true, 'constraints' => $constraints]);
    }

    /**
     * Build parameter constraints based on the model's adapter type and its
     * resolved reasoning profile.
     *
     * @return array<string, array<string, mixed>>
     */
    private function buildConstraints(Model $model): array
    {
        $adapterType = $model->getProvider()?->getAdapterType() ?? '';
        $isReasoning = $this->isReasoningModel($model);

        return match ($adapterType) {
            'anthropic' => ClaudeSamplingSupport::acceptsSamplingParameters($model->getModelId())
                ? $this->getAnthropicConstraints()
                : $this->getAnthropicNoSamplingConstraints(),
            'gemini'                 => $this->getGeminiConstraints(),
            'openai', 'azure_openai' => $isReasoning
                ? $this->getOpenAIReasoningConstraints()
                : $this->getOpenAIChatConstraints(),
            'ollama' => $this->getOllamaConstraints(),
            default  => $isReasoning
                ? $this->getOpenAIReasoningConstraints()
                : $this->getDefaultConstraints(),
        };
    }

    /**
     * Detect if a model is a reasoning model, by the same resolved profile the
     * OpenAI adapter sends by: the record's operator override, the bundled
     * table, the discovered profile, then the family default (ADR-275).
     */
    private function isReasoningModel(Model $model): bool
    {
        if (ModelRecordProfileResolver::appliesTo($model)) {
            return ModelRecordProfileResolver::resolve($model)->profile->isReasoningModel;
        }

        // OpenRouter and Groq have their own adapters, which never read the
        // record's profile; the form keeps answering for them from the bundled
        // table alone, as it did before ADR-275.
        $adapterType = $model->getProvider()?->getAdapterType();

        return in_array($adapterType, ['openrouter', 'groq'], true)
            && OpenAiModelProfiles::forModel($model->getModelId())->isReasoningModel;
    }

    /**
     * Default constraints — all parameters available with standard ranges.
     *
     * @return array<string, array<string, mixed>>
     */
    private function getDefaultConstraints(): array
    {
        return [
            'temperature'       => ['supported' => true, 'min' => 0.0, 'max' => 2.0],
            'top_p'             => ['supported' => true, 'min' => 0.0, 'max' => 1.0],
            'frequency_penalty' => ['supported' => true, 'min' => -2.0, 'max' => 2.0],
            'presence_penalty'  => ['supported' => true, 'min' => -2.0, 'max' => 2.0],
        ];
    }

    /**
     * OpenAI chat model constraints.
     *
     * @return array<string, array<string, mixed>>
     */
    private function getOpenAIChatConstraints(): array
    {
        return $this->getDefaultConstraints();
    }

    /**
     * OpenAI reasoning model constraints — sampling parameters fixed/unsupported.
     *
     * @return array<string, array<string, mixed>>
     */
    private function getOpenAIReasoningConstraints(): array
    {
        return [
            'temperature'       => ['supported' => true, 'fixed' => 1.0, 'hint' => 'Fixed at 1.0 for reasoning models'],
            'top_p'             => ['supported' => true, 'fixed' => 1.0, 'hint' => 'Fixed at 1.0 for reasoning models'],
            'frequency_penalty' => ['supported' => false, 'hint' => 'Not supported by reasoning models'],
            'presence_penalty'  => ['supported' => false, 'hint' => 'Not supported by reasoning models'],
        ];
    }

    /**
     * Anthropic (Claude) constraints.
     *
     * @return array<string, array<string, mixed>>
     */
    private function getAnthropicConstraints(): array
    {
        return [
            'temperature'       => ['supported' => true, 'min' => 0.0, 'max' => 1.0],
            'top_p'             => ['supported' => true, 'min' => 0.0, 'max' => 1.0, 'hint' => 'Mutually exclusive with temperature'],
            'frequency_penalty' => ['supported' => false, 'hint' => 'Not supported by Anthropic'],
            'presence_penalty'  => ['supported' => false, 'hint' => 'Not supported by Anthropic'],
        ];
    }

    /**
     * Constraints for a Claude model that rejects `temperature` and `top_p`
     * (Claude 4.7 and later, {@see ClaudeSamplingSupport}). The provider leaves
     * both out of the request, so the form does not offer them.
     *
     * @return array<string, array<string, mixed>>
     */
    private function getAnthropicNoSamplingConstraints(): array
    {
        $hint = 'Not supported by Claude 4.7 and later; guide the model through the prompt';

        return [
            'temperature'       => ['supported' => false, 'hint' => $hint],
            'top_p'             => ['supported' => false, 'hint' => $hint],
            'frequency_penalty' => ['supported' => false, 'hint' => 'Not supported by Anthropic'],
            'presence_penalty'  => ['supported' => false, 'hint' => 'Not supported by Anthropic'],
        ];
    }

    /**
     * Gemini constraints.
     *
     * @return array<string, array<string, mixed>>
     */
    private function getGeminiConstraints(): array
    {
        return [
            'temperature'       => ['supported' => true, 'min' => 0.0, 'max' => 2.0],
            'top_p'             => ['supported' => true, 'min' => 0.0, 'max' => 1.0],
            'frequency_penalty' => ['supported' => false, 'hint' => 'Not supported by Gemini'],
            'presence_penalty'  => ['supported' => false, 'hint' => 'Not supported by Gemini'],
        ];
    }

    /**
     * Ollama constraints — local models, flexible ranges.
     *
     * @return array<string, array<string, mixed>>
     */
    private function getOllamaConstraints(): array
    {
        return $this->getDefaultConstraints();
    }

    /**
     * Pending configuration presets (ADR-056) as template rows, each with
     * its preflight result so the list can show upfront whether an import
     * can succeed.
     *
     * @return list<array{identifier: string, name: string, description: string, satisfiable: bool, matchedModelLabel: string|null, missingRequirement: string|null, remedy: string|null, remedySubject: string|null}>
     */
    private function buildPendingPresetRows(): array
    {
        $rows = [];
        foreach ($this->presetRegistry->pending() as $preset) {
            $preflight = $this->presetImportService->preflight($preset);
            $rows[]    = [
                'identifier'         => $preset->identifier,
                'name'               => $preset->name,
                'description'        => $preset->description,
                'satisfiable'        => $preflight->satisfiable,
                'matchedModelLabel'  => $preflight->matchedModelLabel,
                'missingRequirement' => $preflight->missingRequirement,
                'remedy'             => $preflight->remedy?->value,
                'remedySubject'      => $preflight->remedySubject,
            ];
        }

        return $rows;
    }

    /**
     * Preset identifiers of configuration records whose imported preset
     * declaration drifted (checksum mismatch, ADR-056) — keyed by record UID
     * for O(1) template lookup. The template renders both the drift hint and
     * the "Review update" button, which needs the identifier to fetch the diff.
     *
     * @return array<int, string>
     */
    private function buildDriftedIdentifierMap(): array
    {
        $driftedIdentifiers = [];
        foreach ($this->presetRegistry->drifted() as $drift) {
            $uid = $drift['configuration']->getUid();
            if ($uid !== null) {
                $driftedIdentifiers[$uid] = $drift['preset']->identifier;
            }
        }

        return $driftedIdentifiers;
    }

    /**
     * Get provider options for select field.
     *
     * @return array<string, string>
     */
    private function getProviderOptions(): array
    {
        $providers = $this->llmServiceManager->getProviderList();
        $available = $this->llmServiceManager->getAvailableProviders();

        $options = [];
        foreach ($providers as $identifier => $name) {
            $suffix               = isset($available[$identifier]) ? '' : ' ' . $this->localize('LLL:EXT:nr_llm/Resources/Private/Language/locallang.xlf:configuration.notConfigured', '(not configured)');
            $options[$identifier] = $name . $suffix;
        }

        return $options;
    }

    /**
     * Build FormEngine new record URL with pre-filled defaults from AI generation.
     *
     * @param array<string, mixed> $data
     */
    private function buildNewUrlWithDefaults(string $type, array $data): string
    {
        $table  = $type === 'configuration' ? 'tx_nrllm_configuration' : 'tx_nrllm_task';
        $params = [
            'edit'      => [$table => [0 => 'new']],
            'returnUrl' => $this->buildReturnUrl(),
        ];
        foreach ($data as $key => $value) {
            if ($value !== '' && $value !== null && $key !== 'generated' && $key !== 'recommended_model') {
                $params['defVals[' . $table . '][' . $key . ']'] = is_string($value) || is_numeric($value) ? (string) $value : '';
            }
        }

        return (string) $this->backendUriBuilder->buildUriFromRoute('record_edit', $params);
    }

    /**
     * Build FormEngine edit URL for a configuration.
     */
    private function buildEditUrl(int $uid): string
    {
        return (string) $this->backendUriBuilder->buildUriFromRoute('record_edit', [
            'edit'      => [self::TABLE_NAME => [$uid => 'edit']],
            'returnUrl' => $this->buildReturnUrl(),
        ]);
    }

    /**
     * Build FormEngine new record URL.
     */
    private function buildNewUrl(): string
    {
        return (string) $this->backendUriBuilder->buildUriFromRoute('record_edit', [
            'edit'      => [self::TABLE_NAME => [0 => 'new']],
            'returnUrl' => $this->buildReturnUrl(),
        ]);
    }

    /**
     * Build return URL for FormEngine (back to list).
     */
    private function buildReturnUrl(): string
    {
        return (string) $this->backendUriBuilder->buildUriFromRoute('nrllm_configurations');
    }

    /**
     * Extract integer value from request body.
     */
    private function extractIntFromBody(mixed $body, string $key): int
    {
        if (!is_array($body)) {
            return 0;
        }

        $value = $body[$key] ?? 0;

        return is_numeric($value) ? (int) $value : 0;
    }

    /**
     * Extract string value from request body.
     */
    private function extractStringFromBody(mixed $body, string $key): string
    {
        if (!is_array($body)) {
            return '';
        }

        $value = $body[$key] ?? '';

        return is_string($value) || is_numeric($value) ? (string) $value : '';
    }

    /**
     * Resolve a configuration by UID for AJAX actions.
     *
     * Returns the configuration, or a JSON error response (400 if no UID was
     * specified, 404 if no configuration exists for the given UID).
     */
    private function resolveConfiguration(int $uid): LlmConfiguration|ResponseInterface
    {
        if ($uid === 0) {
            return new JsonResponse((new ErrorResponse(self::ERROR_NO_UID))->jsonSerialize(), 400);
        }

        $configuration = $this->configurationRepository->findByUid($uid);
        if ($configuration === null) {
            return new JsonResponse((new ErrorResponse(self::ERROR_NOT_FOUND))->jsonSerialize(), 404);
        }

        return $configuration;
    }
}
