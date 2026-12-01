<?php

/*
 * Copyright (c) 2025-2026 Netresearch DTT GmbH
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Netresearch\NrLlm\Service;

use Netresearch\NrLlm\Domain\Model\LlmConfiguration;
use Netresearch\NrLlm\Domain\Model\Model;
use Netresearch\NrLlm\Domain\ValueObject\ModelResolution;
use Netresearch\NrLlm\Provider\Contract\ProviderInterface;
use Netresearch\NrLlm\Provider\Exception\ProviderException;
use Netresearch\NrLlm\Provider\Middleware\ProviderCallContext;
use Netresearch\NrLlm\Provider\Middleware\ProviderOperation;
use Netresearch\NrLlm\Provider\Middleware\TelemetrySignals;
use Netresearch\NrLlm\Provider\ProviderAdapterRegistryInterface;
use Netresearch\NrLlm\Service\Prompt\ConfigurationSnippetResolver;

/**
 * Plans a configuration-driven call: which Model, which adapter, which
 * effective options. Extracted verbatim from LlmServiceManager (ADR-059
 * stage 2, the "per-configuration preamble" seam).
 *
 * Owns the three invariants that used to be reachable only through five
 * dispatch closures: criteria-mode resolution through ModelSelectionService,
 * the deliberate refusal to call setLlmModel() on a repository-managed
 * entity, and the max_tokens precedence chain (#390).
 *
 * Built by the manager from its own dependencies, not injected — the
 * manager's constructor is pinned by the shared test factory, and the
 * planner is an implementation detail of its dispatch.
 */
final readonly class ConfigurationCallPlanner
{
    /**
     * Option key that carries approved skill instruction sections (ADR-214
     * item 2) from the injection site to {@see self::callOptions()}.
     *
     * The sections belong behind the configuration's own system prompt and
     * its snippet block, which only exist once the options are merged here, so
     * they travel as an option and are appended to ``system_prompt`` in that
     * order. The key is removed from the options it arrives in: it never
     * reaches a provider adapter.
     */
    public const INSTRUCTIONS_OPTION = '_nrllm_skill_instructions';

    public function __construct(
        private ProviderAdapterRegistryInterface $adapterRegistry,
        private ?ModelSelectionServiceInterface $modelSelectionService = null,
        private ?ConfigurationSnippetResolver $snippetResolver = null,
    ) {}

    /**
     * The adapter a configuration-driven call runs against — the single
     * adapter choke point (ADR-066).
     *
     * `$operation` is threaded through to the resolution so that two adapter
     * lookups for the same call cannot land on different models (ADR-138).
     */
    public function adapterFor(LlmConfiguration $configuration, ?ProviderOperation $operation): ProviderInterface
    {
        return $this->adapterRegistry->createAdapterFromModel($this->resolveModel($configuration, $operation));
    }

    /**
     * Resolve the concrete Model entity an LlmConfiguration call runs against.
     *
     * `$operation` names the call being planned. In criteria mode it narrows
     * the selection to models that declare the matching capability (ADR-138);
     * pass null only where there is genuinely no operation. Two resolutions of
     * the SAME call must pass the SAME operation — a cache key derived from one
     * resolution and a terminal that resolves again would otherwise be able to
     * disagree about which model the call runs on.
     *
     * `$taken` is this call's routing decision when the caller has already
     * taken it. ConversationService does, because it has to fit the transcript
     * against the same model the send uses and cannot do that after the fact
     * (#922). Given one, nothing is evaluated here and the decision cannot
     * disagree with itself.
     *
     * `$signals` is the running call's telemetry scratchpad. Given one, the
     * reasoning behind a criteria-mode selection is recorded on it for the
     * telemetry row (ADR-156); the resolution is unchanged either way, and the
     * paths with no pipeline context (a bare adapter lookup) pass null.
     */
    public function resolveModel(
        LlmConfiguration $configuration,
        ?ProviderOperation $operation,
        ?TelemetrySignals $signals = null,
        ?ModelResolution $taken = null,
    ): Model {
        // Criteria-mode configurations carry no direct model relation (model_uid = 0);
        // their model is selected at call time from the stored criteria. Resolve
        // through ModelSelectionService — which returns the directly configured model
        // unchanged for fixed-mode configs — so both selection modes reach a concrete
        // model here. Without this, every *ForConfiguration() call on a criteria-mode
        // configuration threw "has no model assigned".
        $llmModel = $configuration->getLlmModel();
        if ($taken instanceof ModelResolution) {
            // The caller already took this call's ONE routing decision and is
            // handing it over rather than letting a second evaluation run
            // here (#922). The summary is still recorded from this point, so
            // the ordering ADR-174 fixes -- request facts first, routing
            // summary after -- is unchanged; only the evaluation moved.
            $llmModel = $taken->model;
            $signals?->recordRoutingSummary($taken->routingSummary);
        } elseif ($this->modelSelectionService instanceof ModelSelectionServiceInterface) {
            // One evaluation answers both questions — which model, and why. See
            // ModelSelectionServiceInterface::resolveModelForCall() for why this
            // is not resolveModel() plus explainRouting().
            $resolution = $this->modelSelectionService->resolveModelForCall($configuration, $operation);
            $llmModel   = $resolution->model;
            $signals?->recordRoutingSummary($resolution->routingSummary);
        }

        if (!$llmModel instanceof Model) {
            throw new ProviderException(
                sprintf('Configuration "%s" has no model assigned', $configuration->getIdentifier()),
                1735300100,
            );
        }

        // What ran, for the telemetry row: a criteria-mode configuration names
        // no model of its own, so without this its row carries an empty
        // served_model.
        // The record goes along: UsageMiddleware prices the call by it where the
        // configuration names no model (ADR-256).
        $signals?->recordResolvedModel($configuration->getIdentifier(), $llmModel->getProvider()?->getAdapterType() ?? '', $llmModel->getModelId(), $llmModel);

        // Intentionally NOT calling $configuration->setLlmModel($llmModel): the
        // configuration is a repository-managed Extbase entity, so mutating it
        // would mark it dirty and Extbase would persist model_uid at end of
        // request — silently converting a criteria-mode record into a fixed-mode
        // one. The resolved record reaches the usage layer through the
        // telemetry signals instead.
        return $llmModel;
    }

    /**
     * Merge a configuration's stored option defaults with per-call overrides
     * and fill `max_tokens` from the resolved model when neither set it (#390).
     *
     * Precedence: explicit per-call option > configuration max_tokens (> 0)
     * > model max_output_tokens (> 0) > provider default (4096 for
     * OpenAI/Claude-shaped payloads; Ollama omits num_predict so the server
     * default applies). Whatever wins is capped at the model's
     * max_output_tokens when that is known (> 0) — a provider refuses more
     * (ADR-209).
     *
     * @param array<string, mixed> $optionOverrides
     *
     * @return array<string, mixed>
     */
    public function callOptions(LlmConfiguration $config, Model $model, array $optionOverrides): array
    {
        // The configuration's free-form options cannot carry approved skill
        // instructions; only the call's overrides, which the manager sets from
        // the composer, can (ADR-214 item 2).
        $configured = $config->toOptionsArray();
        unset($configured[self::INSTRUCTIONS_OPTION]);
        // A criteria-mode configuration runs on the model its criteria
        // select. A model relation kept from fixed mode still shows in its
        // options and would send that model's id to the selected model's
        // adapter; the resolved model fills the gap below.
        if ($config->usesCriteriaSelection()) {
            unset($configured['model']);
        }
        $options = array_merge($configured, $optionOverrides);
        unset($options['provider']);

        // A criteria-mode configuration names no model of its own, so its
        // options carry none; the call runs on the resolved model. Without it
        // an adapter falls back to its own default -- for an embedding, a
        // fixed model name, which on Azure is a deployment that may not exist
        // (ADR-247).
        if ((!is_string($options['model'] ?? null) || $options['model'] === '') && $model->getModelId() !== '') {
            $options['model'] = $model->getModelId();
        }

        $options = $this->withSnippetTags($options, $config);
        $options = $this->withInstructions($options);

        // An explicit non-positive max_tokens override means "unset" too —
        // passing 0 through would fail provider-side validation.
        if (!isset($options['max_tokens']) || (is_int($options['max_tokens']) && $options['max_tokens'] <= 0)) {
            if ($model->getMaxOutputTokens() > 0) {
                $options['max_tokens'] = $model->getMaxOutputTokens();
            } else {
                unset($options['max_tokens']);
            }
        }

        // A value above what the model can produce is refused by the
        // provider (HTTP 400) instead of being honoured, so an explicit or
        // stored max_tokens is capped at the model's known output limit — a
        // caller that sizes its budget to its input (ADR-209) must not turn a
        // long text into a failed call. An unknown limit (0) caps nothing.
        $limit = $model->getMaxOutputTokens();
        if ($limit > 0 && is_int($options['max_tokens'] ?? null) && $options['max_tokens'] > $limit) {
            $options['max_tokens'] = $limit;
        }

        return $options;
    }

    /**
     * Compose the configuration's tag-selected prompt snippets (ADR-031) into
     * the merged call options' `system_prompt`.
     *
     * This is the single insertion point that reaches chat, completion,
     * streaming and the agent loop: every configuration-driven entry point on
     * {@see LlmServiceManager} builds its options here, and the value is read
     * downstream by {@see MessageShaper::applySystemPrompt()} for the message
     * paths and by {@see \Netresearch\NrLlm\Provider\AbstractProvider::complete()}
     * for the single-prompt path.
     *
     * The snippets are appended to whatever system prompt is effective AFTER
     * the per-call overrides are merged, so a caller-supplied system prompt
     * still wins on the text while the configuration's editorial context is
     * kept. A configuration without tags returns the options untouched.
     *
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    private function withSnippetTags(array $options, LlmConfiguration $config): array
    {
        if (!$this->snippetResolver instanceof ConfigurationSnippetResolver) {
            return $options;
        }

        $current = $options['system_prompt'] ?? '';
        $current = is_string($current) ? $current : '';

        $effective = $this->snippetResolver->appendTo($current, $config);
        if ($effective === $current) {
            return $options;
        }

        $options['system_prompt'] = $effective;

        return $options;
    }

    /**
     * Append approved skill instruction sections behind the effective system
     * prompt and its snippet block (ADR-214 item 2), and drop the carrier key.
     *
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    private function withInstructions(array $options): array
    {
        $instructions = $options[self::INSTRUCTIONS_OPTION] ?? '';
        unset($options[self::INSTRUCTIONS_OPTION]);

        if (!is_string($instructions) || $instructions === '') {
            return $options;
        }

        $current = $options['system_prompt'] ?? '';
        $current = is_string($current) ? $current : '';

        $options['system_prompt'] = $current === '' ? $instructions : $current . "\n\n" . $instructions;

        return $options;
    }

    /**
     * The configuration the pipeline threaded onto the context — never null on
     * the configuration-driven paths, which always enter through
     * {@see ProviderCallContext::forConfiguration()} and whose fallback swaps
     * carry a non-null sibling. The guard makes that invariant explicit for the
     * type checker; it never fires in practice.
     */
    public function requireConfiguration(ProviderCallContext $context): LlmConfiguration
    {
        $configuration = $context->configuration;
        if (!$configuration instanceof LlmConfiguration) {
            throw new ProviderException('The pipeline context carried no configuration on a configuration-driven call.', 1784600700);
        }

        return $configuration;
    }
}
