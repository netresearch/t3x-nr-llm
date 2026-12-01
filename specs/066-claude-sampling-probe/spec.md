<!-- SPDX-License-Identifier: GPL-2.0-or-later -->
<!-- SPDX-FileCopyrightText: Netresearch DTT GmbH -->
# A Claude model record measures whether it accepts sampling parameters

Governing decision: ADR-330 (accepted and implemented 2026-11-29: `anthropic` adapter type only, synchronous in the save, the measurement outranks the table). Since #1484 the Claude adapter sends
`temperature` and `top_p` only to the model ids `ClaudeSamplingSupport`
lists (Claude 1 to 4.6). Every other id gets neither parameter: a model
released after the table, and a deployment name a gateway made up, even when
the model behind it accepts them. Anthropic's `GET /v1/models` states no
sampling capability, so only a request can tell. This feature sends that
request when a model record is saved and stores the answer on the record.

## Requirements

- **R1 When the probe runs.** For a model record whose provider uses the
  `anthropic` adapter type, the probe runs after the record is created and
  after a save that changes `model_id` or `provider_uid`, on every path that
  writes either field, except the demo-data seed command: every DataHandler
  write of a model record, whoever calls DataHandler (the record form among
  them), and the setup wizard. The model module writes neither field (active
  flag, default, capability confirmation). The seed command writes rows
  directly and stays unprobed: its demo Claude provider carries no API key
  and is inactive, so a probe could not measure. The "Test model" action runs the
  probe too, so an operator can measure again without editing the record. It
  runs only once the action has sent its chat request, whether that succeeded
  or failed, and the answer adds the probe's outcome after the chat result.
  When no chat request was sent (no provider, an adapter that could not be
  built, embeddings, decisions, capabilities served elsewhere) the action
  sends no probe either. A save that
  changes neither field sends no request.
- **R2 What the probe sends.** One Messages request to the record's provider
  with the record's model id, `max_tokens: 1`, a one-word user message and
  `temperature: 0.5`. Anthropic's default is 1.0, and the documented 400 only
  comes for a non-default value. The request is built by the probe itself, so
  the gate it feeds cannot strip the parameter it measures. It sends exactly
  one attempt, without the adapter's retries.
- **R3 Three outcomes.** HTTP 200: accepted. HTTP 400 whose error message
  names `temperature`: rejected. Any other answer (401, 403, 404, 429, 5xx,
  a 400 about something else, a timeout, a transport error) stores nothing and
  leaves an earlier measurement as it was.
- **R4 What is stored.** Three fields on the model record: the measurement
  (empty / yes / no), the `anthropic-version` the probe sent (the adapter's,
  unless the provider's `customHeaders` option replaces it), and the time.
  Empty means "not measured" and never "no". A measurement under another
  version than the record's requests carry now counts as no measurement.
- **R5 Resolution order.** For a request to the record's own model id: the
  stored measurement, then `ClaudeSamplingSupport`. A request whose `model`
  option names a different id uses the table alone. The configuration form
  (`ConfigurationController::buildConstraints()`) and the adapter read the
  same resolver.
- **R6 Identity change forgets the measurement.** `ModelIdentityChangeHook`
  clears the three fields when `model_id` or `provider_uid` changes, before
  the probe of R1 runs. A provider save that changes `endpoint_url` or
  `adapter_type` clears them on every model of that provider, without a probe.
  A probe stores its answer only while the record still names the model id
  and the provider it measured, and while that provider still has the
  endpoint URL and adapter type the probe used; a probe that a save of another
  identity or another endpoint overlapped stores nothing.
- **R7 The save does not fail.** A probe failure never refuses or rolls back
  the save. A DataHandler write queues the outcome as a flash message, which
  the record form shows; for a command-line user, who has no session, the
  message is kept for the running process only. The wizard logs it. The probe
  has a timeout of 10 seconds. After an answer that is not about the model
  (401, 429, 5xx, timeout, transport error; a 403 can be about one model of a
  gateway key and does not count) the probe sends nothing to
  that provider for 60 seconds, so a request saving several of its models (the
  wizard, a copy, an import) waits for one timeout per minute at most, and the
  editor is told that no request was sent. "Test model" is sent during that pause too.
- **R8 Backend display.** The model record editor shows the three fields of
  R4 read-only. The model list shows whether the record sends sampling
  parameters and which source decided it (the measurement or the table),
  derived when the list renders.
- **R9 Compatibility.** Existing records keep their behaviour: the new fields
  default to empty, so the table decides as today. The `@api` class `Model`
  gains read-only getters; no existing `@api` signature changes, and
  `CapabilitySource` (`@api`) gains no case.

## Out of scope

- Adapter types other than `anthropic`. The OpenAI adapters already resolve
  sampling through the reasoning profile (ADR-275), and OpenRouter ignores
  parameters a provider does not support unless `require_parameters` is set
  (OpenRouter provider-routing documentation, read 2026-11-29).
- Retrying a failed production request without a parameter (option
  "learn from the rejection", not chosen on 2026-11-29).
- An operator override field.
- `top_k`, which the Claude adapter never sends.
- A probe at request time.

## Verification

| Requirement | Evidence |
| --- | --- |
| R1 trigger paths | functional tests: DataHandler create, update with and without an identity change, wizard create; one probe request each where expected, none otherwise; unit tests: the "Test model" answer carries the probe outcome after a chat success and after a chat failure, and no probe follows when no chat request was sent (an embeddings probe that fails included) |
| R2 wire | unit test on the probe with a captured request: `temperature` 0.5, `max_tokens` 1, the record's model id |
| R3 outcomes | unit tests per answer class: 200, 400 naming `temperature`, 400 about another field, 401, 429, 500, timeout |
| R4, R6 storage and reset | functional tests: fields written once per measurement, cleared on identity change and on a provider endpoint change, kept on any other save, and nothing stored by a probe that a provider change of endpoint URL or adapter type overlapped; unit tests: the write is conditional on the measured model id and provider and on the provider's measured endpoint URL and adapter type, the stored version is the one sent, and a measurement under another version than the requests carry is ignored |
| R5 resolution | unit tests on the resolver per source; `ClaudeProviderTest` with a record-built adapter and with a different `model` option; `ConfigurationControllerTest` |
| R7 failure | functional tests: a probe failure leaves the save committed and the fields empty, a command-line save; unit tests: the 10-second timeout reaches the HTTP client, a provider is paused for 60 seconds after a provider-level failure and not after a 403, a skipped probe says nothing was sent, "Test model" is sent during the pause |
| R8 backend | functional TCA test, model list template test |
| R9 compatibility | API surface diff additive only (new getters on `Model`); functional schema test with defaults |
| Final checks | `make gate`; GitHub matrix |

The probe adds one outbound request to the configured Anthropic endpoint per
create or identity change of a Claude model record, with the record's own
credential and no user content. It costs at most one input message and one
output token, and nothing when Anthropic refuses it.
