<?php

/*
 * Copyright (c) 2025-2026 Netresearch DTT GmbH
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Netresearch\NrLlm\Specialized\Document;

use Netresearch\NrLlm\Domain\Model\LlmConfiguration;
use Netresearch\NrLlm\Domain\Model\Model;
use Netresearch\NrLlm\Domain\Model\Provider;
use Netresearch\NrLlm\Domain\ValueObject\ModelResolution;
use Netresearch\NrLlm\Provider\Contract\DocumentCapableInterface;
use Netresearch\NrLlm\Provider\Contract\ProviderInterface;
use Netresearch\NrLlm\Provider\Exception\ProviderException;
use Netresearch\NrLlm\Provider\Middleware\ProviderOperation;
use Netresearch\NrLlm\Provider\ProviderAdapterRegistryInterface;
use Netresearch\NrLlm\Service\Budget\AutoPopulatesBeUserUidTrait;
use Netresearch\NrLlm\Service\Budget\BackendUserContextResolverInterface;
use Netresearch\NrLlm\Service\ConfigurationResolver;
use Netresearch\NrLlm\Service\Feature\VisionServiceInterface;
use Netresearch\NrLlm\Service\LlmServiceManagerInterface;
use Netresearch\NrLlm\Service\ModelSelectionServiceInterface;
use Netresearch\NrLlm\Service\Option\ChatOptions;
use Netresearch\NrLlm\Service\Option\VisionOptions;
use Netresearch\NrLlm\Specialized\Exception\PdfRasterizationException;
use Netresearch\NrLlm\Specialized\Exception\ServiceUnavailableException;
use Netresearch\NrLlm\Specialized\Exception\UnsupportedFormatException;

/**
 * Stateless "understand this document" primitive (ADR-076).
 *
 * Analyzes a PDF against a caller-supplied prompt. When the resolved
 * provider implements {@see DocumentCapableInterface} the PDF is ingested
 * natively as a Base64 document block in ONE chat call — whole-document
 * reasoning. Otherwise the document is rasterized page-by-page (poppler via
 * {@see PdfRasterizerInterface}) and each page is read by the vision model;
 * the per-page answers are concatenated with `[Page N]` markers.
 *
 * Ingestion orchestration stays with the consumer: chunking, per-page
 * degradation policy (a failed page on the fallback path fails the call —
 * catch and retry on the consumer side), enable/disable flags, and cost
 * capping. Budget attribution mirrors the feature services: `beUserUid`
 * is auto-populated from the backend user context when the caller did not
 * set it (REC #4).
 *
 * @api
 */
final readonly class DocumentAnalysisService
{
    use AutoPopulatesBeUserUidTrait;

    public function __construct(
        private LlmServiceManagerInterface $llmManager,
        private VisionServiceInterface $visionService,
        private PdfRasterizerInterface $rasterizer,
        private ?BackendUserContextResolverInterface $beUserContextResolver = null,
        // The configuration a call's site names (ADR-244): chat() sends to it,
        // so the capability probe has to ask it too. Optional so constructions
        // without sites keep their behaviour; the container injects it.
        private ?ConfigurationResolver $configurationResolver = null,
        // Builds the adapter of the configuration's model record, the one
        // chat() sends to. Optional for the same reason; without it the probe
        // falls back to the keyed registry.
        private ?ProviderAdapterRegistryInterface $adapterRegistry = null,
        // Selects the model of a configuration in criteria mode, which is not
        // served by a model relation of its own (ADR-332). Optional for the
        // same reason; without it such a configuration still fails in the
        // probe.
        private ?ModelSelectionServiceInterface $modelSelection = null,
    ) {}

    /**
     * Analyze a PDF with a custom prompt.
     *
     * @param string $pdf    Raw PDF bytes (must start with the %PDF- header)
     * @param string $prompt Analysis prompt, applied to the whole document on
     *                       the native path and to each page on the fallback
     *
     * @throws UnsupportedFormatException  when the bytes are not a PDF
     * @throws ProviderException           when no provider is resolvable (the
     *                                     caller pinned none and no active
     *                                     default configuration exists) — the
     *                                     same error a plain chat() call raises —
     *                                     or when the configuration resolves to
     *                                     no model (criteria that select none, or
     *                                     a fixed model record that is gone), or
     *                                     when the options name another model
     *                                     than the one a criteria-mode
     *                                     configuration selects
     * @throws ServiceUnavailableException when neither the native path nor the
     *                                     rasterization fallback is possible
     *                                     (provider lacks document support and
     *                                     poppler is not installed), or when the
     *                                     model a criteria-mode configuration
     *                                     selects reads no documents (the
     *                                     fallback would ignore that
     *                                     selection)
     * @throws PdfRasterizationException   when rasterization itself fails
     */
    public function analyzeDocument(string $pdf, string $prompt, ?ChatOptions $options = null): DocumentAnalysisResult
    {
        if (!str_starts_with($pdf, '%PDF-')) {
            throw UnsupportedFormatException::documentFormat();
        }

        $options = $this->autoPopulateBeUserUid($options ?? new ChatOptions());

        [$provider, $selection] = $this->probeProvider($options);

        if (
            $provider instanceof DocumentCapableInterface
            && $provider->supportsDocuments()
            && in_array('pdf', $provider->getSupportedDocumentFormats(), true)
        ) {
            return $this->analyzeNatively($pdf, $prompt, $options, $selection);
        }

        if ($selection !== null) {
            // The rasterization fallback reads pages through vision(), which is
            // not handed the probe's selection and selects again for its own
            // operation; for a criteria-mode configuration that could send its
            // document to a model it did not select here (ADR-332, ADR-334).
            throw new ServiceUnavailableException(
                sprintf(
                    'The model selected for configuration "%s" (provider "%s") cannot read documents, and the rasterization fallback would ignore that selection and select a model for the pages again. Adjust the configuration\'s criteria to select a document-capable model.',
                    $selection[0]->getIdentifier(),
                    $provider->getIdentifier(),
                ),
                'document',
                [
                    'reason'        => 'fallback_ignores_configuration',
                    'configuration' => $selection[0]->getIdentifier(),
                    'provider'      => $provider->getIdentifier(),
                ],
                1796473302,
            );
        }

        return $this->analyzeViaRasterization($pdf, $prompt, $options, $provider->getIdentifier());
    }

    /**
     * The provider to probe for document capability. A configuration's
     * provider type is the ADAPTER TYPE ('anthropic'), and the keyed registry
     * behind getProvider() is keyed by the adapter's own name ('claude'), so a
     * configuration is probed through the adapter its model record builds,
     * as chat() builds it. A pinned provider is a keyed name and is looked up
     * as one.
     *
     * A configuration in criteria mode is not served by a model of its own,
     * even when it still carries the relation it had in fixed mode; its model
     * is selected for the Chat operation, the one chat() resolves with
     * (ADR-332). That
     * selection is returned with its configuration so the native path can hand
     * it to the send, which then runs on the model the probe asked.
     *
     * @return array{ProviderInterface, ?array{LlmConfiguration, ModelResolution}}
     */
    private function probeProvider(ChatOptions $options): array
    {
        $providerKey   = $options->getProvider();
        $configuration = $providerKey === null || $providerKey === ''
            ? $this->resolveConfiguration($options)
            : null;
        if (!$this->adapterRegistry instanceof ProviderAdapterRegistryInterface || !$configuration instanceof LlmConfiguration) {
            return [$this->llmManager->getProvider($this->resolveProviderKey($options)), null];
        }

        // A configuration in criteria mode can still carry the model relation
        // it had in fixed mode (the backend form only hides the field), so the
        // mode decides, not the relation: chat() selects by the criteria and
        // ignores a retained model.
        $model     = $configuration->usesCriteriaSelection() ? null : $configuration->getLlmModel();
        $selection = null;
        if (!$model instanceof Model && $this->modelSelection instanceof ModelSelectionServiceInterface) {
            $resolution = $this->modelSelection->resolveModelForCall($configuration, ProviderOperation::Chat);
            $model      = $resolution->model;
            $selection  = [$configuration, $resolution];
            if (!$model instanceof Model) {
                // No model: criteria that matched nothing, or a fixed-mode
                // configuration whose model record is gone. The send would
                // refuse the call with this message; the keyed lookup would
                // blame a missing default provider instead.
                throw new ProviderException(
                    sprintf('Configuration "%s" has no model assigned', $configuration->getIdentifier()),
                    1796473301,
                );
            }

            // A model the caller names on the options wins the send over the
            // selected one (ConfigurationCallPlanner::callOptions()), so the
            // document would go to a model the probe never checked.
            $namedModel = $options->getModel();
            if ($namedModel !== null && $namedModel !== '' && $namedModel !== $model->getModelId()) {
                throw new ProviderException(
                    sprintf(
                        'The options name model "%s", but configuration "%s" selects "%s" by its criteria; the document can only be sent to the model whose document support was checked. Leave the model unset or name the selected one.',
                        $namedModel,
                        $configuration->getIdentifier(),
                        $model->getModelId(),
                    ),
                    1796473303,
                );
            }
        }

        if ($model instanceof Model && $model->getProvider() instanceof Provider) {
            return [$this->adapterRegistry->createAdapterFromModel($model), $selection];
        }

        return [$this->llmManager->getProvider($this->resolveProviderKey($options)), null];
    }

    /**
     * The configuration the call's site names, or the backend-managed default.
     */
    private function resolveConfiguration(ChatOptions $options): ?LlmConfiguration
    {
        return $this->configurationResolver?->resolveForSite($options->getSite())
            ?? $this->llmManager->resolveEffectiveConfiguration();
    }

    /**
     * Provider key to probe for document capability. An explicit per-call
     * provider wins; otherwise the provider type of the configuration the
     * call's site names, or of the backend-managed default configuration —
     * the same record `LlmServiceManager::chat()` would route to (ADR-244). The key is used for the probe ONLY; dispatch passes the
     * caller's options through unchanged so `chat()` resolves the same
     * default record itself. Null makes `getProvider()` throw the "no
     * default provider configured" {@see ProviderException}.
     */
    private function resolveProviderKey(ChatOptions $options): ?string
    {
        $providerKey = $options->getProvider();
        if ($providerKey !== null && $providerKey !== '') {
            return $providerKey;
        }

        $configuration = $this->resolveConfiguration($options);
        // A criteria-mode configuration's provider type comes from a retained
        // model relation, not from the model its criteria select.
        if (
            $configuration instanceof LlmConfiguration
            && !$configuration->usesCriteriaSelection()
            && $configuration->getProviderType() !== ''
        ) {
            return $configuration->getProviderType();
        }

        return null;
    }

    /**
     * Native path: one chat call carrying the whole PDF as a Base64 document
     * block. The document-capable providers (Gemini, Claude) convert the
     * block to their inline-document wire format.
     *
     * A model the probe selected is handed to the send with its configuration,
     * so the call cannot be routed to another model than the one whose
     * document support was checked (ADR-332).
     *
     * @param ?array{LlmConfiguration, ModelResolution} $selection
     */
    private function analyzeNatively(string $pdf, string $prompt, ChatOptions $options, ?array $selection): DocumentAnalysisResult
    {
        $messages = [
            [
                'role'    => 'user',
                'content' => [
                    [
                        'type' => 'text',
                        'text' => $prompt,
                    ],
                    [
                        'type'   => 'document',
                        'source' => [
                            'type'       => 'base64',
                            'media_type' => 'application/pdf',
                            'data'       => base64_encode($pdf),
                        ],
                    ],
                ],
            ],
        ];

        $response = $selection === null
            ? $this->llmManager->chat($messages, $options)
            : $this->llmManager->chatForConfiguration($messages, $selection[0], $options, $selection[1]);

        return new DocumentAnalysisResult(
            text: $response->getText(),
            model: $response->model,
            provider: $response->provider,
            usedNativeDocumentPath: true,
        );
    }

    /**
     * Fallback path: rasterize every page and put each one through the
     * vision model with the caller's prompt. Requires the poppler binaries;
     * a per-page vision failure fails the call (no silent partial result —
     * degradation policy is the consumer's).
     */
    private function analyzeViaRasterization(
        string $pdf,
        string $prompt,
        ChatOptions $options,
        string $providerIdentifier,
    ): DocumentAnalysisResult {
        if (!$this->rasterizer->isAvailable()) {
            throw ServiceUnavailableException::rasterizerUnavailable($providerIdentifier);
        }

        $pages         = $this->rasterize($pdf);
        $visionOptions = $this->buildVisionOptions($options);

        $sections = [];
        $model    = '';
        $provider = '';
        foreach ($pages as $pageNumber => $png) {
            $dataUri  = 'data:image/png;base64,' . base64_encode($png);
            $response = $this->visionService->analyzeImageFull($dataUri, $prompt, $visionOptions);
            $model    = $response->model;
            $provider = $response->provider;
            $text     = trim($response->getText());
            if ($text !== '') {
                $sections[] = sprintf("[Page %d]\n%s", $pageNumber, $text);
            }
        }

        return new DocumentAnalysisResult(
            text: implode("\n\n", $sections),
            model: $model,
            provider: $provider,
            usedNativeDocumentPath: false,
            rasterizedPageCount: count($pages),
        );
    }

    /**
     * Materialise the PDF bytes to a temporary file for the rasterizer
     * (poppler reads files, not stdin) and clean it up afterwards.
     *
     * @return array<int, string> PNG bytes per 1-based page number
     *
     * @throws PdfRasterizationException
     */
    private function rasterize(string $pdf): array
    {
        $path = tempnam(sys_get_temp_dir(), 'nrllm_doc_');
        if ($path === false) {
            throw new PdfRasterizationException('Unable to allocate a temporary file for document analysis.', 1784211011);
        }

        try {
            if (file_put_contents($path, $pdf) === false) {
                throw new PdfRasterizationException('Unable to write the document to a temporary file.', 1784211012);
            }

            return $this->rasterizer->renderDocument($path);
        } finally {
            if (is_file($path)) {
                // Path comes from tempnam() above, not user input.
                // nosemgrep: php.lang.security.unlink-use.unlink-use
                unlink($path);
            }
        }
    }

    /**
     * Carry the chat options' passthrough fields over to the vision fallback.
     * Every typed field must be copied across — a missing field looks like
     * "use the default" (same class of bug as VisionService's options
     * rebuild, PR #177). The site is set by a wither, not the constructor,
     * and selects the configuration vision() runs on (ADR-334).
     */
    private function buildVisionOptions(ChatOptions $options): VisionOptions
    {
        $visionOptions = new VisionOptions(
            maxTokens: $options->getMaxTokens(),
            temperature: $options->getTemperature(),
            provider: $options->getProvider(),
            model: $options->getModel(),
            beUserUid: $options->getBeUserUid(),
            plannedCost: $options->getPlannedCost(),
        );

        $site = $options->getSite();

        return $site !== null && $site !== '' ? $visionOptions->withSite($site) : $visionOptions;
    }
}
