<!-- SPDX-License-Identifier: GPL-2.0-or-later -->
<!-- SPDX-FileCopyrightText: Netresearch DTT GmbH -->
<!-- Managed by agent: keep sections and order; edit content, not structure. Last updated: 2026-08-19 -->

# AGENTS.md — Classes

<!-- AGENTS-GENERATED:START overview -->
## Overview
PHP 8.2+ source code with strict typing, PSR-12, PHPStan level 10. Three-tier domain: Providers -> Models -> Configurations.
<!-- AGENTS-GENERATED:END overview -->

<!-- AGENTS-GENERATED:START setup -->
## Setup
```bash
./Build/Scripts/runTests.sh -s phpstan      # Static analysis (level 10)
./Build/Scripts/runTests.sh -s cgl -n       # PHP-CS-Fixer dry-run
./Build/Scripts/runTests.sh -s cgl          # Apply fixes
./Build/Scripts/runTests.sh -s rector -n    # Rector dry-run
```
<!-- AGENTS-GENERATED:END setup -->

<!-- AGENTS-GENERATED:START tests -->
## Build/Tests
```bash
./Build/Scripts/runTests.sh -s unit         # Unit tests for Classes/
./Build/Scripts/runTests.sh -s functional   # Functional tests (DB)
```
Full test matrix in root `AGENTS.md` Commands section.
<!-- AGENTS-GENERATED:END tests -->

<!-- AGENTS-GENERATED:START filemap -->
## Key Files

| Directory | Purpose |
|-----------|---------|
| `Attribute/` | `#[AsLlmProvider]` and `#[AsTranslator]` auto-registration attributes |
| `Command/` | CLI commands (purge/reap/eval/agent-run maintenance, `SetProviderApiKeyCommand`) |
| `Controller/Backend/` | Backend module controllers, request DTOs, Response objects |
| `DependencyInjection/` | ProviderCompilerPass, TranslatorCompilerPass |
| `Domain/DTO/` | BudgetCheckResult, CapabilitySet, FallbackChain, ModelSelectionCriteria, ProviderOptions |
| `Domain/Enum/` | Backed enums for capabilities, task shape, agent-run state, tool data class / effect / egress, trust zone, governance |
| `Domain/Model/` | Extbase entities (Provider, Model, LlmConfiguration, Task, UserBudget, Skill, SkillSource, PromptSnippet, Glossary, TermList, BackendUserGroup) and the response/result types |
| `Domain/Repository/` | Glossary, LlmConfiguration, Model, PromptSnippet, Provider, Skill, SkillSource, Task, TermList, UserBudget |
| `Domain/ValueObject/` | Immutable payloads across the runtime — `ChatMessage` is the central one (constructed via `::system()` / `::user()` / `::toolResult()`) |
| `Exception/` | Core domain exceptions (access, configuration, budget, guardrail, context) — all implement `NrLlmExceptionInterface` |
| `Form/` | ModelIdElement (TCA element), ModelConstraintsWizard (field wizard), and the GuardrailItems / SiteItems / SnippetTagItems / ToolGroupItems item providers |
| `Provider/` | Chat adapters (OpenAI, Claude, Gemini, Groq, Mistral, Ollama, OpenRouter, …) and the decision adapters TypeSafe and the local decision sidecar on `AbstractDecisionProvider` (ADR-211) |
| `Provider/Contract/` | ProviderInterface, Streaming/Tool/Vision/Document/DecisionCapableInterface |
| `Provider/Exception/` | Typed provider exceptions (authentication, configuration, connection, rate limit, response, unsupported feature, circuit open, fallback exhausted) |
| `Service/` | LlmServiceManager, CacheManager, ModelSelectionService, WizardGeneratorService, BudgetService |
| `Provider/Middleware/` | Middleware pipeline (Fallback, Budget, Usage, Cache) — see ADR-026 |
| `Service/Feature/` | CompletionService, ConversationService, EmbeddingService, ToolCallingService, TranslationService, VisionService — each with its interface |
| `Service/Decision/` | DecisionService: typed decisions by a consumer-declared profile (DI tag `nr_llm.decision_profile`) on a configuration's model — natively through `LlmServiceManager::decideForConfiguration()` for a model that declares `decision`, through structured output (`StructuredDecisionAsker`) for a chat model — ADR-211 |
| `Service/Editorial/` | ExternalTextCheck: checks a text used outside TYPO3 against a configuration's term lists and rule-set judge, without the pipeline's word limits, and reports it bound to the text's digest (ADR-300) |
| `Service/Glossary/` | GlossaryResolver: the site glossary for a language pair, read by TranslationService (ADR-208) |
| `Service/Guardrail/` | Output and input guardrails, the policy resolver (ADR-106); `Term/` is the term list guardrail (ADR-238) |
| `Service/Option/` | ChatOptions, DecisionOptions, EmbeddingOptions, ToolOptions, TranslationOptions, VisionOptions on `AbstractOptions`, plus the budget-aware trait and interface |
| `Service/SetupWizard/` | ProviderDetector, ModelDiscovery (facade), ConfigurationGenerator + DTOs; `Discovery/` holds one model discoverer per provider |
| `Specialized/` | Image (DALL-E, FAL), Speech (Whisper, TTS), Translation (DeepL, LLM, DeepL glossary sync) |
| `Hook/` | ProviderEndpointNormalizationHook |
| `Testing/` | Fake service doubles (`FakeCompletionService`, …) for consumers' tests |
| `Updates/` | Upgrade wizards |
| `Utility/` | SafeCastTrait, ErrorMessageSanitizerTrait |
| `Widgets/DataProvider/` | Backend dashboard widgets (MonthlyCost, RequestsByProvider) |
<!-- AGENTS-GENERATED:END filemap -->

<!-- AGENTS-GENERATED:START code-style -->
## Code Style
- `declare(strict_types=1);` required in ALL files
- All properties MUST be typed, all methods MUST have return types
- PSR-12 via PHP-CS-Fixer
- DTOs: `final readonly class` with typed constructor properties
- Domain models: extend `AbstractEntity` for Extbase persistence
<!-- AGENTS-GENERATED:END code-style -->

<!-- AGENTS-GENERATED:START architecture -->
## Architecture Rules (PHPat enforced)
1. Backend controllers must NOT depend on concrete provider adapters; Extbase repository dependencies are permitted
2. Domain\Model must NOT depend on Domain\Repository
3. Domain\Model must NOT depend on Controller
4. DTOs must be readonly with typed properties only
5. Domain models excluded from mutation testing

See `Tests/Architecture/` for enforcement tests.
<!-- AGENTS-GENERATED:END architecture -->

<!-- AGENTS-GENERATED:START patterns -->
## Patterns

### New Provider
1. Create in `Provider/` extending `AbstractProvider`
2. Implement capability interfaces from `Provider/Contract/` and add the `#[AsLlmProvider(priority: ...)]` attribute (auto-registers via `ProviderCompilerPass`); return the identifier from `ProviderInterface::getIdentifier()`
3. Add to `AdapterType` enum (`Domain/Model/AdapterType.php`)
4. Add the provider icon to `Resources/Public/Icons/provider-<identifier>.svg`
5. Add unit tests in `Tests/Unit/Provider/`
6. Add integration tests in `Tests/Integration/Provider/`

### New Feature Service
1. Create in `Service/Feature/`
2. Accept option object from `Service/Option/`
3. Return typed response from `Domain/Model/`
4. Add to `LlmServiceManager` public API

### Touching the public surface (`@api`)
- Add an ADR under `Documentation/Adr/` (format `Adr<N>Description.rst`) — it lands **before** the implementation PR, not inside it. `AdrReferenceIntegrityTest` refuses a reference to a record that does not exist; that the record arrived first is not machine-checked.
- `Tests/Unit/Api/api-surface.txt` freezes every `@api` signature, constructors included — the class's own, or one inherited from a base inside `Netresearch\NrLlm` (bases from TYPO3 core or the SPL are left out because they differ across the version matrix). The failure says whether the diff is additive (regenerate + an `added` fragment in `changelog.d/`) or breaking (decide first, then a fragment bullet opening with `- **BREAKING`; during 0.x the release raises the middle version number), or `check by hand` when the snapshot cannot tell: a vanished protected or private abstract method (a body and a deletion look the same) or an interface from outside nr_llm and PHP added to an abstract class (its open methods are not rendered). `check by hand` is not additive: read the class and treat a deleted hook or a newly open method as breaking. Trailing parameters with a default value, or a parameter that gains a default, are additive on a constructor, a method of a `final` class or an enum and a `final` method (no caller breaks and nothing can override them); on any other method, an interface method or an abstract one they are breaking, and a new required parameter always is. A new method on an `@api` interface, a new public, protected or (on a trait) private abstract method on an `@api` abstract class or trait, a new `@api` enum case, a class or method made `final`, a changed `extends` and a removed `implements` are breaking; the rules are in `Documentation/Api/Stability.rst`.
- Removals follow `Documentation/Api/Deprecation.rst`, whose inventory is asserted against the `@deprecated` docblocks in both directions.

### Early returns and refusals
Guard clauses that return early are the house style; the Rector gate rewrites single-exit code back into them. SonarCloud's php:S1142 allows 9 returns per method in this project (the project's quality profile overrides the default of 3). A method that needs more validates too many inputs in one place. In a writing tool's `plan()`, move the checks into a `resolvePlan()` that throws through `Service/Tool/Builtin/RefusesPlanStepsTrait` (`refuse()`, `refuseIf()`, `unlessRefused()`), and let `plan()` return `self::planOrRefusal(...)`; `CreateContentElementDraftTool` is the reference. Elsewhere, split the checks into helpers. Keep the order of the checks and the text of every refusal.

### Splitting a large class
The facade keeps its constructor signature (test factories pin positional arguments) and builds its collaborators in the constructor body; a lazy dependency stays lazy through a `Closure`. A new provider sub-namespace (as `Provider\OpenRouter`) must be added to the deny set in `Tests/Architecture/ServiceLayerTest.php`, whose selectors do not match it otherwise. A verbatim move can trip SonarCloud's new-duplication condition on similarity between providers that already existed; leave it, do not harmonise the providers. Deliberately not split, and not to be re-attempted without a new reason:
- `OpenRouterProvider::sendOpenRouterRequest()` bypasses `AbstractProvider::sendRequest()` on purpose: no retries, only 200 succeeds. Routing it through the shared path silently adds retries.
- `ToolLoopService` beyond the result bounder: the remaining extractions would cut through the ADR-093/108 tool-security checks; ADR-120 records a tidy-up that nearly shipped a regression.
- The `LlmServiceManager` streaming pair and per-operation dispatchers: ADR-059's stage-2 trigger has not fired.

### MCP client (ADR-116) — load-bearing choices
- `McpHttpTransport` is a DI singleton, so the credential is resolved per server and per call and never memoised; a cached authenticated client would send one server's token to another. A 3xx is a failure: a redirect would carry the credential past the host check. `McpClient` opens one session per operation for the same reason.
- A server without an operator-declared data class is inert and supplies no tools. Do not give it a default.
- Remote tools never get observe mode: `ToolCallPolicy::decide()` enforces for any `RemoteToolInterface`.
- `tx_nrllm_mcp_server` has no unique index on the identifier, because the table soft-deletes; the import refuses a twin instead.
- TCA `data_class` values are the camelCase `ToolDataClass` enum values (`publicContent`).

### Repositories ignore enable fields on purpose
Every repository in `Domain/Repository/` except `UserBudgetRepository` calls `setIgnoreEnableFields(true)` in `initializeObject()`, so the backend modules list hidden records. This is intended, not a missing access check. For provider, model, configuration, task and prompt snippet records, `hidden` does not switch the record off at runtime: query lookups filter on `is_active` (`findByUid()` does not, so its caller checks `isActive()`), and a configuration additionally on its backend groups (`ConfigurationResolver::actorMayUse()`, `LlmConfigurationRepository::findAccessibleForGroups()`). Do not add a `hidden` filter to their runtime lookups, and keep hidden active rows in a query of your own: a grouped count that kept TYPO3's default `HiddenRestriction` stopped counting hidden active models ([63fb9b7](https://github.com/netresearch/t3x-nr-llm/commit/63fb9b7be4b06e7782ee35af8d97c56cf605e2a3)). Glossaries, term lists and skills have no `is_active`: their runtime reads (`GlossaryResolver`, `TermListResolver`, `SkillRecordLookup`) do honour `hidden`.

### Agent run lifecycle
`AgentRunExecutor::execute()` holds the one catch ladder for a run (ADR-101). A new control-flow exception — a suspension, or a stop that is a decision rather than a failure — gets its own arm above the guardrail pair and the generic `Throwable`, or it is recorded as a failed run. Every arm either sets `$settled = true` or passes `$settled` to the helper that settles; otherwise the `finally` safety net calls `settleFailed()` and turns a resumable, non-terminal `WAITING_FOR_*` row into FAILED. The method's docblock and the comment on each arm state why each one sits where it does.

### Linking between backend controllers
Use the full Extbase alias `Backend\<Name>` (e.g. `'controller' => 'Backend\\TaskWizard'`), not the short name — `resolveControllerAliasFromControllerClassName()` keeps the segment after `Controller\`, so a short alias yields an empty URL / `InvalidControllerNameException`. Namespaced backend arguments are OFF here, so use bare `controller`/`action` keys (NOT `tx_nrllm_task[...]`). Introduced by ADR-027's TaskController split.
<!-- AGENTS-GENERATED:END patterns -->

<!-- AGENTS-GENERATED:START utilities -->
## Shared Utilities — Don't Reinvent

- **Type coercion**: `Utility/SafeCastTrait` exposes private helpers (`toStr`, `toInt`, `toFloat`) for internal coercion when raw values come from untrusted sources. Use them inside the trait consumer; do not invent `safeIntCast`-style public methods.
- **Error-message sanitizing**: `Utility/ErrorMessageSanitizerTrait::sanitizeErrorMessage()` strips secret-bearing query parameters (`?key=`, `?token=`, …) before a message is logged or surfaced. Use the trait; do not copy the regex.
- **Provider invocation**: `Domain/DTO/FallbackChain.php` defines fallback chains; `Provider/Middleware/FallbackMiddleware.php` enforces them at runtime. Always go through the middleware pipeline rather than calling provider classes directly — it handles retries, fallback ordering, and error mapping. It also delivers the system prompt: `LlmServiceManager` turns `options['system_prompt']` into a leading `role: system` message before every provider call. The OpenAI and Groq adapters' `chatCompletionWithTools()` build their payload from `$messages` alone, so a direct call drops the system prompt without an error and the model answers with its own default identity.
- **Cost tracking**: `Provider/Middleware/UsageMiddleware.php` records usage after each successful provider call via `UsageTrackerServiceInterface::trackUsage()`. Don't write to the usage table directly.
- **Cache config**: `Configuration/Caching.php` declares the `nrllm_responses` cache. Add new caches there (no hardcoded backend — let the host instance configure Redis/Valkey/Memcached).
<!-- AGENTS-GENERATED:END utilities -->

<!-- AGENTS-GENERATED:START security -->
## Security
- API keys stored as nr-vault UUID identifiers (envelope encryption via nr-vault extension)
- Input validation via typed DTOs
- Output treated as untrusted content
- Provider exceptions never expose API keys
<!-- AGENTS-GENERATED:END security -->

<!-- AGENTS-GENERATED:START checklist -->
## PR Checklist
- [ ] `declare(strict_types=1);` present
- [ ] All properties and return types declared
- [ ] PHPStan level 10 passes
- [ ] PHP-CS-Fixer passes
- [ ] Architecture tests pass
- [ ] Unit tests cover new code
<!-- AGENTS-GENERATED:END checklist -->

<!-- AGENTS-GENERATED:START examples -->
## Examples
> **Look at real code, not these stubs.**
> - Provider: `Provider/OpenAiProvider.php`
> - DTO: `Controller/Backend/DTO/ExecuteTaskRequest.php`
> - Feature service: `Service/Feature/CompletionService.php`
> - Option: `Service/Option/ChatOptions.php`
> - Wizard: `Service/SetupWizard/ProviderDetector.php`
<!-- AGENTS-GENERATED:END examples -->

<!-- AGENTS-GENERATED:START help -->
## When Stuck
- Architecture decisions: `Documentation/Adr/`
- API reference: `Documentation/Api/`
- Run `./Build/Scripts/runTests.sh -s phpstan` to check types
<!-- AGENTS-GENERATED:END help -->
