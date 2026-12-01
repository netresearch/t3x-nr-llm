<?php

/*
 * Copyright (c) 2025-2026 Netresearch DTT GmbH
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Netresearch\NrLlm\Provider;

use Generator;
use JsonException;
use Netresearch\NrLlm\Attribute\AsLlmProvider;
use Netresearch\NrLlm\Domain\Model\CompletionResponse;
use Netresearch\NrLlm\Domain\Model\EmbeddingResponse;
use Netresearch\NrLlm\Domain\Model\VisionResponse;
use Netresearch\NrLlm\Domain\ValueObject\ChatMessage;
use Netresearch\NrLlm\Domain\ValueObject\ToolCall;
use Netresearch\NrLlm\Domain\ValueObject\ToolSpec;
use Netresearch\NrLlm\Domain\ValueObject\VisionContent;
use Netresearch\NrLlm\Provider\Claude\ClaudeSamplingSupport;
use Netresearch\NrLlm\Provider\Claude\SamplingProbeOutcome;
use Netresearch\NrLlm\Provider\Contract\DocumentCapableInterface;
use Netresearch\NrLlm\Provider\Contract\StreamingCapableInterface;
use Netresearch\NrLlm\Provider\Contract\ToolCapableInterface;
use Netresearch\NrLlm\Provider\Contract\VisionCapableInterface;
use Netresearch\NrLlm\Provider\Exception\ProviderConnectionException;
use Netresearch\NrLlm\Provider\Exception\ProviderResponseException;
use Netresearch\NrLlm\Provider\Exception\UnsupportedFeatureException;
use Netresearch\NrVault\Http\SecretPlacement;
use Psr\Http\Message\RequestInterface;
use stdClass;
use Throwable;

#[AsLlmProvider(priority: 90)]
final class ClaudeProvider extends AbstractProvider implements
    VisionCapableInterface,
    DocumentCapableInterface,
    StreamingCapableInterface,
    ToolCapableInterface
{
    /** @var array<string> */
    protected array $supportedFeatures = [
        self::FEATURE_CHAT,
        self::FEATURE_COMPLETION,
        self::FEATURE_VISION,
        self::FEATURE_STREAMING,
        self::FEATURE_TOOLS,
    ];

    private const DEFAULT_MODEL = 'claude-sonnet-4-5-20250929';

    /**
     * The `anthropic-version` header this adapter sends. A sampling
     * measurement is valid only for the version it was taken under (ADR-330).
     */
    public const API_VERSION = '2023-06-01';

    /**
     * A non-default `temperature`: Anthropic refuses only a value other than
     * its default 1.0 on Claude 4.7 and later (ADR-330).
     */
    private const SAMPLING_PROBE_TEMPERATURE = 0.5;

    /**
     * The sampling measurement of the model record this adapter was created
     * from (ADR-330), or null for an adapter created without one.
     */
    private ?bool $recordAcceptsSampling = null;

    /** The normalised model id {@see self::$recordAcceptsSampling} describes. */
    private string $recordSamplingModelId = '';

    // The forced single tool that carries a `response_schema` natively
    // (ADR-128); its tool_use input is the structured answer.
    private const STRUCTURED_OUTPUT_TOOL = 'emit_structured_output';

    public function getName(): string
    {
        return 'Anthropic Claude';
    }

    public function getIdentifier(): string
    {
        return 'claude';
    }

    protected function getDefaultBaseUrl(): string
    {
        return 'https://api.anthropic.com/v1';
    }

    protected function getSecretPlacement(): SecretPlacement
    {
        return SecretPlacement::Header;
    }

    /**
     * @return array{headerName: string, reason: string}
     */
    protected function getSecretPlacementOptions(): array
    {
        return [
            'headerName' => 'x-api-key',
            'reason'     => sprintf('LLM API call to %s', $this->getName()),
        ];
    }

    public function getDefaultModel(): string
    {
        return $this->defaultModel !== '' ? $this->defaultModel : self::DEFAULT_MODEL;
    }

    /**
     * @return array<string, string>
     */
    public function getAvailableModels(): array
    {
        return [
            // Claude 4.5 Series (Latest)
            'claude-opus-4-5-20251124'   => 'Claude Opus 4.5 (Most Capable)',
            'claude-sonnet-4-5-20250929' => 'Claude Sonnet 4.5 (Recommended)',
            // Claude 4.1 Series
            'claude-opus-4-1-20250805' => 'Claude Opus 4.1',
            // Claude 4 Series
            'claude-opus-4-20250514'   => 'Claude Opus 4',
            'claude-sonnet-4-20250514' => 'Claude Sonnet 4',
            // Claude 3.5 Series (Legacy)
            'claude-3-5-sonnet-20241022' => 'Claude 3.5 Sonnet (Legacy)',
            'claude-3-5-haiku-20241022'  => 'Claude 3.5 Haiku (Legacy)',
        ];
    }

    /**
     * Test the connection to Anthropic.
     *
     * getAvailableModels() returns a static list and never touches the
     * network, so the AbstractProvider default would report success even
     * when the endpoint is unreachable or the key is invalid. Make a real
     * lightweight GET to the models endpoint and let any failure surface as
     * the typed exception sendRequest() raises.
     *
     * @return array{success: bool, message: string, models?: array<string, string>}
     *
     * @throws ProviderConnectionException on connection failure
     */
    public function testConnection(): array
    {
        return $this->testConnectionViaModelsList();
    }

    protected function addProviderSpecificHeaders(RequestInterface $request): RequestInterface
    {
        return $request
            ->withHeader('anthropic-version', self::API_VERSION);
    }

    /**
     * Send by the sampling decision resolved from a model record, for that
     * record's model id only (ADR-330). A request whose `model` option names
     * another id uses {@see ClaudeSamplingSupport} alone.
     *
     * Called by `ProviderAdapterRegistry::createAdapterFromModel()`. The
     * registry caches one adapter per provider, so it clears the decision
     * again whenever it hands the adapter out without a record.
     *
     * @internal not part of the @api surface; may change without notice (ADR-127)
     */
    public function useRecordSampling(string $modelId, bool $acceptsSampling): void
    {
        $this->recordSamplingModelId = $this->normaliseSamplingModelId($modelId);
        $this->recordAcceptsSampling = $acceptsSampling;
    }

    /**
     * The `anthropic-version` a request of a provider with these custom
     * headers carries: an operator's `anthropic-version` entry replaces the
     * adapter's {@see self::API_VERSION} (ADR-330). A sampling measurement is
     * valid only for this version.
     *
     * @param array<mixed> $customHeaders the provider options' `customHeaders`
     *
     * @internal not part of the @api surface; may change without notice (ADR-127)
     */
    public static function apiVersionFor(array $customHeaders): string
    {
        // The last matching entry wins, as the request's withHeader() calls do.
        $version = self::API_VERSION;
        foreach ($customHeaders as $name => $value) {
            if (is_string($name) && strcasecmp($name, 'anthropic-version') === 0 && is_string($value) && trim($value) !== '') {
                $version = trim($value);
            }
        }

        return $version;
    }

    /**
     * The `anthropic-version` this adapter's requests carry.
     *
     * @internal not part of the @api surface; may change without notice (ADR-127)
     */
    public function sentApiVersion(): string
    {
        return self::apiVersionFor($this->customHeaders);
    }

    /**
     * Back to {@see ClaudeSamplingSupport} for every model id.
     *
     * @internal not part of the @api surface; may change without notice (ADR-127)
     */
    public function clearRecordSampling(): void
    {
        $this->recordSamplingModelId = '';
        $this->recordAcceptsSampling = null;
    }

    /**
     * Measure whether `$modelId` accepts `temperature` (ADR-330).
     *
     * Sends one Messages request with a non-default `temperature` and
     * `max_tokens: 1`. The payload is built here, past
     * {@see self::buildSamplingParams()}, because that gate would strip the
     * parameter this request measures. Exactly one attempt is sent: the
     * adapter's retries would multiply `$timeoutSeconds`.
     *
     * @internal not part of the @api surface; may change without notice (ADR-127)
     */
    public function probeSamplingSupport(string $modelId, int $timeoutSeconds): SamplingProbeOutcome
    {
        $payload = [
            'model'       => $modelId,
            'max_tokens'  => 1,
            'messages'    => [['role' => 'user', 'content' => 'Hi']],
            'temperature' => self::SAMPLING_PROBE_TEMPERATURE,
        ];

        $maxRetries       = $this->maxRetries;
        $this->maxRetries = 0;

        try {
            $response = $this->sendRequest('messages', $payload, timeout: $timeoutSeconds);
        } catch (ProviderResponseException $e) {
            return SamplingProbeOutcome::fromClientError($e->httpStatus, $e->responseBody);
        } catch (Throwable $e) {
            $this->logger->warning('Claude sampling probe: no answer from the provider', [
                'model'     => $modelId,
                'exception' => $e::class,
                'message'   => $e->getMessage(),
            ]);

            return SamplingProbeOutcome::ProviderFailed;
        } finally {
            $this->maxRetries = $maxRetries;
        }

        return ($response['type'] ?? null) === 'message'
            ? SamplingProbeOutcome::Accepted
            : SamplingProbeOutcome::Inconclusive;
    }

    /**
     * Whether a request to `$model` carries `temperature` and `top_p`: the
     * record's decision when the adapter was created from a record for that
     * model, {@see ClaudeSamplingSupport} otherwise (ADR-330).
     */
    private function acceptsSamplingParameters(string $model): bool
    {
        if ($this->recordAcceptsSampling !== null
            && $this->recordSamplingModelId !== ''
            && $this->normaliseSamplingModelId($model) === $this->recordSamplingModelId) {
            return $this->recordAcceptsSampling;
        }

        return ClaudeSamplingSupport::acceptsSamplingParameters($model);
    }

    private function normaliseSamplingModelId(string $model): string
    {
        return strtolower(trim($model));
    }

    /**
     * Build the Anthropic sampling parameters shared by the chat, tool and
     * streaming payloads.
     *
     * Anthropic accepts `temperature` in [0.0, 1.0] and rejects anything above
     * 1.0 with an HTTP 400. The configuration layer clamps temperature to the
     * OpenAI-style [0.0, 2.0] range, so a configured value in (1.0, 2.0] must be
     * clamped down here before it reaches the API. Anthropic also disallows
     * sending `temperature` and `top_p` together, so prefer the (more commonly
     * configured) temperature when both are present.
     *
     * Claude 4.7 and later reject both parameters with an HTTP 400, so they are
     * left out unless {@see self::acceptsSamplingParameters()} says the model
     * accepts them. `stop_sequences` is sent either way.
     *
     * @param array<string, mixed> $options
     * @param string               $model   the model id the payload is sent to
     *
     * @return array<string, mixed>
     */
    private function buildSamplingParams(array $options, string $model): array
    {
        $params = [];

        if ($this->acceptsSamplingParameters($model)) {
            if (isset($options['temperature'])) {
                $params['temperature'] = max(0.0, min(1.0, $this->getFloat($options, 'temperature')));
            } elseif (isset($options['top_p'])) {
                $params['top_p'] = max(0.0, min(1.0, $this->getFloat($options, 'top_p')));
            }
        }

        if (isset($options['stop_sequences'])) {
            $params['stop_sequences'] = $options['stop_sequences'];
        }

        return $params;
    }

    /**
     * @param list<ChatMessage|array<string, mixed>> $messages
     * @param array<string, mixed>                   $options
     */
    public function chatCompletion(array $messages, array $options = []): CompletionResponse
    {
        $messages = array_map(
            static fn (ChatMessage|array $m): array => $m instanceof ChatMessage ? $m->toArray() : $m,
            $messages,
        );

        $converted = $this->convertMessagesForClaude($messages);
        $model     = $this->getString($options, 'model', $this->getDefaultModel());

        $payload = [
            'model'      => $model,
            'messages'   => $converted['messages'],
            'max_tokens' => $this->getInt($options, 'max_tokens', 4096),
        ];

        if ($converted['systemMessage'] !== null) {
            $payload['system'] = $converted['systemMessage'];
        }

        $payload = array_merge($payload, $this->buildSamplingParams($options, $model));

        // The Messages API has no response_format; the native way to enforce
        // a schema is a single forced tool whose input_schema IS the schema
        // (ADR-128). Claude requires an object root; anything else falls back
        // to the prompt instruction, which the caller sends either way.
        $responseSchema  = $options['response_schema'] ?? null;
        $forcedStructure = is_array($responseSchema)
            && ($responseSchema['type'] ?? null) === 'object';
        if ($forcedStructure) {
            $payload['tools'] = [[
                'name'         => self::STRUCTURED_OUTPUT_TOOL,
                'description'  => 'Record the answer as JSON matching the schema. Always use this tool.',
                'input_schema' => $responseSchema,
            ]];
            $payload['tool_choice'] = ['type' => 'tool', 'name' => self::STRUCTURED_OUTPUT_TOOL];
        }

        $response = $this->sendRequest('messages', $payload, timeout: $this->resolveRequestTimeout($options));

        $content              = '';
        $structuredContent    = null;
        $nativeThinkingBlocks = [];
        $contentBlocks        = $this->getList($response, 'content');
        foreach ($contentBlocks as $block) {
            $blockArray = $this->asArray($block);
            $blockType  = $this->getString($blockArray, 'type');
            if ($blockType === 'text') {
                $content .= $this->getString($blockArray, 'text');
            } elseif ($blockType === 'thinking') {
                $nativeThinkingBlocks[] = $this->getString($blockArray, 'thinking');
            } elseif (
                $forcedStructure
                && $blockType === 'tool_use'
                && $this->getString($blockArray, 'name') === self::STRUCTURED_OUTPUT_TOOL
            ) {
                // The forced tool's input IS the structured answer; hand it
                // back as the JSON string every other provider returns.
                $structuredContent = json_encode($this->getArray($blockArray, 'input'), JSON_THROW_ON_ERROR);
            }
        }

        // The structured answer wins over any preamble/trailing prose.
        $content = $structuredContent ?? $content;

        $nativeThinking             = implode("\n", $nativeThinkingBlocks);
        [$content, $inlineThinking] = $this->extractThinkingBlocks($content);
        $allThinking                = trim(($nativeThinking !== '' ? $nativeThinking . "\n" : '') . ($inlineThinking ?? ''));

        $usage = $this->getArray($response, 'usage');

        return $this->createCompletionResponse(
            content: $content,
            model: $this->getString($response, 'model', $model),
            usage: $this->createReportedUsageStatistics(
                promptTokens: $this->getTokenCount($usage, 'input_tokens'),
                completionTokens: $this->getTokenCount($usage, 'output_tokens'),
            ),
            finishReason: $this->mapStopReason($this->getString($response, 'stop_reason', 'end_turn')),
            thinking: $allThinking !== '' ? $allThinking : null,
        );
    }

    /**
     * @param list<ChatMessage|array<string, mixed>> $messages
     * @param list<ToolSpec>                         $tools
     * @param array<string, mixed>                   $options
     */
    public function chatCompletionWithTools(array $messages, array $tools, array $options = []): CompletionResponse
    {
        $messages = array_map(
            static fn (ChatMessage|array $m): array => $m instanceof ChatMessage ? $m->toArray() : $m,
            $messages,
        );

        $converted = $this->convertMessagesForClaude($messages);

        // Convert OpenAI-shaped ToolSpec into Claude's `input_schema` format.
        $claudeTools = array_map(static fn (ToolSpec $spec): array => [
            'name'         => $spec->name,
            'description'  => $spec->description,
            'input_schema' => $spec->parameters,
        ], $tools);

        $model = $this->getString($options, 'model', $this->getDefaultModel());

        $payload = [
            'model'      => $model,
            'messages'   => $converted['messages'],
            'tools'      => $claudeTools,
            'max_tokens' => $this->getInt($options, 'max_tokens', 4096),
        ];

        if ($converted['systemMessage'] !== null) {
            $payload['system'] = $converted['systemMessage'];
        }

        $payload = array_merge($payload, $this->buildSamplingParams($options, $model));

        if (isset($options['tool_choice'])) {
            $payload['tool_choice'] = $this->mapToolChoice($options['tool_choice']);
        }

        $response = $this->sendRequest('messages', $payload, timeout: $this->resolveRequestTimeout($options));

        $content              = '';
        $nativeThinkingBlocks = [];
        $toolCalls            = [];

        $contentBlocks = $this->getList($response, 'content');
        foreach ($contentBlocks as $block) {
            $blockArray = $this->asArray($block);
            $blockType  = $this->getString($blockArray, 'type');
            if ($blockType === 'text') {
                $content .= $this->getString($blockArray, 'text');
            } elseif ($blockType === 'thinking') {
                $nativeThinkingBlocks[] = $this->getString($blockArray, 'thinking');
            } elseif ($blockType === 'tool_use') {
                $toolCalls[] = ToolCall::function(
                    id: $this->getString($blockArray, 'id'),
                    name: $this->getString($blockArray, 'name'),
                    arguments: $this->getArray($blockArray, 'input'),
                );
            }
        }

        $nativeThinking             = implode("\n", $nativeThinkingBlocks);
        [$content, $inlineThinking] = $this->extractThinkingBlocks($content);
        $allThinking                = trim(($nativeThinking !== '' ? $nativeThinking . "\n" : '') . ($inlineThinking ?? ''));

        $usage = $this->getArray($response, 'usage');

        return new CompletionResponse(
            content: $content,
            model: $this->getString($response, 'model', $model),
            usage: $this->createReportedUsageStatistics(
                promptTokens: $this->getTokenCount($usage, 'input_tokens'),
                completionTokens: $this->getTokenCount($usage, 'output_tokens'),
            ),
            finishReason: $this->mapStopReason($this->getString($response, 'stop_reason', 'end_turn')),
            provider: $this->getIdentifier(),
            toolCalls: $toolCalls !== [] ? $toolCalls : null,
            metadata: $this->rawResponseMetadata($options, $response),
            thinking: $allThinking !== '' ? $allThinking : null,
        );
    }

    public function supportsTools(): bool
    {
        return true;
    }

    /**
     * @param string|array<int, string> $input
     * @param array<string, mixed>      $options
     */
    public function embeddings(string|array $input, array $options = []): EmbeddingResponse
    {
        throw new UnsupportedFeatureException(
            'Anthropic Claude does not support embeddings. Use OpenAI or a dedicated embedding provider.',
            8109610521,
        );
    }

    /**
     * @param list<VisionContent>  $content
     * @param array<string, mixed> $options
     */
    public function analyzeImage(array $content, array $options = []): VisionResponse
    {
        // Convert each VisionContent into Claude's vision-block format.
        $claudeContent = $this->convertVisionContent($content);

        $messages = [
            [
                'role'    => 'user',
                'content' => $claudeContent,
            ],
        ];

        $model = $this->getString($options, 'model', 'claude-sonnet-4-5-20250929');

        $payload = [
            'model'      => $model,
            'messages'   => $messages,
            'max_tokens' => $this->getInt($options, 'max_tokens', 4096),
        ];

        $systemPrompt = $this->getNullableString($options, 'system_prompt');
        if ($systemPrompt !== null) {
            $payload['system'] = $systemPrompt;
        }

        $response = $this->sendRequest('messages', $payload, timeout: $this->resolveRequestTimeout($options));

        $description   = '';
        $contentBlocks = $this->getList($response, 'content');
        foreach ($contentBlocks as $block) {
            $blockArray = $this->asArray($block);
            if ($this->getString($blockArray, 'type') === 'text') {
                $description .= $this->getString($blockArray, 'text');
            }
        }

        $usage = $this->getArray($response, 'usage');

        return new VisionResponse(
            description: $description,
            model: $this->getString($response, 'model', $model),
            usage: $this->createReportedUsageStatistics(
                promptTokens: $this->getTokenCount($usage, 'input_tokens'),
                completionTokens: $this->getTokenCount($usage, 'output_tokens'),
            ),
            provider: $this->getIdentifier(),
        );
    }

    /**
     * Convert VisionContent items into Claude's vision-block format.
     *
     * @param list<VisionContent> $content
     *
     * @return array<int, array<string, mixed>>
     */
    private function convertVisionContent(array $content): array
    {
        $claudeContent = [];

        foreach ($content as $item) {
            if ($item->isText()) {
                $claudeContent[] = [
                    'type' => 'text',
                    'text' => $item->text ?? '',
                ];
                continue;
            }

            if (!$item->isImage()) {
                continue;
            }

            $imageUrl = $item->imageUrl ?? '';
            // Handle base64 data URLs.
            // analyzeImage() is image-only — skip data URIs whose MIME type
            // isn't `image/*` rather than forwarding malformed Claude requests
            // (e.g. `data:application/pdf;base64,...`). Non-image documents
            // belong on the document path, not vision.
            if (str_starts_with($imageUrl, 'data:')) {
                if (
                    preg_match('/^data:([^;]+);base64,(.+)$/', $imageUrl, $matches) === 1
                    && str_starts_with($matches[1], 'image/')
                ) {
                    $claudeContent[] = [
                        'type'   => 'image',
                        'source' => [
                            'type'       => 'base64',
                            'media_type' => $matches[1],
                            'data'       => $matches[2],
                        ],
                    ];
                }
            } else {
                // For URLs, Claude accepts either url or base64 source.
                $claudeContent[] = [
                    'type'   => 'image',
                    'source' => [
                        'type' => 'url',
                        'url'  => $imageUrl,
                    ],
                ];
            }
        }

        return $claudeContent;
    }

    public function supportsVision(): bool
    {
        return true;
    }

    /**
     * @return array<string>
     */
    public function getSupportedImageFormats(): array
    {
        return ['png', 'jpeg', 'jpg', 'gif', 'webp'];
    }

    public function getMaxImageSize(): int
    {
        return 20 * 1024 * 1024; // 20 MB
    }

    public function supportsDocuments(): bool
    {
        return true;
    }

    /**
     * @return array<string>
     */
    public function getSupportedDocumentFormats(): array
    {
        return ['pdf'];
    }

    /**
     * @param list<ChatMessage|array<string, mixed>> $messages
     * @param array<string, mixed>                   $options
     *
     * @return Generator<int, string, mixed, void>
     */
    public function streamChatCompletion(array $messages, array $options = []): Generator
    {
        // Mirror the non-streaming path (sendRequest validates): fail fast with a
        // typed ProviderConfigurationException instead of a cryptic stream error.
        $this->validateConfiguration();

        $messages = array_map(
            static fn (ChatMessage|array $m): array => $m instanceof ChatMessage ? $m->toArray() : $m,
            $messages,
        );

        $converted = $this->convertMessagesForClaude($messages);

        $model = $this->getString($options, 'model', $this->getDefaultModel());

        $payload = [
            'model'      => $model,
            'messages'   => $converted['messages'],
            'max_tokens' => $this->getInt($options, 'max_tokens', 4096),
            'stream'     => true,
        ];

        if ($converted['systemMessage'] !== null) {
            $payload['system'] = $converted['systemMessage'];
        }

        $payload = array_merge($payload, $this->buildSamplingParams($options, $model));

        $url = rtrim($this->baseUrl, '/') . '/messages';

        $request = $this->requestFactory->createRequest('POST', $url)
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('anthropic-version', self::API_VERSION)
            ->withHeader('Accept', 'text/event-stream');

        // Streaming bypasses sendRequest(), so operator-configured custom
        // headers must be applied here.
        $request = $this->applyCustomHeaders($request);

        $body    = $this->streamFactory->createStream(json_encode($payload, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
        $request = $request->withBody($body);

        $response = $this->sendStreamingRequest($request, $options, 'messages', $payload);
        $this->assertStreamingResponseOk($response, 'messages');
        $stream = $response->getBody();

        $buffer = '';
        while (!$stream->eof()) {
            $chunk = $stream->read(1024);
            $buffer .= $chunk;

            while (($pos = strpos($buffer, "\n")) !== false) {
                $line   = substr($buffer, 0, $pos);
                $buffer = substr($buffer, $pos + 1);

                $event = $this->parseStreamEvent($line);
                if ($event === null) {
                    continue;
                }

                if ($event['stop']) {
                    return;
                }

                yield $event['text'];
            }

            $this->guardStreamLineBuffer($buffer);
        }
    }

    /**
     * Parse a single SSE line from the Claude streaming response.
     *
     * @return array{stop: bool, text: string}|null null when the line carries no
     *                                              actionable delta and is skipped
     */
    private function parseStreamEvent(string $line): ?array
    {
        if (!str_starts_with($line, 'data: ')) {
            return null;
        }

        $data = substr($line, 6);

        try {
            $decoded = json_decode($data, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            // Skip malformed JSON
            return null;
        }

        if (!is_array($decoded)) {
            return null;
        }

        $json = $this->asArray($decoded);
        $type = $this->getString($json, 'type');

        if ($type === 'content_block_delta') {
            $delta = $this->getArray($json, 'delta');
            if ($this->getString($delta, 'type') === 'text_delta') {
                return ['stop' => false, 'text' => $this->getString($delta, 'text')];
            }

            return null;
        }

        if ($type === 'message_stop') {
            return ['stop' => true, 'text' => ''];
        }

        return null;
    }

    public function supportsStreaming(): bool
    {
        return true;
    }

    /**
     * Convert messages from OpenAI format to Claude's native format.
     *
     * Handles system message extraction, tool result messages (role='tool'),
     * assistant messages with tool_calls, and multimodal content arrays.
     *
     * Receives the already-flattened OpenAI-style array shapes produced by
     * `ChatMessage::toArray()` at the public entry points.
     *
     * @param array<int, array<string, mixed>> $messages
     *
     * @return array{systemMessage: ?string, messages: array<int, array<string, mixed>>}
     */
    private function convertMessagesForClaude(array $messages): array
    {
        $systemMessage    = null;
        $filteredMessages = [];
        /** @var array<int, array<string, mixed>> $pendingToolResults */
        $pendingToolResults = [];

        foreach ($messages as $message) {
            $msgArray = $this->asArray($message);
            $role     = $this->getString($msgArray, 'role');
            $content  = $msgArray['content'] ?? '';

            // System messages: extract for top-level field
            if ($role === 'system') {
                $systemMessage = is_string($content) ? $content : null;

                continue;
            }

            // Tool result messages: accumulate into user message with tool_result blocks
            if ($role === 'tool') {
                $pendingToolResults[] = [
                    'type'        => 'tool_result',
                    'tool_use_id' => $this->getString($msgArray, 'tool_call_id'),
                    'content'     => $this->getString($msgArray, 'content'),
                ];

                continue;
            }

            // Flush pending tool results before any non-tool message
            if ($pendingToolResults !== []) {
                $filteredMessages[] = ['role' => 'user', 'content' => $pendingToolResults];
                $pendingToolResults = [];
            }

            // Assistant tool_calls, multimodal content arrays, and plain text
            // messages are all dispatched to a single conversion helper.
            $filteredMessages[] = $this->convertConversationMessage($role, $content, $msgArray);
        }

        // Flush remaining tool results
        if ($pendingToolResults !== []) {
            $filteredMessages[] = ['role' => 'user', 'content' => $pendingToolResults];
        }

        return ['systemMessage' => $systemMessage, 'messages' => $filteredMessages];
    }

    /**
     * Convert a single non-system, non-tool conversation message to Claude's format.
     *
     * Handles assistant messages with tool_calls, multimodal content arrays, and
     * plain text messages (pass-through).
     *
     * @param array<string, mixed> $msgArray
     *
     * @return array<string, mixed>
     */
    private function convertConversationMessage(string $role, mixed $content, array $msgArray): array
    {
        // Assistant with tool_calls: convert to tool_use content blocks
        if ($role === 'assistant' && isset($msgArray['tool_calls']) && is_array($msgArray['tool_calls'])) {
            return [
                'role'    => 'assistant',
                'content' => $this->buildAssistantContentBlocks($msgArray['tool_calls'], $content),
            ];
        }

        // Multimodal content array: convert to Claude format
        if (is_array($content)) {
            return ['role' => $role, 'content' => $this->convertMultimodalContent(array_values($content))];
        }

        // Plain text message: pass through
        return $msgArray;
    }

    /**
     * Build Claude assistant content blocks (optional text + tool_use blocks).
     *
     * @param array<array-key, mixed> $toolCalls
     *
     * @return array<int, array<string, mixed>>
     */
    private function buildAssistantContentBlocks(array $toolCalls, mixed $content): array
    {
        $contentBlocks = [];
        $textContent   = is_string($content) ? $content : '';
        if ($textContent !== '') {
            $contentBlocks[] = ['type' => 'text', 'text' => $textContent];
        }

        foreach ($toolCalls as $call) {
            $callArray = $this->asArray($call);
            $function  = $this->getArray($callArray, 'function');
            $arguments = $function['arguments'] ?? [];
            if (is_string($arguments)) {
                $arguments = json_decode($arguments, true) ?? [];
            }

            if (!is_array($arguments)) {
                $arguments = [];
            }

            $contentBlocks[] = [
                'type'  => 'tool_use',
                'id'    => $this->getString($callArray, 'id'),
                'name'  => $this->getString($function, 'name'),
                'input' => $arguments !== [] ? $arguments : new stdClass(),
            ];
        }

        return $contentBlocks;
    }

    /**
     * Convert OpenAI-style multimodal content blocks to Claude's native format.
     *
     * Handles text, image_url (OpenAI format -> Claude image source), and
     * document blocks (Claude native pass-through).
     *
     * @param array<int, mixed> $content
     *
     * @return array<int, array<string, mixed>>
     */
    private function convertMultimodalContent(array $content): array
    {
        $claudeContent = [];

        foreach ($content as $block) {
            $blockArray = $this->asArray($block);
            $type       = $this->getString($blockArray, 'type');

            if ($type === 'text') {
                $claudeContent[] = ['type' => 'text', 'text' => $this->getString($blockArray, 'text')];
            } elseif ($type === 'image_url') {
                $imageUrl = $this->getArray($blockArray, 'image_url');
                $url      = $this->getString($imageUrl, 'url');

                if (str_starts_with($url, 'data:')) {
                    preg_match('/^data:([^;]+);base64,(.+)$/', $url, $matches);
                    if ($matches !== []) {
                        $claudeContent[] = [
                            'type'   => 'image',
                            'source' => [
                                'type'       => 'base64',
                                'media_type' => $matches[1],
                                'data'       => $matches[2],
                            ],
                        ];
                    }
                } else {
                    $claudeContent[] = [
                        'type'   => 'image',
                        'source' => ['type' => 'url', 'url' => $url],
                    ];
                }
            } elseif ($type === 'document') {
                // Pass through document blocks (Claude native format)
                $claudeContent[] = $blockArray;
            }
        }

        return $claudeContent;
    }

    private function mapStopReason(string $reason): string
    {
        return match ($reason) {
            'end_turn'      => 'stop',
            'max_tokens'    => 'length',
            'stop_sequence' => 'stop',
            'tool_use'      => 'tool_calls',
            default         => $reason,
        };
    }

    /**
     * @return array<string, string>
     */
    private function mapToolChoice(mixed $choice): array
    {
        if (is_string($choice)) {
            return match ($choice) {
                'auto'     => ['type' => 'auto'],
                'none'     => ['type' => 'none'],
                'required' => ['type' => 'any'],
                default    => ['type' => 'tool', 'name' => $choice],
            };
        }

        if (is_array($choice)) {
            /** @var array<string, string> $choice */
            return $choice;
        }

        return ['type' => 'auto'];
    }
}
