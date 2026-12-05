<!-- SPDX-License-Identifier: GPL-2.0-or-later -->
<!-- SPDX-FileCopyrightText: Lufox Digital GmbH -->
# LLM Foundation for TYPO3

[![CI](https://github.com/lufox-digital/t3x-nr-llm/actions/workflows/ci.yml/badge.svg)](https://github.com/lufox-digital/t3x-nr-llm/actions/workflows/ci.yml)
[![codecov](https://codecov.io/gh/netresearch/t3x-nr-llm/graph/badge.svg)](https://codecov.io/gh/netresearch/t3x-nr-llm)
[![Documentation](https://github.com/lufox-digital/t3x-nr-llm/actions/workflows/docs.yml/badge.svg)](https://github.com/lufox-digital/t3x-nr-llm/actions/workflows/docs.yml)
[![OpenSSF Scorecard](https://api.securityscorecards.dev/projects/github.com/lufox-digital/t3x-nr-llm/badge)](https://securityscorecards.dev/viewer/?uri=github.com/lufox-digital/t3x-nr-llm)
[![OpenSSF Best Practices](https://www.bestpractices.dev/projects/11697/badge)](https://www.bestpractices.dev/projects/11697)
[![OpenSSF Baseline](https://www.bestpractices.dev/projects/11697/baseline)](https://www.bestpractices.dev/en/projects/11697/baseline-1)
[![PHPStan](https://img.shields.io/badge/PHPStan-level%2010-brightgreen.svg)](https://phpstan.org/)
[![PHP 8.2+](https://img.shields.io/badge/PHP-8.2%2B-blue.svg)](https://www.php.net/)
[![TYPO3 v13.4+](https://img.shields.io/badge/TYPO3-v13.4%2B-orange.svg)](https://typo3.org/)
[![License: GPL v2](https://img.shields.io/badge/License-GPL_v2-blue.svg)](https://www.gnu.org/licenses/old-licenses/gpl-2.0.en.html)
[![Latest Release](https://img.shields.io/github/v/release/lufox-digital/t3x-nr-llm)](https://github.com/lufox-digital/t3x-nr-llm/releases)
[![Contributor Covenant](https://img.shields.io/badge/Contributor%20Covenant-2.0-4baaaa.svg)](CODE_OF_CONDUCT.md)
[![SLSA 3](https://slsa.dev/images/gh-badge-level3.svg)](https://slsa.dev)

**One LLM setup. Every extension. Full admin control.**

nr-llm is shared infrastructure for AI in TYPO3 — like the caching framework, but for language models.
Administrators configure providers once; every AI-powered extension on the site uses them automatically.

## The Problem

Every TYPO3 extension that wants AI capabilities today has to:

- Build its own provider integration (HTTP calls, auth, error handling, streaming)
- Store API keys in its own way (often plaintext in extension settings)
- Create its own backend configuration UI
- Leave administrators with no central overview of AI usage or costs

When a site runs three AI extensions, that's three separate API key configurations,
three places to check when something breaks, and no way to switch providers globally.

## The Solution

nr-llm provides the missing shared layer:

```
┌─────────────────────────────────────────────────┐
│  Your Extension  │  Cowriter  │ Backend AI Chat │
│  (3 lines of DI) │           │                 │
└────────┬─────────┴─────┬─────┴────────┬────────┘
         │               │              │
┌────────▼───────────────▼──────────────▼────────┐
│              nr-llm Service Layer               │
│  Chat · Translation · Vision · Embeddings       │
│  Streaming · Tool Calling · Caching             │
├─────────────────────────────────────────────────┤
│         Provider Abstraction Layer              │
│  OpenAI · Anthropic · Gemini · Ollama · …       │
├─────────────────────────────────────────────────┤
│     AI (Backend Section)                        │
│  Encrypted keys · Usage tracking · Setup wizard │
└─────────────────────────────────────────────────┘
```

---

## For Extension Developers

**Add AI to your TYPO3 extension in 5 minutes** — no API key handling, no HTTP client code,
no provider-specific logic.

### 1. Require the package

```bash
composer require netresearch/nr-llm
```

### 2. Inject the service you need

```php
use Netresearch\NrLlm\Service\LlmServiceManagerInterface;

class MyController
{
    public function __construct(
        private readonly LlmServiceManagerInterface $llm,
    ) {}

    public function summarizeAction(string $text): string
    {
        return $this->llm->complete("Summarize: {$text}")->content;
    }
}
```

That's it. Provider selection, API keys, caching, error handling — all managed by nr-llm.

### What you get for free

| Capability | Without nr-llm | With nr-llm |
|---|---|---|
| Provider switching | Rewrite HTTP calls | Change one admin setting |
| API key storage | `$GLOBALS` or plaintext | nr-vault UUIDs (envelope encryption) |
| Response caching | Build your own | Built-in, TYPO3 caching framework |
| Streaming (SSE) | Implement per provider | `foreach ($llm->streamChat($msg) as $chunk)` |
| Error handling | Parse each provider's errors | Typed exceptions with provider context |
| Multiple providers | N × integration effort | One interface, all providers |

### Available services

```php
// Chat & completion
$response = $llm->chat($messages);
$response = $llm->complete('Explain TYPO3 content elements');

// Translation
$result = $translationService->translate('Hello world', 'de');

// Vision / image analysis
$altText = $visionService->generateAltText($imageUrl);

// Embeddings & similarity
$vector = $embeddingService->embed('semantic search query');

// Streaming
foreach ($llm->streamChat($messages) as $chunk) { echo $chunk; }

// Tool/function calling
$response = $llm->chatWithTools($messages, $toolDefinitions);
```

### Why not call the OpenAI API directly?

You can — but then your extension only works with OpenAI. Your users can't switch to
Anthropic, use a local Ollama instance, or route through Azure. And every extension on the
site manages its own API keys, its own error handling, its own caching.

nr-llm solves this once for the entire TYPO3 ecosystem.

> **[Developer Guide](Documentation/Developer/Index.rst)** — Full API reference,
> custom provider registration, typed options, response objects
>
> **[Integration Guide](Documentation/Developer/IntegrationGuide.rst)** — Step-by-step
> tutorial for building your extension on nr-llm

---

## For TYPO3 Administrators

### One dashboard for all AI

The **AI** backend section gives you full control:

![LLM module overview — 30-day usage and cost KPIs, a per-provider request breakdown with live reachability, and a card grid where every module shows its readiness state](Documentation/Images/backend-dashboard.png)

- **Providers** — Register API connections (OpenAI, Anthropic, Gemini, Ollama, …)
- **Models** — Define which models are available and their capabilities
- **Configurations** — Create use-case presets (temperature, system prompts, token limits)
- **Tasks** — Define reusable prompt templates for editors
- **User Budgets** — Cap per-backend-user spending across every preset (requests / tokens / cost × daily / monthly). See the [Administration guide](Documentation/Administration/UserBudgets.rst).
- **Analytics** — Estimated cost and usage trends with breakdowns per provider, model, and service, plus per-user consumption against monthly budgets. See the [Administration guide](Documentation/Administration/Analytics.rst).
- **Skills** — Ingest `SKILL.md` instruction files from GitHub (SHA-pinned, admin-reviewed) and attach them to tasks and configurations. See the [Administration guide](Documentation/Administration/Skills.rst).
- **Tools** — 49 built-in read-only function-calling tools plus twenty-three writing tools, in 10 toggleable groups — `content` (search, page content, record history: "who changed this?", the choices of a content element's computed selects), `structure` (TCA/FlexForm schema, URL resolution, TCA validation), `configuration` (TypoScript/TSconfig, syntax check, site config, redirects), `code` (last exception, source read/search), `files` (FAL browse/search/references, file metadata as the acting user may see it), `system` (URL probe, diagnostics), `accounts` (BE users/groups), `rag` (cited site-content evidence from the installed search index — EXT:solr, ke_search, indexed_search or a database fallback), `web` (`fetch_external_url`: reads one public web page on another site through an address guard; ships disabled) and `editing` (`update_page_metadata`: sets descriptive fields on one page through the DataHandler; `check_page_metadata`: read-only, checks a proposal of the A2A page metadata skill before it is written; `set_page_social_image`: sets the Open Graph or Twitter image of one page to an existing file; `set_file_alternative_text`: sets the alternative text of one managed file; `update_fal_asset_meta`: sets the title, description and copyright of one managed file; `set_file_categories`: sets the categories of one managed image from the image, choosing only existing categories below a root an administrator configures; `attach_file_to_content_element`: references an existing file from one content element; `attach_file_to_record`: references an existing file from a file field of one record in an extension table, for example the image of a hidden news draft; `move_content_element`: moves one element to another page or column; `create_content_element_draft`, `create_page_draft` and `create_translation_draft`: create a HIDDEN element, page or translation a human must unhide; `create_record_draft`: creates a HIDDEN record in an extension table no dedicated writer covers; `update_content_element`: changes the scalar fields of one existing content element; `publish_record`: clears the hidden flag of one page or content element; `delete_record`: deletes one page or content element, recoverably; `copy_record`: copies one element or page, always hidden and without subpages; `move_page`: moves one page to another parent; `replace_file_reference`: swaps or removes one file reference on a content element; `set_file_reference_alternative_text`: sets the alternative text of one image use (one file reference) on any record, in its own language; `create_redirect`, `update_redirect` and `disable_redirect`: manage the redirects of EXT:redirects, administrators only; `clear_cache`: clears one cache group or the page caches by tag, administrators only, and the approval card names a full flush as one — all twenty-three ship disabled, and every call pauses for a human approval). See the [Administration guide](Documentation/Administration/Tools.rst).

![LLM Usage Analytics dashboard — KPI tiles, a cost and request trend chart, breakdowns by provider, model, and service, and a per-user table with monthly budget bars](Documentation/Images/backend-analytics.png)

### Tool Playground — a glass box for agent runs

The admin-only Playground runs the bounded agent loop against any configuration and streams the whole nr_llm ↔ LLM dialog live: every request (messages + tools offered), every response (structured, raw JSON, extracted thinking), every tool execution with arguments, result and duration — plus a dry-run mode that shows the exact prompt without calling the model.

![Tool Playground run inspector — summary strip with rounds, tool calls, tokens and wall time; the step list shows the request, the model's tool call, the get_record_history execution and the final answer](Documentation/Images/ToolPlaygroundRun.png)

### Resilience

- **Structured outputs** — Schema-validated JSON on all seven providers: a named strict JSON-schema subset, provider-native enforcement, strict local validation and one repair round-trip. See [ADR-126](Documentation/Adr/Adr126StrictSchemaSubset.rst) and [ADR-128](Documentation/Adr/Adr128ProviderNativeStructuredOutput.rst).
- **Fallback chain** — Each configuration can list other configurations to retry against on a connection error, HTTP 5xx, or rate-limit. Streaming retries stop once the first chunk is delivered. See [ADR-021](Documentation/Adr/Adr021ProviderFallbackChain.rst).
- **Capability grants for editors** — Two explicit TYPO3 group permissions open the editor surface: *Execute AI tasks* (budget-bounded task runs) and *Approve suspended AI runs*. Nothing is granted by default; admins hold every grant implicitly. See [ADR-130](Documentation/Adr/Adr130BackendUserGrants.rst) and [Permissions](Documentation/Administration/Permissions.rst).
- **Dashboard widgets** — When `typo3/cms-dashboard` is installed, "AI cost this month" and "AI requests by provider (7d)" show on the dashboard sourced from the existing usage table. See [ADR-024](Documentation/Adr/Adr024DashboardWidgets.rst).

### Security by default

- **Encrypted API keys** — All keys stored as vault identifiers (UUIDs) via
  [nr-vault](https://github.com/lufox-digital/t3x-nr-vault) envelope encryption; nr-llm never stores raw keys
- **Admin-only by default** — Management stays restricted to administrators; editors reach only the dedicated AI Tasks module, and only with explicit grants ([ADR-131](Documentation/Adr/Adr131EditorModule.rst))
- **No plaintext secrets** — Keys never stored or logged in plain text

### Setup in 2 minutes

The **Setup Wizard** auto-detects your provider type from the endpoint URL, discovers
available models, and generates a ready-to-use configuration. Paste your API key and go.

### AI-powered wizards

- **Task Wizard** — Describe what you need in plain language; the AI generates a complete task with configuration, system prompt, and model recommendation in one step
- **Configuration Wizard** — AI-assisted configuration generation with system prompts, parameters, and model selection
- **Model Discovery** — "Fetch Models" button on model fields queries the provider API and auto-fills capabilities and pricing

### Supported providers

| Provider | Adapter | Capabilities |
|---|---|---|
| OpenAI | `openai` | Chat, Embeddings, Vision, Streaming, Tools |
| Anthropic Claude | `anthropic` | Chat, Vision, Streaming, Tools |
| Google Gemini | `gemini` | Chat, Embeddings, Vision, Streaming, Tools |
| Ollama | `ollama` | Chat, Embeddings, Streaming, Tools (local, no API key) |
| OpenRouter | `openrouter` | Chat, Embeddings, Vision, Streaming, Tools |
| Mistral | `mistral` | Chat, Embeddings, Streaming, Tools |
| Groq | `groq` | Chat, Streaming, Tools (fast inference) |
| Azure OpenAI | `azure_openai` | Same as OpenAI |
| Any OpenAI-compatible | `custom` | Varies (vLLM, LocalAI, LiteLLM, …) |
| TypeSafe | `typesafe` | Decisions (typed yes/no, choice and score answers) |
| Local decision sidecar | `decision_sidecar` | Decisions (local NLI model, no API key) |

---

## For Agencies & Solution Architects

- **Reduce integration effort** — AI capabilities across client projects without per-project plumbing
- **No vendor lock-in** — Switch from OpenAI to Anthropic (or a local model) without code changes
- **Compliance-friendly** — Encrypted keys, grant-based access control, SBOM and SLSA provenance on every release
- **Local-first option** — Ollama support means AI features work without sending data to external APIs
- **Production-proven** — Powers [t3x-cowriter](https://github.com/lufox-digital/t3x-cowriter),
  the CKEditor 5 AI writing assistant for TYPO3
- **Six extensions build on it today** — from that writing assistant to a backend AI chat and a
  landing-page generator; the full list, and how far each one has got, is below

---

## Built on nr-llm

| Extension | What it does | nr-llm services used |
|---|---|---|
| [t3x-cowriter](https://github.com/lufox-digital/t3x-cowriter) | AI writing assistant in CKEditor 5 | `TranslationServiceInterface`, `VisionServiceInterface`, tools, chat options |
| [t3x-nr-mcp-agent](https://github.com/lufox-digital/t3x-nr-mcp-agent) | AI chat in the TYPO3 backend, with tool use and human approval — a proof of concept, by its own README | `AgentRuntimeInterface`, `AgentRunRequest`/`AgentRunResult`, `ApprovalDecision`, the approval inbox |
| [t3x-nr-repurpose](https://github.com/lufox-digital/t3x-nr-repurpose) | Turns one piece of content into briefs, podcasts, diagrams and story slides | `CompletionServiceInterface`, `VisionServiceInterface`, image and speech services, configuration presets |
| [nr-landingpage](https://github.com/lufox-digital/nr-landingpage) | Generates landing pages from a template and a briefing | `CompletionServiceInterface`, image service, `LlmServiceManagerInterface` |
| [t3x-nr-llm-compat](https://github.com/lufox-digital/t3x-nr-llm-compat) | Routes third-party AI extensions through nr-llm instead of their own provider calls | `CompletionServiceInterface`, `VisionServiceInterface` |
| nr-ai-search | Frontend site search and chat over the installed search index (RAG) | `EmbeddingServiceInterface`, `ToolCallingServiceInterface`, `VisionServiceInterface`, configuration presets |

*Building on nr-llm? [Open a PR](https://github.com/lufox-digital/t3x-nr-llm/pulls) to add your extension here.*

---

## Architecture

The three-tier configuration hierarchy separates concerns cleanly:

```
┌─────────────────────────────────────────────────────────┐
│ CONFIGURATION (Use-Case Specific)                       │
│ "blog-summarizer", "product-description", "translator"  │
│ → system_prompt, temperature, max_tokens                │
└───────────────────────────┬─────────────────────────────┘
                            │ references
┌───────────────────────────▼─────────────────────────────┐
│ MODEL (Available Models)                                │
│ "gpt-5.3-instant", "claude-sonnet-4-6", "llama-70b"     │
│ → model_id, capabilities, pricing                       │
└───────────────────────────┬─────────────────────────────┘
                            │ references
┌───────────────────────────▼─────────────────────────────┐
│ PROVIDER (API Connections)                              │
│ "openai-prod", "openai-dev", "local-ollama"             │
│ → endpoint, api_key (encrypted), adapter_type           │
└─────────────────────────────────────────────────────────┘
```

**Benefits:**
- Multiple API keys per provider type (prod/dev/backup)
- Custom endpoints (Azure OpenAI, Ollama, vLLM, local models)
- Reusable model definitions across configurations
- Clear separation of concerns

### Packaging: one extension for now

nr-llm ships as a **single extension** today, even though it bundles several
independently useful subsystems — the provider core, specialized services
(translation / image / speech), the tool & agent system, the guardrail safety
layer, and the backend UI.

This is deliberate. While the extension is under rapid pre-1.0 development the
internal contracts between these subsystems still change often, and splitting
now would freeze them into public cross-extension APIs prematurely and add
coordinated multi-repo release friction. We keep the architecture *split-ready*
instead — the phpat architecture tests enforce the vertical layering (Controller
→ Service → Provider) and `Tests/Architecture/ModuleSeamTest.php` enforces the
horizontal module seams — and will revisit a split **with or before the 1.0
release**, once the seams have stabilized.

The anticipated seams, if/when we split:

| Package | Scope |
|---------|-------|
| `nr_llm` (core) | Provider → Model → Configuration, middleware pipeline, completion / embedding / vision services — the base every other package needs |
| `nr_llm_specialized` | Translation (DeepL / LLM), image (DALL·E / FAL), speech (Whisper / TTS) |
| `nr_llm_tools` | Builtin tools, RAG site-search, tool loop, human-in-the-loop approval, agent-run persistence |
| `nr_llm_guardrail` | Guardrail / secret-redaction safety pipeline (may instead stay in core) |
| `nr_llm_backend` | Tool Playground, analytics dashboard, setup wizard, skills management |

See [ADR-090](Documentation/Adr/Adr090SingleExtensionUntil10.rst) for the full rationale and the criteria that would trigger a split, and [ADR-159](Documentation/Adr/Adr159OneExtensionConfirmedAtTheFreeze.rst) for the re-evaluation at the 1.0 API freeze — it answers the criteria against the code and confirms one extension.

---

## Requirements

- PHP 8.2+
- TYPO3 v13.4 LTS or v14.3 LTS
- PSR-18 HTTP Client (e.g., guzzlehttp/guzzle)

## Installation

```bash
composer require netresearch/nr-llm
```

Then activate in **Admin Tools > Extensions** and run **AI > Setup > Setup Wizard**.

---

## Documentation

- **[Introduction](Documentation/Introduction/Index.rst)** — Overview and use cases
- **[Configuration](Documentation/Configuration/Index.rst)** — Backend module setup
- **[Developer Guide](Documentation/Developer/Index.rst)** — API reference, services, custom providers
- **[Integration Guide](Documentation/Developer/IntegrationGuide.rst)** — Build your extension on nr-llm
- **[Architecture](Documentation/Architecture/Index.rst)** — Design decisions and ADRs
- **[Roadmap](ROADMAP.md)** — Where nr-llm is heading, and what it deliberately won't do

---

## Supply Chain Security

This project implements supply chain security best practices:

### SLSA Level 3 Provenance

All releases include [SLSA Level 3](https://slsa.dev) build provenance attestations, providing:
- **Non-falsifiable provenance**: Cryptographically signed attestations
- **Isolated build environment**: Builds run in GitHub Actions with no user-controlled steps
- **Source integrity**: Provenance links artifacts to exact source commit

### Verifying Release Artifacts

```bash
# Install slsa-verifier
go install github.com/slsa-framework/slsa-verifier/v2/cli/slsa-verifier@latest

# Download release artifacts
gh release download v1.0.0 -R lufox-digital/t3x-nr-llm

# Verify SLSA provenance
slsa-verifier verify-artifact nr_llm-1.0.0.zip \
  --provenance-path multiple.intoto.jsonl \
  --source-uri github.com/lufox-digital/t3x-nr-llm \
  --source-tag v1.0.0
```

### Verifying Signatures (Cosign)

All release artifacts are signed using [Sigstore Cosign](https://www.sigstore.dev/) keyless signing:

```bash
# Install cosign
go install github.com/sigstore/cosign/v2/cmd/cosign@latest

# Verify signature
cosign verify-blob nr_llm-1.0.0.zip \
  --signature nr_llm-1.0.0.zip.sig \
  --certificate nr_llm-1.0.0.zip.pem \
  --certificate-identity-regexp 'https://github.com/lufox-digital/t3x-nr-llm/' \
  --certificate-oidc-issuer 'https://token.actions.githubusercontent.com'
```

### Software Bill of Materials (SBOM)

Each release includes SBOMs in both [SPDX](https://spdx.dev/) and [CycloneDX](https://cyclonedx.org/) formats:
- `nr_llm-X.Y.Z.sbom.spdx.json` - SPDX format
- `nr_llm-X.Y.Z.sbom.cdx.json` - CycloneDX format

### Checksums

SHA256 checksums for all artifacts are provided in `checksums.txt`, which is also signed.

## License

GPL-2.0-or-later

## Author

Lufox Digital GmbH
https://www.lufox.de/
