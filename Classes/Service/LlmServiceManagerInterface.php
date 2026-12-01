<?php

/*
 * Copyright (c) 2025-2026 Netresearch DTT GmbH
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Netresearch\NrLlm\Service;

use Generator;
use Netresearch\NrLlm\Domain\Model\CompletionResponse;
use Netresearch\NrLlm\Domain\Model\DecisionResponse;
use Netresearch\NrLlm\Domain\Model\EmbeddingResponse;
use Netresearch\NrLlm\Domain\Model\LlmConfiguration;
use Netresearch\NrLlm\Domain\Model\VisionResponse;
use Netresearch\NrLlm\Domain\ValueObject\AgentRunReference;
use Netresearch\NrLlm\Domain\ValueObject\ChatMessage;
use Netresearch\NrLlm\Domain\ValueObject\Decision\DecisionQuestion;
use Netresearch\NrLlm\Domain\ValueObject\Decision\DecisionSubject;
use Netresearch\NrLlm\Domain\ValueObject\InjectedContext;
use Netresearch\NrLlm\Domain\ValueObject\ModelResolution;
use Netresearch\NrLlm\Domain\ValueObject\ToolSpec;
use Netresearch\NrLlm\Domain\ValueObject\VisionContent;
use Netresearch\NrLlm\Provider\Contract\ProviderInterface;
use Netresearch\NrLlm\Provider\Exception\UnsupportedFeatureException;
use Netresearch\NrLlm\Service\Option\ChatOptions;
use Netresearch\NrLlm\Service\Option\DecisionOptions;
use Netresearch\NrLlm\Service\Option\EmbeddingOptions;
use Netresearch\NrLlm\Service\Option\ToolOptions;
use Netresearch\NrLlm\Service\Option\VisionOptions;

/**
 * Interface for LLM service management.
 *
 * Extracted from LlmServiceManager to enable testing with mocks.
 *
 * @api
 */
interface LlmServiceManagerInterface
{
    public function registerProvider(ProviderInterface $provider): void;

    public function hasAvailableProvider(): bool;

    public function getProvider(?string $identifier = null): ProviderInterface;

    /**
     * @return array<string, ProviderInterface>
     */
    public function getAvailableProviders(): array;

    /**
     * @return array<string, string>
     */
    public function getProviderList(): array;

    /**
     * Legacy array-shaped message fixtures are accepted for back-compat
     * and normalised via `ChatMessage::fromArray()` before dispatch.
     *
     * @param list<ChatMessage|array<string, mixed>> $messages
     */
    public function chat(array $messages, ?ChatOptions $options = null): CompletionResponse;

    public function complete(string $prompt, ?ChatOptions $options = null): CompletionResponse;

    /**
     * Resolve the effective configuration for a configuration-driven completion.
     *
     * Returns the explicitly passed configuration when set, otherwise the
     * backend-managed active default (resolved with the same guards as a generic
     * complete()/chat() call). Returns null when neither resolves, signalling the
     * caller to fall back to the generic path (which raises the "no provider
     * specified" error).
     */
    public function resolveEffectiveConfiguration(?LlmConfiguration $configuration = null): ?LlmConfiguration;

    /**
     * Complete a prompt using a specific LLM configuration.
     *
     * @param array<string, mixed> $metadata
     * @param array<string, mixed> $optionOverrides per-call options that take precedence over the configuration's stored defaults
     */
    public function completeWithConfiguration(string $prompt, LlmConfiguration $configuration, array $metadata = [], array $optionOverrides = []): CompletionResponse;

    /**
     * Complete a prompt against a specific LLM configuration from a high-level
     * ChatOptions object.
     *
     * The named-configuration counterpart to chat(): builds the system/user
     * messages, injects the configuration's skills, and threads the per-user
     * budget and idempotency metadata from the options so BudgetMiddleware
     * enforces the configuration's and the user's limits — the parity
     * embedForConfiguration() already provides for embeddings. Unlike the
     * low-level completeWithConfiguration(), the caller passes a typed
     * ChatOptions rather than a raw metadata/override array.
     */
    public function completeForConfiguration(string $prompt, LlmConfiguration $configuration, ?ChatOptions $options = null, ?ModelResolution $resolution = null): CompletionResponse;

    /**
     * Chat using a specific LLM configuration (database-backed provider resolution).
     *
     * Legacy array-shaped message fixtures are accepted for back-compat
     * and normalised via `ChatMessage::fromArray()` before dispatch.
     *
     * @param list<ChatMessage|array<string, mixed>> $messages
     * @param array<string, mixed>                   $metadata
     * @param array<string, mixed>                   $optionOverrides per-call options that take precedence over the configuration's stored defaults
     * @param ?AgentRunReference                     $run             the agent run this call belongs to (ADR-153), so its telemetry
     *                                                                row carries the run's correlation id and a governance row its
     *                                                                uid. Null (every caller outside a run) is unchanged behaviour.
     */
    public function chatWithConfiguration(array $messages, LlmConfiguration $configuration, array $metadata = [], array $optionOverrides = [], ?AgentRunReference $run = null, ?InjectedContext $injectedContext = null, ?ModelResolution $resolution = null): CompletionResponse;

    /**
     * Chat against a specific configuration from a ChatOptions object.
     *
     * The message-list counterpart of {@see self::completeForConfiguration()}:
     * it injects the configuration's skills and threads the per-user budget,
     * idempotency and request-count metadata, but against the caller's chosen
     * configuration instead of the resolved instance default. A pinned provider on the
     * options is irrelevant on the configuration path and is dropped, matching
     * {@see self::chat()}.
     *
     * @param list<ChatMessage|array<string, mixed>> $messages
     */
    public function chatForConfiguration(array $messages, LlmConfiguration $configuration, ?ChatOptions $options = null, ?ModelResolution $resolution = null): CompletionResponse;

    /**
     * Stream chat completion using a specific LLM configuration.
     *
     * Routed through the streaming lifecycle (ADR-062): budget pre-flight before
     * the first chunk and usage + telemetry settlement at stream end. `$metadata`
     * is the trailing parameter so pre-existing three-argument callers stay
     * source-compatible; omitting it skips budget enforcement (no attributed
     * owner), matching {@see self::chatWithConfiguration()}.
     *
     * Legacy array-shaped message fixtures are accepted for back-compat
     * and normalised via `ChatMessage::fromArray()` before dispatch.
     *
     * @param list<ChatMessage|array<string, mixed>> $messages
     * @param array<string, mixed>                   $optionOverrides per-call options that take precedence over the configuration's stored defaults
     * @param array<string, mixed>                   $metadata        cross-cutting streaming context (budget attribution, task uid)
     *
     * Once the stream is drained, `getReturn()` gives the hints a guardrail
     * reported without stopping the text (ADR-288); null or an empty list
     * means none
     *
     * @return Generator<int, string, mixed, mixed>
     */
    public function streamChatWithConfiguration(array $messages, LlmConfiguration $configuration, array $optionOverrides = [], array $metadata = []): Generator;

    /**
     * @param string|array<int, string> $input
     */
    public function embed(string|array $input, ?EmbeddingOptions $options = null): EmbeddingResponse;

    /**
     * Generate embeddings against a specific LLM configuration.
     *
     * Unlike {@see self::embed()} — which resolves a provider from
     * ExtensionConfiguration against a model-less transient configuration —
     * this entry point resolves the adapter from the configuration's model
     * (vault key + model + pricing) so the middleware pipeline records real
     * cost and budget. The per-call {@see EmbeddingOptions} take precedence
     * over the configuration's stored defaults: an options `model` overrides
     * the configuration's model id.
     *
     * @param string|array<int, string> $input
     */
    public function embedForConfiguration(string|array $input, LlmConfiguration $configuration, ?EmbeddingOptions $options = null): EmbeddingResponse;

    /**
     * Ask a decision model of the configuration typed questions about a
     * subject (ADR-211). The subject is screened by the input guardrails;
     * the call runs the pipeline of the configuration.
     *
     * `$resolution` hands over a routing decision the caller already took for
     * this configuration (#922), so the model it checked — a trust zone, say —
     * is the model that serves; a fallback configuration resolves for itself.
     *
     * @param list<DecisionQuestion> $questions
     *
     * @throws UnsupportedFeatureException when the resolved model's provider cannot make decisions
     */
    public function decideForConfiguration(DecisionSubject $subject, array $questions, LlmConfiguration $configuration, ?DecisionOptions $options = null, ?ModelResolution $resolution = null): DecisionResponse;

    /**
     * Legacy array-shaped vision-content fixtures are accepted for
     * back-compat and normalised via `VisionContent::fromArray()`
     * before dispatch.
     *
     * @param list<VisionContent|array<string, mixed>> $content
     */
    public function vision(array $content, ?VisionOptions $options = null): VisionResponse;

    /**
     * Legacy array-shaped message fixtures are accepted for back-compat
     * and normalised via `ChatMessage::fromArray()` before dispatch.
     *
     * @param list<ChatMessage|array<string, mixed>> $messages
     *
     * @return Generator<int, string, mixed, mixed>
     */
    public function streamChat(array $messages, ?ChatOptions $options = null): Generator;

    /**
     * Legacy array-shaped message and tool fixtures are accepted for
     * back-compat and normalised via `ChatMessage::fromArray()` /
     * `ToolSpec::fromArray()` before dispatch.
     *
     * @param list<ChatMessage|array<string, mixed>> $messages
     * @param list<ToolSpec|array<string, mixed>>    $tools
     */
    public function chatWithTools(array $messages, array $tools, ?ToolOptions $options = null): CompletionResponse;

    /**
     * Chat completion with tool calling against a specific LLM configuration.
     *
     * Unlike {@see self::chatWithTools()} — which resolves a provider from
     * ExtensionConfiguration against a model-less transient configuration —
     * this entry point resolves the adapter from the configuration's model
     * (vault key + model + pricing) so the middleware pipeline records real
     * cost and budget. Legacy array-shaped message and tool fixtures are
     * accepted for back-compat and normalised via `ChatMessage::fromArray()`
     * / `ToolSpec::fromArray()` before dispatch.
     *
     * @param list<ChatMessage|array<string, mixed>> $messages
     * @param list<ToolSpec|array<string, mixed>>    $tools
     * @param ?AgentRunReference                     $run             as in {@see self::chatWithConfiguration()} — the agent loop
     *                                                                passes the run it is executing, so every round of one run
     *                                                                shares a correlation id instead of minting N unrelated ones
     * @param ?InjectedContext                       $injectedContext sources this run injects on top of the configuration
     *                                                                (ADR-164); the ADR-144 ceiling binds against them too
     */
    public function chatWithToolsForConfiguration(array $messages, array $tools, LlmConfiguration $configuration, ?ToolOptions $options = null, ?AgentRunReference $run = null, ?InjectedContext $injectedContext = null): CompletionResponse;

    public function supportsFeature(string $feature, ?string $provider = null): bool;

    /**
     * @return array<string, mixed>
     */
    public function getProviderConfiguration(string $identifier): array;

    /**
     * @param array<string, mixed> $config
     */
    public function configureProvider(string $identifier, array $config): void;
}
