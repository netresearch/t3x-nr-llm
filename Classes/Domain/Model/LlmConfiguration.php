<?php

/*
 * Copyright (c) 2025-2026 Netresearch DTT GmbH
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Netresearch\NrLlm\Domain\Model;

use Netresearch\NrLlm\Domain\DTO\FallbackChain;
use Netresearch\NrLlm\Domain\DTO\ModelSelectionCriteria;
use Netresearch\NrLlm\Domain\Enum\ModelSelectionMode;
use Netresearch\NrLlm\Domain\Enum\RuleJudgeMode;
use Netresearch\NrLlm\Domain\Enum\ToolDataClass;
use Netresearch\NrLlm\Service\Option\ChatOptions;
use TYPO3\CMS\Extbase\DomainObject\AbstractEntity;
use TYPO3\CMS\Extbase\Persistence\ObjectStorage;

/**
 * Domain model for LLM configuration presets.
 *
 * Represents a named LLM configuration that administrators can create
 * and manage via backend module. Includes provider settings, model parameters,
 * usage limits, and access control.
 *
 * Uses the three-tier model: Configuration → Model → Provider.
 *
 * @api
 */
class LlmConfiguration extends AbstractEntity
{
    private const DEFAULT_TIMEOUT = 120;

    /** Longest answer-cache window, in seconds (ADR-249). */
    private const ANSWER_CACHE_TTL_MAX = 86400;

    protected string $identifier = '';

    protected string $name = '';

    protected string $description = '';

    /** Reference to database Model entity. */
    protected ?Model $llmModel = null;

    /**
     * Dynamic model selection mode.
     *
     * @deprecated Use ModelSelectionMode enum instead
     */
    public const SELECTION_MODE_FIXED = 'fixed';

    /** @deprecated Use ModelSelectionMode enum instead */
    public const SELECTION_MODE_CRITERIA = 'criteria';

    /** Selection mode: 'fixed' (specific model) or 'criteria' (dynamic). */
    protected string $modelSelectionMode = ModelSelectionMode::FIXED->value;

    /** JSON-encoded criteria for dynamic model selection. */
    protected string $modelSelectionCriteria = '';

    protected string $translator = '';

    protected string $systemPrompt = '';

    /**
     * The sensitivity ceiling an operator declared for {@see $systemPrompt}
     * (ADR-155), as a {@see ToolDataClass} backed value. EMPTY means
     * UNDECLARED and constrains nothing — see
     * {@see self::getSystemPromptDataClassEnum()}.
     */
    protected string $systemPromptDataClass = '';

    protected float $temperature = 0.7;

    protected int $maxTokens = 1000;

    protected float $topP = 1.0;

    protected float $frequencyPenalty = 0.0;

    protected float $presencePenalty = 0.0;

    protected int $timeout = 0;

    /**
     * Seconds a plain chat or completion answer of this configuration may be
     * served again for the same request (ADR-249). 0 = never, the default.
     */
    protected int $answerCacheTtl = 0;

    protected string $options = '';

    /**
     * Comma list of permitted tool groups; empty = all groups allowed.
     * See {@see getAllowedToolGroupsList()} and AllowedToolsResolver.
     */
    protected string $allowedToolGroups = '';

    /**
     * Comma list of tool names this configuration excludes (ADR-261); empty =
     * none. It only narrows: a name here is refused on top of every other
     * gate and grants nothing. See {@see getExcludedToolsList()}.
     */
    protected string $excludedTools = '';

    /**
     * Comma list of enabled OPTIONAL guardrail identifiers (ADR-106); empty =
     * all applicable guardrails run. Mandatory guardrails (secret redaction)
     * always run and are never represented here.
     * See {@see getAllowedGuardrailsList()} and GuardrailPolicyResolver.
     */
    protected string $allowedGuardrails = '';

    /**
     * Comma list of prompt-snippet tags (ADR-031); empty = no snippets.
     * The active snippets carrying any of these tags are composed into the
     * effective system prompt. See {@see getSnippetTagList()} and
     * ConfigurationSnippetResolver.
     */
    protected string $snippetTags = '';

    /**
     * Whether marked snippets also join a caller's own system message
     * (ADR-214 item 8).
     */
    protected bool $snippetsInCallerSystemMessage = false;

    /**
     * Whether a second model checks the output against the rule set (ADR-288):
     * a {@see RuleJudgeMode} value; anything else reads as off.
     */
    protected string $ruleJudgeMode = RuleJudgeMode::OFF->value;

    /**
     * Comma list of prompt-snippet tags whose snippets are the rule set the
     * judge checks against (ADR-288); the same vocabulary as $snippetTags.
     */
    protected string $ruleJudgeTags = '';

    /** Uid of the configuration whose model judges (ADR-288); 0 = none chosen. */
    protected int $ruleJudgeConfiguration = 0;

    protected int $maxRequestsPerDay = 0;

    protected int $maxTokensPerDay = 0;

    protected float $maxCostPerDay = 0.0;

    /**
     * JSON-encoded fallback chain (ordered list of LlmConfiguration identifiers).
     * Populated automatically from the `fallback_chain` column by Extbase.
     */
    protected string $fallbackChain = '';

    /**
     * SHA-256 checksum of the configuration preset this record was imported
     * from ('' = not imported from a preset). Lets nr_llm detect a changed
     * preset declaration in the consuming extension (ADR-056).
     */
    protected string $presetChecksum = '';

    protected bool $isActive = true;

    protected bool $isDefault = false;

    /**
     * Whether releasing a suspended write on a run of this configuration needs
     * somebody other than the person who started it (ADR-172). False keeps the
     * single-operator behaviour, which is what every pre-existing record has.
     */
    protected bool $requireSecondApprover = false;

    /**
     * Whether a run of this configuration may change records only in a draft
     * workspace (ADR-293). False leaves every run as it was, which is what every
     * pre-existing record has.
     */
    protected bool $requireDraftWorkspace = false;

    /**
     * Whether a run of this configuration may write only inside the scope of
     * its assignment, and not at all without one (ADR-295). False leaves every
     * run as it was.
     */
    protected bool $requireAssignmentScope = false;

    /**
     * The deepest level below a scoped page a run may write (ADR-295). 99 is no
     * cap; the value applies only to a run that has a scope.
     */
    protected int $assignmentScopeMaxDepth = 99;

    protected int $tstamp = 0;

    protected int $crdate = 0;

    /**
     * Allowed backend groups (MM relation) — the single source of truth for the
     * per-group access restriction. Its TCA config lives on the `allowed_groups`
     * column, where TYPO3 also maintains the relation count.
     *
     * @var ObjectStorage<BackendUserGroup>|null
     */
    protected ?ObjectStorage $beGroups = null;

    /**
     * Skills attached with the load mode 'always' (MM relation): composed at
     * run start (ADR-214 item 4).
     *
     * @var ObjectStorage<Skill>
     */
    protected ObjectStorage $skills;

    /**
     * Skills attached with the load mode 'on_demand' (the same MM table, told
     * apart by its load_mode column): listed in an agent run's catalogue and
     * loaded by the model (ADR-214 item 4).
     *
     * @var ObjectStorage<Skill>
     */
    protected ObjectStorage $skillsOnDemand;

    public function __construct()
    {
        $this->beGroups       = new ObjectStorage();
        $this->skills         = new ObjectStorage();
        $this->skillsOnDemand = new ObjectStorage();
    }

    // ========================================
    // Getters
    // ========================================

    public function getIdentifier(): string
    {
        return $this->identifier;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function getLlmModel(): ?Model
    {
        return $this->llmModel;
    }

    /**
     * Check if configuration has a model assigned.
     */
    public function hasLlmModel(): bool
    {
        return $this->llmModel instanceof Model;
    }

    public function getModelSelectionMode(): string
    {
        return $this->modelSelectionMode;
    }

    /**
     * Get model selection mode as enum.
     */
    public function getModelSelectionModeEnum(): ?ModelSelectionMode
    {
        return ModelSelectionMode::tryFrom($this->modelSelectionMode);
    }

    /**
     * @deprecated since 0.8.0 — application code should use the typed
     *             `getModelSelectionCriteriaDTO()` (returns a
     *             `ModelSelectionCriteria` value object). The raw-JSON
     *             accessor is retained for Extbase property mapping (the
     *             framework hydrates the entity through this getter /
     *             setter pair) and will not be removed before a major
     *             version bump.
     */
    public function getModelSelectionCriteria(): string
    {
        return $this->modelSelectionCriteria;
    }

    /**
     * Get model selection criteria as array.
     *
     * @return array{capabilities?: string[], adapterTypes?: string[], minContextLength?: int, maxCostInput?: int|float, preferLowestCost?: bool}
     */
    public function getModelSelectionCriteriaArray(): array
    {
        if ($this->modelSelectionCriteria === '') {
            return [];
        }

        $decoded = json_decode($this->modelSelectionCriteria, true);
        if (!is_array($decoded)) {
            return [];
        }

        /** @var array{capabilities?: string[], adapterTypes?: string[], minContextLength?: int, maxCostInput?: int|float, preferLowestCost?: bool} $decoded */
        return $decoded;
    }

    /**
     * Get model selection criteria as DTO.
     */
    public function getModelSelectionCriteriaDTO(): ModelSelectionCriteria
    {
        return ModelSelectionCriteria::fromJson($this->modelSelectionCriteria);
    }

    /**
     * Check if using criteria-based model selection.
     */
    public function usesCriteriaSelection(): bool
    {
        return $this->modelSelectionMode === ModelSelectionMode::CRITERIA->value;
    }

    /**
     * Get provider adapter type identifier from the associated model.
     */
    public function getProviderType(): string
    {
        if ($this->llmModel instanceof Model) {
            $provider = $this->llmModel->getProvider();
            if ($provider instanceof Provider) {
                return $provider->getAdapterType();
            }
        }

        return '';
    }

    /**
     * Get model ID from the associated model.
     */
    public function getModelId(): string
    {
        if ($this->llmModel instanceof Model) {
            return $this->llmModel->getModelId();
        }

        return '';
    }

    public function getTranslator(): string
    {
        return $this->translator;
    }

    public function getSystemPrompt(): string
    {
        return $this->systemPrompt;
    }

    public function getSystemPromptDataClass(): string
    {
        return $this->systemPromptDataClass;
    }

    /**
     * The declared class of this configuration's system prompt, or null when
     * the operator declared none (ADR-155).
     *
     * Null where the prompt itself is EMPTY, too. The class classifies the
     * text, and a configuration with no system prompt sends none — a refusal
     * over a value describing an absent field would name a source the operator
     * cannot find.
     *
     * Deliberately NOT the reading a snippet gets: a selected-but-empty snippet
     * still constrains, because selection is a tag match an operator made on
     * purpose. This field is on the record being sent, so blank means the
     * configuration contributes no text of its own. ADR-155 states the
     * asymmetry and its one-directional cost.
     *
     * Null is otherwise not a guessed default, for the reason
     * {@see PromptSnippet::getDataClassEnum()} gives: guessing low would
     * silently authorise, guessing high would refuse prompts that have shipped
     * for months.
     */
    public function getSystemPromptDataClassEnum(): ?ToolDataClass
    {
        if ($this->systemPrompt === '') {
            return null;
        }

        return ToolDataClass::tryFrom($this->systemPromptDataClass);
    }

    public function getTemperature(): float
    {
        return $this->temperature;
    }

    public function getMaxTokens(): int
    {
        return $this->maxTokens;
    }

    public function getTopP(): float
    {
        return $this->topP;
    }

    public function getFrequencyPenalty(): float
    {
        return $this->frequencyPenalty;
    }

    public function getPresencePenalty(): float
    {
        return $this->presencePenalty;
    }

    public function getTimeout(): int
    {
        return $this->timeout;
    }

    public function getAnswerCacheTtl(): int
    {
        return $this->answerCacheTtl;
    }

    /**
     * Get effective timeout for LLM inference.
     *
     * Returns configuration-specific timeout if set (> 0),
     * otherwise falls back to the model's default timeout.
     */
    public function getEffectiveTimeout(): int
    {
        if ($this->timeout > 0) {
            return $this->timeout;
        }

        if ($this->llmModel instanceof Model) {
            return $this->llmModel->getDefaultTimeout();
        }

        return self::DEFAULT_TIMEOUT;
    }

    /**
     * @deprecated since 0.8.0 — application code should use the typed
     *             `getOptionsArray()` (returns `array<string, mixed>`).
     *             The `options` field carries provider-specific extras
     *             beyond the typed entity columns
     *             (`temperature` / `maxTokens` / `topP` / etc.) — its
     *             shape is open-ended by design and varies per
     *             provider, so REC #6 stops at the array-typed
     *             surface rather than introducing a typed DTO that
     *             would impose false structure. The raw-JSON accessor
     *             is retained for Extbase property mapping (the
     *             framework hydrates the entity through this getter /
     *             setter pair) and will not be removed before a major
     *             version bump.
     */
    public function getOptions(): string
    {
        return $this->options;
    }

    /**
     * Get parsed options array.
     *
     * @return array<string, mixed>
     */
    public function getOptionsArray(): array
    {
        if ($this->options === '') {
            return [];
        }

        $decoded = json_decode($this->options, true);
        if (!is_array($decoded)) {
            return [];
        }

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    public function getMaxRequestsPerDay(): int
    {
        return $this->maxRequestsPerDay;
    }

    public function getMaxTokensPerDay(): int
    {
        return $this->maxTokensPerDay;
    }

    public function getMaxCostPerDay(): float
    {
        return $this->maxCostPerDay;
    }

    public function getPresetChecksum(): string
    {
        return $this->presetChecksum;
    }

    public function getIsActive(): bool
    {
        return $this->isActive;
    }

    public function isActive(): bool
    {
        return $this->getIsActive();
    }

    public function getIsDefault(): bool
    {
        return $this->isDefault;
    }

    public function isDefault(): bool
    {
        return $this->getIsDefault();
    }

    public function getRequireSecondApprover(): bool
    {
        return $this->requireSecondApprover;
    }

    public function requiresSecondApprover(): bool
    {
        return $this->getRequireSecondApprover();
    }

    public function setRequireSecondApprover(bool $requireSecondApprover): void
    {
        $this->requireSecondApprover = $requireSecondApprover;
    }

    public function getRequireDraftWorkspace(): bool
    {
        return $this->requireDraftWorkspace;
    }

    public function requiresDraftWorkspace(): bool
    {
        return $this->getRequireDraftWorkspace();
    }

    public function setRequireDraftWorkspace(bool $requireDraftWorkspace): void
    {
        $this->requireDraftWorkspace = $requireDraftWorkspace;
    }

    public function getRequireAssignmentScope(): bool
    {
        return $this->requireAssignmentScope;
    }

    public function setRequireAssignmentScope(bool $requireAssignmentScope): void
    {
        $this->requireAssignmentScope = $requireAssignmentScope;
    }

    public function getAssignmentScopeMaxDepth(): int
    {
        return $this->assignmentScopeMaxDepth;
    }

    /**
     * Clamped to 0..99: the depth a scope can express.
     */
    public function setAssignmentScopeMaxDepth(int $assignmentScopeMaxDepth): void
    {
        $this->assignmentScopeMaxDepth = max(0, min(99, $assignmentScopeMaxDepth));
    }

    /**
     * Number of backend groups this configuration is restricted to (0 = no
     * restriction). Derived from the beGroups MM relation, the single source of
     * truth; TYPO3 also stores this count in the `allowed_groups` column but
     * Extbase surfaces the relation, not that scalar.
     */
    public function getAllowedGroups(): int
    {
        return $this->getBeGroups()->count();
    }

    /**
     * @return ObjectStorage<BackendUserGroup>
     */
    public function getBeGroups(): ObjectStorage
    {
        // Extbase can reconstitute a relation-less entity without the constructor's
        // ObjectStorage init, leaving this property unset/null.
        if (!$this->beGroups instanceof ObjectStorage) { // @phpstan-ignore isset.initializedProperty (Extbase reconstitution skips the constructor)
            $this->beGroups = new ObjectStorage();
        }

        return $this->beGroups;
    }

    /**
     * @return ObjectStorage<Skill>
     */
    public function getSkills(): ObjectStorage
    {
        // Extbase can reconstitute a relation-less entity without the constructor's
        // ObjectStorage init, leaving this typed property unset.
        if (!isset($this->skills)) { // @phpstan-ignore isset.initializedProperty (Extbase reconstitution skips the constructor)
            $this->skills = new ObjectStorage();
        }

        return $this->skills;
    }

    /**
     * The skills attached with the load mode 'on_demand' (ADR-214 item 4).
     *
     * @return ObjectStorage<Skill>
     */
    public function getSkillsOnDemand(): ObjectStorage
    {
        if (!isset($this->skillsOnDemand)) { // @phpstan-ignore isset.initializedProperty (Extbase reconstitution skips the constructor)
            $this->skillsOnDemand = new ObjectStorage();
        }

        return $this->skillsOnDemand;
    }

    /**
     * Every attached skill, in both load modes: 'always' first, then
     * 'on_demand' (ADR-214 item 5 — attachment grants tools whatever the
     * mode). A skill attached in both modes appears twice; consumers dedupe.
     *
     * @return list<Skill>
     */
    public function getAttachedSkills(): array
    {
        $skills = [];
        foreach ([$this->getSkills(), $this->getSkillsOnDemand()] as $storage) {
            foreach ($storage as $skill) {
                $skills[] = $skill;
            }
        }

        return $skills;
    }

    public function getTstamp(): int
    {
        return $this->tstamp;
    }

    public function getCrdate(): int
    {
        return $this->crdate;
    }

    /**
     * Get the raw JSON fallback chain (as stored in the database).
     *
     * Extbase reads this getter during property mapping.
     *
     * @deprecated since 0.8.0 — application code should use the typed
     *             `getFallbackChainDTO()` (returns a `FallbackChain`
     *             value object). The raw-JSON accessor is retained for
     *             Extbase property mapping (the framework hydrates the
     *             entity through this getter / setter pair) and will
     *             not be removed before a major version bump.
     */
    public function getFallbackChain(): string
    {
        return $this->fallbackChain;
    }

    /**
     * Get fallback chain as typed DTO.
     *
     * Returns an empty chain when nothing is configured, so callers never
     * have to null-check before calling isEmpty() / configurationIdentifiers.
     */
    public function getFallbackChainDTO(): FallbackChain
    {
        return FallbackChain::fromJson($this->fallbackChain);
    }

    public function hasFallbackChain(): bool
    {
        return !$this->getFallbackChainDTO()->isEmpty();
    }

    // ========================================
    // Setters
    // ========================================

    public function setIdentifier(string $identifier): void
    {
        $this->identifier = $identifier;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function setDescription(string $description): void
    {
        $this->description = $description;
    }

    public function setLlmModel(?Model $llmModel): void
    {
        $this->llmModel = $llmModel;
    }

    public function setModelSelectionMode(string $modelSelectionMode): void
    {
        if (!ModelSelectionMode::isValid($modelSelectionMode)) {
            $modelSelectionMode = ModelSelectionMode::FIXED->value;
        }

        $this->modelSelectionMode = $modelSelectionMode;

        // A criteria-mode configuration selects its model per call and keeps
        // no relation of its own (ADR-333).
        if ($modelSelectionMode === ModelSelectionMode::CRITERIA->value) {
            $this->llmModel = null;
        }
    }

    /**
     * @deprecated since 0.8.0 — application code should use the typed
     *             `setModelSelectionCriteriaDTO()` so the persisted JSON
     *             is produced by the DTO's own serialiser rather than
     *             passed in as an arbitrary string. The raw-JSON setter
     *             is retained for Extbase property mapping and will not
     *             be removed before a major version bump.
     */
    public function setModelSelectionCriteria(string $modelSelectionCriteria): void
    {
        $this->modelSelectionCriteria = $modelSelectionCriteria;
    }

    /**
     * Set model selection criteria from array.
     *
     * @param array{capabilities?: string[], adapterTypes?: string[], minContextLength?: int, maxCostInput?: int|float, preferLowestCost?: bool} $criteria
     */
    public function setModelSelectionCriteriaArray(array $criteria): void
    {
        $this->modelSelectionCriteria = json_encode($criteria, JSON_THROW_ON_ERROR);
    }

    /**
     * Set model selection criteria from DTO.
     */
    public function setModelSelectionCriteriaDTO(ModelSelectionCriteria $criteria): void
    {
        $this->modelSelectionCriteria = $criteria->toJson();
    }

    public function setTranslator(string $translator): void
    {
        $this->translator = $translator;
    }

    public function setSystemPrompt(string $systemPrompt): void
    {
        $this->systemPrompt = $systemPrompt;
    }

    public function setSystemPromptDataClass(string $systemPromptDataClass): void
    {
        $this->systemPromptDataClass = $systemPromptDataClass;
    }

    public function setTemperature(float $temperature): void
    {
        // Rounded to the decimal(3,2) column scale so every DBMS stores
        // and returns the identical value (#336).
        $this->temperature = round(max(0.0, min(2.0, $temperature)), 2);
    }

    /**
     * 0 = no explicit limit — the resolved model's max_output_tokens
     * (or the provider default) applies (#390).
     */
    public function setMaxTokens(int $maxTokens): void
    {
        $this->maxTokens = max(0, $maxTokens);
    }

    public function setTopP(float $topP): void
    {
        $this->topP = round(max(0.0, min(1.0, $topP)), 2);
    }

    public function setFrequencyPenalty(float $frequencyPenalty): void
    {
        $this->frequencyPenalty = round(max(-2.0, min(2.0, $frequencyPenalty)), 2);
    }

    public function setPresencePenalty(float $presencePenalty): void
    {
        $this->presencePenalty = round(max(-2.0, min(2.0, $presencePenalty)), 2);
    }

    public function setTimeout(int $timeout): void
    {
        $this->timeout = max(0, $timeout);
    }

    /**
     * Clamped to 0..86400: a day is the longest window ADR-249 measured.
     */
    public function setAnswerCacheTtl(int $answerCacheTtl): void
    {
        $this->answerCacheTtl = max(0, min(self::ANSWER_CACHE_TTL_MAX, $answerCacheTtl));
    }

    /**
     * @deprecated since 0.8.0 — application code should use the typed
     *             `setOptionsArray(array<string, mixed>)` so the
     *             persisted JSON is produced by `json_encode()` rather
     *             than passed in as an arbitrary string. The raw-JSON
     *             setter is retained for Extbase property mapping and
     *             will not be removed before a major version bump.
     */
    public function setOptions(string $options): void
    {
        $this->options = $options;
    }

    /**
     * Set options from array.
     *
     * @param array<string, mixed> $options
     */
    public function setOptionsArray(array $options): void
    {
        $this->options = json_encode($options, JSON_THROW_ON_ERROR);
    }

    public function setMaxRequestsPerDay(int $maxRequestsPerDay): void
    {
        $this->maxRequestsPerDay = max(0, $maxRequestsPerDay);
    }

    public function setMaxTokensPerDay(int $maxTokensPerDay): void
    {
        $this->maxTokensPerDay = max(0, $maxTokensPerDay);
    }

    public function setMaxCostPerDay(float $maxCostPerDay): void
    {
        $this->maxCostPerDay = round(max(0.0, $maxCostPerDay), 2);
    }

    public function setPresetChecksum(string $presetChecksum): void
    {
        $this->presetChecksum = $presetChecksum;
    }

    public function setIsActive(bool $isActive): void
    {
        $this->isActive = $isActive;
    }

    public function setIsDefault(bool $isDefault): void
    {
        $this->isDefault = $isDefault;
    }

    /**
     * Set fallback chain from raw JSON (used by Extbase when hydrating from DB).
     *
     * @deprecated since 0.8.0 — application code should use the typed
     *             `setFallbackChainDTO()` so the persisted JSON is
     *             produced by the DTO's own serialiser rather than
     *             passed in as an arbitrary string. Identifier
     *             normalisation (deduplication, trim, lowercase)
     *             depends on how the `FallbackChain` DTO was
     *             constructed — the public constructor trusts its
     *             input verbatim; the factories `FallbackChain::fromJson()` /
     *             `fromArray()` and the mutators `withLink()` /
     *             `without()` apply normalisation. The raw-JSON setter
     *             is retained for Extbase property mapping and will not
     *             be removed before a major version bump.
     */
    public function setFallbackChain(string $fallbackChain): void
    {
        $this->fallbackChain = $fallbackChain;
    }

    /**
     * Set fallback chain from typed DTO.
     */
    public function setFallbackChainDTO(FallbackChain $fallbackChain): void
    {
        $this->fallbackChain = $fallbackChain->isEmpty() ? '' : $fallbackChain->toJson();
    }

    /**
     * @param ObjectStorage<BackendUserGroup>|null $beGroups
     */
    public function setBeGroups(?ObjectStorage $beGroups): void
    {
        $this->beGroups = $beGroups;
    }

    /**
     * @param ObjectStorage<Skill> $skills
     */
    public function setSkills(ObjectStorage $skills): void
    {
        $this->skills = $skills;
    }

    public function addSkill(Skill $skill): void
    {
        // Route through the lazy-initializing getter: Extbase reconstitution
        // skips the constructor, leaving $skills unset on relation-less entities.
        $this->getSkills()->attach($skill);
    }

    public function removeSkill(Skill $skill): void
    {
        $this->getSkills()->detach($skill);
    }

    /**
     * @param ObjectStorage<Skill> $skills
     */
    public function setSkillsOnDemand(ObjectStorage $skills): void
    {
        $this->skillsOnDemand = $skills;
    }

    public function addSkillOnDemand(Skill $skill): void
    {
        $this->getSkillsOnDemand()->attach($skill);
    }

    public function removeSkillOnDemand(Skill $skill): void
    {
        $this->getSkillsOnDemand()->detach($skill);
    }

    // ========================================
    // Helper Methods
    // ========================================

    /**
     * Check if this configuration has usage limits enabled.
     */
    public function hasUsageLimits(): bool
    {
        return $this->maxRequestsPerDay > 0
            || $this->maxTokensPerDay > 0
            || $this->maxCostPerDay > 0;
    }

    /**
     * Check if configuration has access restrictions.
     */
    public function hasAccessRestrictions(): bool
    {
        return $this->getBeGroups()->count() > 0;
    }

    /**
     * Convert configuration to ChatOptions object.
     */
    public function toChatOptions(): ChatOptions
    {
        $providerType = $this->getProviderType();
        $modelId      = $this->getModelId();

        return new ChatOptions(
            temperature: $this->temperature,
            // 0 = unset — ChatOptions::validate() rejects non-positive
            // max_tokens, so the unset state maps to null (#390).
            maxTokens: $this->maxTokens > 0 ? $this->maxTokens : null,
            topP: $this->topP,
            frequencyPenalty: $this->frequencyPenalty,
            presencePenalty: $this->presencePenalty,
            systemPrompt: $this->systemPrompt !== '' ? $this->systemPrompt : null,
            provider: $providerType !== '' ? $providerType : null,
            model: $modelId !== '' ? $modelId : null,
        );
    }

    /**
     * Convert configuration to options array.
     *
     * @return array<string, mixed>
     */
    public function toOptionsArray(): array
    {
        $options = [
            'temperature'       => $this->temperature,
            'top_p'             => $this->topP,
            'frequency_penalty' => $this->frequencyPenalty,
            'presence_penalty'  => $this->presencePenalty,
        ];

        // 0 = unset — omit the key so the resolved model's
        // max_output_tokens (or the provider default) applies (#390).
        if ($this->maxTokens > 0) {
            $options['max_tokens'] = $this->maxTokens;
        }

        if ($this->systemPrompt !== '') {
            $options['system_prompt'] = $this->systemPrompt;
        }

        $providerType = $this->getProviderType();
        if ($providerType !== '') {
            $options['provider'] = $providerType;
        }

        $modelId = $this->getModelId();
        if ($modelId !== '') {
            $options['model'] = $modelId;
        }

        if ($this->translator !== '') {
            $options['translator'] = $this->translator;
        }

        // Always include effective timeout
        $options['timeout'] = $this->getEffectiveTimeout();

        // Merge additional options
        $additionalOptions = $this->getOptionsArray();
        if ($additionalOptions !== []) {
            return array_merge($options, $additionalOptions);
        }

        return $options;
    }

    /**
     * Get the Provider entity from the associated model.
     */
    public function getProvider(): ?Provider
    {
        return $this->llmModel?->getProvider();
    }

    public function getAllowedToolGroups(): string
    {
        return $this->allowedToolGroups;
    }

    public function setAllowedToolGroups(string $allowedToolGroups): void
    {
        $this->allowedToolGroups = $allowedToolGroups;
    }

    /**
     * The permitted tool groups as a trimmed list; empty list = no
     * group-based restriction (all groups allowed).
     *
     * @return list<string>
     */
    public function getAllowedToolGroupsList(): array
    {
        if (trim($this->allowedToolGroups) === '') {
            return [];
        }

        $list = [];
        foreach (explode(',', $this->allowedToolGroups) as $group) {
            $group = trim($group);
            if ($group !== '') {
                $list[] = $group;
            }
        }

        return $list;
    }

    public function getExcludedTools(): string
    {
        return $this->excludedTools;
    }

    public function setExcludedTools(string $excludedTools): void
    {
        $this->excludedTools = $excludedTools;
    }

    /**
     * The excluded tool names as a trimmed, de-duplicated list; empty list =
     * nothing excluded. A name no tool carries excludes nothing, and a tool
     * registered later is excluded only once it is named here.
     *
     * @return list<string>
     */
    public function getExcludedToolsList(): array
    {
        $list = [];
        foreach (explode(',', $this->excludedTools) as $name) {
            $name = trim($name);
            if ($name !== '' && !in_array($name, $list, true)) {
                $list[] = $name;
            }
        }

        return $list;
    }

    public function getAllowedGuardrails(): string
    {
        return $this->allowedGuardrails;
    }

    public function setAllowedGuardrails(string $allowedGuardrails): void
    {
        $this->allowedGuardrails = $allowedGuardrails;
    }

    /**
     * The enabled OPTIONAL guardrail identifiers as a trimmed list; empty list =
     * no restriction (all applicable guardrails run). Mandatory guardrails run
     * regardless and are never represented here.
     *
     * A non-empty selection is an allow-list over OPTIONAL guardrails only: any
     * optional guardrail not named — including when every token is an unknown id
     * (e.g. a stale '0') — is not run; mandatory guardrails always run. This is
     * the same restrictive semantics as {@see getAllowedToolGroupsList()}.
     *
     * @return list<string>
     */
    public function getAllowedGuardrailsList(): array
    {
        if (trim($this->allowedGuardrails) === '') {
            return [];
        }

        $list = [];
        foreach (explode(',', $this->allowedGuardrails) as $id) {
            $id = trim($id);
            if ($id !== '') {
                $list[] = $id;
            }
        }

        return $list;
    }

    public function getSnippetTags(): string
    {
        return $this->snippetTags;
    }

    public function setSnippetTags(string $snippetTags): void
    {
        $this->snippetTags = $snippetTags;
    }

    public function isSnippetsInCallerSystemMessage(): bool
    {
        return $this->snippetsInCallerSystemMessage;
    }

    public function setSnippetsInCallerSystemMessage(bool $snippetsInCallerSystemMessage): void
    {
        $this->snippetsInCallerSystemMessage = $snippetsInCallerSystemMessage;
    }

    public function getRuleJudgeMode(): string
    {
        return $this->ruleJudgeMode;
    }

    public function setRuleJudgeMode(string $ruleJudgeMode): void
    {
        $this->ruleJudgeMode = $ruleJudgeMode;
    }

    /**
     * The mode as an enum; a value nobody can have meant reads as off.
     */
    public function getRuleJudgeModeEnum(): RuleJudgeMode
    {
        return RuleJudgeMode::fromStored($this->ruleJudgeMode);
    }

    public function getRuleJudgeTags(): string
    {
        return $this->ruleJudgeTags;
    }

    public function setRuleJudgeTags(string $ruleJudgeTags): void
    {
        $this->ruleJudgeTags = $ruleJudgeTags;
    }

    /**
     * The tags of the rule set, normalized like {@see self::getSnippetTagList()}.
     *
     * @return list<string>
     */
    public function getRuleJudgeTagList(): array
    {
        return $this->tagList($this->ruleJudgeTags);
    }

    public function getRuleJudgeConfiguration(): int
    {
        return $this->ruleJudgeConfiguration;
    }

    public function setRuleJudgeConfiguration(int $ruleJudgeConfiguration): void
    {
        $this->ruleJudgeConfiguration = max(0, $ruleJudgeConfiguration);
    }

    /**
     * The selected prompt-snippet tags, normalized the same way
     * {@see PromptSnippet::getTagList()} normalizes a snippet's own tags:
     * trimmed, lowercased, empty entries dropped, duplicates removed. Empty
     * list = no snippets are composed into the system prompt.
     *
     * Normalizing here (rather than in the resolver) keeps the tag comparison
     * case-insensitive on both sides, which is what ADR-031 promises.
     *
     * @return list<string>
     */
    public function getSnippetTagList(): array
    {
        return $this->tagList($this->snippetTags);
    }

    /**
     * @return list<string>
     */
    private function tagList(string $tags): array
    {
        $list = [];
        foreach (explode(',', $tags) as $tag) {
            $tag = strtolower(trim($tag));
            if ($tag !== '' && !in_array($tag, $list, true)) {
                $list[] = $tag;
            }
        }

        return $list;
    }
}
