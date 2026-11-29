<!-- SPDX-License-Identifier: GPL-2.0-or-later -->
<!-- SPDX-FileCopyrightText: Netresearch DTT GmbH -->
# Changelog

All notable changes to this extension are documented here. The format is based on
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres
to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.55.2] - 2026-11-29

### Changed

- During 0.x the middle version number rises only for a change consumers have to act on: an incompatible diff of the frozen `@api` surface or a behaviour change they have to handle, marked by a top-level CHANGELOG bullet that opens with the upper-case marker that [Stability](Documentation/Api/Stability.rst) names. A new method on an `@api` interface, a new abstract method on an `@api` abstract class or trait (public, protected or, on a trait, private), a new case of an `@api` enum, a changed `extends`, a removed `implements` and a class or method made `final` count as such a change, and the API snapshot test now says so; the snapshot records `abstract class`, `final class`, `final` methods, `method abstract` lines and the parents and implemented interfaces in each header line. The first release after this change therefore shows 153 header lines going from `(class)` to `(final class)`: a rendering change of classes that were final already, not an incompatible one. An abstract method given a body is additive, and so are trailing parameters with a default value or a parameter that gains a default on a constructor, on a method of a `final` class or enum, or on a `final` method; on any method that can be overridden or implemented they stay incompatible. A vanished protected or private abstract method and a third-party interface added to an abstract class are reported as check by hand, because the snapshot cannot classify them. Features, fixes and additive database changes raise only the last number, so `^0.55` keeps admitting them and dependent extensions no longer have to widen their constraint for every release. `composer ci:test:changelog:sections` refuses a release whose middle number disagrees with its marker bullets or rises by more than one, a release heading other than `## [N.N.N]`, and the marker word anywhere in a release after 0.55.1, in `[Unreleased]` or in a fragment except on an exact marker line, inline code and fenced code included ([#1475](https://github.com/netresearch/t3x-nr-llm/pull/1475)).

### Fixed

- Claude 4.7 and later models (Claude 5.x, Fable, Mythos) no longer fail with HTTP 400 "`temperature` is deprecated for this model": `ClaudeProvider` leaves `temperature` and `top_p` out of the chat, tool and streaming requests for every model released after Claude 4.6, and the configuration form no longer offers both fields for them. Claude 4.6 and older models still receive the configured value: `temperature` when it is set, otherwise `top_p`, because Anthropic refuses both together ([#1484](https://github.com/netresearch/t3x-nr-llm/issues/1484)).

### Security

- A writing call whose tool was not offered when a run paused for approval is not executed when the tool is offered at the resume. The approval of the turn covered it before, although its card held no preview ([ADR-329](Documentation/Adr/Adr329AnApprovalCoversTheCallsThatWereOffered.rst), [#1470](https://github.com/netresearch/t3x-nr-llm/pull/1470)).
- A run that paused for approval before this change resumes as before: the protection above does not cover it.

## [0.55.1] - 2026-11-25

### Added

- The read-only tool `list_content_element_choices` lists and searches the names a computed select of a content element's child records takes, such as bootstrap_package's icons, as the acting backend user may use them ([ADR-328](Documentation/Adr/Adr328ARefusedDraftIsAnsweredWithoutACard.rst), [#1468](https://github.com/netresearch/t3x-nr-llm/pull/1468)).

### Changed

- A `create_content_element_draft` call whose plan refuses it no longer suspends the run for approval by itself: the model reads the refusal at once or, where another call of the same turn waits for approval, after that decision, and nothing is written. A call that skips the approval because its tool refuses it is never executed, also where the tool stops refusing before the call is settled ([ADR-328](Documentation/Adr/Adr328ARefusedDraftIsAnsweredWithoutACard.rst), [#1468](https://github.com/netresearch/t3x-nr-llm/pull/1468)).

## [0.55.0] - 2026-11-24

### Added

- `create_content_element_draft` and `ContentElementComposer` fill a child record's `selectSingle` whose items an `itemsProcFunc` computes, such as bootstrap_package's icons, by name, and the simple fields of a FlexForm through `fields` ([ADR-326](Documentation/Adr/Adr326ADraftTakesFlexFormValuesAndComputedItems.rst), [#1463](https://github.com/netresearch/t3x-nr-llm/pull/1463)).

## [0.54.0] - 2026-11-23

### Added

- `create_content_element_draft` drafts a content element with its child records: the items of an accordion, card group, icon group, tab, timeline or carousel are passed as `children` and written with the element in one DataHandler call, listed on the approval card and read back. A FlexForm column is written with its data structure's defaults, folder, group and record-backed select columns are left empty instead of excluding the type, and `link` columns become fillable with `http`, `https`, `mailto`, `tel` and page links ([ADR-324](Documentation/Adr/Adr324AContentElementIsDraftedWithItsChildRecords.rst)). A child table must declare `hideTable`: its records are reached through their element only. On a bootstrap_package site this offers accordion, card group, icon group, tab, timeline, the carousels, text with image, image, media, gallery and uploads ([#1459](https://github.com/netresearch/t3x-nr-llm/pull/1459)).
- `ContentElementComposer` (`@api`) exposes the same content-type rule to other extensions: `describe()` a type as a model reads it, `typesOfferedOnPage()` for a page's `TCEFORM.tt_content.CType` rules and a user's grants, and `dataMap()` for one element with its child records after every value and grant was checked ([ADR-324](Documentation/Adr/Adr324AContentElementIsDraftedWithItsChildRecords.rst), [#1459](https://github.com/netresearch/t3x-nr-llm/pull/1459)). nr_landingpage's Page Composer uses it to create such elements with their items.

## [0.53.0] - 2026-11-23

### Upgrading from 0.52

- nr-llm now requires `open-telemetry/api` (`^1.7`); `composer update` installs it. Without an OpenTelemetry SDK registered by the installation nothing is emitted, so no configuration is needed. An installation that registers one receives spans and metrics from nr-llm unless it sets `telemetry.openTelemetry` to 0.

### Added

- OpenTelemetry tracing and metrics through the vendor-neutral API ([ADR-291](Documentation/Adr/Adr291ModelCallsAreTracedThroughTheOpenTelemetryApi.rst)): a span for every attempt at a model (including streams), every fallback chain, every tool execution and every segment of an agent run, plus the metrics `gen_ai.client.operation.duration`, `gen_ai.client.token.usage` and `gen_ai.client.operation.time_to_first_chunk`. Nothing is emitted unless the installation registers an OpenTelemetry SDK; prompts, answers and exception messages are never recorded. The extension setting `telemetry.openTelemetry` switches it off. Requires `open-telemetry/api` ([#1366](https://github.com/netresearch/t3x-nr-llm/pull/1366)).

## [0.52.1] - 2026-11-22

### Added

- PHP 8.6 is listed as supported in the support matrix and runs in the CI test matrix ([#1444](https://github.com/netresearch/t3x-nr-llm/pull/1444)).

- `ObservedChangeSet` counts the refusals it cut at its limit (`refusedOmitted`) and states when the rollback of its call could not be confirmed (`rollbackUnconfirmed`); both are optional constructor parameters and optional keys of the `tool_changes` payload, absent where they say nothing ([#1448](https://github.com/netresearch/t3x-nr-llm/issues/1448)).

### Fixed

- The list of records a tool call changed no longer reads as complete when the row of a listed record could not be read: such an entry carries only the writer's workspace, as one whose row is gone does, and the list now counts it as possibly incomplete (`changesOmitted`), as it already did for a failed history read (#1441).

- The A2A `writes` artifact no longer presents a refused block as complete when a call had more than 50 writes refused, nor as rolled back when the rollback of a call that wrote outside the assignment scope could not be confirmed (the database ended the transaction itself, or the rollback failed). A cut list now says it may be incomplete, and an unconfirmed rollback is headed "refused or found outside it" with a line that the writes may stand and have to be checked ([#1448](https://github.com/netresearch/t3x-nr-llm/issues/1448)).

### Security

- The scope of an assignment now judges a move where the record lay before it, right before core moves it. The effect check reads a moved record only where it ends up, so a move from outside the scope into it, which a hook registered after nr_llm's can put into the command map past the command check, was committed, also when the record was then deleted inside the scope. A record outside the scope, or one that cannot be read, now rolls the call back (ADR-295, [#1443](https://github.com/netresearch/t3x-nr-llm/issues/1443)).

## [0.52.0] - 2026-11-20

### Upgrading from 0.51

- A listener of `AfterAiRecordWrittenEvent` now runs before the call's transaction is committed when the run has an assignment scope, and under that scope. Keep effects outside the database (a mail, a webhook, a queue message) out of such a listener, or make them tolerate a write that is rolled back afterwards. A DataHandler write of the listener outside the scope now rolls back the whole call, the call's own write included, unless a `TCEMAIN.clearCacheCmd` group flush on MySQL or MariaDB committed it early (see the known limits in ADR-295); a listener that has to write outside the scope wraps exactly that write in `WriteOutsideTheAssignmentScope::run()` with a reason (ADR-295).

### Added

- `WriteOutsideTheAssignmentScope::run()` (`@api`, additive): lets a listener of a scoped call's write events make one write outside the assignment scope, with a logged reason (ADR-295).

### Fixed

- Clarify on the product page how concurrent usage can exceed a budget and where a fallback can send a request.

- Clarify how the site chat uses indexed content as context and how to request the separate AI Search beta.

### Security

- The scope of an assignment no longer clears a call whose delete or undelete it could not read. When the read of the record's row, or of the draft version of a live row, failed and the call's history named nothing, the effect check left the command out and committed the call without judging it. A failed read now makes the call not judgeable, so it is rolled back, and the call's change list counts the record as not listed; a delete of a uid that no row bears is still no change. A failed read of where the call's history starts no longer skips the history unnoticed either. A delete in a draft workspace that leaves no version is now judged by its live row too: core deletes the live row of a table without versioning from a workspace that allows live editing, and discards a move, new or delete draft of a versioned row; both were taken as a delete that did not happen (ADR-295, [#1434](https://github.com/netresearch/t3x-nr-llm/issues/1434)).

- The listeners of a tool call's write events (`AfterAiRecordWrittenEvent`, `AiLabelWriteEvent`) now run under the scope of the run's assignment. They ran after the call was committed and outside the scope, so a listener's DataHandler write outside the scope was only listed in the A2A `writes` artifact. For a call with a scope the events are now dispatched before the commit, with the scope armed: a listener's DataHandler write outside the scope rolls the whole call back (unless a `TCEMAIN.clearCacheCmd` group flush on MySQL or MariaDB committed it early; see the known limits in ADR-295), and the model is told which record a listener wrote and by which rule; the A2A `writes` artifact gains a block naming each write the scope refused or rolled back, with its rule. AI Label's metadata on the draft the call wrote is inside the scope; the entry TYPO3 14 adds for a translation in a language the scope does not admit is left out as for the call's own write when the write synchronises nothing, so the translation no longer gets a version there; any other such entry is refused. An integrator can allow one specific listener write outside the scope with the new `WriteOutsideTheAssignmentScope::run()`, which works only during that dispatch and logs the reason; nothing is allowed by default (ADR-295, [#1438](https://github.com/netresearch/t3x-nr-llm/issues/1438)).

- The scope of an assignment now judges a discard and a publish by what they change, not only by the draft the command names. A discard hard-deletes the draft and leaves nothing to read afterwards, so a discard of a draft whose live row lay outside the scope was committed when the draft itself lay inside it, and the drafts core discards along with a record (its translations, inline children, and the new pages and records below a new page) were never judged. Each discard core carries out, including the drafts it discards along with a record, and each publish is now judged right before core runs it: the live row at its live position and the draft at its position in the workspace both have to lie in the scope, and a row that cannot be read counts as outside it. A violation, a `version` action that neither core nor the workspaces extension knows, or a command whose key a later hook replaced with something other than one uid (on TYPO3 13.4 a stage change reads a list of uids from it), rolls the call back. A publish, judged by the record's destination in the live tree when the draft moved it, and a stage change are now listed in the call's change list as updates when core carried them out (ADR-295, [#1442](https://github.com/netresearch/t3x-nr-llm/issues/1442)).

## [0.51.1] - 2026-11-18

### Fixed

- The `writes` artifact of an A2A task now also names the records a completed tool call wrote beside its announced write, in a block of its own. With AI Label installed, a page metadata write to a page with a translation left a workspace version of the translation that no list named: AI Label stores its metadata on the page's draft after the call, and on TYPO3 14 core gives the translations a version in that write, as it does when an editor saves the page in a workspace. The changes the listeners of a write store are now part of the call's `tool_changes` step, and the page metadata skill's documentation no longer says that translations stay without a draft (ADR-295, [#1432](https://github.com/netresearch/t3x-nr-llm/issues/1432)).
- The change list of a tool call (`tool_changes`) names a move in a draft workspace as the version it wrote, in that workspace. It also listed the live record as moved in workspace 0, although live was not changed, and the `writes` artifact of an A2A task would have shown that line (ADR-292, ADR-295).

## [0.51.0] - 2026-11-18

### Upgrading from 0.50

- A custom implementation of `PrivacyPolicyInterface` must add `inputDigests(): bool` (return `false` to keep today's behaviour): the privacy filter asks it whether agent run steps at the `metadata` level keep keyed content digests (ADR-323).

- Run the database analyzer: test evidence of skill versions adds the table `tx_nrllm_eval_skill_version` and the columns `tx_nrllm_eval_result.configuration_identifier` and `tx_nrllm_eval_result.grading_protocol` (both default empty). Evaluations stored before name no skill versions and are evidence for none (ADR-322).

### Added

- PostgreSQL is a supported database beside MariaDB/MySQL and SQLite: the installation requirements say so, and CI runs the functional tests on PostgreSQL 17 ([#1420](https://github.com/netresearch/t3x-nr-llm/issues/1420)).

- Agent runs can keep keyed digests of the content they drop: with the new setting `privacy.inputDigests` (off by default), a step stored at the `metadata` level keeps an HMAC-SHA-256 digest, keyed with the installation's encryption key, of each message sent, the answer, a tool's arguments and result, and the request a model call answered. Two runs then show which input differed without the text being stored; the run timeline shows the digests shortened. A reader of the run can confirm a guessed short or predictable input, which the setting's label and the data-retention page state. No other level keeps digests, and a step stored at `redacted` now carries a `contentMasked` mark so a later `metadata` pass never digests masked text (ADR-323).
- `CompletionRequestIdentity` covers requests with tool calls and provider items, and the tool-call terminal attaches the identity of the request it sent. Every identity that existed keeps its bytes (ADR-323).

- Skill versions now carry their test evidence: an evaluation stores which skill versions the default configuration composed into every prompt's request (skill, source, digest, role), the configuration and the grading protocol version; an evaluation whose gradings do not share one yardstick names none. When an agent run's model call first carries a version, the run records the evaluations stored at that moment that measured exactly that digest (at most three, newest first) as a `skill_evidence` step, each marked `match`, `other_model` or `unknown` against the model that answered. A version no evaluation measured is recorded with no evidence. The run timeline shows the recorded snapshot and marks a purged evaluation as `report=gone`. Evaluations run one-shot completions, so the evidence names composed versions only: a skill loaded on demand, or a version a resumed run carries over, is left out. A lookup that fails is logged and records no evidence step; it does not stop the run (ADR-322).
- `RunTrace::recordSkillEvidence()` (`@api`, additive): the step the loop records the evidence with (ADR-322).

- Agent runs record the skill versions each model call carried for the first time in its segment, as a `skill_usage` step before the call: skill and source uid, version digest, identifier, role (instruction, process, context), inclusion (composed, loaded, carried) and the approval that held. A load is recorded as loaded and, at the next call, as passed; a skill that is only attached or only offered for loading is not recorded. The record holds no skill text, keeps its entries unchanged at every privacy level and after the run ends, and shows in the run timeline (ADR-321).
- `RunTrace::recordSkillUsage()` (`@api`, additive): the step the loop records the skill usage with (ADR-321).

### Fixed

- The A2A tokens module shows a revoked or switched-off technical client as disabled and offers "Enable and generate token" in place of "Generate token": a token for a disabled client was issued all the same and answered `401`. Issuing never enables a record by itself; the server refuses a token for a disabled record unless the administrator confirms the enabling, which needs a technical backend user the server accepts (enabled, within its start and end time, not an administrator) and is logged in the token audit like the other actions. `nrllm:a2a:client:token` warns on stderr when it issues a token for a disabled record (ADR-294).

- Queries that failed on PostgreSQL work there now. The indexed_search retrieval backend lost every search ("missing FROM-clause entry for table ig"), because the query builder quoted its table aliases in some places and not in others; the aliases are now lower case. The page tree of a batch and the user budget windows compared a column with `PHP_INT_MAX`, which PostgreSQL refuses for an integer column; the doktype bound is now left out when there is none, and an unset budget window counts from after the upper bound. A uid outside the 32-bit range from a request (toggling a model or provider, an MCP server action, the tool playground, the `a2a` command) is now "not found" instead of a database error. A second projection of the same A2A task revision no longer aborts the transaction on PostgreSQL. Six hash columns are `varchar(64)` instead of `char(64)`, so an empty hash no longer reads back as 64 spaces on PostgreSQL; run the database compare after the update ([#1420](https://github.com/netresearch/t3x-nr-llm/issues/1420)).

- A write to a page or record with a translation, under the scope of an assignment that admits the default language only, is no longer an error. Core adds an entry for every translation to each such write, with the fields it keeps equal in all languages; the scope refused that entry, so the A2A page metadata skill reported a description of a translated page as not saved while its draft was stored. The entry is now left out when the run's write names none of those fields, also for a translation made from another translation, and the translations stay as they are. A write that names such a field needs the languages of all translations in scope. A page with a file in a synchronised file field (`media`, `og_image`, `twitter_image`) of the page or of a translation that follows it is still refused under such a scope (ADR-295).
- The `writes` artifact of an A2A task also lists, in a block of its own, the records a tool call that ended in an error wrote all the same, for example the in-scope part of a call the scope partly refused, and says when that list may be incomplete. It said "No write was executed." beside a stored draft (ADR-295).

## [0.50.0] - 2026-11-17

### Upgrading from 0.49

- Run the database analyzer: answers to a remote agent's question are journalled with the new column `tx_nrllm_a2a_send.continues_send_uid` (default 0), which keeps them out of the delegations a run may make. The first `nrllm:a2a:poll` after the update sends one `CancelTask` for each earlier delegation whose remote task was left asking a question by a run that has ended.

- Run the database analyzer: the inbox of the FAL adoption adds the column `tx_nrllm_a2a_profile.fal_inbox_folder` (default empty). Existing publication profiles adopt no client file until an administrator names a non-public inbox folder, lists `adopt_client_file` among the tools of a profile that may write, enables the tool in the tool management and gives the client's technical user a writable file mount on the folder with the permissions to add files and write folders.

- With nr-mcp-agent installed, update it to 0.39.0 or later to get the delegation tools of remote A2A agents in its runs; with an older version none are offered, as before.

- Run the database analyzer: the tool audit trail adds the table `tx_nrllm_tool_audit`. Switches made before the update were not recorded.

- `AgentRunRepositoryInterface::recordAnswer()` takes an optional third parameter `?string $whileClaimedBy`, and the interface is now marked `@internal`. An implementation outside this extension has to add the parameter.

### Added

- A2A server role: a run stores a file its client sent with the task in FAL (spec 051 A2A-FILE6, ADR-305), behind `a2a.files.enabled`. The tool `adopt_client_file` (group `files`, ships disabled, offered by a profile that may write) takes the number of the client's file and writes it only into the folder the publication profile names in the new field "Inbox folder for client files" (`fal_inbox_folder`, a combined identifier such as `2:/a2a-inbox/`); without a folder nothing is adopted. A public target (a storage marked public, a `Local` storage with a relative base path or an absolute one inside the web root as written or resolved, a folder linked into the web root, the processing folder or a `_recycler_` folder, or a storage without a record) is not stored when the profile is saved and is refused again at each call. The client's technical backend user writes, with its own file mounts and file permissions, and every call waits for the approval of a person of this installation; a call that cannot be written is refused before the approval is asked. The approval card shows the client's file name, the stored name, the type, the size, the start of the digest and the inbox folder; when these read differently at execution, the file is not stored and the run asks again (ADR-184). A name already taken is never overwritten: the new file is renamed and the existing file keeps its bytes and its record. The file keeps the client's name without any path and without Unicode format characters, with the extension of its checked type. Nothing references the adopted file; it takes effect only when an editor uses it in a workspace record. The task's `writes` artifact names the new `sys_file` record in workspace 0, because a table without workspace versions has only its live row.
- `ToolExecutionContext` (`@api`) gains the optional constructor parameter and readonly property `approvedPlan` and the method `withApprovedPlan()`: the structured plan the approver saw for the call that runs now (`PreviewPlanInterface`), set by the tool loop only while it carries out an approved call whose preview did not fail (ADR-184). `adopt_client_file` writes only into the approved folder under the approved name. Additive: existing callers are unaffected.

- A2A server role: a `WORKING` task whose run waits for an approval in the backend carries the status message "The task is waiting for an approval in TYPO3.", and one whose run waits for a remote agent "The task is waiting for a remote agent."; the message is gone once the run goes on. It names no approval, agent or id, and reaches `GetTask`, `ListTasks`, the stream and push notifications like any other change of the task (ADR-310).

- Tools module (AI > Operation > Tools): every switch of a tool or a tool group that changes its state is recorded in the new append-only table `tx_nrllm_tool_audit` with the time, the tool or group name, the state before and after, and the administrator (in switch-user mode also the administrator who switched). A switch to the state a tool or group already has records nothing. The trail follows the skill audit trail (ADR-061) and is purged by `nrllm:privacy:purge` under the new retention setting `privacy.retention.toolAudit`.

- `AgentRuntimeInterface::cancelIfWaitingForDependency()` cancels a run only while it waits for an external dependency, such as a remote agent's task, and asks that task once to cancel where its reference can be read. A run that a continuation already claimed is not cancelled; the result names its status. Only the run's initiator or an administrator may call it (ADR-281, amendment of 2026-11-17).

- Two A2A domain handlers for editorial texts used outside TYPO3: `nr_llm.editorial_text` writes a text and `nr_llm.editorial_check` checks a text the client sends without generating one. The final answer of their runs is checked after the loop and before the result is stored, against the term lists and the rule-set judge of the profile's configuration, also when it is short and also when the run only read; a blocking result stops the task as failed. The check is kept as a run event without any passage of the text, and the pipeline judge leaves the answer of such a run to this check, so each text is judged once (ADR-302).

- An editorial A2A task (`nr_llm.editorial_text`, `nr_llm.editorial_check`) carries a second artifact `report` with one data part beside the content artifact, which holds only the text as one text part: the check's status, findings and reasons, the digests of the checked and of the delivered text (a text other than the checked one is reported as not checked), the rule state at the start and at the check, and an editorial state (`draft`, `needs_revision`, `needs_human_review`) apart from the task state. Passages follow the answer level. A task the check stopped carries the report and the status text "The editorial check stopped the text." (ADR-301).

- Run timeline: a provider-call row shows `reportedModel`, the model the provider named on its answer, where it differs from the model the call was sent to (for example an alias resolved to a dated snapshot). Read from the existing `response_model` telemetry column; no schema change (ADR-320).

### Changed

- The site settings documentation says how the backend AI chat (nr-mcp-agent) treats `nrllm.configuration`: it runs a page's conversation on the site's configuration instead of its Task's and refuses one whose model cannot call tools, and a Groq model needs *Tool Use* ticked by hand because Groq reports no capabilities.

- A run that delegated a step to a remote A2A agent no longer hands the remote's question (`TASK_STATE_INPUT_REQUIRED`) to the model. The run waits for an answer from the backend user who started it, in the waiting runs' input form, and the answer goes to exactly the remote task that asked; administrators and holders of the approval grant who did not start the run cannot answer. `TASK_STATE_AUTH_REQUIRED` is waited out until the delegation's maximum wait and never answered; nothing but GetTask is sent (ADR-311).

- `AfterAiRecordWrittenEvent` names workspace 0 for a write to a table whose TCA is loaded and keeps no workspace versions (no `ctrl.versioningWS`), whatever workspace the acting user wrote from: such a table has only its live row. The writes artifact of an A2A task reads the event and so names an adopted `sys_file` as live. No writer before `adopt_client_file` wrote such a table from a draft workspace.
- A previewing tool can name its plan as structured data (`PreviewPlanInterface`, internal). The loop stores the plan with the preview in the run's suspended state, the ADR-184 comparison treats a changed plan like changed lines, the approvals inbox decides who may read the stored preview on the plan instead of the call's arguments, and the approved call receives it. `adopt_client_file` names its canonical inbox folder and the exact stored name there.

- Outbound A2A delegation tools are offered on an installation with nr-mcp-agent 0.39.0 or later: that release follows a chat run that waits for a remote agent and shows the answer the run keeps after its resume. With an older nr-mcp-agent they stay withheld.

- A run that completes after an approval, an answered question or a remote agent's answer now keeps its answer like a queued run, also when it has no origin (a backend chat); a queued run without an origin now keeps its answer too. The privacy level applies as before: `none` keeps nothing, `redacted` keeps the redacted text, and the answer is sealed and purged with the run. It is readable by the run's initiator, administrators and service accounts holding `agent:read` (ADR-234, amendment of 2026-11-16).

### Fixed

- The comment of the site set `netresearch/nr-llm` and the site settings page no longer say that the site settings are read whether or not a site depends on the set, and the A2A server page now warns about dotted keys. Without the set, `settings.yaml` is read only in the nested form; a dotted key such as `nrllm.a2a.baseUrl` is stored with its dots escaped and is not read, so a site that writes dotted keys has to depend on the set.

- A scoped write (ADR-295) whose transaction the database commits before the call ends, which happens when a DataHandler hook flushes a cache on the database backend and so runs a `TRUNCATE` on MySQL or MariaDB, is now reported as written. Before, the call was reported as "NOT committed as such", and the `writes` artifact of an A2A task said that no write was executed, although the draft was stored. A marker row in `sys_registry` now tells a commit by the database apart from a rollback or a lost connection (NEXT-240).

- The group toggle in the Tools module rendered its `class` and `data-enabled` attributes as raw Fluid (`{f:if(...)}`). The button had no colour, and because the script never read `data-enabled="1"` it always sent "enable", so "Disable group" could not disable a group. The template now resolves the group's state into a variable before the inline condition.

## [0.49.1] - 2026-11-16

### Upgrading from 0.49

- Run the database analyzer: the recipient approval of the FAL export adds the column `tx_nrllm_a2a_profile.send_fal_files` (default off). Existing publication profiles send no FAL file until an administrator switches it on, lists `send_fal_file` among the profile's tools and enables the tool in the tool management.

### Added

- A2A server role: a run sends a file from FAL with its task's result (spec 051 A2A-FILE6, ADR-284), behind `a2a.files.enabled`. The tool `send_fal_file` (group `files`, ships disabled) takes a `sys_file` uid and sends the file only when the task's publication profile approves its clients as recipients (the new field "Send FAL files to clients", read at each call) and the client's technical backend user reaches the file through its file mounts and file permissions (`FalStorageGate::isFileAccessible()`). A task kept below the `full` answer level sends no file, and the tool refuses instead of registering one. A file outside those mounts, an unknown uid and a run without a user get the same answer. The file must be at most `a2a.maxRawPartBytes`, of one of the five types and pass that type's check; it goes out like every file a task sends, inline or as a protected download, and the model reads its id, never its content. Sending the same file again in a task adds nothing. While files are on, a skill that lists the tool and approves its clients lists the five file types among its output modes on the agent card. Taking a file a client sent into FAL is not offered.

### Changed

- A master-key rotation reads an A2A file again with a locking read before it rewraps it, so a file a privacy scrub emptied during the rotation stays empty also when a caller runs the rotation in a REPEATABLE READ transaction that has read before. `vault:rotate-master-key` runs in READ COMMITTED and was not affected.

### Fixed

- FAL tools limit a backend user's file mounts to those its draft workspace names, as core does: the storage gate took the mounts of the user and its groups only, so a file of a group mount the workspace leaves out was reachable, through `send_fal_file` also for an A2A client pinned to such a workspace.

- A delegating run that registers a push callback takes its first look and its suspension at one instant. They were taken one call apart, so the poller's first look could be due one second later than a callback's rule assumed (spec 051 A2A-PUSH8).

## [0.49.0] - 2026-11-16

### Upgrading from 0.48

- Run the database analyzer: the A2A file store adds the table `tx_nrllm_a2a_file` and the column `tx_nrllm_a2a_task.input_manifest`. Nothing changes until `a2a.files.enabled` is switched on; with it off the server still accepts `text/plain` text only and the agent card lists `text/plain` for every skill. The input modes of an A2A publication profile are now a choice of five media types instead of a read-only field; existing profiles keep `text/plain`. While files are on, the largest A2A request grows by the base64 size of `a2a.maxRawPartBytes` (6.7 MiB at the default); check the body size limit of every proxy and of PHP (`post_max_size`) in front of the endpoint.
- Run the database analyzer again: the files a task sends add the columns `tx_nrllm_a2a_file.direction` (existing rows are inbound files, the default `in`) and `tx_nrllm_a2a_task.endpoint`. A task accepted before this change has no endpoint recorded; a file it sends that does not fit inline is named in a text part instead of a download URL.

- Run the database analyzer: the push receiver adds the tables `tx_nrllm_a2a_push_registration` and `tx_nrllm_a2a_push_inbox`. Client push is off by default; switching `a2a.client.push` on needs `a2a.client.pushSite`, the identifier of a site whose A2A base URL remote agents can reach, and opens `POST <base>/push` on it, whether the server role is on or off. Keep scheduling `nrllm:a2a:poll`: it reads the task after a callback and stays the repair path.

- Run the database analyzer: stage 5b adds the tables `tx_nrllm_a2a_push_config` and `tx_nrllm_a2a_push_outbox`. Push is off by default; switching `a2a.server.push` on lets each client make the installation send HTTP requests to webhooks it chooses, within the address guard and `a2a.push.allowedHosts`. Schedule `nrllm:a2a:poll` at least once a minute when push is on: it delivers the notifications.

### Added

- A2A server role: inbound file parts (spec 051 stage 5c, ADR-284), switched off by default (`a2a.files.enabled`). A message may carry `raw` parts of `text/plain`, `application/json`, `application/pdf`, `image/png` and `image/jpeg` for a skill that lists the type among its input modes, and `url` parts from the hosts listed in `a2a.files.allowedHosts` (empty, the default, admits none): the URL passes the address guard when the task is accepted, and the worker fetches it before the run starts through the guard again, pinned, without credentials or cookies, following no redirect, and stores the checked copy, which is never fetched again; each file is checked against its type before it is stored, but only after the skill, its input modes and the client's limits allow the message, and the images of one message may hold at most 16,777,216 pixels together, read from their headers before any is decoded (`-32602`; a fetched image beyond that fails the task), and archives, HTML, SVG and every other type are refused with `-32005`. `a2a.maxRawPartBytes` (default 5 MiB, at most 8 MiB, so that a sealed file fits into one database packet) bounds the decoded bytes of a file and of a message, with the base64 text measured before it is decoded (`-32602`). Files go into a private, sealed store (`tx_nrllm_a2a_file`), never into FAL; the worker checks a task's files against the list recorded at acceptance before the first model call and fails the task when one is gone, changed, unapproved or expired, or when files were switched off since the task was accepted. The run receives text and JSON as text, an image as an image for a vision model, and a PDF as a line naming it. When a task ends, its input files keep their record but lose their bytes and URL, and a `url` part not fetched yet is refused, so a fetch still running stores nothing. Files go with their task's run purge and after `a2a.files.retentionHours` (default 168) with `nrllm:privacy:purge`.
- A2A server role: files a task sends (spec 051 A2A-FILE5, ADR-284), behind `a2a.files.enabled`. When the run completes, each file the task registered becomes an artifact of its own: inline as `raw` while the files fit together into `a2a.maxInlineArtifactBytes` (default 256 KiB, at most 512 KiB), otherwise as a `url` to `<endpoint>/files/<file id>` below the A2A endpoint the task was accepted at. The download takes the client's bearer token, or a capability URL from `POST <endpoint>/files/<file id>/capability` that reads that one file of that one client for 15 minutes without the token; a capability URL is a transferable bearer right, and it stops working on expiry, a new client token or a disabled client. A failed capability is logged and counted per source address like a failed bearer token, under the same limit. The capability sits in the query string and can end up in the access logs in front of the endpoint. A file is served only while the task's artifacts, read at the run's current answer level, still name it, and an unknown, foreign or expired file answers 404. A run kept at the `redacted` level sends no file. Nothing produces such a file yet: the FAL export is not built.

- Invocation rule `page_metadata_contract` (ADR-297, spec 055 PC1 to PC3 and PC6): a write of the A2A page metadata skill must aim at the requested row and set only the requested fields, within fixed lengths, or it is refused before its approval. The refusal is logged as `invocation_denied`.

- A write of the A2A page metadata skill is bound to the proposal a check judged (ADR-298, spec 056): the new read-only builtin `check_page_metadata` (group `editing`, ships disabled) takes exactly the arguments of `update_page_metadata` and checks them against the task, and the invocation rule `page_metadata_binding` lets the write run only when its arguments are those of the latest passed check and the checked fields of the row are unchanged since (`proposal_not_checked`, `changed_since_check`). It replaces the read-first rule and the `tstamp` comparison. A profile of the skill must now grant `check_page_metadata` as well.
- Public API (ADR-298): `InvocationDigests` computes keyed digests of a call's arguments and of a record state, `ObservedState` carries such a state, `ToolResult::withObservedState()` and `ToolResult::$observedState` report one, and `ToolInvocationHistory::append()` takes two optional digests that an entry stores as `arguments` and `state`. Stored histories without them keep loading.

- A2A skill handler `nr_llm.page_metadata.v1` (ADR-296, spec 055): a client sends `{"page", "language", "fields"}` as JSON, the request is checked before a task exists, and the run writes the named metadata of that page in that language as a draft, bound to the scope of the request (page, table `pages`, language). The first starter of a run that sets the scope of an assignment.

- A2A push notifications in the client role (spec 051 stage 5b, A2A-PUSH6 to A2A-PUSH8, ADR-285). While the new extension setting `a2a.client.push` is on and `a2a.client.pushSite` names a site with an A2A base URL, a delegation to a remote agent whose card declares `pushNotifications` registers a callback with `CreateTaskPushNotificationConfig`: the URL `<base>/push` and a random callback credential as `Authorization: Bearer`, stored as prefix and SHA-256 hash only. After the registration the task is read once with `GetTask`. The endpoint accepts a plain `StreamResponse` without `A2A-Version`; a missing or wrong credential, or one for a remote agent record that is disabled or deleted, is 401 and stores nothing, `X-A2A-Notification-Token` is ignored, a body above `a2a.client.maxPushBytes` is 413, and the inbox is bounded per delegation (`a2a.client.maxPushInboxPerTask`) and in total (`a2a.client.maxPushInbox`), 429 over a bound. A stored callback, sealed, only brings the next `GetTask` of `nrllm:a2a:poll` forward, never closer than the record's minimum poll interval after the last look; `GetTask` as the run's owner decides the state, and the look deletes the callbacks received until it began, so the inbox bounds also bound what is stored. The registration closes when its delegation resolves, with the remote's result or at the deadline, also when the run then waits for another delegation. A create with an unknown outcome is never sent again.

- A2A push notifications in the server role (spec 051 stage 5b, ADR-285). While the new extension setting `a2a.server.push` is on, the agent card declares `pushNotifications`, and a client can register webhooks for its own tasks with `CreateTaskPushNotificationConfig`, `GetTaskPushNotificationConfig`, `ListTaskPushNotificationConfigs` and `DeleteTaskPushNotificationConfig`, or embed one in `SendMessage`. A webhook must be https and pass the address guard, with host lists of its own (`a2a.push.allowedHosts`, `a2a.push.deniedHosts`). The Bearer credential and the token are stored sealed and the credential is answered masked. Each task event writes one delivery job per config in the transaction that writes the event; `nrllm:a2a:poll` delivers them, never a request. A delivery is a `{"task": …}` `StreamResponse` with the credential in `Authorization`; 2xx acknowledges, timeouts, 429, 502 to 504 and redirects are retried up to eight times per config with a backoff that a newer event of the config continues, 401 and 403 pause the config, 404, 410 and a refused address stop it. One run of `nrllm:a2a:poll` claims no delivery after 30 seconds and takes at most 10 deliveries per client, the clients taking turns. Administrators see the configs and their state in the List module (`A2A Push Config`, root level).

- `describe_fal_asset`, a read tool in the `files` group that non-admins may use: it returns the title, alternative text, description, width and height of one file inside the acting user's file mounts, plus copyright, creator, source, publisher and language where EXT:filemetadata is installed. A field the user holds no field permission for reads "withheld", an empty one "not set"; a file outside the mounts and a missing uid get the same answer. `read_fal_asset_meta` stays admin-only (ADR-303).

- A text for use outside TYPO3 can be checked against the rules of a configuration with the new internal `ExternalTextCheck` service: forbidden and required terms and the rule-set judge apply at every length and to the strings of a JSON text, and the report states `passed`, `violation`, `not_checked` or `failed` together with the digest of the checked text and of the rule state. A text no rule applies to is reported as not checked. The trust-zone rule of the rule-set judge now lives in one class shared by the guardrail and the new service (ADR-300).

### Security

- A queue worker no longer lets a run reach files through a mount or permission an administrator removed after an earlier run of the same user, and no longer lists for one user the storages of the user asked before: the file gate's per-user storages are reset before and after each queued or polled run, and the storage list is read for the user passed in rather than from core's cached mount records.

## [0.48.0] - 2026-11-15

### Upgrading from 0.47

- Run the database analyzer: stage 5a adds the table `tx_nrllm_a2a_stream_slot`. The A2A server now declares `streaming` on its agent card while the new extension setting `a2a.server.streaming` is on, which is its default; switch it off to keep the card and the methods as they were. A stream holds a PHP-FPM worker while it is open: size `a2a.server.maxStreams` (default 8) to the pool, and check that the proxies in front of PHP-FPM pass a `text/event-stream` response on as it is written.

### Added

- A2A streams in both roles (spec 051 stage 5a, ADR-283). The server answers `SendStreamingMessage` and `SubscribeToTask` with Server-Sent Events read from the task's event journal: the task first, then only later stored changes, artifacts whole and only after the run finished and passed its output checks. A stream closes at a terminal state or `INPUT_REQUIRED`, stays open after `AUTH_REQUIRED`, ends after `a2a.server.streamMaxSeconds`, and never cancels its task. Streams have their own capacity per task, per client and per installation (`STREAM_CAPACITY_EXHAUSTED`). The client gains `A2aClient::sendStreamingMessage()` and `A2aClient::subscribeToTask()` and `nrllm:a2a:send --stream`, for agents whose card declares streaming; a delegating run keeps polling.

## [0.47.0] - 2026-11-14

### Upgrading from 0.46

- Run the TYPO3 database schema update: `tx_nrllm_configuration` gains `require_assignment_scope` and `assignment_scope_max_depth`. Both are off by default and change nothing for an existing configuration, so no other step is needed.

### Added

- A run can be bound to the scope of its assignment, and every write is checked against it (ADR-295, `Documentation/Administration/AssignmentScope.rst`). `AssignmentScope` names page subtrees (a page and a depth), single records, and optionally the tables and languages the run may write. A starter sets it on the acting identity with `AiActorContext::withAssignmentScope()`; it is stored with the run like the workspace, so a queued, suspended or resumed run keeps it, and nothing the assistant sends can widen it. Two new configuration settings, both off by default and changing nothing for an existing record: `require_assignment_scope` refuses every write of a run that has no scope, and `assignment_scope_max_depth` caps how far below a scoped page a run may write. The scope is checked three times. `RequireAssignmentScopeRule` reads what a write tool says it will touch (the new `ScopedWriteInterface`, implemented by all built-in write tools) before the approval card, a DataHandler hook refuses, while a call runs, a write outside the scope, including those of a hook of the installation, the child records of an inline relation and the subpages a page delete takes along, and after the call the loop reads back what the DataHandler wrote and rolls the call back, in one database transaction, when something lies outside the scope. Inline children inside a flex form field are not inspected by the hook, a write that bypasses the DataHandler is not checked after the call, and a rollback does not take back files or what a hook calls out to (see the known limits in ADR-295). A refused write is an error result that names what was refused, and the `tool_changes` step of the run carries a `refused` list. A tool that changes things outside TYPO3 (MCP, remote agents) and a write tool that states no targets are refused while a scope applies. `AiActorContext::backendUser()` gains an optional trailing parameter, `ToolInvocationDecision` an optional `refusals`, `ObservedChangeSet` an optional `refused`.

## [0.46.1] - 2026-11-14

### Fixed

- The "Technical backend user" select of an A2A client record no longer fails on MySQL and MariaDB: the `ORDER BY` of its `foreign_table_where` no longer quotes identifiers with `{#...}`, which TYPO3 does not split off there and which ended up inside the `WHERE` clause. Present since 0.45.0.

## [0.46.0] - 2026-11-13

### Upgrading from 0.45

- Run the database schema update: `tx_nrllm_a2a_client` gains the column `self_service`, and `be_groups` the columns `tx_nrllm_a2a_allow_live`, `tx_nrllm_a2a_max_expiry_days`, `tx_nrllm_a2a_allow_no_expiry` and `tx_nrllm_a2a_profiles`. Existing client records keep working unchanged; no group holds the new permission `a2a_token_self_service` until an administrator grants it. An editor reaches the module "A2A tokens" only when it is ticked in the group's module list.

### Added

- A2A tokens from the backend ([ADR-294](Documentation/Adr/Adr294AnEditorMayIssueA2aTokensThatActAsThemselves.rst), amends ADR-280): the module "A2A tokens" lets an administrator generate or rotate the token of a client record, see every record with owner, expiry and the time of the last task, and revoke any of them. The token is shown once, in the response of a route-token-protected AJAX action; every issuing, rotation and revocation is logged (level INFO, in the file `typo3_nrllm-a2a-token-audit_*.log`) with the actor and the record, never the token. `nrllm:a2a:client:token` stays.
- Editor self-service for A2A tokens: an editor whose backend group holds the new permission "Issue A2A tokens for my own account" (`a2a_token_self_service`, held by no group after installation) creates tokens that act as their own account, and sees and revokes only their own (at most ten active tokens each). The limits are fields on the backend group, all strict by default: tokens run in a draft workspace (live only when the group allows it), expire within 90 days (maximum settable up to 730 days; no expiry only by an explicit choice) and may call only the A2A profiles the group lists, by default none. The limits are enforced when the token is created and again on every request and every start or resume of a run, so a token loses what its owner's groups stop allowing. A token bypasses MFA and passkey login; the user documentation says so and names OAuth 2.0 Authorization Code as a possible later step.

## [0.45.0] - 2026-11-13

### Upgrading from 0.44

- Schema: the table `tx_nrllm_a2a_write` is new (the writes of a writing A2A task). Run the database analyzer.
- An A2A client answers a task only when its technical backend user may run the tool that asked; enable `ask_choice` in the tool management for profiles that ask questions.

- Run the database analyzer: stage 3 of A2A adds the tables `tx_nrllm_a2a_client`, `tx_nrllm_a2a_profile`, `tx_nrllm_a2a_dedup` and `tx_nrllm_a2a_wait_slot`. The server role is off until `a2a.server.enabled` is set and a site names `nrllm.a2a.baseUrl`. It accepts a task only while a worker can be shown to run: a `messenger:consume` consumer, or `nrllm:agent:work` scheduled every minute with a time limit below the minute, for example `--time-limit=50`; the server counts a worker only while its last heartbeat is less than two minutes old, and a run that takes longer writes the heartbeat at its steps. Keep `a2a.server.blockingWaitSeconds` (default 20) below the read timeout of every proxy in front of PHP-FPM.

### Added

- A2A server, stage 4 of spec 051: a task whose run asks the client a question (`ask_choice`) is `INPUT_REQUIRED` with the question as its status message, and the client answers with a `SendMessage` that names the task. The answer is checked like one from the backend, stored durably and carried out by the worker; the request runs nothing. Every resume of an A2A task checks the client record, its technical user, its workspace and the skill again.
- A publication profile can be marked *May write*: its runs may use the profile's writing tools, which write drafts into the calling client's pinned draft workspace only, and the task's result lists the writes that were executed.
- A decision on a waiting run can be stored durably and carried out by the queue worker (`DurableDecisionIntakeInterface`, ADR-281): it makes the checks of `approve()` and `submitInput()`, and the two paths cannot both win one pause.

- A2A server, stage 3 of spec 051: a site that names an A2A base URL in its settings (`nrllm.a2a.baseUrl`) answers registered A2A 1.0 clients over JSON-RPC once the server role is switched on (`a2a.server.enabled`). It publishes an agent card at `<base>/.well-known/agent-card.json` with one skill per public publication profile (`tx_nrllm_a2a_profile`) and answers `SendMessage`, `GetTask`, `ListTasks` and `CancelTask`. A client is a record (`tx_nrllm_a2a_client`) with a bearer token that `nrllm:a2a:client:token <uid>` issues and that is stored as a hash; its tasks run as its technical backend user in its pinned workspace, queued for the worker. The first domain handler, `nr_llm.text`, runs the client's text through the profile's LLM configuration with read-only tools and returns the answer as a text artifact.
- `nrllm:agent:work` records each tick as a heartbeat of transport `sweep`; `nrllm:agent:status --transport=sweep` shows it.

- A configuration can require a draft workspace for changes (`require_draft_workspace`, off by default; ADR-293). With it on, a write by a run that does not work in a draft workspace is refused before an approval card is shown and again right before the call runs, administrators included; the refusal tells the editor to switch to a draft workspace and send the request again. It is the first built-in invocation rule (`RequireDraftWorkspaceRule`). Invocation rules may opt in to being asked before the card through the new marker `PreApprovalInvocationRuleInterface`, and `ToolInvocationDecision` takes an optional `explanation`.

- Run steps: a call that wrote records a `tool_changes` step listing the records the DataHandler runs of that call wrote (table, uid, action, workspace, live uid, language, hidden flag, restrictions, and whether it is the tool's target), also when the tool then fails, together with `ObservedChangeSet::tryFromEventPayload()` for readers of `AgentRuntimeInterface::events()` (ADR-292). The list says what DataHandler runs reported and never that it is complete.
- Approval card: `PendingCallView` states `workspaceId`, `workspaceTitle` and `language` as values; `PendingLanguageInterface` lets a tool that takes a target language name it (ADR-292).

### Changed

- nr-llm requires nr-vault 1.5.1 or later. From that release the shared secret-pattern catalogue masks TYPO3 workspace preview tokens (`ADMCMD_prev=<token>`), so every nr-llm redactor and error-message sanitizer that reads the catalogue masks them too.

- A tool call that fails after it wrote now answers the model with the records it changed before it failed (ADR-292); the answer is the same as before when it changed none.

### Fixed

- A2A task view: a bound run that fails, is cancelled, ends while it waits, or is claimed by a worker now reaches `tx_nrllm_a2a_task` in the same transaction; before, only its completion did.

- Queue worker: `nrllm:agent:work` and the Messenger handler of a queued run on the command line set `EXEC_TIME`, `SIM_EXEC_TIME`, `ACCESS_TIME`, `SIM_ACCESS_TIME` and the `date` aspect before every run, so records and history rows written by a later run of one tick carry that run's time and not the time the tick started.

- A2A task store: at the `redacted` answer level a string under a structural member (`messageId`, `contextId`, `role`, `state`, `kind`, `mediaType`, extension URIs) is kept only in the member's protocol form, and any other string goes through the level's text redaction; a part's `mediaType` of another form is dropped. Before, such a string was kept unchanged whatever it contained.

- Secret-shaped strings, including TYPO3 preview tokens (`ADMCMD_prev=<token>`), are now masked with the shared secret catalogue on paths that skipped it: the `probe_url` report, the `get_last_exception` report, MCP tool results and failure messages, A2A delegation (the message sent, the remote answer and the failure reasons), the Responses API failure message, specialized-service error messages and log lines, the provider connection test message, the stored conversation transcript, the Tool Playground guardrail reason, and embedding input (through the input guardrails, like every other prompt). The approval card of `fetch_external_url` still shows the real URL to the approver.

## [0.44.0] - 2026-11-12

### Upgrading from 0.43

- Run the database analyzer: stage 2 of the A2A client adds the tables `tx_nrllm_a2a_task` and `tx_nrllm_a2a_event` and four columns to `tx_nrllm_a2a_send`. Schedule `nrllm:a2a:poll` once agent runs should delegate to remote agents. A consumer that reads the run status and treats "not waiting for a person, not running, not queued" as finished must learn `waiting_for_dependency`. While nr_mcp_agent is installed no delegation tool is offered: no nr_mcp_agent release handles the new status yet, so this release cannot name a compatible version.

- nr-llm requires `netresearch/nr-vault` ^1.5 (was `^0.16.0 || ^1.1`): the A2A client pins its requests to the checked addresses with `PinnedAddressHttpClientInterface`, which nr-vault 1.5.0 introduced. Run `composer update netresearch/nr-vault` with the update.

- `be_groups` gains the column `tx_nrllm_usage_visible_groups`; run the database analyzer after the update. Existing groups keep it empty, so the group usage view shows no other user's usage until an administrator grants `usage_view_groups` and assigns groups (ADR-277).

- Run the database schema update: `tx_nrllm_configuration` gains `rule_judge_mode`, `rule_judge_tags` and `rule_judge_configuration` (ADR-288). Until then nothing changes, as the judge is off by default.

### Added

- A2A runtime, stage 2 of spec 051: an agent run can delegate a step to a skill of a remote A2A agent through a tool per enabled record and card skill (`a2a_<agent>_<skill>`). An accepted remote task suspends the run in the new status `waiting_for_dependency` (`AgentRunStatus::WAITING_FOR_DEPENDENCY`, outcome `AgentRunOutcome::AWAITING_DEPENDENCY`); `nrllm:a2a:poll` continues it with the remote's result, or with a timeout after the record's maximum wait, and cancelling the run cancels the remote task once. The runs inbox lists waiting runs in a section of their own, and `nrllm:agent:status` counts them (`waiting_for_dependency`).
- A2A task store for the server role of the next stage: `tx_nrllm_a2a_task` keeps a task's result in the transaction that completes its run, at the run's answer level, and `tx_nrllm_a2a_event` journals its states after the commit.

- A2A client, stage 1 of spec 051: register a remote agent that speaks Agent2Agent 1.0 over JSON-RPC (`tx_nrllm_a2a_agent`), import its agent card with `nrllm:a2a:import`, and send it a message with `nrllm:a2a:send` and read the task later with `nrllm:a2a:get`, or through the `A2aClient` PHP service. Every message is journalled before it leaves (`tx_nrllm_a2a_send`); a message whose outcome is unknown is never sent again. Requests go through the address guard under the new egress group `a2a_agent`, with host lists of their own (`a2a.client.*`), pinned to the checked addresses through nr-vault's `PinnedAddressHttpClientInterface` (netresearch/t3x-nr-vault#521).

- **A head editor can see the AI usage of the backend groups assigned to him, without being an administrator (ADR-277).** The new grant `usage_view_groups` (`BackendUserGrant::USAGE_VIEW_GROUPS`) and the new backend group field *AI usage visible for groups* (`be_groups.tx_nrllm_usage_visible_groups`) open the new module *AI > AI usage of my groups* (`nrllm_groupusage`). It shows the KPI tiles, the trend, the breakdowns by provider, model, service and calling extension, and the per-user table with budgets, counted only over the members of the assigned groups: users in an assigned group or in a group that includes it as a subgroup, without administrators, `_cli_*` users and disabled, deleted or expired users. It has no export, no billing report and no AJAX endpoint. `UsageAnalyticsServiceInterface` gains `forUsers()`, which restricts every report to a list of backend users and counts nothing for an empty list. The KPI tiles, charts and tables of the Analytics module moved into shared partials. The Analytics index action now refuses a non-administrator itself, as the billing report and export already did. The feature shows personal cost data of other users; it is off until an administrator sets both the grant and an assignment, and the documentation asks the operator to clear it with the works council and the data protection officer first. The API surface snapshot gains the enum case; the change is additive.

- A caller can name further configurations whose term lists screen a call besides the lists of the configuration it runs on: `withGuardrailConfigurations()` on every option object. The lists are joined, a ban of either one blocks with one message, and the value survives a run that pauses for an approval or an answer (ADR-290). The backend AI chat uses it so that a site with its own configuration keeps the chat's bans.

- EXT:autotranslate can translate through nr-llm: its setting `translatorClass` names `Netresearch\NrLlm\Integration\Autotranslate\AutotranslateTranslator`, which sends its texts in one batch to the nr-llm translator in the new setting `autotranslate.translator` (the language model when empty), keeps rich text as HTML, refuses a blank or cut-off answer, and one of markup without visible text, instead of storing it, and on the command line reads the provider key as `worker.technicalBeUserUid`. A page or content element it machine-translated gets the AI-written marker and, with b13/ai-label, the AI-modified label, stored with the text ([ADR-289](https://github.com/netresearch/t3x-nr-llm/blob/main/Documentation/Adr/Adr289AutotranslateTranslatesThroughNrLlm.rst)). The API surface snapshot gains the class; the change is additive.

- The rule-set judge applies to the further configurations a caller names with `withGuardrailConfigurations()` as well: each one with its judge on is judged with its own rule set by its own judging configuration, and the strictest mode decides, block over report over off. The same rule broken at the same passage is reported once (ADR-290).

- A configuration can have its texts checked against a rule set by a second, small model (ADR-288). The rule set is the snippets carrying the selected tags, one rule per line; the judging model is a configuration the administrator chooses. Mode `report` delivers the text with a hint that quotes the broken rule and the passage; mode `block` stops it like a term list and quotes both, and also stops it when the check gives no usable answer. Off by default; one call per finished text, timeout capped at 20 seconds. Hints reach callers in `CompletionResponse::$metadata['guardrailHints']` and as the return value of a stream (`GuardrailHint::fromMetadata()`, `GuardrailHint::fromStreamReturn()`); `GuardrailResult::allowWithHints()` and `StreamAnnotatingGuardrailInterface` let other guardrails report the same way. Additive API: `GuardrailResult::allowWithHints()`, the optional `$auditReason` of `GuardrailResult::deny()` (what the governance log stores instead of the editor's sentence), the `GuardrailHint` value object, `StreamAnnotatingGuardrailInterface`, the `RuleJudgeMode` enum and the `ruleJudge*` accessors of `LlmConfiguration`. In the AI chat and editor actions the judge checks what a writing tool would store. A caller that gets no response object receives the hints through `GuardrailHintCollector::capture()`; the AI task module and the tool playground show them. `GuardrailViolationException::storableMessage()` gives a refusal without the quoted passage for consumers that store it.

- The Agent Runs module marks a finished run whose tool call failed with *Tool calls failed: N* beside its status, in the recent runs and in the background list. Such a run still ends `completed`, because the model receives the error as the tool's result and answers; the marker counts the tool steps the run timeline shows as failed (a cancelled call is not counted), so a write that did not happen is no longer hidden behind `completed`. Dashboards and the run queue still read the status alone.

- **A table task can send its rows as TOON instead of JSON (ADR-286).** With `"format":"toon"` in the task's `input_source`, the rows go to the model in TOON (Token-Oriented Object Notation, specification 4.4): the column names once, then one line per row, after one line that says how to read it and inside a `toon` code fence. On the first 50 rows of five demo tables this needed 45 to 71 % fewer tokens than the JSON sent before. Without the option, and for rows that are not one flat table, the input stays the JSON it was. The encoding comes from the new dependency `helgesverre/toon` (^3.3).

- `CompletionResponse::withUsage()`, `AgentRun::isCostKnown()` and the optional `SuspendedRunState::$estimatedCost` (constructor parameter and property): the run's cost so far travels with a paused run, and a run that spent tokens without a known cost says so (NEXT-188).

### Changed

- When `create_content_element_draft` refuses a content type that the page's TSconfig (`TCEFORM.tt_content.CType.keepItems` or `removeItems`) takes out of the selector, the refusal names the content types that page does offer, or says that it offers none, so the model can choose an allowed type at once. The type list in the tool description stays page-independent (ADR-196).

### Fixed

- **An approval or an input in the Agent Runs inbox sends a line per step while the run continues, so a reverse proxy's read timeout counts one step instead of the whole continuation (ADR-276, #1286).** With JavaScript the inbox submits the decision as a stream: the run continues in the same request, and a proxy timeout such as nginx's `fastcgi_read_timeout` or Caddy's `read_timeout` applies to the wait for the next step. A single step longer than the timeout is still cut off. The card counts the steps and shows nothing else of the run; the outcome is the flash message it always was. Refusals keep their redirect or their 422, and without JavaScript the form behaves as before. The playground's `nrllm_tool_resume` and `nrllm_tool_submit_input` routes stream the same way with `stream=1`, sending a `step` event per step and the terminal event `nrllm_tool_run`'s stream sends; without it they answer one JSON document, as before. A streamed response, the run's stream included, sets `ignore_user_abort(true)`, so a browser that goes away no longer stops PHP at its next write.

- `replace_file_reference`, `attach_file_to_record` and `set_file_reference_alternative_text` ask the records that hold the written record as an inline child as the run's workspace shows them. An owner that exists in the draft workspace only was not found: the call was refused, and where a second inline relation claimed the same pointer column, a live record of that other table with the same uid was asked in its place, so the approval card was shown although the editor may not change the owner.
- The approval card of `set_page_social_image` counts the page's translations that get the new image too, and in a draft workspace the translations that get a draft of their own, since TYPO3 saves every translation with the page there; the technical details name them.
- Approval cards name a content element without a header by its content type and UID (`Content element: no header, type “Text & Media”, UID 10`) instead of `(empty)`, which read as an element without content.

- OpenAI streaming (`streamChatCompletion()`) and image analysis (`analyzeImage()`) send the reasoning effort that `reasoning_effort` or `think` asks for, as blocking chat does, and size the output limit by it. A streamed or vision request with `think: false` on `gpt-6-sol`, `gpt-6-luna` or `gpt-6.1-terra` sent no `reasoning_effort`, so the model still reasoned, and its limit was raised to the 16,000-token reasoning floor.

- Override the development-only `minimatch` lock entry to 11.0.6 to address
  [GHSA-g3hv-75wg-m249](https://github.com/advisories/GHSA-g3hv-75wg-m249);
  ESLint still requires `^10`, which has no patched release. The extension does
  not ship `minimatch`.

- A background batch offers a record again when its card was approved but the write failed. Such a run ends `completed`, because the model is told, and the batch counted it as decided, so the record stayed empty and was never proposed again.
- Approving a card whose tool call then fails shows "Approval recorded, but the approved tool call failed" as a warning instead of "Approval recorded; the run continued".
- A write by a user who may work in no workspace at all, not even live, is refused with that reason. The refusal used to tell the user to start again from a draft workspace they did not have.

- An agent run now stores what its model calls cost. Chat, completion and tool rounds carry the cost of the model that served them, priced from the model's stored price when the provider reports none, and a run adds them up, also across an approval or input pause. Before, only decisions were priced, so every run stored a cost of 0. A run whose cost is unknown (a model without a price, or a run stored before this fix) shows "Unknown" on its detail page instead of 0.0000 $ (NEXT-188).

## [0.43.23] - 2026-11-10

### Upgrading from 0.43

- **Installations on TYPO3 14.3.11 should update now: with nr-llm 0.43.18 to 0.43.22, publishing a draft workspace can delete live content.** When `attach_file_to_content_element` or `attach_file_to_record` (since 0.43.18), `replace_file_reference` or `set_page_social_image` (since 0.43.22) failed in a draft workspace, the take-back sent `delete` for the version the call had made. TYPO3 14.3.11 treats that as deleting the live record, so the record's version became a delete placeholder, and publishing the workspace deletes the live record. 0.43.23 sends core's `discard` command instead. TYPO3 13.4 is not affected. Updating does not remove a delete placeholder an earlier failed write left: before publishing a draft workspace on TYPO3 14.3.11, check it in the Workspaces module for records marked for deletion that no editor deleted, and discard those changes.
- The model record has seven new columns for its reasoning profile (ADR-275): run the database schema update (Admin Tools > Maintenance > Analyze Database Structure) after updating.
- The 0.43.22 note on GPT-6 model ids no longer holds for ids outside the bundled table. An id that starts with `gpt-6` but is not an exact family name or a dated snapshot of one, such as `gpt-6-sol-latest`, now gets the GPT-6 family default instead of the unknown profile: sampling parameters are not sent and no reasoning effort is sent; tool calls go through the Responses API when the endpoint is `api.openai.com`, and stay on Chat Completions for a compatible gateway unless its configuration sets `openai_tools_transport`. Configure the exact family name or a dated snapshot when a configuration relies on a reasoning effort.

### Added

- **A model record can carry its reasoning profile, so a new OpenAI model works without a release (ADR-275).** Three optional fields on the model record set whether it is a reasoning model, which `reasoning_effort` values it accepts and whether tool calls go through Chat Completions or Responses; each wins over the bundled table, a discovered profile and the family default. *Confirm capabilities* records the reasoning flag and effort scale OpenRouter states for a model on an OpenRouter provider, and, with the new extension setting `discovery.thirdPartyReasoningCatalog` (off by default), the reasoning flag OpenRouter's public list states for a model on an OpenAI provider, marked with the new `CapabilitySource::ThirdPartyCatalog`. The OpenAI adapter, the output ceiling and the configuration form's parameter constraints use the resolved profile, and the model list shows the resolved reasoning flag with its source. Changing a record's model id or provider in the record editor clears its discovered profile. The reasoning output floor of 16,000 tokens never exceeds a record's stated output limit. Existing records keep their behaviour: all new fields default to empty.

### Fixed

- **A failed write in a draft workspace is taken back again on TYPO3 14.3.11.** When `attach_file_to_content_element`, `attach_file_to_record`, `replace_file_reference` or `set_page_social_image` failed in a draft workspace, the tool removed the version it had made by sending `delete` with the version's uid. TYPO3 14.3.11 deletes the live record for such a uid instead, so the version became a delete placeholder rather than being removed. On TYPO3 14.3 the take-back now sends core's `discard` command; 13.4, which has no such command and whose `delete` still discards, keeps `delete`.

- **GPT-6 calls no longer fail on an unlisted model id or on `max` effort.** `gpt-6.1-terra` was not in the OpenAI profile table, so it was treated as an unknown model: a configured `temperature` and every tool call on `chat/completions` came back as HTTP 400. It is now listed, and any other id starting with `gpt-6` keeps the two facts every measured GPT-6 model shares (no sampling parameters, tools through Responses on `api.openai.com`) without an effort scale. The effort scales of all five listed GPT-6 models no longer contain `max`, which OpenAI refuses for each of them; a request for `max` is clamped to `xhigh`. The model constraints in the configuration form now treat GPT-6 as a reasoning model and no longer offer a temperature. Measured against the OpenAI API on 2026-11-09; the receipt is in `specs/provider-profile-matrix.md`.

- **Stop sequences no longer break calls to OpenAI reasoning models.** OpenAI refuses the `stop` parameter on every reasoning model with HTTP 400 ("Unsupported parameter: 'stop' is not supported with this model"), and the provider sent it whenever a caller set stop sequences. A call such as the inline suggestions of t3-cowriter, which stop at the first line break, therefore failed on every GPT-6, GPT-5 and o-series model. The provider now leaves `stop` out for a reasoning model, as it already does for the sampling parameters; the answer is no longer cut at the stop sequence, so a caller that needs one line has to shorten the text itself. Measured against the OpenAI API on 2026-11-09 for the five GPT-6 ids, `gpt-5.2` and `o3`; `gpt-4o` accepts `stop` and keeps it.

## [0.43.22] - 2026-11-09

### Upgrading from 0.43

- The bundled OpenAI profiles now recognise GPT-6 model ids only as the exact family name (`gpt-6.1-sol`, `gpt-6-astra`, `gpt-6-sol`, `gpt-6-luna`) or with a `-YYYY-MM-DD` snapshot suffix. Other ids that start with `gpt-6`, such as `gpt-6-sol-latest`, now get the conservative unknown profile: no reasoning effort is sent and tool calls use the legacy Chat Completions route by default (a configuration whose options set `openai_tools_transport` to `responses` still sends them through Responses). Configure the exact family name or a dated snapshot to keep the reasoning profile.

### Added

- `set_page_social_image` and `replace_file_reference` work in the editor's TYPO3 workspace: in a run started in a draft workspace they give the page or content element its version, add the new file reference new in that workspace and mark the replaced one for deletion there, translations that follow the page's image and translated references included; live stays as it is until the workspace is published, the approval card names the workspace and the answer to the model says the change is a draft. They were refused before the approval card in a draft workspace until now (ADR-274). An element moved in the draft workspace is refused by `replace_file_reference` until the move is published or discarded, because TYPO3 discards a moved reference's move instead of deleting it.

- Optional b13/ai-label integration for AI-written pages and content elements, with acting-user and workspace attribution, origin classification and review resets. The existing nr-llm marker remains available independently.

- Add optional input/output presence arguments to UsageStatistics and the `isPromptTokensReported()` / `isCompletionTokensReported()` accessors, while retaining existing integer counters and constructor calls.

### Fixed

- `attach_file_to_content_element` and `attach_file_to_record` no longer discard an editor's earlier draft when they take a failed write back in a draft workspace. Before, discarding the version the call made also discarded the drafts of the record's references that were there before the call, such as an alternative text, and the answer still said the workspace was as it was. The take-back now discards only the rows the call made, and names each row that is not as it was before (ADR-274).
- `set_page_social_image` no longer says a failed replace left the page as it was when a previous image it had deleted stays deleted; the answer names that reference.
- `replace_file_reference` asks the content element's stored row before the approval card, as TYPO3 does before the update: an edit lock set on its draft alone no longer refuses the call.
- The take-back of a failed write in a draft workspace also keeps an editor's drafts further down the record's inline children, such as an image of a content element that a news record holds, and takes back what a write that threw added where the record already had its draft.

- The task execute form no longer offers to run an inactive task or refresh its input. The input-refresh endpoint now refuses an inactive task with the same "Task is not active" error as the execute endpoint, instead of resolving and returning its input data. The form says the task must be activated first (it used to say "You can still test it here", which the execute endpoint never allowed), and a refused run or refresh shows the server's message instead of a generic one.

- A backend user who holds the `tasks_use` grant but is no administrator can no longer run a task with the `table` input type or refresh its input through the task execute and input-refresh endpoints. Both answer "Task not found", as for an unknown uid. Such tasks were already hidden from the editor task module (ADR-131), but the two endpoints checked only the grant, so the input refresh returned the rows of the configured table.

- Preserve unknown versus explicitly zero provider usage, screen cached answers against current output policy, contain optional diagnostics, enforce field-fill capacity, and report later queue read failures.
- Make outcome replacement transactional and serialized; avoid premature or unsupported editorial outcome claims. Require native boolean tool arguments.
- Reconcile the specification inventory with current workspace, policy, OAuth, accounting and operational-evidence contracts.
- Boolean tool schemas now require native JSON booleans; string and numeric spellings trigger argument correction instead of relying on PHP truthiness.

## [0.43.21] - 2026-11-08

### Upgrading from 0.43

- Run the TYPO3 database schema update before starting workers. Agent calls carrying a persisted run require the new retention guard, including manually constructed service managers; the concrete run repository now requires it. Historical rows reconcile lazily on their next guarded write or attempt. Run and event tables must use the same database connection.
- Persisted agent calls bypass provider-response idempotency caching so a cross-run replay cannot bypass provider retention checks; repeated calls can incur provider costs. Tool execution idempotence is unchanged. Provider dispatch inside an outer database transaction is refused because its retention decision must commit first.

### Added

- ADR-270 records provider-aware agent-run content retention, including actual attempts, durable ceilings, background answers and fail-closed persistence; this release implements it (see Fixed and Upgrading from 0.43).
- The file list offers the editor actions: **AI actions** in the context menu of a file opens the Editor Action Center for that file, where the editor may change the file's metadata in a storage the FAL tools may use, and on a folder the editor may read it lists the actions on files, each leading to the batch page with that folder already chosen as its scope. The combined identifier the file list sends is resolved to the file's uid, never cast; a file or folder outside the storage allow-list or the editor's file mounts gets no entry (ADR-267).
- The writing tool `set_file_categories` and its editor action **Set categories from the image** set the categories of one image from what the image shows, choosing only existing categories below the root an administrator names in the new extension setting `vision.categories.rootUid`, and only those inside the editor's category mounts. The model is told the list; a category outside it is refused before the approval card, which shows the titles before and after. Categories the file carries from outside the list are kept. Without a root the action is not offered and the tool refuses every call. The folder batch now counts a relation field as empty at zero, so it finds untagged files on every database (ADR-268).
- Document Responsible AI capabilities, limitations, ownership, actionable gaps and a bounded comparison with DPG, ALTAI, NIST and transparency requirements; provide application and operational evidence procedures without adding software licence restrictions.

### Changed

- **The repository provides agent instructions as `AGENTS.md` only** (in the repository; agent files are not part of the distributed package). The `CLAUDE.md` symlinks beside every `AGENTS.md` and the `Documentation/CLAUDE.md` import file are removed: Claude Code reads `AGENTS.md` itself since v2.1.277, and a `CLAUDE.md` in a directory makes it read that file instead. `GEMINI.md` symlinks stay, because Gemini CLI reads `AGENTS.md` only when `context.fileName` is configured. `Build/Scripts/check-agent-doc-symlinks.php` now refuses a `CLAUDE.md` anywhere in the tree, and the Spec Kit constitution is marked as in force.
- Completion evaluations record a benchmark fingerprint including effective configuration-backed request inputs and compare only the same revision. Missing request evidence and transformed outputs remain unknown. Measured quality routing now requires `routing.qualitySet` and `routing.qualityFingerprint`; re-evaluate the intended set and copy the fingerprint printed by `nrllm:eval:run`. Without selection, quality is unknown and other routing signals remain available. Legacy results remain readable.
- Decision-grader scores remain available as history, but comparison is unknown until effective judge request identity is attested. `--fail-on-regression` now fails for that path; use deterministic grading for revision-specific checks.
- Explain in the English and German governance view that a matching profile compares settings and does not certify processing location, provider contracts or compliance; describe capability-card use boundaries as support guidance without additional licence restrictions.

### Fixed

- Resolve 115 documentation audit findings: correct typed examples and current configuration, authorization, privacy, cache, routing, translation and transport contracts; complete field, CLI and public API references; add editor navigation and focused guides while preserving historical ADR links and citation checks.
- Apply actual agent provider retention ceilings before criteria-selected and fallback attempts, including failed attempts; persist monotone audit and answer ceilings and refilter older event payloads atomically with content writes. Explicit provider/task metadata rules now suppress background answers even when the global default is also metadata.

## [0.43.20] - 2026-11-06

### Added

- Error hints module: each administrator chooses which active LLM configuration is asked, from a list that marks what each configuration may receive by its trust zone; the choice is kept in the backend user's module data and falls back to the default configuration when the chosen one is deleted or deactivated. A refusal for the trust zone says what to do and links to Configurations and Providers.

### Changed

- The setup wizard is now the first entry under AI > Setup, followed by providers, models and configurations; use-case packs come last, because a pack's configuration needs a provider and a model. On TYPO3 14.3, while no provider exists, the AI > Setup overview opens with a notice and a button to the setup wizard. TYPO3 13.4 has no such overview: AI > Setup opens the last used entry, or the setup wizard on the first visit.

### Fixed

- Error hints module: refusals were English in every backend language, and the model always answered in English. Both now follow the administrator's backend language; the console command stays English.
- A write the assistant made is no longer reported as refused because TYPO3 logged an error about another record of the same save. An installation's DataHandler hook that writes another page along with the record (core then logs "Attempt to modify record pages:170 without permission or non-existing page") turned a page description stored as a draft into "TYPO3 refused the change, nothing was changed". Every writer now reads the record back first and reports what took as written with "TYPO3 also reported: …"; a write of which nothing is left is answered as failed, naming what did not take and then TYPO3's messages. The creating writers no longer leave a record behind under "refused", `copy_record` no longer takes back a copy that landed hidden as asked (beside a complaint it reports the copy as written in part, to be checked), `move_content_element` reports a move to another page or column beside a complaint as written in part, to be checked (a reorder on the element's own page and column beside a complaint is still answered as refused, as its read-back cannot tell), `set_page_social_image` asks the table grants for `pages` and `sys_file_reference` before it writes, `create_translation_draft` reports a translation beside a complaint of its `localize` as written in part, to be checked, and `update_fal_asset_meta` reports a call where some fields took as written in part. The attaching writers also check that the new reference points at the file asked for.

## [0.43.19] - 2026-11-06

### Changed

- The request and token tiles of the Analytics module and of the overview shorten counts from one million on, in the backend user's locale ("17,5 Mio.", "17.5M"); the full number stays available on hover and for screen readers. The trend and breakdown charts take their legend, axis titles and screen-reader table headers from the translations and format their numbers, also in that table, in the backend language.

### Fixed

- The daily chart of the Analytics module adds up to the cost, request and token cards again. A day stored under more than one `request_date` (PHP's local midnight next to a seed's database-server midnight, or rows from before a timezone change) kept only its last bucket, so on the demo the 30-day chart showed $4.48 and 1,727 requests against cards of $37.97 and 3,714.

## [0.43.18] - 2026-11-06

### Added

- The fill of an empty field after a save (ADR-237) works in a draft workspace: the run records the workspace, reads the record and its page as that workspace shows them, and writes a version there through the DataHandler, wherever the editor works when the worker runs; a table without workspace versions is not filled from a draft, and a fill whose draft was discarded, published or sent to review before the worker ran leaves the field empty. A background batch started from the module in a draft workspace reads its scope there — the tree, the empty fields and the page text — and its runs record the workspace; `nrllm:editor-action:batch` runs in live whatever workspace its user last worked in (ADR-265).

- The writers that create a record work in the editor's TYPO3 workspace: `create_content_element_draft`, `create_page_draft`, `create_record_draft`, `attach_file_to_content_element` and `attach_file_to_record`, in a run started in a draft workspace, create the element, page, record or file reference as a record new in that workspace, on a page, after an element and on a record that may themselves exist in that workspace only; live stays as it is until the workspace is published, the approval card names the workspace and the answer to the model says the record is a draft. `create_record_draft` and `attach_file_to_record` are refused before the approval card for a table TYPO3 does not version, and `set_page_social_image` and `replace_file_reference`, which still write in live only, are refused before the card in a draft workspace instead of after it. Where the page's sort order has no room at the place asked for, a create in a draft workspace is refused instead of letting TYPO3 renumber live records and put the workspace's drafts out of order (ADR-264).

- The writers that change fields of an existing record work in the editor's TYPO3 workspace: `update_page_metadata`, `set_file_reference_alternative_text`, `set_file_alternative_text`, `update_fal_asset_meta` and `publish_record`, in a run started in a draft workspace, store a workspace version and live stays as it is until the workspace is published; the approval card names the workspace and the answer to the model says the change is a draft. A file's metadata version is listed in the Workspaces module and shown in the workspace's frontend preview. In a draft workspace the redirect writers, which cannot keep a draft, are refused before the approval card instead of after it (ADR-262).

- The writers that change the structure work in the editor's TYPO3 workspace: `move_content_element`, `move_page`, `copy_record`, `delete_record` and `create_translation_draft`, in a run started in a draft workspace, move, copy, mark for deletion and translate there, taking pages and elements as that workspace shows them, and live stays as it is until the workspace is published; the approval card names the workspace. Deleting a record new or moved in the workspace (or whose translation is), copying a page that holds a TypoScript template or other records TYPO3 does not version, and overwriting a translation are refused there before the approval card, because TYPO3 would discard instead of delete, write those records live or refuse them after the approval, or — for `overwrite` — behave differently on TYPO3 13.4 and 14.3 (ADR-266). A call refused before the card stays refused when its turn is approved, and the five writers run in the run's workspace, so a copy or a translation comes out the same in the backend and in a worker.

## [0.43.17] - 2026-11-05

### Added

- A configuration can exclude single tools: the new field *Excluded tools* withholds the selected tools from agent runs with that configuration, on top of the allowed tool groups and every other gate, when the tools are offered and again when a call is executed. It never enables a tool, a tool registered later is not excluded until it is selected, and a run waiting for an approval or input keeps the exclusions it started under. The list of tools not offered to a chat reports such a tool with the reason `configurationExcluded`; the Tools module and the Governance tab show which configuration excludes which tool (ADR-261).

- The read tools `read_records`, `search_records`, `get_pagetree`, `read_fal_asset_meta`, `search_fal_files`, `get_fal_references` and `highlight_record` read the records as the run's draft workspace shows them, each under its live uid, with filters, search terms, limits and offsets applied to what that workspace shows, and `get_record_history` and `get_tsconfig` read a record or page in that workspace; in live, and in a run that did not record its workspace, they read live rows; `read_records`, `search_records`, `get_pagetree`, the three file tools and `highlight_record` run their previous query there unchanged (ADR-263).

### Fixed

- `get_record_history` and `get_tsconfig` no longer read another workspace's draft when the model names a version row's uid or a record new in another workspace, also in live. `get_record_history` filters the entries by workspace as core's history module does, so in live it leaves out entries stored with a draft workspace, and `get_tsconfig` reads the rootline in the run's workspace (live for a run that did not record one) (ADR-263).

- **Choosing a model in the model form no longer unticks capabilities nobody denied.** "Fetch Models" ticked exactly the capabilities discovery reported and unticked the rest. For some models discovery cannot say what the model lacks: an OpenAI or Gemini chat model the built-in catalogue does not list yet (discovery reports `chat`, for Gemini sometimes `streaming`, and never tools or vision), every Groq model (`chat` only), and an Ollama model whose capabilities the host did not report (`chat` only). Re-picking such a model, or moving a record to the next version of one, silently removed `tools` and `vision` from a record that had them, and readers of the record then treated a tool-calling model as one without tools. Discovery now marks such a list as inferred. When the record already ticks the kind of model the inferred list names (chat, embeddings, ...), the form keeps its other ticks; otherwise, and for any list the provider or the catalogue states, the list replaces the ticks as before.

## [0.43.16] - 2026-11-05

### Added

- MCP servers can be connected through OAuth: the new authentication mode *OAuth connection* discovers the authorization server of an MCP server (protected resource metadata, RFC 8414 and OpenID Connect discovery), uses a pre-registered client or registers one dynamically (RFC 7591), and runs the authorization code flow with PKCE (S256), `resource` indicators and the RFC 9207 issuer check from *Connect* in the MCP module. Access and refresh tokens are stored in the Vault and renewed before they expire; *Disconnect* deletes them (ADR-259).

- The chat changes a content element in the editor's TYPO3 workspace: a run started in a draft workspace stores a workspace version through the DataHandler and live stays as it is until the workspace is published; the approval card names the workspace. `get_page_content` reads the page as that workspace shows it. A run is pinned to the workspace it was started in and writes nowhere else; a run that does not record it keeps writing in live only. The other writers still refuse a draft workspace (ADR-260). API: `AiActorContext` carries `workspaceId` (`backendUser()` takes it as an optional last argument), and `AfterAiRecordWrittenEvent` carries `workspace`.

## [0.43.15] - 2026-11-05

### Added

- The model rounds of an agent run are two extension settings: `agent.defaultMaxIterations` (default 5) for a run whose caller asks for no number, and `agent.maxIterations` (default 20), the most any run may take. Invalid values fall back to 5 and 20, and a default above the maximum is the maximum. A run that resumes after an approval or an input is clamped to the maximum in force when it resumes. The Governance tab and the playground's "Max rounds" field show the values that apply. New `@api` interface `AgentRoundLimitsInterface` for consuming extensions.

### Changed

- `AgentRuntime::MAX_ITERATIONS` (20) is now the fallback of `agent.maxIterations`, no longer the ceiling itself. The loop applies the configured limits as well, so direct callers of `ToolLoopServiceInterface::runLoop()`, `resume()` and `resumeWithInput()` get the configured default when they pass no cap, and a cap above the configured maximum is clamped to it. A cap below 1 counts as no cap.

## [0.43.14] - 2026-11-04

### Added

- Error hints for administrators: the backend module *AI > Operation > Error hints* lists the ten newest errors from the TYPO3 log files and asks a model, per entry and on request, for the likely cause and the next step; `nrllm:exception:hint` does the same on the command line. The model receives the exception class, the message with credentials in URLs masked and the stack frames without argument values, never source code. The provider's trust zone decides: an external provider is not asked, a privately hosted one gets no message. A hint is labelled a guess unless it points at a frame in the project's own code (ADR-258).

### Fixed

- `get_last_exception` and `probe_url` now name the exception class and the throw site of entries that TYPO3's own exception handlers log without a stack trace (their default): the reader takes them from the entry's `exception_class`, `file` and `line` keys, and that class beats a class name the message quotes.

## [0.43.13] - 2026-11-04

### Added

- Five administrator tools for site chores, the four writers behind approval and shipped disabled (ADR-257): `list_redirects` lists the redirects of EXT:redirects; `create_redirect`, `update_redirect` and `disable_redirect` create, change and switch off one redirect under the redirects module's rules, and the approval card shows each field before and after; `clear_cache` clears one cache group or the page caches by tag, and its card names a full flush as one.

## [0.43.12] - 2026-11-04

### Added

- Routing can rank by what calls actually took and cost: with the new setting `routing.callHistory` (off by default), the Balanced, Quality and Economy modes add each model's mean latency over its last seven days of calls of the same operation, and rank cost by the measured cost per call instead of the list price wherever every priced candidate has one. Only calls a model answered itself count (successful, first attempt, not from the answer cache), and a model needs five of them. Telemetry records whether each signal moved a decision in `routing_signal_latency` and `routing_signal_call_cost`; the Governance tab shows both. `RoutingSummary` carries them as `latencySignalUsed` and `callCostSignalUsed`. See ADR-256.
- `TelemetrySignals::recordResolvedModel()` takes the resolved model record as an optional fourth argument, and `TelemetrySignals::resolvedModelRecordOf()` returns it: the record a criteria-mode call is priced by.

### Fixed

- In the measured routing modes, provider health is now looked up by the provider's adapter type, the name telemetry records it under. For a provider whose record identifier differs from its adapter type the health signal was always missing from the ranking; with it present, such an installation can get a different model for a call after the upgrade.
- A call through a criteria-mode configuration now records its cost, on its telemetry row and in the usage aggregate, which also names its model: it is priced by the model its routing settled on. A stream records its estimated cost in the aggregate, as a fixed-mode stream does. Before, every routed call except a decision was recorded without a cost. Cost budgets therefore count these calls from this version on, and can refuse one they let through before.
- The "Why this model?" readout on the Governance tab offers completion, embedding and stream as operations too.

## [0.43.11] - 2026-11-04

### Added

- Answer cache for chat and completion: a configuration's new field `answer_cache_ttl` (seconds, 0 = off by default, at most one day) lets the same plain request get the same answer again without a provider call. Agent runs, tool calls and streamed answers are never cached, and an entry is kept only where the content privacy level is `full`, globally and for the provider that served the answer. See ADR-249.

## [0.43.10] - 2026-11-04

### Added

- The text under a record select now says what the chosen model, configuration, task, provider or skill is for: its description and the facts its name hides (model and provider, configuration, model ID). Next to the select, a button creates a new record and another opens the module that lists them; both are shown only to users who may use them. Render types `nrllmChoiceHelp`, `nrllmAddRecord` and `nrllmManageRecords` for other extensions (ADR-255).

## [0.43.9] - 2026-11-03

### Added

- `ExtensionUsageReaderInterface` (public API): what one calling extension spent (cost, requests, tokens from the usage aggregate) and how often each of its operations ran and failed (from telemetry), for a period and optionally one backend user, plus how far back telemetry reaches. Consuming extensions read their own usage without touching nr_llm's tables. See ADR-248.

### Fixed

- A streamed call now records its caller on the usage aggregate as a non-streamed call does. Its cost, requests and tokens were filed as unattributed in the Analytics module's per-extension table while its telemetry row named the extension.

## [0.43.8] - 2026-11-03

### Added

- `AzureOpenAiProvider` for the adapter type `azure_openai`, and the overridable `AbstractProvider::endpointUrl()` through which every request of an adapter builds its URL. `OpenAiProvider` is no longer `final`.

- A tool call whose arguments do not fit the schema its tool was offered with is answered with what does not fit (a missing required argument, a value of the wrong kind, a value outside an enum, an argument the schema excludes), and nothing of that turn runs: no tool, no approval card, no question, no external call budget. The model corrects the call in the next round. Values a tool commonly reads after a cast, such as the text "5" for an integer, still pass. See ADR-246.
- `RunTrace::recordToolRefusal()` and the run step field `toolRefusal` (`RunStep::REFUSAL_ARGUMENTS`, `RunStep::REFUSAL_TURN`), which record a tool call that did not run because its turn was refused for its arguments. The run timeline lists the code; the metadata-only privacy level keeps it.

- `TelemetrySignals::recordResolvedModel()`, `resolvedProviderOf()`, `resolvedModelOf()` and `orResolved()`, with the property `resolvedModels` they fill: the provider and model each configuration of a call was resolved to, keyed by configuration identifier. The configuration call planner records every resolution there, so a telemetry writer can name what ran for a configuration that holds no model of its own.

### Fixed

- Azure OpenAI provider records now work as Azure documents them: the key is sent in the `api-key` header instead of as a bearer token, and a resource URL (`https://<resource>.openai.azure.com`) sends requests to `/openai/deployments/<deployment>/…?api-version=…`, the model record's model id being the deployment name. An endpoint ending in `/openai/v1` uses the v1 API without an `api-version`. The provider option `apiVersion` sets the version (default `2024-10-21`). The setup wizard's connection test and configuration call use the same, and it recognises `*.services.ai.azure.com` and `*.cognitiveservices.azure.com` endpoints. See ADR-247.
- A call through a configuration in automatic model selection (criteria mode) now passes the resolved model to the provider adapter. An embedding through such a configuration used the adapter's default embedding model instead of the selected one.
- An `azure_openai` provider without an endpoint URL, or a call without a deployment name, is refused with a configuration error before anything is sent, instead of failing as a connection error or reaching a deployment named after an OpenAI model. A query or fragment pasted with the endpoint URL is dropped.

- A telemetry row of a configuration in automatic model selection (criteria mode) named an empty provider and model on both the requested and the served side, because such a configuration holds no model of its own. The row now names the model the selection chose; after a fallback to a sibling in criteria mode, the served side names the sibling's choice, and a chain that failed throughout keeps naming the requested one. Streamed calls write the same values, and an embedding answered from the cache names the model its cache key was resolved for.

## [0.43.7] - 2026-11-03

### Fixed

- The skill select of a configuration and a task now filters and labels its skills on TYPO3 13.4 and 14.3: an orphaned or disabled skill is offered only where it is already attached, labelled, and a new `always` attachment no longer offers a process skill. FormEngine passes the items as `SelectItem` objects, which the select did not read, so it offered every skill unfiltered and unlabelled.

## [0.43.6] - 2026-11-03

### Changed

- The page for running an editor action on several records no longer asks for typed record numbers or a typed page number or folder identifier. The records are chosen in TYPO3's element browser (the file browser for files) and listed with title and number, each with a button to remove it; the page or folder a background batch starts from is chosen the same way. The form still sends `recordUids` and `scope`, and the server checks them as before.

## [0.43.5] - 2026-11-02

### Upgrading from 0.43

- Run the database schema update for the new `placements` column on `tx_nrllm_task`.

### Added

- A task carries a list of placements, the places where it is offered first. The editors' module *AI tasks* lists the tasks marked for it first under *Prepared for this module* and the tasks marked for no place under their category's label instead of the raw category key; a task marked only for places other extensions declare is not listed there. `TaskPlacementItems::groupByPlacement()` orders a TCA select of tasks by a placement another extension declares, and shows or hides the unmarked tasks (ADR-245).

## [0.43.4] - 2026-11-02

### Added

- Site settings `nrllm.configuration` and `nrllm.deepl.apiKeyIdentifier` in the new site set `netresearch/nr-llm`: a site names the LLM configuration its `chat()`, `complete()` and `streamChat()` calls use instead of the installation default, and the nr-vault identifier of the DeepL key its translations and glossaries use. A named configuration or key that cannot be used fails the call instead of falling back (ADR-244).
- `AbstractOptions::withSite()` and `getSite()` for every option type, moved up from `TranslationOptions`; the site reaches the metadata key the term list check reads. `ConfigurationResolver::resolveForSite()` returns the configuration a site names. `DeepLTranslator::forSite()` returns the translator bound to the site's key. A subclass of an option class that declares its own `$site` property or `withSite()` method must match the new declarations.
- `DocumentAnalysisService` takes an optional `ConfigurationResolver` and probes the document capability of the configuration the call's site names, the one `chat()` then sends to.
- A tool run that pauses for an approval or an input keeps its site when it resumes.

## [0.43.3] - 2026-11-02

### Upgrading from 0.43

- Run the database schema update for the new `privacy_level` columns on `tx_nrllm_provider` and `tx_nrllm_task`.

### Added

- A provider and a task can tighten the privacy level for what is stored of their runs, with a `privacy_level` field. It cannot loosen the global level (ADR-242).

## [0.43.2] - 2026-11-02

### Added

- `AgentRunReference` carries the read tools of a run that offers tools (`offeringTools()`, `$readToolNames`), and every builtin tool implements `ToolEffectInterface`.
- `OutputBudgetExhaustedException`: the model used its whole output limit and wrote no answer.

### Changed

- In an agent run that offers tools, as the AI chat does, a term list checks only what a writing tool would store. The answer streams and stays free, and a search for a forbidden term runs. A forbidden term can therefore appear in chat text and be copied by hand. A tool that declares no read counts as writing, an imported MCP tool included. A queued task, a field fill and every call outside a run are screened as before (ADR-238).
- `chat()`, `chatWithConfiguration()` and the completion services throw `OutputBudgetExhaustedException`, a `ProviderException`, where they used to return an empty text with finish reason `length`. The upper end of a cost estimate uses the floor of a reasoning model.

### Fixed

- A term list's block message is written in the language of the person a queued run belongs to, and `AfterAiRecordWrittenEvent`'s documentation names every case of `WriteKind::TEXT_UNCHANGED`.
- A reasoning model of OpenAI gets an output limit of at least 16,000 tokens unless the call switches thinking off, so a language detection, an alternative text or a short suggestion no longer comes back empty. An empty answer with finish reason `length` now raises `OutputBudgetExhaustedException`, which names the configuration, instead of ending in a JSON syntax error (ADR-241).

## [0.43.1] - 2026-11-01

### Added

- The text of a tool round reaches the caller while the model writes it (ADR-240). A caller of `AgentRuntimeInterface::run()`, `approve()` or `submitInput()` that passes `onStep` receives steps of the new kinds `RunStep::KIND_TEXT_DELTA` and `KIND_TEXT_RESTART`, which are not persisted. OpenAI's Responses transport implements the new `ToolStreamingCapableInterface`; every other transport stays blocking. Telemetry records the time to the first text for these calls.

## [0.43.0] - 2026-11-01

### Upgrading from 0.42

- A consumer pinned to `^0.42` needs `^0.43`.

- The new column `tx_nrllm_ai_written` on `pages` and `tt_content` needs the database schema update. Until it ran, new pages and content elements cannot be saved, as with any column an extension adds to these tables.

- The new table `tx_nrllm_term_list` needs the database schema update. Until it ran, no term list applies and a warning is logged.

### Added

- A page or content element an agent run or a fill run wrote carries the field `tx_nrllm_ai_written`, which a template can read and an editor can clear (ADR-239). A fill run now also dispatches `AfterAiRecordWrittenEvent`.

- Term lists: forbidden and required terms in a record stop generated text, and the editor reads which term and which list did it (ADR-238). New module `AI > Authoring > Term Lists`. A list names the configurations it applies to.
- `ContextualGuardrailInterface`: a guardrail can see the call and hold a stream back for a verdict on the whole text (ADR-238). `ProviderCallContext::METADATA_SITE` and `METADATA_LANGUAGE` let a caller state its site and language.

- The step of a model call in the Verlauf of a run shows how much of the prompt the provider answered from its cache (`cachedPromptTokens`), the wall time of the HTTP call (`httpMs`) and the time the provider says it spent (`providerProcessingMs`), so a slow call can be split into provider and everything around it. OpenAI's Responses transport reports all three.

### Changed

- `move_page`, `move_content_element`, `publish_record` and `copy_record` report the new `WriteKind::TEXT_UNCHANGED` instead of `UPDATED` or `CREATED`. A listener of `AfterAiRecordWrittenEvent` that reads the kind sees this case.

- A guardrail stop in the task module and in editor actions now shows the guardrail's reason instead of a generic failure.

- A guardrail stop on the revision of a translation stops the translation. It used to
  fall back to the first translation, which no guardrail saw, with the reason in the
  log only.

### Fixed

- `tx_nrllm_ai_written` follows the text. An update that changed only settings and a
  translation that failed set it no longer, the copy of a marked record keeps it for every
  user, a partly applied `update_page_metadata` sets it, and a run cannot clear it.
- `update_page_metadata` reports a partly applied update as written in part. It used to
  report an error for values that had landed.

- The run detail page says why a guardrail stopped a run. A background run has nobody
  waiting for the message, and the page showed only the exception class and a metadata
  row in the timeline.

- A forbidden term after a line break inside a JSON answer is found. Each decoded string
  is searched as well as the raw JSON.
- A typographic hyphen or apostrophe in a text equals the plain one in a term list.

## [0.42.0] - 2026-11-01

### Upgrading from 0.41

- A consumer pinned to `^0.41` needs `^0.42`. A class outside nr-llm that implements `AgentRuntimeInterface` or `AgentRunRepositoryInterface` has to add their new members.
- Update the database schema: `tx_nrllm_agentrun` gains `origin` and `answer`.

- `tx_nrllm_agentrun` gains the column `outcome`. Run the database schema update. Filling empty fields is off until `fieldFill.fields` is set, and it needs a worker such as `nrllm:agent:work`.

- To run queued work with `allowCliAccess` off, set `worker.technicalBeUserUid` to a backend user with read access to the provider's vault secret.

### Added

- An editor action runs over a folder or a page tree in the background, from the batch page and from `nrllm:editor-action:batch`, which is schedulable. Each record becomes a run that waits for its own approval, so a scheduled batch over a folder produces alternative texts from the images as drafts. A repeated batch skips what has an open run or a value (ADR-236).

- AI Tasks run in the background: `nrllm:task:enqueue` queues one, `nrllm:agent:work` works the queue from cron or the scheduler without a Messenger consumer, and the Agent Runs module lists these runs under *Background runs*, with the answer on the detail page (ADR-234).
- `AgentRuntimeInterface::defer()` stores a queued run and never executes it in the caller, whatever the transport (ADR-234).

- An empty field can be filled by AI after a save. `fieldFill.fields` names the fields, for example `pages.description`; a background run writes the text as the user who saved, and only while the field is empty. The save never waits, a failure writes nothing, and the Agent Runs module says what became of the answer (ADR-237).

- The editor actions for the alternative text and the file metadata send the image to the model, scaled to `vision.maxImageEdge`. Folders can be excluded with `vision.excludedFolders`, and each field has `enabled`, `maxLength` and `prompt` settings (ADR-235).

- Add a single-use, API-bounded observation episode for a genuine Renovate update; retain the existing dependency merger and every required check, and record observation without approval or queue writes.

### Changed

- These two editor actions are no longer offered on a model that declares capabilities without `vision`, and they do not run for a file whose image cannot be sent (ADR-235).

- Combine CI setup for unit and functional tests while retaining each event's existing PHP/TYPO3 matrix, the event-specific functional coverage checks, separate static analysis and the MariaDB compatibility suite.

### Fixed

- **A queued run can read its provider key on the command line (ADR-234).** A console command runs without a logged-in backend user, and nr_vault then applies its CLI rule, which refuses by default. `nrllm:agent:work`, a Messenger consumer and the reaper therefore got no API key, and every run they claimed failed, unless `allowCliAccess` was on. The new setting `worker.technicalBeUserUid` names the backend user whose grants on a secret count for those processes. A user who cannot act fails the run. 0 keeps the CLI rule, and a web request keeps its logged-in user.

## [0.41.18] - 2026-10-31

### Changed

- **In a guided process, the reads beside a question run before the pause (ADR-214).** A turn that pauses for input (`ask_choice` or any other input-requiring tool) in a run holding a process pin now runs the reads beside the question first, as a turn that pauses on a proposal already does, and the question alone is pending. A process step can report its progress and highlight in the same response as its question, and the editor sees both while answering, without a model round of their own. A remote tool, a write and a second input call beside the question do not run and get an error result. Outside process runs a question still pauses before any call of its turn runs.

## [0.41.17] - 2026-10-30

### Changed

- **A write proposal shows a length only against a configured range (ADR-214).** `update_page_metadata` and `update_content_element` gave a single-line or meta field its bare character count even when no range was configured for it, so the approval card showed a row such as "Länge 23 Zeichen" for a page title, a number without a target to judge it by. A `FieldProposal`'s `measure` is now null unless `tools.structuredPreview.ranges` holds an entry for its `table.field`; with the shipped default only `pages.description` carries one. The fourth parameter of `FieldMeasurer::measure()`, `$countWithoutRange`, is now optional, deprecated and ignored; it stays in place so that an existing call keeps passing `$richText` fifth. New calls omit it and pass `richText:` by name.

## [0.41.16] - 2026-10-30

### Fixed

- Gemini structured output keeps properties whose type is one type plus `null`, such as `["string", "null"]`: they are sent as that type with `nullable: true`, and a `null` in their `enum` no longer costs the enum. An object whose properties were all nullable previously reached Gemini without properties, and Gemini rejected the request with HTTP 400. An object without any expressible property, and an array without expressible items, are now left out of the response schema instead of being sent empty.

## [0.41.15] - 2026-10-29

### Changed

- `ImageGenerationOptions`' constructor defaults `model` to `null` instead of `dall-e-3`, so `new ImageGenerationOptions()` and the `hd()`, `landscape()`, `portrait()` and `natural()` factories let `DallEImageService` choose the model. Code that reads `$options->model` from such an object gets `null`. The old default named a model OpenAI no longer serves.

### Removed

- The Extension Configuration settings `image.dalle.defaultModel` and `image.dalle.defaultSize`. No code ever read them, and they offered only DALL·E models and sizes. The default image model is chosen in the model registry; a stored value is ignored.

### Fixed

- **Image generation without a model no longer calls a retired one.** `DallEImageService::generate()` and `generateMultiple()` fell back to `dall-e-3` whenever the caller named no model, which OpenAI shut down on 2026-05-12, so the image test page and every such call failed. They now take the model registry's image default (the active record flagged as default, then the lowest sorting, ADR-033) and fall back to `gpt-image-2`. An explicit model still wins.
- **A request the provider refuses is no longer reported as "not configured".** The test page answered an upstream HTTP 400 (for example "The model `dall-e-3` does not exist") with "no credential is configured … or the provider could not be reached". A client error from the provider is now reported as a refused request with its status code (502); the provider's message stays in the system log. The `ServiceUnavailableException` that `DallEImageService` (HTTP 400) and `FalImageService` (HTTP 422) throw for a refused request keeps its type and now carries the status, readable through `getStatusCode()` (ADR-095).
- **`ImageGenerationOptions::hd()` keeps its effect on gpt-image models.** gpt-image-2 accepts the quality values `low`, `medium`, `high` and `auto`, not DALL·E's `standard` and `hd`. A gpt-image request now sends quality `hd` as `high`; `standard`, the options default, is not sent, so the API default `auto` applies. The usage row and the result metadata record the quality that was sent (`high` or `auto`) instead of the option value.

## [0.41.14] - 2026-10-29

### Added

- **Optional revision of a DeepL translation by a language model (ADR-233).** `TranslationOptions::withPolish(bool $enabled = true, ?string $instruction = null)` asks `TranslationService::translateWithTranslator()` and `translateBatchWithTranslator()` to let a language model revise the result for fluency, terminology and tone when the translator that ran is not the LLM translator. The revision runs on the default configuration or the pinned provider and model and is an ordinary request: it passes the budget pre-flight and its chat row counts as a request, so a polished translation uses two requests; at a request limit the revision is refused and the first translation returned. A `translation_polish` usage row with the caller's extension records the characters of the first translation sent for revision, whether or not the answer is accepted, and does not count as a request. It keeps tags (in order), placeholders and glossary terms: when the answer changes them, starts with a code fence or a preamble, adds lines, is empty or cut off, or the call fails or is refused by the budget, the first translation is returned and `metadata['polish']['reason']` says why — the translation never fails because of the revision. `TranslatorResult::isPolished()` reports whether it applied; `translator` stays the first-pass translator. With `withCacheTtl()`, a requested revision is part of the cache key and a result whose revision did not apply is not stored. The instruction goes into the system message and must come from the calling code, never from editor input. Off by default. `TranslationService`'s constructor gains an optional trailing `TranslationPolisher`; positional callers are unaffected.

## [0.41.13] - 2026-10-28

### Fixed

- A streamed answer reaches the caller while the provider is still writing it. The seven streaming adapters (OpenAI, Claude, Gemini, Groq, Mistral, Ollama, OpenRouter) sent the request with `sendRequest()`, which on nr-vault's HTTP client returns only once the whole response has arrived, so every chunk reached the generator at the end and an editor saw the complete answer appear at once. They now send it with nr-vault's `sendStreaming()` (nr-vault 1.1), which keeps the DNS pin and reads the body from the wire as it is consumed. A provider without an API key (a local Ollama) streams through nr-vault's client without authentication, after the same host check as before; each such call now writes an nr-vault audit row. A timeout or dropped connection while the stream is read is reported as a provider connection error. Before the first chunk the streaming fallback chain therefore still tries the next configuration; after a chunk has been delivered the error reaches the caller, because a partly delivered answer cannot move to another configuration. A 4xx answer whose error body is cut off keeps its exception class (a 401 stays an authentication error), so it is not retried with the next configuration. A client without streaming support (nr-vault 0.16, a platform without `curl_multi_*`, a client set with `setHttpClient()`) still sends with `sendRequest()`.

## [0.41.12] - 2026-10-28

### Added

- A developer page, "Report usage from your own provider calls" (`Documentation/Developer/OwnProviderUsage.rst`), for an extension that calls an AI provider with its own code: how it checks the editor's budget with `BudgetServiceInterface::check()` before the call and reports tokens, cost, backend user and its extension key with `UsageTrackerServiceInterface::trackUsage()` after it, so the call counts against the budget and appears in Analytics and in the monthly billing report under that extension. A functional test runs the page's example against the real services. No behaviour or signature changed.

### Fixed

- A translation through `TranslationService::translateWithTranslator()` or `translateBatchWithTranslator()` keeps the caller named with `withCallerSource()`: DeepL and the LLM translator record it as the usage row's `source_extension`, and the LLM translator also puts it on its two chat calls. Before, those rows landed in "Unattributed" in the per-extension breakdown and the billing report. Rows written before the update stay unattributed. The translation cache ignores the caller, as it ignores the asking user.
- `nrllm:demo:seed` records seeded completion usage as service type `complete`, the value real completion calls record, instead of `completion`, so seeded and real rows share one row in Analytics and the billing report.

## [0.41.11] - 2026-10-28

### Added

- An editor's own budget status is public API: `UserBudgetStatusService::forUser()`, the value objects `UserBudgetStatus`, `BudgetWindowStatus` and `BudgetMeter`, and `LocalizedNumberFormatter` are now `@api`, so another extension can show the usage and limits the AI Tasks module shows and rely on them within a minor line. No behaviour or signature changed (ADR-232).

### Changed

- The billing report names its entitlement count for what it measures: "Entitled to AI Tasks" instead of "Entitled editors". Extensions that check their own permissions, such as an editor assistant or a chat, grant access their own way, and users whose access comes only from such an extension are not part of that count; the page and the Analytics documentation now say so in those words. The CSV section key `entitled_editor` is unchanged.

## [0.41.10] - 2026-10-28

### Added

- A monthly billing report in the Analytics module: for a calendar month, the estimated cost with a markup (new extension setting `billing.markupPercent`, a whole percentage, default 0), the active editors with their cost, the editors entitled to the AI features as of today, and the results by service type, calling extension and task, with a CSV export of the same month (ADR-231).

## [0.41.9] - 2026-10-28

### Fixed

- Backend views print token counts and USD amounts in the backend user's language: a German reader sees "5.138.706" and "11,40 $" instead of "5,138,706" and "$11.40". This covers the AI Tasks budget panel and its refresh after a run, the run estimate, the Analytics and overview modules, the usage columns of the provider, model, configuration and task lists, the AI actions batch estimate and the agent run cost and token figures. Amounts stay in USD.

## [0.41.8] - 2026-10-28

### Added

- The AI Tasks module shows editors their own usage today and this month against their personal budget, with a progress bar per limit, and says when no personal limit is set. The run form adds a cost estimate for one run of the task and states whether the budget lets the next run start, naming the limit that would refuse it.

### Fixed

- Reject landing-page canonical and language alternate metadata outside the document head, including misplaced or inert x-default links.

- Align the bilingual landing-page title panels with the shared Netresearch page family and keep product search and breadcrumbs in the landing content flow while retaining article navigation. Keep keyboard-selected search results immediately visible.

## [0.41.7] - 2026-10-25

### Fixed

- **`set_file_reference_alternative_text`, `attach_file_to_record` and `replace_file_reference` ask about every record that holds an inline child (ADR-230).** A file reference on an inline child record, such as a carousel item inside a content element, or a content element held by another record the way EXT:news holds content elements, was authorised against the child record and its page only, so an editor could set its alternative text, attach a file to it or replace its file while the outer record had an edit lock, was of a content type outside their `authMode` grant, or sat on a page they may not edit. The three tools now walk the inline owners in other tables up the chain and ask each the same table, page and record-level questions, with each tool's neutral refusal; an inline child whose owner is gone is refused too. An inline relation of a table to itself, the container pattern of EXT:gridelements, is not walked, because the page module edits those children on their own. `ReplaceFileReferenceTool` takes `TableReadAccessService` as a fourth constructor argument; the container wires it.
- Add the Skills marketplace to the shared Pages navigation, keep English contact and legal links in English, and recover from missing pages through a bilingual project page.

## [0.41.6] - 2026-10-25

### Added

- **The assistant can set the alternative text of one use of an image (ADR-230).** The new writing tool `set_file_reference_alternative_text` sets `sys_file_reference.alternative` on one existing file reference, in place and in the reference's own language, on a content element, a page or a record of any other table. It ships disabled in the `editing` group, works in the live workspace only, pauses for approval with the text before and after on the card, and refuses an empty text.

## [0.41.5] - 2026-10-25

### Upgrading from 0.41

- **Update the database schema.** `tx_nrllm_skill` gains `page`, which holds the page need a skill declares in its frontmatter (ADR-229, see Added). Existing rows get an empty value, which keeps today's behaviour; the next sync of a source fills it. The version digest is unchanged, so no skill is disabled and no approval is invalidated.

### Added

- A skill can declare in its frontmatter whether it works on a page: `page: required`, `optional` or `none`. The sync stores it in the new column `tx_nrllm_skill.page` (see Upgrading), a backend-authored skill sets it in the form, and `Skill::getPageNeed()` returns it as the new enum `SkillPageNeed`, or null when the skill declares nothing. The field is not part of the version digest: a change of it alone disables no skill and keeps every approval (ADR-229).

- `ApproverNotPermittedException` and `SubmitterNotPermittedException` tell callers why an approval or an input submission was refused: `getCause()` returns a `PendingCallRefusalCause` (a denied tool, an actor without backend permissions, an unreadable pending call), and `getDenialReason()` returns the tool policy's `ToolDenialReason` for a denied tool, so a surface can say that a tool has been switched off instead of blaming the actor's permissions (#1179).

### Fixed

- Keep the bilingual product site, language chooser and documentation within mobile viewports, preserve the current page when switching languages, and add portfolio and AI-stack navigation. Update typography, theme persistence and text contrast to the current Netresearch branding guidance; distinguish hosting location from OpenAI API compatibility.

- Unify the public landing-page header, language navigation and appearance controls with the Netresearch Pages family; retain product navigation and keyboard-accessible search in a separate local bar.

### Security

- **The decision and reranker images install filelock 4.2.4 and setuptools 84.2.1** instead of filelock 4.0.5 (decision) or 3.32.5 (reranker) and setuptools 84.0.0. The old filelock versions are listed in [GHSA-v4x8-3wr5-3wq8](https://github.com/advisories/GHSA-v4x8-3wr5-3wq8) (high: `ReadWriteLock` reopens its SQLite database by name, so a planted symlink makes the process overwrite its own files), [GHSA-567q-5qvw-pf92](https://github.com/advisories/GHSA-567q-5qvw-pf92) and [GHSA-9vhv-jxww-xfm5](https://github.com/advisories/GHSA-9vhv-jxww-xfm5) (both low, Windows only); setuptools 84.0.0 is listed in [GHSA-xmj3-9gf7-h52w](https://github.com/advisories/GHSA-xmj3-9gf7-h52w) (low, Windows only). Only the sidecar images are affected; the extension itself uses neither package.

## [0.41.4] - 2026-10-24

### Fixed

- A guided process can tell "keep the current content" from "skip this point". `ApprovalDenialReason` gains the case `KEEP` (token `keep`, `ToolLoopServiceInterface::DENIAL_REASON_KEEP`); the denial result for it says the point is settled and must not be called skipped. A caller that mapped "keep" to `SKIP` made the model tell the editor that they had skipped the point. Existing cases and their texts are unchanged. (#1168)

## [0.41.3] - 2026-10-22

### Added

- `SuspendedRunState` takes an optional `maxIterations` (the round cap the run's caller asked for) as its last constructor parameter and exposes it as a readonly property. Additive: existing calls keep working. (#1162)

### Fixed

- A resumed segment keeps the round cap its run was started with. `AgentRunRequest::$maxIterations` applied to the first segment only: `approve()` and `submitInput()` passed no cap, so every segment after an approval or an answered input ran on the loop default of 5, whatever the caller had asked for. The cap is now kept in the suspended state (the `suspended_state` JSON, no schema change), carried across a re-suspension, and clamped to `AgentRuntime::MAX_ITERATIONS` again on resume. A run that asked for no cap, and a run suspended before this release, resume on the loop default as before. (#1162)

- `set_page_social_image` with `replace` removes a copy of the old reference that a translation left on the default-language page, also on TYPO3 14.3.10. Since 14.3.10 the DataHandler aligns every inline child of a page that gets a new one to the page's language and clears its translation pointer (core 68242812b9), so the copy was no longer deleted with its parent; the tool refused the write and reported a second live reference. The tool now names the copy in its delete. (#1163)

## [0.41.2] - 2026-10-22

### Added

- GitHub skill-client contract tests verify encoded commit/file requests, resolved Vault credentials, denial before credential reads or transport, the default audited-client route, HTTP status/rate-limit boundaries and malformed-response diagnostics. (#1086, #1089)

### Changed

- **The decision and reranker sidecars declare their dependencies in `pyproject.toml` and lock them in `uv.lock`** (`Build/decision`, `Build/reranker`), replacing `requirements.txt`, the hand-made `requirements.lock` and `check-lock-matches-requirements.sh`. Both images install with `uv sync --locked`, which checks every wheel against the sha256 in `uv.lock` and refuses source distributions; torch still comes from the PyTorch CPU index. Renovate can now regenerate the lock with each update. The lock check is `uv lock --check`, run by `decision-sidecar.yml` and `reranker-sidecar.yml` instead of `composer ci:test:repo`. Apart from certifi (see Security), every package version and wheel hash is unchanged from the previous locks, including transformers 5.20.1 and sentence-transformers 6.1.0. (#1138)

### Fixed

- An invoked process skill is composed as its own system-message section, "Active process", ahead of the approved skills, and both preambles state that the process governs the order of steps and the structure of answers while the approved skills keep applying to wording, terminology and safety. Before, an approved skill attached always could override the process's structure, so a guided tour ended its first turn without the tool calls it prescribes. A run without a process composes exactly as before. (#1157)

- Reject explicitly truncated GitHub repository trees before skill materialization or orphaning; preserve the last known-good skills for repository and marketplace sources. (#1074)

- Malformed GitHub skill responses retain their typed failure even when the diagnostic logger throws a RuntimeException or Error. Existing bounded diagnostics remain best effort. (#1089)

- **The decision and reranker sidecar images build again.** Since the base image moved to `python:3.15-slim` (#1147), both builds stopped at the dependency install: the images install their locked packages as wheels only, and markupsafe 3.0.3 and PyYAML 6.0.3 publish none for Python 3.15. Both Dockerfiles are back on `python:3.14-slim`, now pinned by digest in both, and a Renovate rule keeps them below 3.15 until every locked package ships a cp315 wheel. The `Decision Sidecar` and `Reranker Sidecar` workflows now also build the image (without pushing it) when a pull request changes the sidecar, so such an update can no longer merge green. (#1151)

### Security

- **The decision and reranker images install certifi 2026.10.19** instead of 2026.7.22, which still bundles the emSign root CAs whose intermediate CA keys were compromised ([GHSA-6q48-6c7w-9gw2](https://github.com/advisories/GHSA-6q48-6c7w-9gw2)). Only the sidecar images are affected; the extension itself does not use certifi. (#1138)

## [0.41.1] - 2026-10-21

### Upgrading from 0.41.0

- **Update the database schema.** `tx_nrllm_skill_source` gains `sync_lock_token` and `sync_lock_version`, which hold the persisted synchronization lease (ADR-221, see Fixed).
- **Skill sources, skills and the skill audit table must share one database connection.** Synchronization publishes their changes in one transaction.

### Added

- Document the existing skill manifest fingerprint's canonical identifier/body-checksum format and distinguish it from frontmatter-aware version approval.

- Dashboard quick-test regression tests require successful completions and
  verify the selected provider, caller/default prompt, returned content/model
  and each token count with controlled service responses.

- Marketplace parser contract tests verify supported repository identities, optional plugin refs, continuation after unsupported entries and precise invalid-catalogue diagnostics. The Skills manual distinguishes repository commit pinning from marketplace index URL selection and per-plugin refs.

- Backend regression tests verify the wizard's selected model and configuration
  records, provider-scoped active model lists and the model used by chat probes.

- Add provider resilience boundary oracles for closed circuit waits, malformed cached timestamps, and conservative response-status retry classification.

- Add skill prompt-placement regression oracles for mixed message shapes, approved-instruction system boundaries, malformed user content and preserved message metadata.

- Add database-backed skill provenance oracles for exact source identity, immediate reclassification and missing, deleted, hidden or disabled sources; keep unknown publisher trust untrusted.

- Streaming regression oracles cover first-token timing, provider versus consumer retries, iterable guardrail ordering, failed-redactor continuation and numeric budget metadata.

### Changed

- Skills documentation states the scanner's heuristic limits
  and the explicit audit-row retention exception. Source comments now match
  the existing detection and purge paths.

- Record the persisted-source ownership and publication contract for skill
  synchronization in ADR-221 and specification 019, which this release
  implements (see Fixed).

### Fixed

- **A process skill attached "on demand" can be listed and started.** The configuration form offers a process skill only in the field "Skills loaded on demand", but the process catalogue (`ProcessSkillCatalogue::forActor()`) and the start and continuation checks read only the skills loaded always. A process attached the way the form allows was not listed, its invocation was refused as not attached, and a continuation dropped it as detached. Both now read the attachments in either load mode (ADR-214 items 4 and 6), so an existing "always" attachment of a process skill still counts.

- Clarify MCP administration contacts, output classification and
  operation-budget refusals; document the existing in-flight cancellation
  path.

- **MCP source comments describe the implemented boundaries.** Clarify legacy and delegated credentials, explicit collision checks, the vault allowlist policy, discarded catalogue entries and locally named omitted content types. Runtime behavior and public signatures are unchanged.

- **Provider setup documents the actual IP-literal policy.** Private and loopback IP endpoints need an exact TYPO3 HTTP allowlist entry, just as private hostnames do; wildcard entries do not bypass the private-address guard.

- **Skill ingest tests verify diagnostic excerpts and declared fingerprints.**
  Exact matched excerpts, bounded encoded-payload prefixes and low severity have
  behavioral oracles. An independently hashed manifest and the empty-manifest
  refusal protect externally declared fingerprints from serialization drift.

- Keep skill approval diagnostics within their 20-detail limit even when a field contains invalid UTF-8; count further findings and continue checking subsequent fields.

- **Task input help matches the existing supported sources.** The reserved
  file value is labelled and documented as inert; its persisted value remains.
  The table example no longer advertises an ignored SQL `where` option.

- **Agent inbox input retention.** A rejected input submission preserves
  checked and unchecked checkbox states as well as escaped text on its own
  run card. It no longer copies those values into other waiting run cards.

- Keep queued agent recovery decisions and original failures intact when an
  optional diagnostic logger throws; retain write fences, guarded settlement
  and dispatch behavior (ADR-225).

- Echo Gemini native function-call IDs in their own results through reordered parallel calls and persisted approval resume; reject malformed or ambiguous owned associations while retaining ID-less and unambiguous legacy replay.

- Gemini now encodes known function argument and result roots as JSON objects,
  including empty and numeric-key maps in saved approval resumes. Public tool
  arguments and replay carriers remain unchanged; arbitrary nested JSON-kind
  loss remains outside this bounded repair (ADR-224).

- **Gemini tool conversations retain native thought signatures (ADR-222).** The existing response/transcript carrier preserves complete native parts through tool steps and stored resume. Gemini and OpenAI Responses distinguish ownership, keep foreign visible text and ordinary calls, and refuse ambiguous recognized replay state before contact.

- Governance audit write failures and failing diagnostic loggers preserve the
  original guardrail and context decisions, including observation mode.

- Preserve the refused MCP import report and recorded server failure when
  an optional warning logger throws; retain the existing imported catalogue.

- **MCP imports preserve schema constraints.** Tools with root `minProperties`, `maxProperties`, `enum` or `const` constraints are skipped with a keyword-specific reason instead of importing a weakened schema. Legacy `dependencies` and `$recursiveRef` are also refused at root and nested levels; nested self-contained constraints remain intact.

- Preserve Ollama model-picker defaults when warning delivery throws; regression cases cover transport and logger exceptions and errors. Document the fallback list separately from connection health.

- Tool Playground preserves paused, guardrail and cancelled outcomes in stream and batch responses, retains the received trace, and directs waiting runs to Agent Runs. An event stream without a settled outcome is shown as incomplete.

- **A failing preview read check no longer blanks the approval inbox.** The affected preview stays withheld; other waiting cards remain available. Captured previews still belong to the run owner.

- **Skill metadata closes only at a standalone delimiter.** A YAML key beginning
  with three dashes no longer cuts off later metadata, including tool
  declarations. Malformed closing-marker prefixes are rejected; EOF delimiters,
  CRLF input and later Markdown separators remain supported.

- Preserve the generic skill-token JSON failure response when its optional diagnostic logger throws. Vault and persistence errors still attempt the existing cause-context log; diagnostic failures cannot disclose their details or replace the response.

- Update the development-only `source-map-js` lock entry to 1.2.2 to address
  [GHSA-68fv-2mgg-jv7q](https://github.com/advisories/GHSA-68fv-2mgg-jv7q);
  retain every other dependency version.

- Keep the streamed guardrail audit prefix within its documented 50,000-byte limit even when one provider chunk crosses it; delivery and raw usage accounting retain the complete output.

- **The task catalogue warns when every task is inactive.** Active counts use
  the same query as the executable task list, excluding inactive and deleted
  records while retaining its existing backend hidden-record policy.

- Configuration and task wizards now use criteria-mode configurations without requiring a pinned model. The existing completion path selects the model at generation time; unmatched criteria retain fallback suggestions and budget refusals remain errors.

- Verify agent timeline write-record identity and measured provider metadata with meaningful display oracles, including one-field serving swaps, zero first-token latency, cache hits and failed calls.

- Analytics functional tests restore persisted instance settings after rendering, so Core extension-default synchronization cannot leak the enabled fallback reorder switch into a later default-off test.

- Governance documentation now describes effective retention override rows, the publisher-trust floor and reported-zero cost precedence. Typed and cache-codec usage tests preserve measured zero against positive model pricing.

- Skill composition regression tests cover exact byte limits, repeated tail
  drops, invalid leading entries, composite identities and instruction pins.

- **Skill instruction boundary tests protect existing contracts (ADR-214).**
  Later revoked pins, incomplete policy stores and invalid instruction identities
  have direct behavioral assertions. Literal format-1 digest reference values
  protect persisted approvals from accidental serialization changes.

- **DeepL budget tests verify the actual configured scope.** Single and batch
  translations must resolve the named active configuration and pass its exact
  object, acting user and planned cost into the pre-flight check.

- Strengthen the Tools controller regression tests for persisted re-enable
  operations, Boolean form values and the group/per-tool availability cascade.

- Gemini synchronous chat and tool responses now preserve every visible text part and separate native `thought: true` parts into `thinking`. Existing inline `<think>` extraction is applied once to joined visible text; native and inline contributions are combined with one newline. Native parts, tool calls and other response fields remain unchanged (ADR-223).

- **MCP server cards describe delegated authentication correctly.** Discovery uses its separate credential and tool calls need an actor-bound session; an empty legacy credential no longer advertises delegated or unsupported modes as unauthenticated. Only an empty legacy reference is described as anonymous; a reference of `0` is not.

- **MCP imports report tool names reserved by another server.** Different
  identifier/name pairs that map to the same local name are skipped with a
  reason, including names retained by orphaned tools of inactive servers.
  Other valid proposals remain importable and existing catalogues keep their
  ownership.

- **Unticking every tool in the Playground now offers no tools.** The browser sends an explicit empty selection, which the existing runtime handles as a plain completion; omitted selections from older clients still use the globally enabled set.

- **Skill synchronization owns a persisted lease (ADR-221).** Missing and deleted sources fail before remote contact. Claims, heartbeat renewal, interrupted-sync recovery and completion use the current database row and an opaque owner token. Publication fences skill, orphan and audit changes in a short transaction; lost ownership or a rollback reports no published changes. Source, skill and audit tables must share one database connection.

- **Task input remains best effort when readers or diagnostics fail.**
  Deprecation-log reader exceptions and errors return the existing localized
  read-error placeholder. Syslog, table, picker-policy and deprecation failures
  attempt to log their original cause and context; a failing logger cannot
  replace generic input or expose private reader or diagnostic details.

- **Tool-provider diagnostics do not abort registration.** Logger failures
  while reporting a colliding name or a broken provider preserve registered
  rows and healthy providers. Diagnostics retain their original level, message
  and cause; builtin validation and execution gates keep their behavior.

- Pin MCP catalogue row identity and original creation timestamps on revival and repeated CLI imports; clarify that the imported count includes existing accepted tools.

- **Optional tool declaration diagnostics preserve catalogue rendering.** A
  logger failure while reporting a malformed editor action leaves that tool
  under its wire name and keeps healthy sibling declarations visible. Tool
  availability and the original warning level, message and cause stay intact.

## [0.41.0] - 2026-10-20

### Upgrading from 0.40

- **Composer constraints** of `^0.40` do not admit 0.41.0: a consumer needs `^0.41` added to its `netresearch/nr-llm` requirement. Callers of the PHP API are unaffected; every changed signature adds an optional parameter.
- **A class outside nr-llm that implements one of three interfaces has to follow them:** `AgentRuntimeInterface` gains `cancelIfWaiting()` and `endProcess()`, `ToolCallPolicyInterface` gains `skillAllowListForRun()` and an optional last parameter on `decide()`, `explain()` and `filterOfferable()`, and `ToolLoopServiceInterface` an optional last parameter on `runLoop()` and `resume()` (see Added and Changed).
- **Update the database schema.** The release adds tables, columns and an index (see Added).
- **Evaluation regression tolerances are validated before a run.** All four CLI drop options and `RegressionThresholds` require finite values in the inclusive `0..1` interval. Invalid strings, infinity, NAN and out-of-range values fail without starting evaluation or storing a measurement; zero and negative zero remain valid.
- **Run the upgrade wizard "Write the version digest onto existing skills" (`nrllmAdr214SkillVersionDigest`).** It writes the new version digest onto every synced skill. A row whose stored name, description, support status, allowed tools or body no longer match what the sync wrote is disabled, recorded in the skill audit trail as `version_digest_unverified` and left without a digest until its next sync. Rows without a digest keep the body-only integrity check and cannot be approved.
- **After the upgrade a frontmatter-only change upstream disables an enabled skill** on the next sync, as a body change already did. Expect more re-reviews for sources that change their frontmatter.
- **The name, description and body of a synced skill are read-only in FormEngine.** An edit of any of them fails the integrity check, as a body edit already did.
- **No skill version is approved after the upgrade**, so every skill keeps today's fenced frame until an administrator approves a version.
- **Eleven skill fields and nine skill source fields are now `exclude` fields (ADR-214 item 3):** on `tx_nrllm_skill` the source, trust level, body checksum, version digest, enabled and hidden flags, allowed tools, support status, orphan flag, stored frontmatter and data class; on `tx_nrllm_skill_source` the type, trust level, hidden and enabled flags, URL, ref, pinned SHA, expected fingerprint and access token. A backend group that edited any of them needs the field granted explicitly under "Allowed excludefields"; the name, description and body stay outside the list.
- **A hidden or disabled skill source no longer vouches for its skills' provenance.** Their approved versions fall back to the fenced frame until the source is active again.

- **Handle tool-loop suspensions before the common exception catch.**
  `ToolApprovalRequiredException` and `ToolInputRequiredException` now also
  implement the common marker. Direct tool-loop consumers must catch these
  specific signals first to preserve their resumable state.

- **Update the database schema and re-evaluate quality-routing golden sets (ADR-220).** The new content-free `tx_nrllm_eval_result.generator_provenance` column identifies the actual serving provider instance, outbound alias and reported model. Legacy aggregates remain readable, but unverified scores no longer contribute to core quality routing or generator regression baselines. Mixed/unknown runs are stored and fail `--fail-on-regression` as an unverified comparison.

### Added

- Behavioral tests cover reciprocal rank fusion's weighting, CLI outcome derivation windows and Poppler subprocess arguments, pipe drainage, page ordering, failures and cleanup. The stderr flood regression has a bounded assertion failure.

- **Worker operations (ADR-219).** `nrllm:agent:status` reports queue wait,
  unknown timings, expired run leases and transport-scoped consumer heartbeats,
  with JSON output and explicit health thresholds. Queue-entry time is recorded
  on enqueue and requeue; legacy rows remain unknown. Idle consumers renew
  process heartbeats independently of run leases, with bounded retention.

- **Compatible common-marker runtime and logic exceptions (ADR-053).**
  `Exception\RuntimeException` and `Exception\LogicException` retain their
  native parent hierarchy and provide marker types for internally generated
  failures. The public API snapshot gains these two types.

- **Retrieval experiment provenance (ADR-215).** Registered retrievers can add the optional `RetrievalProvenanceProviderInterface` and readonly `RetrievalProvenance` (`@api`) to declare corpus, model, chunking, pipeline and execution revisions. The existing result row preserves benchmark/variant fingerprints and privacy-filtered measured rankings, form, hard class and latency. The API inventory is additive.

- **Optional actor-bound MCP authentication (ADR-217).** Delegated servers
  exchange explicitly mapped initiating-actor Vault credentials through RFC8693,
  with audience and scope grants, shared operation deadlines and cancellation.
  Temporary Bearer references bind their initiating owner without group grants,
  are renewed per HTTP leg and removed on operation completion; discovery uses
  a separate configured reference. Background access needs an explicitly trusted
  Vault technical identity. Existing servers
  retain their legacy authentication. New resolver/session contracts and mode
  values are additive. Confidential exchange requires nr-vault's additional
  body-field capability (PR 409); public clients use its existing injection API.
  Delegated credential references accept canonical Vault UUIDv7 or ASCII aliases
  of 3–255 characters; malformed references fail before IdP contact.

- **Invocation rules extend the existing tool gate (ADR-216).** Tagged
  `ToolInvocationRuleInterface` implementations see final arguments, the actor,
  configuration, a resolver's target and prior invocation outcomes immediately
  before execution, including approval and input resumes. Rules compose with
  AND; a failed rule or unavailable required history refuses execution with
  stable reason codes. The rules add no member to `ToolCallPolicyInterface`; its new run allow-list member comes from ADR-038 item 5 (see Changed). New `@api`
  invocation types and a trailing optional `SuspendedRunState::$invocationHistory`
  preserve observations outside the model transcript; legacy states are marked
  incomplete. A trailing optional `ToolExecutionContext::$initialInvocationHistory`
  carries authoritative runtime history; same-run queue retries with missing
  observations are incomplete. First attempts and retries without added rules
  retain their behaviour. Denials consume no remote-call budget and do not fence a write.

- **Architecture and acceptance specifications for retrieval provenance,
  per-invocation tool rules, optional delegated MCP authentication, companion
  document-source synchronisation and worker operations (ADR-215 to ADR-219).**
  ADR-215, ADR-216, ADR-217 and ADR-219 are implemented in this release (see
  their entries); companion document-source synchronisation (ADR-218) is not.

- **Approved skill versions instruct (ADR-214 items 1 and 2).** An administrator approves one version of a skill in the Skills module (new "Review and approve versions" action). The approval binds to a digest over the body and the frontmatter fields the model reads, and to the skill's source; the form posts the digest it showed and a changed version is refused. A version whose approval is unrevoked and whose source is classified at or above the new setting `skills.instructionTrustLevel` (default `verified`) is composed into the system message as an instruction, behind the configuration's prompt and snippets or appended to a caller's own system message. Every other skill keeps the fenced frame in the first user message. Revocation is per version digest. Approvals, revocations and refused approvals are recorded in the skill audit trail. A version containing characters a browser does not show but a model reads (tag characters, zero-width and direction marks, no-break spaces) cannot be approved; the review page lists each one.
- **`Skill::getVersionDigest()`, `setVersionDigest()`, `isProcess()`, `getIsProcess()` and `setProcess()`** (`@api`). The API surface snapshot gains them.
- **New tables and columns:** `tx_nrllm_skill_approval`; `tx_nrllm_skill.version_digest` and `.process`; `tx_nrllm_skill_audit.version_digest`.
- **A suspended run re-checks the approved skill versions it holds before it resumes (ADR-214 item 6).** The run stores each instruction as a pin (skill, source, version digest). On a resume after an approval decision or a typed input, a pin whose approval was revoked, whose snapshot no longer matches its digest, whose skill was deleted, disabled, hidden or orphaned, or whose source is no longer active or fell below `skills.instructionTrustLevel` stops the run with `SkillInstructionWithdrawnException` before any pending call executes; the run fails with a message naming the skill and the reason. A damaged stored pin never holds.
- **`SkillPin`, `SkillInstructionWithdrawnException`, `SuspendedRunState::$skillPins` (trailing optional constructor argument) and `SuspendedRunState::withSkillPins()`** (`@api`, additive). A state stored before this release rehydrates without pins.
- **A run's skill allow-list as a value (ADR-038 item 5).** `Netresearch\NrLlm\Domain\ValueObject\SkillToolAllowList` (`@api`) holds the union of the `allowed-tools` declarations a run resolved at its start; `null` names no restriction. `toStored()` and `fromStored()` give its persisted form, which keeps `[]` and `null` apart. `SuspendedRunState` and `AgentRunRequest` gain an optional `skillAllowList`. The API surface snapshot gains these lines.
- **Skills written in the backend (ADR-214 item 3).** A skill source of the new type "Written in the backend" holds skills authored through FormEngine, with `sys_history` and the DataHandler's field rights. Such a skill is admitted by its source's trust level, its version digest is computed from its current fields, and an edit takes an approved version out of the system message until the new version is approved. The Skills module offers "New skill" on a backend source and an edit link on its skills. A backend source cannot be synced.
- **A skill's tool declaration counts only where something vouches for it (ADR-214 item 3).** The run allow-list reads the declaration of a backend-authored skill's most recent approved version from its own source, and the declared empty list while none is approved, whatever its live field says. A skill whose source is missing, hidden, disabled or of an unknown type, and a synced skill whose stored fields fail the integrity check declare the empty list: they restrict the run instead of widening it. A process skill contributes to the allow-list only in a run that invokes it; attached or forced without an invocation it adds neither tools nor a restriction.
- **Skills load on demand (ADR-214 item 4).** A configuration has a second skill field, "Skills loaded on demand". An agent run lists the approved instruction skills attached there by uid, name and description in the description of the new builtin `load_skill`, and the model loads one when the task matches: the section joins the run's system message before the next call, the tool result confirms the load without the body, and a second load of the same version appends nothing. The load re-checks the attachment, the record and the approval at that moment, and a section that would leave less than 10 % of the context budget is refused (item 7). `load_skill` is offered only when the list is not empty; a skill's `allowed-tools` and the configuration's allowed tool groups do not restrict it, the global tool state and the trust zone do. Attachment grants a skill's declared tools in both modes; a load grants none (item 5).
- **`LlmConfiguration::getSkillsOnDemand()`, `setSkillsOnDemand()`, `addSkillOnDemand()`, `removeSkillOnDemand()` and `getAttachedSkills()`** (`@api`, additive).
- **New column** `tx_nrllm_configuration_skill_mm.load_mode` (default `always`) and the field `tx_nrllm_configuration.skills_on_demand`.
- **`SkillToolAllowList::$processBound`** (`@api`, additive: an optional constructor argument and a property). It marks the list of a run that invokes a process skill; there `load_skill` is offered only when the process skill's vouched declaration lists it, so an invoked process skill without a vouched declaration leaves the run no tool (ADR-214 item 5). The stored form carries it only when set.

- **The approval card names a write's record and fields as structured values (ADR-214, amending ADR-136).** `Netresearch\NrLlm\Service\Tool\PendingTargetInterface` (`@api` extension point) has a write tool return a `Netresearch\NrLlm\Domain\ValueObject\PendingWriteTarget` (`@api`: a `RecordReference` and a sorted list of field names) for a pending call, read from its arguments only. All 17 built-in writers implement it; the ones that create their record return none. `PendingCallView` carries it as `pendingTarget`, and `declaresWrite` says whether the pending call is a write at all.

- **The approval card gives a write proposal its fields as structured values (ADR-214 item 9).** `Netresearch\NrLlm\Service\Tool\StructuredPreviewInterface` (`@api` extension point) has a write tool return one `Netresearch\NrLlm\Domain\ValueObject\FieldProposal` (`@api`) per field it would change: the column, its TCA label, the value stored now, the value the call would write, and an optional `FieldMeasure` (`@api`: the plain-text length and a configured range). `update_page_metadata`, `update_content_element` and `set_page_social_image` implement it. `PendingCallView` carries the list as `structuredPreview`, read with the rights of the user the card is shown to; the preview lines are unchanged. The new setting `tools.structuredPreview.ranges` (`table.field:min-max`) holds the ranges, shipped as `pages.description:140-160`. Values are raw: a rich-text body is its stored HTML, and the consumer escapes it. The API surface snapshot gains the three types.

- **A guarded cancel for a run that waits for a human (ADR-214).** `AgentRuntimeInterface::cancelIfWaiting()` cancels a run only while it is `waiting_for_approval` or `waiting_for_input`, in one conditional update, and returns a `GuardedCancelResult` (`@api`) with whether it won and the run's status after the attempt. Only the run's initiator or an administrator may call it; anyone else, and an unknown run, get "not cancelled" with no status. `cancel()` is unchanged.

- **A denied approval can carry a reason (ADR-214, amending ADR-200).** `ApprovalDecision` takes an optional `Netresearch\NrLlm\Domain\Enum\ApprovalDenialReason` (`@api`: `variant`, `skip`) and refuses one together with an approval. `ToolLoopServiceInterface` declares the tokens as `DENIAL_REASON_VARIANT` and `DENIAL_REASON_SKIP`. The loop renders it on a pending write as `reason: variant` or `reason: skip` beside `decided_by`, in place of the advice to ask again; a pending call that is no write keeps the plain denial.
- **Snippets in a caller's system message (ADR-214 item 8).** A caller such as the chat that sends its own system message suppresses a configuration's system prompt and snippets. An administrator can now mark a snippet in the snippet library ("Mark for a caller's system message"): the mark is a digest of the snippet's composed block, name and text, and its tags, and any later edit of these takes the snippet out until it is marked again. A configuration that ticks the new option "Marked snippets in the caller's system message" appends its selected, marked snippets to the caller's first system message, also on a run with forced items (playground, queued runs), where then neither the configuration's prompt nor an unmarked snippet, forced or tag-selected, is added; a marked forced snippet joins the caller's message when the configuration opts in. Only administrators write the mark, the option and the configuration's snippet tags; marks and unmarks are logged with the acting administrator.
- **An agent run whose approved skill sections do not fit the model's context window with 10 % headroom does not start (ADR-214 item 7).** It fails before the first provider call with `SkillSectionNotAdmittedException` (`@api`), naming the skills. The window is the resolved model's for a criteria-mode configuration; a run with sections and no known window does not start.
- **New columns** `tx_nrllm_promptsnippet.caller_system_digest` and `tx_nrllm_configuration.snippets_in_caller_system_message`; `LlmConfiguration::isSnippetsInCallerSystemMessage()`/`setSnippetsInCallerSystemMessage()` (`@api`, additive) and `PromptSnippet::getCallerSystemDigest()`/`setCallerSystemDigest()`.

- **A write states whether it did everything it planned (ADR-214).** `ToolResult::withWriteTarget()` takes an optional third argument, the new `@api` enum `Netresearch\NrLlm\Domain\Enum\WriteCompleteness` (`COMPLETE`, `PARTIAL`), and the `tool_write` step of a run carries it as `writeCompleteness`. Every built-in writer states it on every return, by what it reads back: `update_content_element` when some fields did not take, `delete_record` when records that should have gone with it are still there, `move_page` when translations stayed behind, `replace_file_reference` when the translations are not settled or a text it was asked to set did not take, and `create_translation_draft` when a text field still holds the source text or its text write failed are `PARTIAL`. A complaint of TYPO3 beside a write that the read-back shows complete leaves it `COMPLETE`; the answer still names it. A third-party tool that does not pass it leaves the value null, which means "not stated" — read it as "check the record", never as complete. `ToolResult` also gains `hookFailedAfterWrite` and `withHookFailedAfterWrite()` (an error result carries neither), and the write step carries `hookFailedAfterWrite`, which the tool loop sets from the same DataHandler failures its hook-failure note names. The tool's completeness is left as stated. The API surface snapshot records the enum, the optional parameter and the two members. `replace_file_reference`, `attach_file_to_content_element` and `attach_file_to_record` now refuse a text longer than its column takes (a `title` over 255 characters), which core would cut without a word, and an asked empty text that reads back as NULL counts as not taken: NULL falls back to the file's metadata, where `''` is an explicit empty override.

- **A guided process is decided in the chat, one proposal per turn (ADR-214 items 6 and 9).** In a run that holds a process pin, a turn with an approval-bound call suspends on exactly one: the first that declares a write, else the first approval-bound call. Reads that need no approval and are not remote run before the suspend; every other call of the turn gets an error result. Only the run's initiator decides such a run: `ResumeCoordinator` refuses anyone else with `ProcessRunDecidedInChatException`, and on a configuration with `require_second_approver` it stops the run (`failed`, `approval_denied`) with `ProcessRunNeedsSecondApproverException` before the four-eyes gate, on an approval, a denial and an answer alike. The Agent Runs inbox and the Tool Playground refuse such a run server-side, and the inbox shows it read-only. A run holds a process pin when the approval snapshot of one of its pinned skill versions marks it a process; a pin whose approval cannot be found counts as one, so the guards apply. When an approval cannot be read, the runtime refuses a decision that would end the run or turn its decider away as retryable with `ProcessVerdictUnavailableException`, the inbox and the Tool Playground refuse every decision on such a run the same way, and the run keeps waiting. A process skill reaches a run only through an invocation (ADR-228, below), so nothing changes for existing runs.

- **`ask_choice`, a choice builtin (ADR-214 item 9).** It asks the person one question with 2 to 10 answers given in the call and suspends the run for input; it reads and writes nothing, is offered to non-admins and ships disabled: enable it only where the client can answer a run that waits for input. `Netresearch\NrLlm\Service\Tool\ArgumentInputSchemaInterface` (`@api` extension point) lets an input tool build its schema per call. The API surface snapshot gains it.

- **Start, continue and end a guided process (ADR-214 item 10, ADR-228).** `AgentRunRequest` takes two trailing optional arguments: `invocation`, a `Netresearch\NrLlm\Domain\ValueObject\SkillInvocation` (`@api`: a skill uid and an optional `SubjectRecord` (`@api`) of table, uid and language), and `predecessorRunUuid`. Neither carries a pin: the runtime checks the invocation at start and again at worker pickup, and derives a continuation's process and subject record from the predecessor run. The start checks read the acting backend user as it is now, so a queued request is held to the user's current admin flag and groups. A refused start settles the run `failed` with `ProcessInvocationRefusedException`, whose `reason` is a `Netresearch\NrLlm\Domain\Enum\ProcessInvocationRefusal` (`@api`), and the termination reason `policy_denied`; a queued run is refused the same way at pickup, without a retry or a dead letter. A process a run starts passes the same window admission as the other start sections (ADR-214 item 7), measured against the model the send runs on; a process it continues is not admitted again. A process runs from its approval snapshot: its text and its declared tools stay those of the approved version after the record is edited. A run records what it started with as a `lineage` event (`AgentEventKind::LINEAGE`), uids and a digest only; a refused continuation records the process it would have carried on, or the run it continued, so a refusal never drops the process for the next turn. A continuation whose predecessor is gone — purged by retention, never there, or another user's run — goes on without a process and reports a `predecessor_gone` dropped source instead of being refused. A turn that names a refused run still queued for a retry is refused until that run ends, and a conversation with more than 32 refusals in a row that could not read the process lets it go with a `refused_too_often` notice. `AgentRuntimeInterface::endProcess()` lets the initiator or an administrator end a process: a waiting run is cancelled, applied writes stay, and no turn of the conversation hands the process on again; a turn that waits for a decision at that moment does not resume, and one that is running stops at its next step. `AgentRun` (the result of `status()`) gains the trailing optional `holdsProcess` and `processSkill`, so a chat can restore a tour after a reload. `RunAugmentation` gains `processPin`, `bakesSystemPrompt`, `admitsProcess`, `forProcess()` and `withProcess()`, marked `@internal`: the runtime sets them and replaces any pin a caller sets. `ToolExecutionContext` gains a trailing optional `subjectRecord`, and `SkillToolAllowList` gains `withDeclaration()`. The API surface snapshot gains these lines; every change is additive. A process approval that cannot be read is retried rather than taken for a withdrawn one: a queued run goes back to the queue. The new index `run_kind_sequence` on `tx_nrllm_agentrun_event` serves the lineage read; run the database analyzer after the update.
- **The process skills an actor may start (ADR-228).** `Netresearch\NrLlm\Service\Agent\Process\ProcessSkillCatalogue::forActor()` (`@api`) returns `InvocableProcessSkill` values (`@api`) for the skills attached to a configuration whose current version is an approved instruction marked a process, for an actor who may use the configuration. It returns none for a service account or a configuration with `require_second_approver`. The backend AJAX route `nrllm_process_skills` serves the list for the current user as JSON.
- **`highlight_record`, a highlight builtin (ADR-214 item 9, ADR-228).** It names the record the current point of a process is about: the run's subject record or, for a page, a content element on it in the subject's language or in all languages. The run records a `highlight` step (`RunStep::KIND_HIGHLIGHT`, `AgentEventKind::HIGHLIGHT`) with the table and uid. `ToolResult` gains `highlightTarget` and `withHighlightTarget()`, refused on an error result. The builtin reads nothing beyond that check, is offered to non-admins and ships disabled.

- **Verified evaluation generator identity (ADR-220).** Configuration-driven completion/chat terminals add reserved serving provenance from the actual successful model resolution, including fallback and call overrides. Optional provider/model quality and verified-generator repository capabilities retain the existing interfaces and response API. Per-prompt details gain additive serving metadata; default metadata privacy keeps content-free aggregate eligibility.

### Changed

- **Cache regression oracles now distinguish raw keys that share a sanitized or truncated prefix.** Idempotency tests verify separate answers and correct replay, bypass for unusable keys, and successful provider answers despite cache failures. Failed provider calls must propagate their original exception on every retry; the assertion is outside the expected-exception catch. Functional circuit-store tests verify independent state for colliding readable prefixes; selected faults must fail behavioral assertions.

- Strengthen the use-case pack controller regression tests for read-only plans,
  POST confirmation, real installation, repeat installs and operator feedback.

- **Retrieval regression checks require comparable benchmark provenance (ADR-215).** Corpus or scoring-label changes and unknown legacy provenance skip numeric comparison; `--fail-on-regression` now fails in those states. A changed model, chunker or pipeline on the same benchmark remains comparable and is reported as a treatment change. The first known run establishes a baseline. Existing retrievers still run without the optional capability.

- **Existing skill attachments are "loaded always"** by the new column's default; nothing changes for them. The field formerly labelled "Attached Skills" is now "Skills loaded always" and no longer offers process skills.
- **A configuration's snippet tags are an administrator's field** (`exclude`, `HIDE_FOR_NON_ADMINS`): they route marked snippets into a caller's system message (ADR-214 item 8). Editors no longer see or change them.
- **The agent loop measures the context window against the model a criteria-mode configuration resolves to** (ADR-143), not the unknown-model fallback of 8192 tokens: the fit before each send, and the admission of a loaded skill section. A section is not admitted when no model resolves, or when the model's context length is unknown.
- **An `enum` in an input schema is enforced when the input is submitted (ADR-105, ADR-214 item 9)**, at submission and again at resume; before, the validator ignored it. The Agent Runs inbox renders such a field as a select of its members.
- **The sync's change test and the compose-time integrity check compare the version digest (ADR-214 item 1)** instead of the body checksum. `body_checksum` keeps its body-only meaning for the signed manifest and for rows without a digest.
- **A skill whose frontmatter sets `process: true` is not composed from an attachment or a forced skill**; it is skipped with a warning. Process skills reach a run only through an explicit invocation (ADR-214 item 6, ADR-228; see Added).

- **Provider registration documentation matches container behavior (ADR-022).**
  Attribute discovery keeps providers private, scans only the NrLlm namespace
  and orders registrations without resolving duplicate identifiers. The API
  reference describes typed messages, vision content, tools and the optional
  document/decision capability interfaces. Priority regressions assert the
  actual registration order.
- **BREAKING for implementations of `ToolCallPolicyInterface` and `ToolLoopServiceInterface` (ADR-038 item 5).** `ToolCallPolicyInterface::decide()`, `explain()` and `filterOfferable()` take an optional `?SkillToolAllowList $runAllowList` last, and the interface gains `skillAllowListForRun()`, which resolves the list over the configuration's skills and the run's forced skills; without the argument the policy keeps the configuration-only resolution. `ToolLoopServiceInterface::runLoop()` takes an optional `?SkillToolAllowList $skillAllowList` last, the list a queued run was enqueued under, and `ToolLoopServiceInterface::resume()` an optional `?ApprovalDenialReason $denialReason` last (ADR-214 item 9). Callers are unaffected; a class outside nr-llm that implements either interface has to add the parameters and the method.
- **The decision sidecar installs transformers 5.20.1 and the reranker sentence-transformers 6.1.0.** `requirements.txt` and `requirements.lock` move together, so `check-lock-matches-requirements.sh` keeps passing. Only the bumped entry changes in each lock; every other pinned wheel resolves unchanged.

- Exception and streaming guides distinguish nr_llm-defined failures from
  dependency exceptions. Seven adapter contract cases verify unchanged PSR-18
  network-failure propagation and the absence of an adapter retry loop.

- **Changelog entries are written as fragments in `changelog.d/`.** A pull request adds `changelog.d/<branch-slug>.<section>.md` instead of editing `## [Unreleased]`; the release commit folds them into `CHANGELOG.md` with `composer changelog:collect`. `composer ci:test:changelog` refuses a malformed fragment and a release commit that leaves fragments behind. See `changelog.d/README.md`.

### Fixed

- **A repeated disable in the skills module keeps the sync's mark.** Sending a disable for a skill the sync had already disabled turned its `disabled_by` mark from `sync` into `admin`, which lifts the restriction a sync disable keeps on a run. The module's toggle now changes the mark only when `enabled` changes, as `SkillDisabledByHook` does for DataHandler writes.
- **Corrupt approved-skill tool declarations fail closed.** A stored approval
  snapshot accepts tool names only from a JSON array. JSON objects, including
  objects with numeric keys, are read as declared-empty lists. Missing
  declarations, valid lists and their existing normalization remain compatible.

- **MCP replies must belong to their actual request (ADR-227).** Requests use distinct opaque string IDs; version, matching ID, exclusive response branch, object results and exact integral remote error codes are checked. Complete bounded event streams require one matching response, and oversized or incomplete prefixes are refused before health recording or catalogue reconciliation.

- **An MCP tool-operation failure survives credential cleanup.** The client
  still closes its credential session once, while retaining an already-raised
  cancellation, budget, protocol or caller serialization failure if cleanup
  also throws. Successful RPC results and explicit session close retain their
  existing cleanup-failure behavior.

- **Rejected MCP credentials retain the original failure when cleanup fails.** A failing rejection-cleanup attempt no longer changes cancellation or an exhausted deadline into an exchange failure, or a metadata failure into cancellation. Normal Vault deletion is still attempted once; unsuccessful cleanup can leave the temporary credential until expiry. Explicit session-close failures still report `cleanup_failed`.

- **Discard partially persisted delegated MCP credentials.** If Vault storage throws after creating a temporary token, the exchange checks the locally allocated reference's actor and purpose metadata before attempting normal ACL- and audit-controlled deletion. Cleanup failures retain the original sanitized authentication failure; configured references are preserved. Native SQL and recorded-boundary tests cover post-persist RuntimeException/Error, unavailable or mismatched metadata and failing cleanup.

- MCP liveness observations preserve completed connection, catalogue and tool-call results when both storage and optional diagnostic logging fail; the existing warning is attempted once.

- **Keyword search availability tolerates broken backend discovery.** A backend
  whose priority lookup throws no longer hides a usable index sibling. A failed
  backend iterator makes the availability check return `false` instead of
  throwing.

- **Invalid retrieval provenance follows the public exception contract (ADR-053).** Constructor validation implements `NrLlmExceptionInterface` while preserving native `InvalidArgumentException` catch compatibility, reason codes and messages.

- **The common exception marker covers all extension failure families
  (ADR-053).** Agent, specialized, skill and tool errors, delegated credential
  validation, editor-action validation and internally generated runtime or
  configuration failures are catchable through `NrLlmExceptionInterface`.
  Existing native parent catches, messages, codes and exception chaining stay
  compatible. Full-source discovery and consumer-boundary tests prevent the
  former two-directory check from overlooking new families.

- **Retrieval details preserve legacy byte ids at full privacy (ADR-215).** Invalid UTF-8 question ids, hard classes and measured document ids use a versioned lossless field representation after filtering their original bytes. Ordinary UTF-8 and prompt snapshots remain compatible; redacted and metadata policies cannot be bypassed through encoding.

- **Worker telemetry failures do not stop healthy consumers (ADR-219).** Heartbeat writes, pruning and stop cleanup isolate storage and logging failures. Retries retain one process identity and wait at least 30 seconds, including after partial writes; diagnostic warnings exclude connection details. Status read failures remain errors.

- **A failed usage warning no longer loses an already-generated answer.** Usage accounting contains failures from both its tracker and its warning logger for typed, array and specialized responses, without repeating the provider call. A failed aggregate write can still leave daily usage and budget accounting incomplete.

- **Agent runs settle when the acting backend user cannot be resolved.**
  Context construction now runs inside the executor's lifecycle error boundary.
  Synchronous, queued and resumed runs return the existing failed outcome and
  settle the claimed row under its ownership guard instead of escaping with a
  run left running. Regression tests also exercise the retryable write fence
  and observer-before-persistence ordering directly.

- **Agent executor documentation describes the existing interactive lease.** The request and resume comments explain the shared failure result and distinguish approval-bound write continuations from remote writes that can execute in the initial leased segment.

- **Public tool-loop continuations preserve uncertainty about prior calls (ADR-216).** Skipping prompt assembly or seeding any resumed counter without authoritative invocation history now marks that history incomplete, so a rule requiring complete history refuses execution. Explicitly supplied history keeps its completeness flag.
- **Invocation-rule denials have their own governance decision (ADR-216).** The governance chart and run timeline show `invocation_denied` with the bounded rule reason; the original tool-denial reason counts remain limited to offering-gate decisions.
- **Write tools read page TSconfig as the run's acting user (#1017).** `update_content_element`, `create_content_element_draft`, `create_record_draft` and `copy_record` built their approval preview and their permission checks from page TSconfig as core resolves it for the ambient backend user: that user's workspace overlaid the rootline, their user TSconfig `page.` overrides were merged in, and their identity fed the `[backend.user…]` conditions. A run approved by another user, or resumed in a worker without one, could therefore bounce its approval or be checked against the approver's TSconfig. They now read it for the acting user, like `get_tsconfig`, which shows the acting user's view as well.
- **A forced skill's `allowed-tools` restricts the run (ADR-038 item 5).** The tool gate resolved the skill allow-list from the configuration's skills alone, so a skill forced on a run in the playground or through a queued run's augmentation offered and permitted every tool its declaration left out. The list is now resolved once at run start over the configuration's and the forced skills and enforced when tools are offered and when a call executes. A queued run resolves it when it is enqueued and carries it with the request; at execution it is intersected with the list as it is then.
- **A resumed run never gains tools through the skill allow-list (ADR-165).** A resume re-derived the list from the live configuration, so a run whose only declaring skill was disabled while it waited resumed with every tool. The suspended state now stores the run's list; a resume, after an approval or an input, intersects it with the live list, so a change while the run waits can take tools away but not add any. The approver and submitter gate asks with the stored list. A run suspended or queued before this release has no stored list and uses the live one, as before.

- Optional run-persister diagnostics preserve the existing storage-failure fallbacks even when the logger throws; refused writes, failed claims and explicit caller validation retain their contracts (ADR-225).

- One-shot test fakes now assert the exact first-call exception outside their exception handlers, so swallowing a configured failure cannot pass unnoticed.

- The custom-provider integration example now uses the actual constructor, vault credentials and required adapter methods. Executed PHP/YAML examples cover registration, chat, completion, model discovery and unsupported embeddings.

- **The feature, agent and testing guides match the current contracts.**
  Examples use typed options, response content and mockable interfaces. The
  guides describe sequential vision batches, opt-in translation caching,
  streaming fallback before the first delivered chunk, deletion events and
  budget ceilings. Agent approval/input, lease/reaper, MCP cancellation/read
  caps and skill instruction/audit retention descriptions match their current
  implementation. Provider tables and testing commands name existing features
  and suites.

- **Editor module guides use the current AI section (ADR-183).** The task,
  approval and editor action guides name `AI > AI Tasks`. ADR-131 marks its
  original Web placement as historical and retains the unchanged bookmark route.
  Task prompt examples use the implemented `{{input}}` placeholder syntax.

- **The old worker of a reclaimed run writes nothing at a cancel (ADR-103, ADR-104).** A cancel clears a run's claim, so a worker whose run the reaper had re-queued to another worker and that was then cancelled appended its step to the new owner's event stream. A segment now carries the run's claim generation (`requeue_count`) and stops as lease-lost when it no longer matches.

- **Backend error messages survive a failed request with a JSON `null` body.** The shared AJAX error reader read `.error` from the body without checking that it is an object, so such an answer threw inside the error handler: the DeepL quota line stayed on its loading text and the translation test showed an empty error box. It now reports "Unknown error"; all ten backend modules that use the reader are covered.

- Optional executor diagnostics retain cancellation, lease-loss, guardrail and suspension outcomes when logging throws; original exceptions and guarded settlement remain authoritative (ADR-225).

- Circuit-breaker counters, lifetimes and retry hints stay within the native integer range for accepted cached state and positive cooldown settings, preserving successful answers and original provider failures.

- **Decision preflight failures follow the public contract (ADR-211).** Both
  `evaluate()` and `assertAvailable()` wrap infrastructure failures during
  configuration lookup and routing in `DecisionException`, retaining their
  cause and configuration context. Budget-subject lookup is covered during
  evaluation; policy denials keep their identity and engine errors propagate.

- **Evaluation quality is attributed to its actual generator (ADR-220).** Mixed or unverified runs retain their grades without crediting the last response model. Core quality reads and ranking distinguish configured provider instances sharing one adapter/model alias; baselines additionally filter the reported snapshot before selecting the latest eligible row.

- **Unreadable MCP response streams return a typed failure.** Exceptions while
  obtaining or reading a response body now become a sanitized
  `McpTransportException`, so a failed remote stream follows the tool failure
  path. Complete replies within the bounded read prefix remain accepted.

- **Reranker POST framing is explicit.** Requests with any `Transfer-Encoding` header are rejected with HTTP 400 and a closed connection before reading or inference. Supported `Content-Length` bodies retain their byte limit and validation behavior; real-socket tests cover unsupported framing and connection closure.

- **Reranker sidecar validates its HTTP boundary (ADR-075).** Non-object JSON and
  documents without string IDs or text return HTTP 400. Non-finite model scores
  return HTTP 500 with valid JSON. Tests exercise the real HTTP handler, connection
  reuse and environment settings; the sidecar has its own CI check.

- **Skill sync diagnostics redact URL credentials.** Fatal and partial sync results now apply the same credential masking as the stored error. Fatal logging records the exception class and sanitized message/source URL instead of retaining a credential-bearing exception object.

- Functional test initialization and teardown failures now fail the suite instead of becoming skips or being swallowed. Bounded child-PHPUnit checks cover broken bootstrap, teardown integrity, success and deliberate absent-database skipping.

### Security

- **The read tools check web mounts against the run's acting user (#1022).**
  `get_page_content`, `get_record_history`, `read_records`, `search_records`
  and `resolve_url`, and the `include_hidden` edit check of the two record
  readers, asked TYPO3's `BackendUtility::readPageAccess()`, which takes the
  acting user's page permissions but checks the web mount of the backend user
  in `$GLOBALS['BE_USER']`. In a queued or resumed agent run that is whoever
  runs the request: with an admin there, a non-admin's run read pages outside
  its mounts; with nobody there (worker, CLI), every page check of a
  non-admin's run failed with an error. The check now asks the acting user.

## [0.40.0] - 2026-10-08

### Upgrading from 0.39

- **Composer constraints** of `^0.39` do not admit 0.40.0: a consumer needs `^0.40` added to its `netresearch/nr-llm` requirement. The PHP API has no breaking change.
- **Agent runs suspended for approval before the upgrade** bounce once at resume, because their stored preview was worded in English and the new one is in the acting user's language; the second approval executes them (ADR-213).

### Added

- **`ApprovalPreviewHeadings` for approval cards in other extensions (#1016).** `Netresearch\NrLlm\Service\Tool\ApprovalPreviewHeadings` (`@api`, static) offers `labelReferences()`, the `LLL:` references of the heading texts, and `isHeading(string $line, LanguageService $languageService)`. The first line of every successful built-in preview is one of these headings; a refusal or any other line is not. The set grows with every tool that gains a preview, so a consumer asks the class and keeps no copy. The API surface snapshot gains the class.

### Changed

- **Every built-in approval preview is in the acting user's language (ADR-213, #1016).** After `create_page_draft`, `move_page` and `delete_record` in 0.39.0, the approval cards of the remaining fifteen previewing tools — `update_page_metadata`, `update_content_element`, `set_file_alternative_text`, `update_fal_asset_meta`, `set_page_social_image`, `attach_file_to_content_element`, `attach_file_to_record`, `replace_file_reference`, `move_content_element`, `copy_record`, `publish_record`, `create_content_element_draft`, `create_record_draft`, `create_translation_draft` and `fetch_external_url` — show their lines in English or German, in editor wording ordered what / where / current / new / consequences, with UIDs, table and column names in a last "Technical details" line. Fields are named by catalogue texts or by their TCA label in the user's language; languages by the site's language titles; columns by their `colPos` item. The lines the tool loop itself puts on a card (a failed, empty, cut or withheld preview) are catalogue entries too; a failed preview names the exception class only in the technical line. Refusal lines stay English, because they are also what the model receives.
- **TCA labels on approval cards resolve TYPO3 14 translation domain references (#1016).** `ApprovalPreviewTranslator::label()` resolves every label through core's `sL()`; before, only `LLL:` references were resolved, so a domain reference such as `frontend.db.tt_content:header` showed as its key on TYPO3 14. A reference core cannot resolve falls back to the column, table or value name.

### Fixed

- **`attach_file_to_content_element` refuses a translated content element (#1016).** The file reference is written in the default language, so on a translated element it landed in a language other than the element's.

## [0.39.0] - 2026-10-07

### Upgrading from 0.38

This release contains breaking changes to the PHP API (ADR-211). What a consumer has to change:

- **Code that uses the return value of `completeStructured()` or `completeStructuredForConfiguration()`** gets a `Netresearch\NrLlm\Domain\Model\StructuredCompletionResponse` instead of an array. Read `->data` where the array was read. Code that has to run on 0.38 and 0.39 can accept both: `$data = $result instanceof StructuredCompletionResponse ? $result->data : $result;`.
- **A class that implements `CompletionServiceInterface`** changes the return type of both structured methods to `StructuredCompletionResponse` and adds the optional last parameter `?ModelResolution $resolution = null` to `completeForConfiguration()` and `completeStructuredForConfiguration()`. Such a class cannot satisfy 0.38 and 0.39 at once; it needs a release that requires `^0.39`.
- **A class that implements `LlmServiceManagerInterface`** adds `decideForConfiguration()` and the optional `?ModelResolution $resolution` parameter of `completeForConfiguration()`.
- **Model prices** are `float` (`Model::getCostInput()`, `getCostOutput()`, the setters, `ModelSelectionCriteria::$maxCostInput`). Run the database compare: `tx_nrllm_model.cost_input` and `cost_output` become `decimal(12,2)`, and `tx_nrllm_eval_result.grader` widens to 190 characters.
- **`nrllm:eval:run --grader llm_judge`** is gone; use `--grader decision` and set the extension setting `decision.configuration`.
- **Composer constraints** of `^0.38` do not admit 0.39.0: a consumer needs `^0.39` added to its `netresearch/nr-llm` requirement.

### Added

- **`read_records` and `search_records` can read hidden records (#1009).** The optional argument `include_hidden` (default false) also returns hidden records, marked `(hidden)`, so an agent can read back the hidden draft it created and edit it. Deleted, timed and workspace rows stay excluded. A non-admin gets a hidden record only where the backend would let them edit it: `tables_modify` on the table and content edit on the record's page.

- **New writing tool `attach_file_to_record` (ADR-212, #1011).** Appends one existing managed file to a file field of one record in a table without an attach tool of its own — for example the `fal_media` of a hidden news draft — with title, alternative text and description on the reference. It ships disabled in the `editing` group and every call pauses for approval. It checks `tables_modify`, content edit on the record's page, the field grant, the file storage and the user's file mounts before writing, honours the field's `allowed`/`disallowed` lists, refuses `pages`, `tt_content`, system, sensitive, `adminOnly`, `hideTable` and `readOnly` tables, and rolls the reference back when the read-back fails. The tool count rises from 58 to 59.

- **Localised approval previews (ADR-213, #1012).** The approval card of `create_page_draft`, `move_page` and `delete_record` shows its lines in the acting backend user's language (English and German), in editor wording, ordered what / where / current / new / consequences, with UIDs and table names in a last "Technical details" line. A delete preview lists translations, subpages, stored records, references and whether the record can be restored.

- **Typed decisions: `DecisionServiceInterface` (ADR-211).** `evaluate(DecisionRequest): DecisionResult` answers the yes/no, choice and score questions of a profile about a subject (`task`, `candidate`, `evidence`). A consumer declares versioned profiles through `DecisionProfileProviderInterface` (tag `nr_llm.decision_profile`); a profile names the subject fields it requires and the most sensitive data class its subject can hold, which is checked against the trust zone of every provider the call can reach, fallbacks included, before anything is sent. A choice question takes its option names as a list and their descriptions as a separate map, so options named `"0"`, `"1"` are names like any other; blank criteria and two levels described alike are refused on construction. The service asks the configuration the request names, otherwise the one in the new extension setting `decision.configuration` — never the default configuration. A model that declares the capability `decision` answers natively; any other chat model answers the same questions as hard labels through structured output. The result carries the configuration, the provider and the model that answered, a `ProbabilityKind` (`None`, `Distribution`, `Calibrated`), per answer only what was reported, and token counts and cost that are `null` where nothing was measured. Every failure throws `DecisionException` with a named code (budget and guardrail denials keep their types), and the service verifies one answer of the right type, range and probability keys per question before a caller sees a result. `assertAvailable()` checks profile, configuration, model and trust zone without asking anything, and `nrllm:eval:run --grader decision` uses it to refuse a run before its first paid completion. `FakeDecisionService` is the consumer test double. New public service; the audited public-service count rises to 39.

- **Decisions are a model operation (ADR-211).** The model capability `decision` (`ModelCapability::DECISION`, criteria `cap:decision`) marks a model that answers typed questions natively, and `ProviderOperation::Decision` requires it. A provider adapter opts in with `DecisionCapableInterface`; `AbstractDecisionProvider` refuses chat, completion and embeddings and reads answers strictly. `LlmServiceManager::decideForConfiguration()` screens every subject field through the input guardrails and runs the configuration's pipeline — budget, fallback, circuit breaker, telemetry, usage — under the operation `decision`, priced with the model that served. The backend module's model and configuration tests send such a model one yes/no probe instead of a chat prompt.

- **TypeSafe provider (adapter type `typesafe`, ADR-211).** TypeSafe's System One API (`POST /v1/systemone`): the subject becomes the state, each question a `noul`, `choice` or `score` question with criteria from the profile only; the key is an nr-vault identifier; answers carry TypeSafe's calibrated probabilities and confidences exactly as reported. Model discovery offers the pinned `jev-1.13.0` as recommended and the moving aliases `jev-latest` and `jev-preview`, priced at 0.042 USD per million input tokens with output free; the setup wizard detects `api.typesafe.ai`.

- **Local decision sidecar (adapter type `decision_sidecar`, `Build/decision`, ADR-211).** A small HTTP service around a zero-shot NLI model — by default the multilingual, MIT-licensed `MoritzLaurer/mDeBERTa-v3-base-xnli-multilingual-nli-2mil7` — that answers the same three question types without a key and without the subject leaving the host, for tests, local development and comparison with a hosted model. Its dependencies are hash-locked, and its tests and lock check run in the new `decision-sidecar.yml` workflow.

### Changed

- **BREAKING: model prices are decimal (ADR-211).** `tx_nrllm_model.cost_input` and `cost_output` become `decimal(12,2)` (cents per million tokens, the two decimals TYPO3's backend form keeps; database compare), and `Model::getCostInput()`, `getCostOutput()`, `setCostInput()` and `setCostOutput()` take and return `float` — 0.042 USD per million tokens is `4.2`, a price and no longer rounded to nothing. Values are rounded to two decimals and never negative; `DiscoveredModel` carries float prices, OpenRouter's per-token prices keep their fractions, and an unpriced model still ranks last on cost. The criteria cap `ModelSelectionCriteria::$maxCostInput` is decimal too, so a cap can say 4.2; a stored integer still reads. The setup wizard now keeps the discovered prices on the models it creates, and never makes a decision-only model the default model, which serves generic chat calls; of several recommended models it makes only the first eligible one the default.

- **BREAKING: `LlmServiceManagerInterface` gains `decideForConfiguration()`, and the configuration calls can take a routing decision (ADR-211).** `LlmServiceManagerInterface::completeForConfiguration()` and `CompletionServiceInterface::completeForConfiguration()` / `completeStructuredForConfiguration()` take an optional `?ModelResolution $resolution` last, as `chatForConfiguration()` already does (#922): the decision service checks the trust zone against one routing decision and hands exactly that one to the call, so the model it checked is the model that serves, while a fallback configuration still resolves for itself. An implementation of these interfaces outside nr-llm has to add the method and the parameter.

- **A fallback configuration whose model cannot serve the operation is skipped (ADR-211).** A sibling that throws `UnsupportedFeatureException` — a chat model behind a decision, criteria that match nothing for the operation — is no candidate: `FallbackMiddleware` moves on and, if the chain runs out, keeps the primary's failure in `FallbackChainExhaustedException` instead of rethrowing a permanent "unsupported" that blames the chain for a transient outage. The exhausted chain's cause and its failure class — what a queue retry or a circuit breaker reacts to — come from the new `decisiveError()`: the last failure of a configuration that could serve the operation.

- **An evaluation run is stored under the grader its gradings report (ADR-211).** When every grading of a run names the same grader, `EvaluationService::run()` stores that one instead of the requested identifier. The decision grader names its yardstick — `decision:<provider>:<model>:v<profile version>` — so a TypeSafe run and a chat-model run of the same set, or runs on two model versions, are separate series and never each other's regression baseline. A run in which some decisions failed or the model changed has no single yardstick (`SetEvaluationResult::sharesOneYardstick()`): it is stored as `decision` and never compared; one in which every decision failed is `decision:failed`. With `--fail-on-regression`, `nrllm:eval:run` exits non-zero for both. Graders now see the system prompt the call ran with (`GoldenPrompt::withSystemPrompt()`), and the decision grader judges the response against it as part of the task. `tx_nrllm_eval_result.grader` widens from 50 to 190 characters (database compare).

- **BREAKING: `completeStructured()` and `completeStructuredForConfiguration()` return a `StructuredCompletionResponse` (ADR-211).** It carries the validated payload as `data`, the `CompletionResponse` that passed validation (its `model` names what answered, after a fallback too), the `UsageStatistics` of every attempt — the rejected first answer of a repair round-trip included — and the number of attempts. Callers read `->data` where they read the array. An answer that still misses the schema after the repair round-trip throws the new `StructuredResponseMismatchException`, an `InvalidArgumentException` as before, with the same codes. `FakeCompletionService` wraps its `structuredResult` accordingly. `UsageStatistics::plus()` adds two usages; the sum has a cost only when both parts have one.

- **`SECURITY.md` names the release line that is supported, and when support ends.** It listed 0.13.x. It now lists the current line (0.39.x with this release) as the only line that receives bug and security fixes, marks every older line unsupported, and states the rule: a line's support ends with the next minor release, and fixes are not backported. `VersionConsistencyTest` fails when the table names a line other than the one in `ext_emconf.php`. The API-key advice now describes the nr-vault storage the extension uses.

- **The extension is called "LLM Foundation" everywhere (#1013).** TER, the TYPO3 v14 extension list, docs.typo3.org and the README showed different names (`LLM — Shared AI Foundation for TYPO3`, `TYPO3 LLM Extension`, `nr-llm — The Shared AI Foundation for TYPO3`). `ext_emconf.php`, the title part of the `composer.json` description, `Documentation/guides.xml`, `Documentation/Index.rst` and the README now use one title, and the description is one sentence in `ext_emconf.php` and `composer.json`.

- **Release archives no longer ship development, CI and agent files.** `.gitattributes` excluded `infection.json5`, a file that does not exist, instead of `infection.json.dist`, and did not list the Node, Playwright, Codecov, Renovate, SonarCloud and gitleaks configuration, the Makefile, `docs/`, the contributor and compliance documents or the `AGENTS.md` / `CLAUDE.md` / `GEMINI.md` files. The ZIP and TAR archives now contain `Classes/`, `Configuration/`, `Documentation/`, `Resources/`, the `ext_*` files, `composer.json`, `LICENSE`, `README.md`, `CHANGELOG.md` and `SECURITY.md`.

### Fixed

- **The PHPStan, Rector and dependency-lock checks on `main` pass again (#1010).** A nullable read in `LlmServiceManager` and `ProviderHealthReport`, and the torch and transformers pins in the reranker and decision sidecar locks, which still named the versions before #1002 and #1004.

### Removed

- **BREAKING: the LLM judge grader (`LlmJudgeGrader`, `--grader llm_judge`) is replaced by the decision grader (ADR-211, amending ADR-060).** `nrllm:eval:run --grader decision` grades through the built-in profile `nr_llm.task_fulfilment` (five fulfilment levels, the reference answer as evidence) on the configuration `decision.configuration` names, so the same golden set can be graded by a decision model and by a chat model and compared. A failed decision is a failed grading with score 0, as before. The judge was bound to the default chat configuration; stored `llm_judge` runs are no regression baseline for `decision` runs.

## [0.38.2] - 2026-09-30

### Changed

- **nr-vault 1.x is accepted.** The requirement is `^0.16.0 || ^1.1`, so an installation can take nr-vault 1.1, which a site needs before it can update extensions that require nr-vault 1.x. Two things change with it. nr-vault 1.x refuses an endpoint host that DNS does not resolve, so a provider or MCP server reached through `/etc/hosts` or a container runtime's resolver (an Ollama container addressed as `ollama`, for example) needs a literal entry in `$GLOBALS['TYPO3_CONF_VARS']['HTTP']['allowed_hosts']`. And nr-vault 1.x allows Guzzle 8, which TYPO3 13.4.35 and 14.3.7 or later allow as well, so a composer update can install it.
- **`fetch_external_url` supports Guzzle 8.** Its proxy check matched the no-proxy list with `GuzzleHttp\Utils::isHostInNoProxy()`, which Guzzle 8 moved to `GuzzleHttp\ProxyOptions`; it now calls whichever of the two the installed Guzzle provides.

### Security

- **`fetch_external_url` recognises more of the proxies its requests go through.** The check decides whether a request would leave through a proxy, where the guard's address pin does not reach the connection. It read only the variables nr-vault turns into its proxy option, and missed these cases: lowercase `http_proxy` under a web server and `all_proxy`/`ALL_PROXY`, which the transport reads when nr-vault's option decides nothing for the request's scheme; an empty `$GLOBALS['TYPO3_CONF_VARS']['HTTP']['proxy']`, after which nr-vault reads the environment; a per-scheme proxy array without an entry for the request's scheme; a proxy value nr-vault drops (neither a string nor an array with a string `http`, `https` or `no` entry), after which Guzzle's client defaults apply; a host in the `no` list of that array under Guzzle before 7.12, where libcurl then read the environment; and a proxy variable set only in the SAPI environment (`fastcgi_param`, `SetEnv`) or only in the process environment, which nr-vault and Guzzle read differently. In these cases the request could go through a proxy while the guard treated it as direct. They now get the same treatment as any other proxied fetch (refused unless `allowViaProxy` and an allowlist permit it). A host counts as excluded from an environment proxy only when the process environment sets `NO_PROXY` or `no_proxy`, which is where the transport reads it, nr-vault's view does not read both as empty or unset, and every list set in either environment excludes it.

## [0.38.1] - 2026-09-30

### Fixed

- **TYPO3 v14 no longer logs a TCA migration deprecation for nine nr_llm tables.** The TCA files no longer set `ctrl.searchFields`, which v14 removed (#106972) and strips with a deprecation. The backend search scope is unchanged on both versions (the `search_records` tool never reads nr_llm tables, so nothing changes for it): on v14 every input, text and datetime column the automatic migration used to mark `searchable => false` now carries that flag itself (23 columns, among them `tx_nrllm_provider.api_key`, `tx_nrllm_mcp_server.auth_credential`, `tx_nrllm_skill.body` and `tx_nrllm_task.prompt_template`), and v13, which ignores the flag, gets the former `searchFields` from `Configuration/TCA/Overrides/v13_search_fields.php`, which applies on v13 only.

- **The `search_records` description no longer says it covers only tables that define TCA `searchFields`.** The tool reads the core's search scope: on v13 a table's `searchFields`, or every input and text column when it sets none; on v14 the per-column `searchable` flag. The description sent to the model, `Documentation/Administration/Tools.rst` and ADR-042 now say that.

- **nr-llm's icons take the backend text colour, so they no longer paint near-black on dark surfaces.** Module, record, provider and editor-action icons are drawn in `currentColor`, and `SvgIconProvider` rendered them as `<img>`, where `currentColor` resolves to black: on the overview cards, the module headings, the doc-header buttons and the Tools list they measured 1.1–1.5:1 in the dark scheme. They are now registered with `SvgSpriteIconProvider` (`<svg><use href="file.svg#id">`, as core draws its own icons), each SVG carries the root id the reference needs, and the record icons move from `ctrl.iconfile` to `ctrl.typeicon_classes`. The v13 teal-tile module icons keep their fixed colours. `CurrentColorIconMarkupTest` renders every such icon through the registry.

- **Buttons and badges use core's classes, which follow the scheme and the v14 theme.** The 54 `btn-secondary` buttons (a dark tile in both schemes) are `btn-default`, the neutral button core uses (585 to 2 in TYPO3 14.3.7's templates, 387 to 0 in 13.4.35). Badges move from Bootstrap's `text-bg-*` / `bg-*` (white on green 3.6:1; `bg-light text-dark` 1.3:1 in dark) to `badge badge-*`, which measure 5.5:1 or better in both schemes on TYPO3 14.3.

- **The overview, playground, setup wizard and analytics styles follow the colour scheme the user chose.** Each stylesheet switched to dark values with an unguarded `@media (prefers-color-scheme: dark)`, so a user who picked Light while the OS was dark got dark cards on a light backend. Their tokens now map to the `--typo3-*` variables, which core switches by `html[data-color-scheme]`, or to `light-dark()` pairs for the brand hues; the playground step icons use core's state colour pairs, `bg-light` / `bg-body-tertiary` / `bg-success-subtle` (fixed-light in the backend, 1.2:1 under dark text) give way to core surfaces, and the analytics charts resolve their `light-dark()` colours before Chart.js sees them. The overview's teal sparkline and provider bars carry data and reached only 2.6–2.9:1; they use a darker teal in light (4.4:1 or better against card and track in both schemes).

- **Muted text is muted again.** The 140 uses of Bootstrap's `text-body-secondary` did nothing: neither TYPO3 13.4.35 nor 14.3.7 defines it, so that text rendered at full strength. They use core's `text-variant` (5.2–5.5:1 in light, 6.3–8.8:1 in dark), and only on the innermost element: on 14.3 the class mixes the current colour, so muted text inside muted text fades to 2.7:1. The same holds under a state colour, including one added at runtime: the model test's first step kept `text-variant` after it turned `text-success` and fell to 2.8:1 in light, and the failure line in the red alert was 4.3:1 on 13.4; both are plain text now. The Playwright spec measures both against the core CSS CI installs (14.3) and against 13.4.35's `backend.css`, fetched from the upstream tag and pinned by its sha256.

- **Dashboard chart colours stay visible in both schemes.** Core's chart widget draws one palette in light and dark; 11 of the 15 series colours computed under 3:1 against a white or a #262626 card. The palettes now sit in the band that clears 3:1 on white and on #262626, which `ChartPaletteContrastTest` pins. Colour cannot also keep neighbours apart in that band (1.0–1.4:1 between them): doughnut segments are separated by core's 2 px arc border, which every colour clears by 3.27:1 (light) and 4.48:1 (dark), and a test keeps the data from switching it off; bars have their own labels; and the analytics trend draws Requests as a dashed line with diamond points.

- **Tables scroll instead of losing columns, and long values wrap.** The task, snippet, glossary, skill and use-case tables sat in `.card` (which clips its overflow) without core's `.table-fit` wrapper, so at 640px or 200% zoom their last columns could not be reached; `table-responsive`, which the backend CSS does not define, gave the setup wizard, MCP and batch tables no wrapper either. Every table now uses `table-fit table-fit-wrap`, identifiers, model IDs and URLs carry `text-break`, and the columns use core's `col-icon`, `col-control`, `col-datetime` and `col-checkbox` instead of inline pixel widths. The configuration presets table put its remedy sentence in the `col-control` cell, which core keeps on one line: at 1440px the table was 1512px wide with 295px rows.

- **Spinners, buttons and the FAQ render on TYPO3 14.3.** 14.3's backend CSS no longer styles Bootstrap's `spinner-border`, `progress`, `btn-outline-*`, `btn-lg`, `rounded*`, `shadow-sm`, `sticky-top` or `accordion`: every loading spinner was invisible and the output-format, rating and tool toggles had no border. Spinners are core's `<typo3-backend-spinner>`, the analytics budget bar and the setup wizard's step bar are native `<progress>` elements, styled per engine (`appearance: none`, `::-webkit-progress-bar`, `::-webkit-progress-value`, `::-moz-progress-bar`) with the fill in `--typo3-component-primary-color` on a `--typo3-surface-container-high` track, and the budget bar keeps its visible "42% of $10.00" beside it as the bar's `aria-describedby` description (Chromium does not expose `aria-valuetext` on a native `<progress>`) (measured in Chromium, Firefox and WebKit on 13.4.35 and 14.3.7, both schemes: at least 4.24:1 fill against track and 5.07:1 against the surface; core's `<typo3-backend-progress-bar>` is `@internal`, draws 1.1:1 fill against track in dark and cannot be named), the decorative progress bars under the loading spinners are gone (the spinner, text and elapsed time carry the state), the toggles are `btn-default` with `aria-pressed` where they hold state, the help FAQ uses core's panel group, the setup wizard's model checkboxes use core's `.form-check` markup instead of `!important` overrides, and the two unused in-template Bootstrap modals are removed.

- **Keyboard and screen-reader fixes across the backend.** The overview cards show a focus ring (the card link had a 0px-high box); playground steps are buttons and its detail tabs are ARIA tabs with arrow keys; the setup wizard has an `h1` and announces its progress; heading levels no longer skip; tool toggles, table headers, the model filter and the reachability badges have names screen readers read, and the model list reports whether it is open however it closes (the button renders `aria-expanded="false"` before any script runs); the model list also closes with Escape from any model in it, a click on the fetch button's icon reopens it, and its badge and metadata use core's small text size instead of 8.4 and 9.4 px; analytics charts carry a label and a hidden data table; model output rendered as Markdown starts at `h3` and keeps its list items in lists.

- **The backend colour check refuses colour that ignores the scheme, and parses what it reads.** `Build/Scripts/check-backend-colors.mjs` (`npm run lint:colors`, run in the JavaScript lint job and in the pre-commit hook as `composer ci:test:colors`) replaces `check-badge-contrast.php` (`ci:test:badges`). It parses JavaScript with espree, CSS with css-tree and templates, SVG and translation labels with parse5's tokenizer. Nested code goes through the same parsers: `<style>`/`<f:asset.css>` text and `style` attributes as CSS, `<script>`/`<f:asset.script>` text as JavaScript, `srcdoc`, `data:` URIs (also in `srcset` and `imagesrcset`) and labels (CDATA included) as HTML, and JavaScript strings as HTML when they hold a tag and as CSS where the code uses them as CSS (`cssText`, `el.style =`, `setAttribute('style')`, `insertRule()`, `replaceSync()`, a `<style>` element's text), with each value a `${…}` or concatenated operand may produce read in its place. It refuses colour literals (hex and every CSS colour function), the 148 named colours as the value of a colour-carrying property, a custom property or `@property … initial-value`, colour assigned, passed or given as an object value in JavaScript (through arrays and indexing, `? :`, `||`, `??`, concatenation, `.join()`, template literals and their `${…}`, and function return values, across lines), colour attributes, SVG animation values and Fluid `f:if` arguments in style attributes, `var(--bs-*)`, `data-bs-theme` and `dataset.bsTheme`, own scheme switches (`prefers-color-scheme` in any at-rule, a `media=` attribute or a `matchMedia()` whose result is used for more than a change listener that does not read `matches`), the Bootstrap classes the backend CSS does not define for both schemes (`text-body-*`, `btn-outline-*`, `alert-light|dark`, `text-bg-${…}`, `'text-bg-' + …`, …, also in translation labels), and icon paint other than `currentColor` and the accent variable. A `scheme-independent:` comment exempts exactly one statement, property, declaration or element. A `#…` in a URL or reference attribute (`href`, `data-bs-target`, `aria-controls`, …) is not read as a colour. Not detected: a colour or a `prefers-color-scheme` query held in a JavaScript or Fluid variable and used later, and a change listener passed by name (these need data-flow tracking), and a JavaScript string used as CSS in any other way (read for colour literals only). Without npm or `node_modules`, `composer ci:test:colors` stops with a message naming what is missing; the post-checkout and post-merge hooks run `npm ci` when `package-lock.json` changes, and a failure there is printed without failing the checkout or merge. On the previous `main` it reports 537 findings, the same set the regular-expression version reported; of the 78 probes from the review rounds (72 forms plus 6 false-positive checks) it misses only two, both listed as not detected (a colour in a Fluid variable, a query held in a variable); the other clean results carry no colour or are allowed on purpose (a CSS system colour).

## [0.38.0] - 2026-09-27

### Added

- **`UnattendedToolFilterInterface` names the tools that run without a human pause (ADR-210).** `unattended(list<string> $toolNames)` keeps, in their order, the names whose registered tool `ToolApprovalRule` does not mark as approval-bound and that does not ask for typed input (`RequiresInputInterface`); an unknown name is left out. A caller without an approval step narrows `ToolCallPolicyInterface::filterOfferable()` with it and meets neither a `ToolApprovalRequiredException` nor a `ToolInputRequiredException` from a registered tool. New `@api` interface; the API snapshot gains it.

## [0.37.6] - 2026-09-26

### Fixed

- **The approval card shows the user who started a run their own preview (ADR-136, NEXT-166).** The card asked the tool a second time whether the viewer may read the preview, by re-running its plan. A plan refuses for more than permission, so on the demo the admin who asked for a German translation of an element that already had one read "you hold no permission on the record it describes". The stored lines were produced with the starter's own rights; they now reach the starter as they are, refusal included. Every other viewer is still asked through the tool.

## [0.37.5] - 2026-09-25

### Added

- **Translation glossaries per site and language pair, applied to DeepL and to the LLM translator (ADR-208, NEXT-166).** A glossary is a record, `tx_nrllm_glossary`: a site, a source and a target language, and the term pairs, one per line as `source = target` or tab-separated. Editors maintain it through FormEngine from the new module *AI > Authoring > Glossaries*, which is built like the snippet module and has a card on the overview. A caller names the site with the new `TranslationOptions::withSite()`; when it passes no `glossary` of its own, `TranslationService` applies the site's glossary for the language pair — as prompt terms on `translate()` and `translateForConfiguration()` (looked up after source-language detection), as the `glossary` option for `LlmTranslator`, and on the DeepL path as a DeepL glossary. That DeepL glossary is created through `POST /v2/glossaries` and its id is stored on the record together with a hash of the pair and the terms, so an unchanged glossary costs no request; after an edit the next translation creates a new DeepL glossary and deletes the superseded one, best effort; a glossary DeepL refuses to create fails that DeepL translation with the DeepL error, and a stored DeepL glossary that DeepL no longer accepts (a 400 or 404 naming the glossary — deleted in the account, or created under another key) is created once more and the translation retried once. Of two visible records for the same site and pair the one with the lowest uid applies, and the module lists it first. Deleting a record leaves its DeepL glossary in the account; the admin page says how to clean up. A pair DeepL holds no glossary for translates without one and logs an info line, and the translator path looks up a glossary only when the source language is given. `TranslationService`'s constructor gains two optional trailing parameters (`GlossaryResolverInterface`, `DeepLGlossarySyncInterface`); positional callers are unaffected.

- **`create_translation_draft` machine-translates the text of the translation (ADR-209, NEXT-166).** After core's `localize` created and hid the record, every `input` and `text` column of the record's type — the columns of the type's form with its `columnsOverrides`, without `l10n_mode = exclude`, `defaultAsReadonly`, `readOnly`, a `text` column rendered in a code editor, or `pages.author` — that holds text in the source is translated from the default-language record (so the "[Translate to …:]" prefix never reaches the translator). Rich text is sent as HTML. The new optional `translator` argument chooses `deepl` or `llm` (default `llm`, TranslationService's own default without a configuration); a translator the installation has not configured, and a target language the record's site does not define (or a page in no site, each with its own reason), are refused before anything is created — the language check was core's, after the record existed. The site of the record's page selects the site glossary (ADR-208). The approval preview names the translator, the language pair, the fields, the fields the user may not edit, and whether the site keeps a glossary for the pair. All fields are translated before anything is written: a translator failure, a blank answer or one cut off at the output limit writes nothing, and the result says *The text was NOT machine-translated* with the reason. The translations are then written in one DataHandler pass and read back; a value longer than an `input` column's TCA `max` is cut to it and named; if the write fails — a DataHandler error or an exception from a hook — the result names which fields hold the translation and which still hold the source text, and a failure reported after every field was stored is named with the success. The result always carries the write target, so `AfterAiRecordWrittenEvent` announces the created record. A transparency-notice field for machine-translated records was not added: this extension does not extend `pages` or `tt_content`, and ADR-187 ships no listener; ADR-209 records why.

- **Opt-in translation cache and markup handling in `TranslationOptions` (ADR-209, NEXT-166).** `withCacheTtl(int)` caches the result of `TranslationService::translateWithTranslator()` in `nrllm_responses` (tag `TranslationService::CACHE_TAG`, `nrllm_translation`), for DeepL and the LLM translator alike. The key is the translator, both languages, the text and the final translator options — including the site glossary's terms or DeepL glossary id, so an edited glossary is a new key — and, for the LLM translator, what the options do not name: without a pinned provider (model pinned or not) the default configuration the chat call resolves — uid, identifier, model, last change and the identifier and body of each skill it composes into the prompt — and with a pinned provider but no model the provider's default model; when that cannot be resolved the call is not cached. `tx_nrllm_configuration` now declares `tstamp` as a `passthrough` TCA column, so `LlmConfiguration::getTstamp()` returns the stored value instead of 0. The attribution fields are not part of the key. A hit skips the translator, its budget pre-flight and its usage row, carries `metadata['cached'] = true` and `charactersUsed = 0`; a failure, a blank answer and a truncated one are never stored; without a TTL nothing changes. Saving or deleting a glossary, configuration, model, provider, skill or prompt snippet flushes the tag (new DataHandler hook `TranslationCacheFlushHook`). `withTagHandling('html'|'xml')` reaches DeepL as `tag_handling`. Both options are appended to the constructor with getters; `toArray()` emits `tag_handling`. `TranslationService`'s constructor gains two optional trailing parameters, `CacheManagerInterface` and `ConfigurationResolver`; positional callers are unaffected.

### Changed

- **`LlmTranslator` sizes its output budget to the text and reports truncation (ADR-209, NEXT-166).** Without an explicit `max_tokens` and without a pinned provider it asks for one token per UTF-8 byte of the text, at least the former fixed 2000 and at most 16000, so a long text is no longer cut off at 2000 tokens; with a pinned provider, which runs without a model record and so without a known output limit, the former 2000 stays. Its result metadata carries `finish_reason` and `truncated` (`true` for `length`).

- **Configuration-driven calls cap `max_tokens` at the model's output limit (ADR-209, NEXT-166).** `ConfigurationCallPlanner::callOptions()` caps whatever `max_tokens` wins — an explicit per-call value or the configuration's stored one — at the model's `max_output_tokens` when that is known (> 0). A provider refuses a larger value with an error; a caller that asked for more now gets the model's limit instead.

## [0.37.4] - 2026-09-25

### Added

- **Editorial Starter ships a *Leichte Sprache version* task (NEXT-166).** Leichte Sprache is a German register of its own, not a stricter *Plain language version* (Einfache Sprache): the new task `editorial-starter-leichte-sprache` writes to the rules of the Netzwerk Leichte Sprache and DIN SPEC 33429 — one statement per sentence and each sentence on its own line, active voice, no subjunctive, no genitive, positive statements, no abbreviations, numbers as digits, compound nouns split with a hyphen or a mediopoint, difficult words explained. It always answers in German and returns plain text, so the line breaks survive. The pack now has ten tasks. An installation that already has the pack gets it by installing it again: the installer skips the identifiers it has.

- **The test page shows the DeepL character quota (ADR-207, NEXT-166).** The translation card of *LLM > Overview > Test* now shows the characters used and the limit of the current billing period, the share used, and whether the key is a Free key, a Pro key or a custom endpoint. It is read from DeepL's usage endpoint, which costs no characters, when the page opens and after each DeepL translation. Without a DeepL key the line says so and names the Extension Configuration; a refused key is reported as refused; the key never reaches the page. New AJAX route `nrllm_test_deepl_quota`; `DeepLTranslator` implements the new `CharacterQuotaReportingInterface` (`getCharacterQuota(): CharacterQuota`). `DeepLTranslator::getUsage()` had no caller before.

### Changed

- **The other creating tools lead their result with the new uid (NEXT-167).** `create_content_element_draft`, `create_record_draft`, `create_translation_draft` and `copy_record` named the new record's uid in the middle of a sentence that also names the page, the source record or the target page. Their results now start with `New content element uid: N.`, `New <table> record uid: N.`, `New translation uid: N.` and `New <table> uid: N.`, as `create_page_draft`'s does since 0.37.0. The rest of each sentence is unchanged.

- **`create_content_element_draft` warns about an element that is already on the page (NEXT-167).** The approval preview gains a first line when the page already holds an element of the same type with the same header in the same language, hidden ones included — the guard `create_page_draft` has for a same-titled sibling page. Deleted elements and other workspaces' drafts do not count; the column is not compared. It warns and does not refuse.

## [0.37.3] - 2026-09-24

### Fixed

- **A hook of the installation that fails after a tool's write no longer fails the write (ADR-206, NEXT-164).** Every writing tool now runs `ToolDataHandler`. When the outermost run fails after its last write — in a `processDatamap_afterAllOperations` or `processCmdmap_afterFinish` hook, the reference index update or the cache flush, all of which run code of the installation — it runs the finishing steps that did not run yet (reference index update, cache flush of the written pages, registry reset; the hooks after the failing one do not run), logs the failure and records one line naming the code that failed; the tool answers from its own read-back as usual, and the tool loop adds that line to the answer as a note. Before, the exception ended the call with `Error: tool "…" failed.` although every record was written, and the page cache was not flushed. On the Netresearch demo a translation extension's hook fails in every process without a user session with `Call to a member function set() on null`, so `publish_record` published the element and reported a failure. A failure during the writes, including one in the run core copies or translates through, is still rethrown after the finishing steps, because the tool could not tell what was written. The DataHandler's error log stays as TYPO3 wrote it, so the writers, which refuse at 13 places on any entry there, do not answer "refused" for a write that landed. A unit test refuses code that creates the core DataHandler directly.

## [0.37.2] - 2026-09-24

### Fixed

- **A column every content type carries no longer takes every type away (ADR-205, NEXT-164).** ADR-196's rule "one excluding column excludes the type" also counted columns an extension adds to every content type. On the Netresearch demo, bootstrap_package's `background_image_options` (a FlexForm in core's `frames` palette) and EXT:contexts' `tx_contexts_settings` (a `user` field in every `showitem`) excluded all 29 candidate types, so `create_content_element_draft` answered `Allowed here: none` and `update_content_element` refused every element. The columns of the `header` type's form, which every content type shares, now no longer decide: an excluding one is left at its default like an unfilled column, and the fillable ones stay settable through `fields` as before. A type's own FlexForm, inline or reference column still excludes it.

## [0.37.1] - 2026-09-24

### Fixed

- **A provider's organization ID and custom headers reach configuration-bound calls (#388 follow-up).** #388 taught `AbstractProvider::configure()` to read `organizationId` and the options-JSON `customHeaders`, and they were sent on a provider-bound adapter. `ProviderAdapterRegistry::createAdapterFromModel()` then re-ran `configure()` with five keys to set the model id, and `configure()` assigns every key it knows from its input — so the organization ID and the custom headers were reset to empty on every call that goes through a configuration, which is every agent run, task and Playground call. Because the model-bound adapter is the cached provider adapter, later provider-bound calls lost them too. The model-bound reconfigure now starts from the provider's full adapter configuration and sets the model id last, so the model still wins over a `defaultModel` in the options JSON. Measured on the outgoing request: `OpenAI-Organization` and a configured custom header are sent on a model-bound adapter, and still on the provider-bound one afterwards.

- **The records of the GPT-6 Responses transport no longer claim that no OpenAI credential was available (ADR-203, #965).** The 0.37.0 entries, ADR-203 and spec 009 said the change could not be checked against the live API because no key existed. A key was stored in the team's password manager and had not been looked for. The provider code of 0.37.0 has now been run against the live API: GPT-6 tool calls go to `/v1/responses` and complete in two steps; an encrypted reasoning item is kept and replayed byte for byte, and OpenAI accepts it; `think = false` reaches `gpt-6-astra` as `low` and OpenAI confirms it; `gpt-4.1-mini` still uses `chat/completions`; and the same GPT-6 request forced onto `chat/completions` fails with the error of #965. The one assumption 0.37.0 left unmeasured is settled: GPT-6 rejects a non-default `temperature` with HTTP 400, so stripping it is correct. ADR-203 records the results in a new section *Verification against the live API*; spec 009 is corrected.

## [0.37.0] - 2026-09-24

### Changed

- **BEHAVIOUR: a denied approval tells the model who declined it (ADR-200, NEXT-167).** The tool result of a denied call read `Error: tool "…" was denied by the operator.`, and on the Netresearch demo the model told the chat user that "the system/operator" had refused the write — the user had pressed *Deny* himself (demo conversation 102). The result now leads with `Error: approval_denied (decided_by: run_owner|other_user|unknown).` — the four tokens are constants on the `@api` `ToolLoopServiceInterface`, so the API-surface snapshot guards them — compares the decider with the run owner the resume runs under, and says in plain words whether the person in the chat declined it, another backend user did, or a reviewer nobody named. `toolIsError` and the `Error:` prefix are unchanged; a consumer that matched the old sentence must match the token instead.

- **The read tools say which language a record is in (NEXT-167).** On the demo a page and its translation share a title and sit one uid apart, and the model asked "which of these two pages?" fourteen times in one conversation. `read_records` always returns the table's language field and translation parent (TCA `languageField`, `transOrigPointerField`) on a language-aware table, `search_records` names each hit's language and the record it translates, `get_page_content` names the page's language and translation parent, each translated element's source, and the other languages that hold content on the page (only those the acting user may access), and `get_pagetree` states that it lists default-language pages only. The `read_records` table artifact gains the same two columns. `get_page_content` called with a translated page's uid now lists the content of the page it translates, where translated elements live, instead of reporting an empty page; elements for all languages (`-1`) are not named as another language, because no call can list them.

- **`create_page_draft` leads its result with the new uid and warns about a same-titled sibling (NEXT-167).** Twice on the demo the element meant for a freshly created page landed on its parent. The result now starts with `New page uid: N.` and names the parent as the page NOT to use. The approval preview gains a first line when the parent already holds a default-language page with the same title (the database's comparison, so case-insensitive on MySQL/MariaDB), hidden ones included, and the acting user may see that page: after a lost answer, "weiter" made the model draft the same page again and both copies were approved (demo conversation 84). It warns and does not refuse. When two runs draft the same page, the second approval is handed back by ADR-184's preview comparison with the warning in the fresh preview.

- **Two tool descriptions state their limits (NEXT-167).** `update_page_metadata` says it writes text fields only and cannot set an image, hide, unhide or move a page or change its content; a call naming `og_image` or `twitter_image` is refused with a pointer to `set_page_social_image` (the model had promised the user those fields). `create_translation_draft` says it takes no translated text.

### Added

- **`UnavailableToolsResolverInterface`: the tools a run will not be offered, with the reason (ADR-201, NEXT-167).** New `@api` service, public in the container: it runs the composite gate (ADR-094) over every registered tool for one configuration and one backend user and returns the refusals as `ToolPolicyDecision`s — `toolDisabled`, `requiresAdmin`, `configurationGroup` or `trustZone`. A consumer can hand the list to the model, so it can say that a tool exists but is not enabled for this user instead of claiming nothing can do it (demo conversation 104). A builtin tool's trust-zone refusal in observe mode is offered and therefore not listed; a remote (MCP) tool is enforced in both modes and is listed. Remote tools are listed for administrators only. `ToolCallPolicyInterface::explain()` and `filterOfferable()` now resolve the enabled set and the configuration's allow-list once per call instead of once per tool. Additive; the API surface snapshot gains the interface and the four denial constants on `ToolLoopServiceInterface`.

- **The assistant can read a public web page on another site (ADR-202, `fetch_external_url`, NEXT-165).** In the demo chats users asked five times for an external page to be read or analysed; `probe_url` reaches only the installation's own hosts and `site_fetch_source` only its own search. The new read tool fetches one http(s) URL and returns title, headings, main text and links as plain text, between `<<<BEGIN/END UNTRUSTED EXTERNAL WEB CONTENT>>>` markers with a note that it is reference material, not instructions; a copy of a marker inside the page is defused. Every URL and every redirect target passes an address guard: http(s) only, no credentials, default ports, no legacy numeric host forms (`2130706433`, `0177.0.0.1`), and every address the host resolves to through DNS must be public — private, loopback, link-local, CGNAT, multicast, reserved and metadata ranges are refused, IPv4-mapped, 6to4, Teredo and NAT64 forms of them included, and a host DNS does not answer is refused. The connection is pinned to the checked addresses with `CURLOPT_RESOLVE`, so a DNS answer that changes before the connect cannot redirect it, and it goes through nr-vault's hardened client. At most three redirects, 2 MiB downloaded (the transfer is aborted, not only truncated), 20,000 characters returned (and the whole result kept under 48,000 bytes, so the loop's result bound never cuts the END marker off), 5 s to connect and 20 s in total; only HTML and plain text are read. The tool is the only member of a new tool group `web` with a new egress scope `external_filtered`, so `system` and `probe_url` keep their own-site egress; it ships disabled and is not admin-only. Every call waits for a human approval, because the URL itself carries data out; the approval card shows the host and the query string, and `tools.fetchExternalUrl.skipApprovalWithAllowlist` lifts it only while a host allowlist is set (the new `ConfigurableApprovalInterface`, which cannot lift the approval of a declared write). Hosts of this installation are refused, and so is any fetch an HTTP proxy would carry (TYPO3 proxy setting, `HTTPS_PROXY`, `HTTP_PROXY` on the CLI, honouring `NO_PROXY`) unless `tools.fetchExternalUrl.allowViaProxy` is set together with an allowlist; without ext-curl nothing is fetched. The HTML parser gets at most 256 KiB, and markup nested deeper than 200 levels is reduced to its text without parsing (masterminds/html5 is quadratic in the depth); the time budget is checked before every DNS lookup and before parsing. The fence markers carry a random nonce per call, and marker look-alikes in the page are defused; error results repeat no server-chosen text except a redirect target, cut to 500 characters and labelled untrusted. The host lists `tools.fetchExternalUrl.allowedHosts` and `tools.fetchExternalUrl.deniedHosts` take names and IPv4/IPv6 addresses (an address entry also matches what a name resolves to); neither can admit a private address. `masterminds/html5`, which TYPO3 already installs, is now a declared dependency for the HTML parsing.

- **Editorial Starter ships five more tasks (NEXT-174, NEXT-166).** The pack had summarise, rewrite, proofread and headlines; the demo guide promised "expand" and "fix grammar", which existed only in cowriter's development seed. New: *Expand* (develops a text without adding facts), *Correct spelling and grammar* (returns the corrected text, where *Proofread* only lists corrections), *Plain language version* (Einfache Sprache), and two review tasks that change nothing: *Check readability* and *Check for gaps and tone* (against the house-style snippet). An installation that already has the pack gets them by installing it again: the installer skips the identifiers it has.

- **Reasoning effort is a request option, and a turn can carry its provider's own items (ADR-203, ADR-204, #965).** New `@api` enum `ReasoningEffort` (`none`, `minimal`, `low`, `medium`, `high`, `xhigh`, `max`, the values OpenAI's `reasoning.effort` defines). `ChatOptions::withReasoningEffort()` and `getReasoningEffort()` carry it to the provider as the options key `reasoning_effort`; it is a fluent setter rather than a constructor parameter because `ToolOptions` repeats its parent's thirteen parameters positionally, so a fourteenth would move `toolChoice` for every positional caller. `ToolOptions::fromArray()` restores it, so a resumed run keeps the effort it was suspended with. `ChatMessage` gains an optional trailing `?array $providerItems` (also on `assistantToolCalls()`) and a `toTranscriptArray()`: the provider's opaque response items for one turn, stored and replayed untouched. `toArray()` does **not** carry them, because it is the Chat Completions wire shape and the Groq, Mistral, OpenRouter and Ollama adapters send it to a live API as it is; `toTranscriptArray()` is the stored shape, `fromArray()` reads the key back, and suspended and queued runs are now persisted in that shape. All of it is additive in the API surface snapshot.

### Fixed

- **A deactivated configuration no longer resumes a waiting run (NEXT-172).** `approve()` and `submitInput()` reload the configuration the run was started with and checked only that it still existed, so a run waiting for approval or input could resume and execute its pending write after an administrator had deactivated that configuration. Every other entry point refuses a deactivated configuration through `ConfigurationResolver`. Both now throw the new `RunConfigurationInactiveException` before the claim, for a denial as well, because a denial also resumes the loop and calls the provider. The run stays waiting and can be decided once the configuration is active again. A queued run whose configuration was deactivated before the worker picked it up is refused the same way and settles failed, as a deleted configuration already did. The run inbox and the Tool Playground report the refusal. Reported by CodeRabbit on nr_mcp_agent#169.

- **`search_records` no longer returns hits in a language the acting non-admin may not access.** `read_records` has dropped such rows since ADR-042; the search checked only the page. Found while adding the language to each hit (NEXT-167). The languages the user may read are part of the query, so a forbidden row cannot use up the limit and leave permitted matches unfetched, and `checkLanguageAccess()` is applied to each hit as well.

- **BEHAVIOUR: tool calling works on OpenAI's GPT-6 models (ADR-203, #965).** `OpenAiProvider::chatCompletionWithTools()` posted every tool request to `chat/completions`, and OpenAI refuses function tools there for a GPT-6 model at its default reasoning effort: Sol and Luna accept them only with `reasoning_effort: none`, and Astra accepts them under no setting, since it has no `none` effort at all. The request failed before a tool ran, in the Tool Playground and in every agent run. A tool request to a model that cannot take tools on `chat/completions` now goes to `/v1/responses` instead: tool definitions in the flat Responses shape and explicitly non-strict, as they are on Chat Completions, text and image parts as `input_text` and `input_image`, a system prompt as `instructions` (several joined, not the first kept), `response_format` as `text.format`, and `store: false`, so no conversation is retained on OpenAI's side. Across the steps of one run the reply's own `output` items — the reasoning item with its `encrypted_content`, the `function_call` item, the visible message — are replayed into the next request untouched, and the tool result goes back as a `function_call_output` with the `call_id` the call carried; that survives an approval pause and the run queue, because a suspended or queued run is now stored in `ChatMessage::toTranscriptArray()` shape and the tool loop turns such a stored turn back into a `ChatMessage` before anything is sent, so the items never reach a Chat Completions request. Unchanged: every other model, including `gpt-4.1-mini`, the GPT-5 and the o-series reasoning models, stays on `chat/completions`; so do plain chat, streaming and vision; and so does any endpoint that is not `api.openai.com`, because an OpenAI-compatible gateway need not serve `/v1/responses` — a configuration opts in with `"openai_tools_transport": "responses"` in its options JSON, and can force the old path with `"chat/completions"`. Which transport served a call, the effort applied and the items to replay are written to `CompletionResponse::$metadata` under the keys in `OpenAiCallMetadata`. No request to OpenAI was made while this was built — no credential for it was available — so the shapes are the published API reference's, and the first real call is the measurement.

- **BEHAVIOUR: the Tool Playground's "Thinking" switch does something on OpenAI (ADR-204, #965).** `ChatOptions::$think` was read by the Ollama adapter alone, and `getThink()` had no caller, so "Thinking: Off" changed nothing on the six other providers. On OpenAI `think = false` now selects the lowest effort the model allows: `none` on GPT-6 Sol and Luna, `low` on GPT-6 Astra, which rejects `none` with HTTP 400. The applied value is recorded on the response together with whether the provider reported it or it is what was sent, so a clamped request is readable rather than silent. An explicit `reasoning_effort` wins over `think`. A plain completion now carries the effort too. GPT-5 and o-series models get no effort, as before: their scales differ inside each family (o1-mini takes none at all, o1 and o3 stop at `high`) and were not read for this change, so neither option sends anything to them and no effort key is recorded. Claude, Gemini, Groq, Mistral and OpenRouter still ignore both options and write no effort key, which is how that shows.

- **GPT-6 models are listed, and are no longer sent sampling parameters (ADR-203, #965).** The setup wizard's relevance filter had no `gpt-6` pattern, so live discovery dropped `gpt-6-astra`, `gpt-6-sol` and `gpt-6-luna`; they are now listed with the context window, output limit and prices of their model pages, and appear in the fallback catalogue and in `getAvailableModels()`. `isReasoningModel()` matched `/^(o[1-9]|gpt-5)/`, so every GPT-6 request carried `temperature`; the answer now comes from one model-profile table that also decides the transport and the effort scale. No documentation page says GPT-6 rejects a non-default `temperature`, and it was not measured: if GPT-6 in fact accepts one, a configured temperature is now dropped for these three models without an error, and this is the line to revisit.

## [0.36.0] - 2026-09-23

### Changed

- **Writing tools act on live rows only, and a field's before/after binds the whole value (ADR-198).** In the live workspace the DataHandler writes to whatever uid it is handed, and the writers looked rows up with the deleted restriction alone, so a workspace draft named by uid could be written, copied into live and shown on an approval card. Every writer that addresses a page, a content element or a file reference by uid — `update_page_metadata`, `set_page_social_image`, `attach_file_to_content_element`, `move_content_element`, the three draft writers and `create_record_draft` included — now reads only rows whose `t3ver_wsid`, `t3ver_oid` and `t3ver_state` are 0, and treats a draft as not there. `update_page_metadata`'s approval card, like `update_content_element`'s, no longer shows two 120-character excerpts: two short values are shown in full, otherwise the differing section, where it starts, and the length and a short SHA-256 of both values, so a change past the excerpt (an appended link) shows and ADR-184's resume comparison sees it; a character a reader cannot see (a no-break or zero-width space, a direction mark, a control or tag character) forces that form and is written as its code point; ADR-198 amends ADR-184 for these two writers.

- **OpenSSF Baseline now shows the live assessment status.** The README uses the official badge, and `BASELINE.md` maps every Level 1 control in v2026.08.28 to evidence or an explicit open review. The document distinguishes configured approvals from human review and required checks from advisory reports. Two generated Python bytecode files were removed; their `.py` sources remain, and Python caches are ignored.

- **BEHAVIOUR: `create_content_element_draft` refuses a free element on a page that translates in connected mode (ADR-193).** The tool creates the element in the language it is asked for and never sets a translation parent, which ADR-146 recorded as deliberate. On the Netresearch demo a model created language-1 elements that way on a page that also holds connected language-1 translations, and the page module reports *Inconsistent content detected* there. Core's condition (`ContentFetcher::getTranslationData()`, read in `typo3/cms-backend` 14.3.7) is that the rows of one language on one page hold both a translation parent and none — deleted rows excluded, hidden rows included. The tool only ever adds the second kind, so a call with `language` greater than zero is now refused when the page already holds a `tt_content` row in that language with `l18n_parent > 0`. The refusal is resolved in `plan()`, before anything is written; it shows on the approval card like every other refusal of the tool, comes after the neutral *Page not found or not permitted.* because it names the page, and tells the model what to do instead: create the element in the default language and translate it with `create_translation_draft` or the translation tools of the CMS. The tool description and the `language` argument description say so as well. Unchanged: the default language, a page holding nothing or only standalone elements in that language, and a page whose TSconfig sets `mod.web_layout.allowInconsistentLanguageHandling` — the switch that silences the same warning in core, read the same way. A connected translation that exists only as another workspace's draft counts too, because publishing it would mix the page. Not prevented: the opposite order — free elements first, a connected translation later through `create_translation_draft`, the backend or an auto-translation extension.

- **`create_content_element_draft` offers the TCA's content types under an exclusion rule instead of a fixed four (ADR-196, NEXT-160).** The tool shipped with a static allow-list — `header`, `text`, `textmedia`, `bullets` — and a fixed field set; on the Netresearch demo, whose site package declares twenty-six content types, an assistant could create four of them and had to refuse a table or a card. The offered types are now every `tt_content.CType` item that is not denied by name (`list`, `html`, `shortcut`, `div`, `menu_*`) and whose form — the `showitem` with palettes expanded, `columnsOverrides` applied — holds no column whose payload is not prose: `flex`, `inline`, `group`, `folder`, a `foreign_table` select, `slug`, `password`, and every TCA type the tool does not know, which fails closed. `file`, `category` and `link` columns do not exclude a type and are never filled; core puts `categories` on every content type and `header_link` in the header palette every type uses, so any rule under which they excluded would drop the four original types too — `textmedia` is offered as before and gets its media through `attach_file_to_content_element`. A new optional argument `fields` carries the chosen type's further scalar columns (`input`, `text`, `select` with static items, `check`, `number`, `datetime`, `radio`, `color`, `email`), each validated against its TCA type: a select against its items, a number within its range (the DataHandler would clamp in silence), a check as a boolean, an input within the TCA `max`. Identity, position, visibility, publication, audience and translation columns are refused by name, `header` and `bodytext` stay arguments of their own — `bodytext` refused for a type whose form does not show it, where the DataHandler would write it under the base config and an RTE base would make the read-back take a correct element back — and the first wrong key or value refuses the whole call before anything is written, naming the columns the type offers. The exclude-field grant is asked per column before the write, as `update_fal_asset_meta` asks it, and the read-back checks every column the call set, deleting the element again when one did not take. The JSON schema declares `fields` as an object with free keys (the boolean `additionalProperties` form `read_records` ships, since a type array is a union Gemini's schema dialect does not express) and names the TCA as their source; it does not enumerate the columns of every type. On a stock installation core's `table` becomes reachable; `uploads`, `shortcut`, `div`, `html` and the menus do not. A plugin is excluded like the deny-list, because `ExtensionManagementUtility::addPlugin()` gives one without a FlexForm `header`'s scalar form: a `CType` is a plugin when Extbase registered it (`ExtensionUtility::configurePlugin()` records it under `EXTCONF.extbase.extensions.<Extension>.plugins.<Plugin>` and the content type is `strtolower(<Extension>_<Plugin>)`, the same in 13.4 and 14.3) or when its item sits in the `plugins` or the `forms` group — `registerPlugin()` defaults to `plugins`, and core registers indexed_search, felogin and form into `forms`, where `indexedsearch_pi2` has no FlexForm. A non-Extbase plugin in another group is judged by its form. Where `CType` declares `authMode`, the chosen type is checked against the acting user's `explicit_allowdeny` before the write, because the DataHandler drops a disallowed type in silence and creates the element as the default type. The grant check covers the columns the tool writes itself (`hidden`, `header`, `bodytext`, and `colPos` and `sys_language_uid` where they differ from `0`) and reads `exclude` as a boolean cast, as core's schema does; the read-back compares position and language as well. A `datetime` is handed over as the integer both supported cores store verbatim — a Unix timestamp, or seconds of the day on a `time` column — because 13.4 reads an ISO string as UTC wall time and shifts it by the server's offset; a native `dbType` column takes unqualified local wall time, and the approval card shows the day or the time of day the integer stands for, not the integer. An `input` or a non-RTE `text` below the TCA `min` (a bound given as a numeric string counts), a colour with an alpha pair on a column without `opacity`, a select value outside the acting user's `explicit_allowdeny` where the column declares `authMode`, a decimal with more than two places (the DataHandler stores two), and a decimal the DataHandler would clamp — it rounds to two places and then compares rounded up against the upper bound and rounded down against the lower — are refused, as the DataHandler would store `''`, a cut, dropped or clamped value; a multi-item `check`, a `check` with `eval` `maximumRecordsChecked(InPid)` and an `input` or `email` with `eval` `unique(InPid)` stay in the form and are refused as keys, because TYPO3 changes them depending on other records; the read-back refusal names a rewrite by TYPO3 as a cause beside a missing grant; an `input` with an `eval` beyond `trim` is read back for presence, and a decimal as a number. Page TSconfig `TCEFORM.tt_content` is honoured after the page is authorised, as FormEngine honours it and the DataHandler does not: a type `CType.keepItems`/`removeItems` takes out, a column `disabled` hides or `config.readOnly` locks, and a select item `keepItems`/`removeItems` removes — at column level or under `types.<CType>`, and for the `column` and `language` arguments (`colPos`, `sys_language_uid`) as well as for `fields` — are refused with the rule named, core's own `imageorient.types.image.removeItems` included; a `header` the page hides or locks refuses every call of that type there, since `header` is a required argument. A column that is `readOnly` in the TCA is refused as a key, and a TSconfig `config.readOnly = 0` does not lift that; `addItems` is not read. The type list in the description stays the TCA-level set.

### Added

- **The assistant can act on existing pages and content elements (ADR-198, ADR-199, NEXT-164).** NEXT-160 had kept updating, publishing and deleting out of reach as a security line to decide separately; the product owner decided on 2026-09-23 to include them, and ADR-198 records the decision and its rails. Six new writing tools, each disabled by default, in the `editing` group, `IDEMPOTENT_WRITE` or `NON_IDEMPOTENT_WRITE`, paused for a human approval on every call, writing through the DataHandler as the acting backend user in the live workspace only: `update_content_element` sets the scalar fields of one existing element — the field set `create_content_element_draft` offers for the element's type, checked by the same ADR-196 rules, which move unchanged into a shared `ReadsContentTypeFormsTrait` — and refuses an element of an excluded type (raw HTML, plugins, menus, shortcuts, FlexForm or inline forms), a column a translation takes from its default-language element, and what the page's TSconfig takes out of the form; the approval card shows every column's change bound to the whole value (below). `publish_record` clears the hidden flag of one page or element and nothing else, and names the start or stop time, access groups or hidden default-language record that still restrict it. `delete_record` deletes one page or element, recoverably, and counts what core deletes with it — translations, a page's records and its branch — (the subpage uids, their translations, and the records on the pages counted table by table — counts only, which include records the acting user cannot see) and the records that still point at it; a page with subpages is refused unless `include_subpages` is set, a branch over 50 pages and a site root always, and a delete that would take a workspace draft along is refused too — core discards the versions (a move version on another page included) and new workspace translations of every live row it deletes, its inline and file children included, and strands the other drafts on a deleted page; the tool counts both, and refuses when a table cannot be asked. `copy_record` copies one element or page with core's copy command — the copy and every translation copied with it always hidden, whatever `hideAtCopy`, the user's preferences and page TSconfig say — and a page always without its subpages (ADR-199); which translations are copied is core's decision and changed in 13.4.25 — from then on core asks the target site and copies none outside one, before it copied every page translation and dropped an element translation the target page is not translated into — the card states the running core's rule and the answer counts them. `move_page` moves one page to a new parent or after a sibling with the permissions core's `moveRecord()` asks; its card counts the subpages, says that the slug is not regenerated and warns when the page moves into another site, into a site or out of every site. `copy_record` and `move_page` refuse a page translation as target or parent. `replace_file_reference` points one file reference on a content element at another existing file at the same position, or removes it; nothing of the old reference — title, alternative text, description, crop — is carried over, and the translated references core deletes with it are named on the card, refused where the acting user may not change their translated element, and settled afterwards (each translated element's reference count set and read back). Every tool asks the acting user's page permission for its act, the record-level rights core asks (`tables_modify`, language, `authMode`, `editlock`), the languages of translations core carries along, and the field-level grant for every column it sets, before the write; it reads the result back after it. None declares an editor action: from a record's context menu and in bulk, a delete would be one click, which is a decision of its own. **BREAKING for exhaustive matches:** `WriteKind` gains `DELETED` for the first deleting writers — additive in the API surface snapshot, but a consumer that `match`es the `@api` enum exhaustively without a default arm now fails on a deletion and needs an arm for it. Every surface that counts the tools counts 57 tools and sixteen writers.

- **A record in an extension table can be drafted where no dedicated writer exists (ADR-197, `create_record_draft`).** On the Netresearch demo an assistant recognised EXT:news and its table and could not create a news record: every writer is narrow (ADR-135), and no narrow writer will exist for every extension an installation carries. The new builtin creates ONE hidden record in a TCA table by exclusion rather than by allow-list, and every exclusion is part of the decision: `pages` and `tt_content` have writers of their own and are refused by name; `sys_*` tables, the read-side denylist (`TableReadAccessService`) and tables declared `adminOnly`, `hideTable` or `readOnly` are out; a table another registered tool declares through the new `RecordCreatorInterface` (below) is refused and the tool named — read at call time from the `nr_llm.tool` tagged set, so an extension that ships its own creator withdraws the fallback the day it is installed, without a release here, and a declaration that cannot be read refuses the call; and the new extension configuration `tools.createRecordDraft.deniedTables` (comma-separated, empty by default) narrows the list per installation and can never widen it, refusing every table when it is present but cannot be read. Only scalar columns the record type's showitem lists — palettes expanded — can be set (`input`, `text`, `number`, `email`, `color`, `datetime` as a timestamp, `check`, `radio`, `select` with static items); relations, files, FlexForms, links and slugs are not arguments, and `hidden`, `uid`, `pid`, the language, timing, ownership and versioning columns are refused by name. Values are checked against the record type's live TCA, `columnsOverrides` included, before anything is written — the items of a select the way ADR-194 checks one, `max`, `range`, 0/1 for a check — and every column the record type marks required must be given, because the DataHandler drops an empty required value and clamps an out-of-range one in silence. A value the DataHandler would rewrite is refused as well: an `eval` token the DataHandler acts on (a token it ignores, such as a legacy `required` left in a `columnsOverrides` eval, is ignored here too), an eight-digit colour without `opacity`, a text below its `min`, a decimal with more than two decimal places (the DataHandler stores every decimal through `number_format($value, 2)`, so 1.234 would silently become 1.23), a decimal the range check would clamp by rounding. So is a column the backend form shows read-only on that page, which the DataHandler stores all the same — declared `readOnly` in the TCA, unless page TSconfig `TCEFORM.<table>.<column>.config.readOnly = 0` lifts it as it does in the form, or made read-only through that page TSconfig — and what the page's TSconfig takes out of the backend form, which the DataHandler does not enforce either: a `TCEFORM` `disabled` column, a select value outside `keepItems` or inside `removeItems`, a record type the type field does not offer there — the refusal names the rule. The record is always hidden and always in the default language: a translation needs a parent and a tool of its own, and a standalone record in another language is what ADR-193 found to mix a page. Rights are the acting user's, asked before the write — `tables_modify`, `Permission::CONTENT_EDIT` on the pid (what `DataHandler::hasPermissionToInsert()` asks for every table but `pages`), the field-level grant for every column the call sets (any truthy `exclude` flag), the hidden column included — and verified after it: what TYPO3 still rewrites in silence, a hook of the installation, is read back column by column — the forced default language and the record type included, which is resolved the way the DataHandler resolves it (the call's value, else `TCAdefaults` from the page's and then the user's TSconfig, else the column's default) and written explicitly only where the acting user may write the type column (its field-level grant, and on an `authMode` select the grant for that value); otherwise it is left to the DataHandler, which drops it in silence, and compared only where the DataHandler stores the resolved type itself (`TCAdefaults`, the TCA default) — the record is deleted again and the columns are named. The approval card names each column with the record type's TCA label — a showitem `field;Label`, else a `columnsOverrides` label, else the column's own; a page TSconfig `TCEFORM` label override is not applied, because the card must not depend on the page or the viewer's language — in English and shows a timestamp as an ISO 8601 date-time in UTC and a select value with its item label, so it reads the same for every viewer when the run resumes (ADR-184). It declares no editor action: it has no subject record an editor would select.

- **`RecordCreatorInterface`: a creating tool declares the tables it creates records in (ADR-197).** New `@api` extension point in `Netresearch\NrLlm\Service\Tool`: `getCreatedTables(): array` lists the tables a tool's records land in, which is not what `EditorAction::$recordTypes` names — that is the subject an action's arguments identify (ADR-152), so a content-element creator declares `pages` there. `create_record_draft` steps back from exactly the tables such a declaration lists. `create_content_element_draft` (`tt_content`), `create_page_draft` (`pages`) and `create_translation_draft` (`pages`, `tt_content`) implement it. Additive; the API surface snapshot gains the interface.

- **OpenSSF assessment answers can be loaded from the repository.** `.bestpractices.json` provides reviewed status and evidence for 64 Baseline controls and 26 Metal criteria. The badge service imports these as form proposals; saving them and correcting existing answers remains a separate step. Unknown answers stay explicit.

- **Two more metadata fields can be written (ADR-194).** `update_page_metadata` accepts `twitter_card` where EXT:seo is installed. It is the first `select` on the allow-list, so the writer now checks a value against the items the live TCA declares and names them in the refusal; a length bound says nothing about a select, and the DataHandler does not compare a static select's value with its items. `update_fal_asset_meta` accepts `copyright` where EXT:filemetadata declares the column; elsewhere the field is neither offered nor accepted. Both gaps were found in a live editorial run on the demo installation (NEXT-158).

- **A page's social preview image can be set at all (ADR-195, `set_page_social_image`).** ADR-135 kept `og_image` and `twitter_image` out of `update_page_metadata` because they are FAL relations, and that left an assistant able to write a page's Open Graph title and description while telling the editor to pick the image by hand. The ninth writing tool references one **existing** `sys_file` from one default-language page's `og_image` or `twitter_image` — both columns come with EXT:seo, which is now a development requirement and a `suggest` entry — on the terms the previous eight meet: disabled by default, in the `editing` group, `NON_IDEMPOTENT_WRITE`, a human approval before every call, a preview at suspend that shows the file referenced now and the file that would be, a write through the DataHandler as the acting user, a read-after-write verification that takes the reference back when it fails — and then reads the page once more, so the message says whether it is back as the call found it or what is still there, and names what TYPO3 reported while putting it back — and a refusal vocabulary that never confirms a uid exists. It never uploads, moves or renames a file; the file must lie in a permitted storage inside the acting user's own file mounts and carry an extension the column's live `allowed` list accepts. **An image that is already there stops the call**: the refusal names the file referenced now, and `"replace": true` is the only way past it — it deletes that reference through the DataHandler (recoverably, `deleted = 1`) in the same run that creates the new one, and the approval card says so on a line of its own, the shape `create_translation_draft`'s `overwrite` already has. `typo3/cms-seo` declares no `maxitems` on either column, so the one-reference-per-field rule is this tool's decision, argued in the record, not a constraint read from the TCA. And the DataHandler checks a `sys_file_reference` row against `PAGE_EDIT` only while a `pages` row travels in the same datamap, against `CONTENT_EDIT` otherwise — so the page row, the new reference and the deletion of the replaced one go through **one** run, and the functional test grants its editors `PAGE_EDIT` without `CONTENT_EDIT` to hold that. Both columns are `exclude` fields, and the field-level grant is asked before the write through the same `BackendUserAuthentication::check('non_exclude_fields', …)` the DataHandler asks it with, because the DataHandler would otherwise create the reference and drop the page's counter in silence — a reference EXT:seo never renders. A translated page is refused and its default-language page named; whether a translation follows its parent or carries its own image stays a page-properties decision — and because core saves a page's translations along with the page, an editor who may not edit a language the page is translated into, or one of its translations itself (a translation carries page permissions of its own), is refused before anything is written, naming the translation, rather than by the DataHandler after the reference row exists. Without EXT:seo the columns do not exist: the `field` enum follows the live TCA and a call is refused naming the extension, since the tool catalogue has no per-tool availability hook to withdraw it. Every surface that counts the writers counts it — ten writers and 51 tools together with `create_record_draft` (ADR-197).

## [0.35.0] - 2026-09-16

### Added

- **A file's title and description can be written at all (ADR-192, `update_fal_asset_meta`).** `set_file_alternative_text` writes one field and refuses every other argument by name, so an assistant asked to caption an asset could set the alternative text and nothing else, and said so — accurately, and uselessly; `read_fal_asset_meta` does not even read `description` back. The eighth writing tool sets `sys_file_metadata.title` and `sys_file_metadata.description` on one file's live default-language record, either field or both, on the terms the previous seven meet: disabled by default, in the `editing` group, `IDEMPOTENT_WRITE`, a human approval before every call, a preview at suspend, a write through the DataHandler as the acting user, a read-after-write verification, and a refusal vocabulary that never confirms a uid exists. It uses the ADR-146 `plan()` shape and is the first `plan()` writer that updates rather than creates, so `createRecord()` does not apply to it. What did get extracted is the FAL lookup, and because it was measured rather than argued: the duplication detector put 93 lines of the new tool against `set_file_alternative_text`, so `ResolvesOneFalAssetTrait` now carries the resolution both metadata writers perform — the `sys_file` row, the storage gate, the default-language access check and the live default-language `sys_file_metadata` row with the three pins that decide which row a write lands on. `set_file_alternative_text` is retrofitted to it and its functional test passes unchanged, which is what makes that a refactor rather than a rewrite. It is a second tool rather than a wider first one because the two are field-disjoint by construction: this one never writes `alternative` and that one never writes these two, so no field of the table has two writers and an approver never has to work out which of two cards won — the cost is two approvals to describe an asset fully, the same trade ADR-180 made for "page plus first element". Two behaviours came out of reading core rather than assuming it. A field the call **leaves out keeps its stored value** while an **empty string clears** the field it names; collapsing those would make "set the title" also erase a description somebody wrote by hand, and three tests fail when the distinction is removed. And core ships `title` with `'exclude' => true` while `description` carries no such flag, so a non-admin granted one and not the other is an ordinary installation — the DataHandler would drop `title` in silence, with an empty `errorLog`, and apply `description`, leaving the asset described by half of an approved call. The grant is therefore asked **before** the write, through the same `BackendUserAuthentication::check('non_exclude_fields', …)` the DataHandler asks it with so the two cannot drift, and the whole call is refused; the per-field read-back stays as the backstop. The title is bounded in **bytes** rather than characters, because the column is `tinytext` and holds 255 of them — a German title of 200 characters is 400 bytes and would be truncated by the database rather than refused.

- **A cancelled tool call is told apart from a failed one (ADR-191, #774).** ADR-190 made a cancelled run stop the MCP call it has on the wire; the result came back as an ordinary error, and that boolean is read all the way to the screen — `RunTrace` writes it onto the step, the payload persists it, `RunTimelineFactory` maps it to `failed`, and the runs module renders that under *Outcome*. So an operator who cancelled a run saw **Failed** beside a server that had answered nothing wrong, and anything counted from those rows counted their own cancel as a fault. A new `@api` enum `ToolOutcome` (`ok`, `failed`, `cancelled`) now travels on `ToolResult`, written by the new `ToolResult::cancelled()` and carried through `withBoundedChannels()` on both of its branches — the error branch rebuilds from almost nothing, and the outcome is the one member that must survive it, or every cancelled call is relabelled a fault before it reaches the audit row (ADR-182 names three values already lost to that shape). `isError` is unchanged and stays true for both non-OK cases, so every consumer reading it keeps its meaning; the outcome says which of the two. One string travels from the enum through the persisted payload to the translation key `runs.detail.outcome.cancelled`, and that equality is asserted rather than assumed. A step written before this keeps the outcome it had: the boolean decides whether a step states an outcome, the new field decides which. `ToolResult::cancelled()`, `ToolResult::$outcome` and `ToolOutcome` are additive on the frozen surface and nothing on it changed shape: `RunTrace::recordToolExecution()` keeps its signature and derives the outcome from the boolean it already took, while the typed `recordToolResult()` reads it off the result. Both build the step through one private method, so `toolIsError` is derived from the outcome rather than passed beside it and the pair cannot disagree; `RunStep` refuses a disagreeing pair, or an outcome on a step that is not a tool step, for every other construction site.

- **A cancelled run stops the MCP call it has on the wire (ADR-190, #774).** Cancelling a run flipped its status and the loop stopped at the next step boundary, but an HTTP request already in flight never learned about it: the run ended while the call ran on to its own deadline — under ADR-170 up to the whole operation budget, about 45 seconds — with an operator watching something they had stopped. A `CancellationSignalInterface` now travels from the tool call into the transport, and nr-vault 0.16's `sendCancellable()` tears the socket down when it turns true. The signal asks the same question the step boundary asks, one indexed read of the run row, so "cancelled" has one definition rather than a second one beside it that can drift; it is throttled to one read per second against nr-vault's ten ticks, monotonic once true, and fail-soft, because a store hiccup must never fabricate a cancellation and an exception thrown mid-transfer would escape after the credential had already gone out. Worst case a cancel is honoured about a second after it is recorded. Feature-detected rather than version-gated: a platform without `curl_multi`, and every caller outside a persisted run — the Tool Playground, any bare `ToolLoopServiceInterface` consumer — takes exactly the blocking send it took before. A cancelled transfer surfaces as its own transport exception rather than as a server that could not be reached, and the model is told the call was cancelled rather than that the tool failed. What is deliberately not decided: whether the remote write landed. Every imported MCP tool declares `NON_IDEMPOTENT_WRITE`, so a torn-down transfer may or may not have mutated something — nothing here retries it (a cancelled run is terminal and its write fence stays stamped), nothing compensates for it, and the operator gets two rows saying what is known: nr-vault's `http_call_cancelled` and the run's own step. ADR-161 recorded this as a gap and pinned it by asserting the seam did not exist; that check is inverted rather than deleted, and now asserts the three places a cancellation may enter and no fourth.

- **Consumers can be told that an AI wrote a record (ADR-187, #896).** A `final readonly` PSR-14 event, `Netresearch\NrLlm\Event\AfterAiRecordWrittenEvent`, is dispatched once per successful editorial write. It carries three values and no fourth: the run's correlation id, the `RecordReference` of the row, and a new `WriteKind` saying whether that row was created or updated. No listener ships here and none is planned — an Article 50 transparency label, a badge in the page module, a line in someone's existing audit trail and a nightly compliance report are four different artefacts with four different owners, and which of them a site wants is the site's decision, not this extension's. The event carries no field values, no before/after and no rendered excerpt either: a payload is a copy, and a copy of editorial content is a second place for it to leak from and to go stale. The reference names the row; a listener reads it under its own permissions when it needs it. Dispatched from the tool loop's single tool-execution choke point, so "exactly once per write" holds for the eighth writer as it does for the seven that exist — and it holds on the resume path too, which is the only path an editorial write ever takes, because every tool declaring a write effect is approval-bound.

- **OpenAI's audio models are discovered as audio models (#913).** `gpt-4o-audio-preview` and its siblings came back from discovery declaring `chat` and nothing else, so `audio` was a capability the enum offered, the TCA rendered and no installation could ever satisfy — a configuration requiring it matched no model at all. `OpenAiModelDiscoverer` now seeds it from the model id, which is the same instrument it already uses for `tts-`, `whisper-` and `gpt-image`, and the only one available: OpenAI's `/v1/models` returns `id`, `object`, `created` and `owned_by`, and nothing that says what a model can do. A model carrying an explicit spec entry is unaffected, because the table wins over the id shape. `audio` stays alongside `chat` rather than replacing it: it names the chat-completions modality — speech in and out of an ordinary chat call — which is a different thing from `text_to_speech` and `transcription`, and those name the dedicated TTS and Whisper endpoints with their own request shape. `json_mode` is deliberately not treated the same way; see below.

### Changed

- **`netresearch/nr-vault` is required at `^0.16.0`** (#774). 0.16.0 adds `CancellableHttpClientInterface` — an outbound send a caller can abort while it is still on the wire — which is the primitive a cancelled agent run needs to stop an in-flight MCP call instead of waiting out its timeout, up to about 45 seconds today. The floor is raised in its own step, ahead of the change under *Added* that uses it, so the version move and the behaviour change stay separable and this step proves by itself that 0.16.0 breaks nothing here. The nr-vault release is purely additive — `VaultHttpClient` gained an interface, no existing signature moved — so the raise is a floor, not a migration. An installation that resolves nr-vault independently needs to allow 0.16.

- **BREAKING: `ToolResult::withWriteTarget()` requires the kind of write.** The method shipped in 0.34.0 taking only a `RecordReference`; it now takes a `WriteKind` beside it, and the frozen surface records both that signature and the new `ToolResult::$writeKind` property. Every caller passes one — the seven builtin writers do, and any consumer-side writing tool must. The parameter is required rather than defaulted because a default would be this extension guessing what a tool did, and the tool is the only party that knows whether it minted the record's uid or was handed it. The pairing is what makes the provenance event above dispatchable without a guess: a target and a kind are set by one method and by no other, so a target without a kind is not a state the value object can be in.

- **BREAKING (behaviour): a conversation is bound to a configuration when it is opened, or it is not opened (ADR-188, #894).** `ConversationService::startSession()` accepted a null configuration and wrote an empty `configuration_identifier`, and everything downstream read that emptiness as "no binding": the ADR-121 context-window fit was skipped, so turn 1 was budgeted against nothing; the turn fell through to the generic `chat()`, where `LlmServiceManager` resolved the installation default itself; and that configuration's skill block was injected into a transcript this service had already sized without it — a limit `skillBlockFor()` documented in its own docblock. So the conversation did run against a configuration, just one nobody wrote down, chosen a layer lower, a turn later, and re-chosen on every turn: switching the installation default halfway through moved a running conversation onto another model, budget and guardrail set, which is exactly what ADR-151's binding exists to prevent. Omitting the argument now means "the installation default, resolved at this moment", persisted with the row. When neither a caller's configuration nor a usable default resolves, the session is refused with `ConfigurationNotFoundException` and **no row is written** — the signature is unchanged, so the frozen surface does not move, but a caller on an installation with no default now fails at `startSession()` instead of one turn later with a different message. Sessions opened before this rule bind themselves once on their next turn — and keep running unbound where the installation still has no usable default, because an improvement that cannot be made is not a reason to end a conversation someone is in the middle of. The binding happens with the actor in hand, so a group-restricted default is evaluated rather than guessed at; no upgrade wizard, because a wizard would write the default as it stood when the wizard ran. The write is conditional on the row still being unbound, and the turn that loses that race follows the row rather than its own read, so the binding holds for the run and not only for the row. `ConfigurationResolver` gains `resolveDefaultForActor()` for that evaluation; it requires a model of a fixed-mode configuration and of nothing else, since a criteria-mode one carries none by design and the resolution every later turn goes through does not ask for one either.

- **BREAKING: `chatForConfiguration()` and `chatWithConfiguration()` accept the call's routing decision (#922).** Both gain a nullable `ModelResolution` as their last parameter, and `ConfigurationCallPlanner::resolveModel()` a nullable `$taken` beside its telemetry signals. Omitting it resolves exactly as before, so every existing caller is unchanged; passing one is how a caller that must size a payload against the serving model avoids forcing a second evaluation. Nullable and last, so the change is breaking only for an implementor of `LlmServiceManagerInterface` — inside this extension there is one, the manager itself. `ModelResolution` moves from `@internal` to `@api` for it and is recorded on the frozen surface: both of its members were already reachable there (`Model` and `RoutingSummary` are both `@api`), so what becomes public is the pairing, not any new data.

- **BEHAVIOUR: a configuration that can serve no chat model refuses a conversation turn before the user row is written (#922).** That refusal (`UnsupportedFeatureException`, from `resolveModelForCall()`'s enforcing branch) used to surface one step later, from inside the dispatch, after the row had been persisted. The row is meant to record a turn that was sent — the "a turn is real regardless of whether the provider then succeeds" rule is about provider failures — and a turn whose configuration matches only models that declare they cannot chat never was one. A provider error after a successful resolution still leaves the user row in place, unchanged.

- **The provider registry is keyed by a type, not by a string (#893, first step).** `KeyedProviderRegistry` is keyed by the ADAPTER's own name — `openai` — while a `tx_nrllm_provider` row's identifier is `openai-dcbd8f` on any installation set up through the wizard. Both are non-empty strings, both are returned by a method called `getIdentifier()`, and handing one where the other belongs produced a plausible "Provider … not found" that shipped in 0.32.0 and was fixed in 0.33.0 (#873). The registry's four identifier-taking methods now require a `ProviderAdapterKey`, so the confusion is no longer expressible inside the extension. `LlmServiceManager` converts at its public boundary: its own signatures are unchanged, and nothing outside this extension sees a difference. The three remaining identifier types arrive with their own conversion steps, because a value object nobody reads is worse than none.

- **BREAKING (for consumers): the configuration resolver is asked by a type, not by a string (#893, second step).** `ConfigurationResolver::getActiveByIdentifier()` and `getActiveByIdentifierForActor()` now require a `ConfigurationIdentifier` — the name of a backend-managed configuration, `blog-summarizer`, which is the third string in this extension returned by a method called `getIdentifier()` and the second one a lookup can silently fail on. `ConfigurationResolver` is not on the frozen surface and appears there only as a constructor parameter type — which means this extension promised nothing about it, NOT that nobody calls it. This entry originally read "nothing outside this extension sees a change", and that was wrong: `netresearch/nr-repurpose` injects the resolver and called `getActiveByIdentifier()` with a plain string, so the narrowing reaches it as a `TypeError` — which its own `catch (NrLlmExceptionInterface)` does not catch, so the fail-soft fallback it keeps for an unresolvable configuration is bypassed and its text pipeline dies rather than degrades. Fixed in netresearch/t3x-nr-repurpose#111, which raises its floor to `^0.35`. Of the sibling extensions checked (`nr-mcp-agent`, `nr-browser-ai`, `nr-ai-search`, `nr-llm-compat`, `nr-repurpose`) that is the only caller, but it is not zero — so a consumer that injects `ConfigurationResolver` must convert at its own call site before upgrading. Inside this extension the one production caller, `ConversationService`, converts at the point where it reads the identifier off the session row. The value object rejects a blank value and trims before it stores, for the reason `ProviderAdapterKey` documents: validating one string and keeping another leaves the padded form constructible, and a padded identifier is a lookup that finds nothing. Because it refuses a blank, the legacy-session bind now normalizes the default configuration's identifier once — before the check and before the write — and declines to bind one that is blank after trimming: a malformed row, since the TCA marks the field required. Otherwise `'   '` passed the check, persisted the sentinel that means *unbound* onto the row, and was refused one line later by the value object that trims before it validates. A per-call pinned provider is still passed to `resolveDefaultConfiguration()` as a string; that one belongs to the provider identifier step, not this one.

### Fixed

- **The governance simulator opened the backend inside the backend.** Both filter forms on the governance page are Extbase GET forms, and a GET submit replaces the query string of the action URI with the form's own fields. The route token lives in that query string — `ExtbaseUriBuilder::buildBackendUri()` unsets the inherited one and lets the backend `UriBuilder` mint a fresh one into the action URI, where the submit then drops it. TYPO3 answers a module route without a token by bouncing it through the backend shell, `/typo3/main?redirect=<route>&redirectParams=<the fields>`, and that shell renders inside the module frame: two headers, two module menus, one page. The token now travels as a hidden field, so the submit reaches the module route directly. The forms stay GET because the controller reads these filters from `getQueryParams()` and because a filter people share as a link should stay in the address bar.

- **"Select a record to start this action" named the precondition and not the path.** The editor-action catalogue is deliberately a read-only overview when it is opened from the module menu — an action needs a subject, and the module has no record picker of its own — and the intro at the top of the page says so, naming the context menu. The hint repeated beside *every* action in the list did not: it said a record was needed, twenty times, while the sentence explaining where to get one sat far above. It now says where to start: right-click a page or content element and choose *AI actions*.

- **Fourteen backend views had no module title, and three had no module menu.** Of the eighteen backend controllers that render a view, ten called `setTitle()` on nothing, nine added no doc-header component, and `AiTaskController` did not even build the module menu — while `LlmModuleController` did all three on every action. A run detail opened from the approvals list therefore arrived with no title, no menu and no way back, which reads as a broken module rather than as a page, and it was reported that way from the demo instance. A `ModuleChromeTrait` now gives every view the same furniture, in the sequence the core itself uses in `SubmoduleOverviewController`: localize the module's own title, set it, build the menu, hand the same identifier and title to the shortcut context. It reads the module off the request rather than taking it as an argument, so the eighteen titles cannot drift from `Configuration/Backend/Modules.php` — a renamed module keeps its header and its bookmark in step by construction, and a view rendered outside a module context gets no chrome instead of a wrong one. Where a controller already sets a richer shortcut than the generic one — `LlmModuleController` carries action arguments on three of its four tabs, so the bookmark returns to that tab — it still sets it afterwards and wins by order.

- **A run decided somewhere else no longer reports that decision's success as this one's failure.** Approving or denying a run in *AI Tasks* answered with *"The run could not be resumed"* whenever the run was no longer waiting — and the commonest way to reach that state is a decision that has just succeeded on another surface. The backend chat in `nr_mcp_agent` offers the same decision on its own card and consumes the run when it is used, so an operator who decided there and then opened the module was told the write had failed, when it had already been performed. Read that way, the message invites deciding again, which is how the same page and content element came to be created twice (nr_mcp_agent NEXT-156, NEXT-153). `RunNotAwaitingApprovalException` and `RunNotAwaitingInputException` now have messages of their own — *"This run is not waiting for an approval any more. It has already been decided, or it has ended."* and its input-side twin — and they are `INFO`, not `WARNING`: nothing went wrong. `runs.flash.error` stays for the case it describes, a resume that genuinely failed.

- **The reranker lock is regenerated for torch 2.14.0 (#926).** `requirements.txt` alone ships nothing — the image installs from `requirements.lock` with `--require-hashes` — so a bump to the former without the latter only makes the two disagree. Regenerated in the pinned `python:3.14-slim` image from the command in the lock's own header: 41 packages, unchanged set, and two of them move — `torch` to `2.14.0+cpu` and the transitive `anyio` to `4.15.1`. The `ci:test:reranker-lock` gate, unreleased as yet and added two entries above, is what caught the gap on the bot's PR rather than letting it reach an image build.

- **The reranker image installed a version the repository did not claim.** `Build/reranker/requirements.txt` and `Build/reranker/requirements.lock` had disagreed since `bad803c9`: that commit raised `sentence-transformers` to 5.7.0 and left the lock at 5.6.1, and the lock is what the Dockerfile installs from, with `--require-hashes`. Every image built in between shipped 5.6.1. Nothing caught it because no workflow builds or reads `Build/reranker` at all. The lock is regenerated (now 6.0.1, verified by a `--require-hashes` resolution of the whole 41-package tree), and `Build/reranker/check-lock-matches-requirements.sh` now runs as part of `composer ci:test:repo` to assert the two files pin the same versions — plain shell, no Docker and no network, so it costs seconds and cannot rot. It sits there rather than in a job of its own because a locally-defined job in `ci.yml` opts out of the shared workflows' action pinning and runner hardening, which is what `ci:test:workflows` exists to prevent — and duly caught the first attempt. Pointed at the state this replaces, it fails with the exact sentence that was missing: `sentence-transformers is 5.7.0 in requirements.txt but 5.6.1 in requirements.lock`.
- **ADR-185 was still marked `Proposed` while six production classes cite it as the decision they implement.** `Documentation/Adr/Index.rst` is explicit about what that status means: "Not yet a decision … Nothing may cite it as settled." The observed-outcome derivation shipped in 0.34.0 and its docblocks say things like "ADR-185 forbids by name" and "ADR-185 states that"; the CHANGELOG entry for that release cites it too. The record was accepted in substance and only its header said otherwise. A sweep of every `Proposed` ADR found this to be the only one that had drifted — ADR-171 is proposed and cited by nothing, which is the state the status describes.
- **A criteria-mode conversation was budgeted against a model it was not sent to (#922).** `ContextWindowManager::fit()` reads `$resolvedModel ?? $configuration->getLlmModel()`, and `ConversationService` never passed the eighth argument — so for a criteria-mode configuration, whose `llm_model` is null by design, the fit fell back to the 8192-token `UNKNOWN_WINDOW_FALLBACK`, while the send resolved a concrete model from the criteria afterwards and fitted again against *its* window. Where the resolved model had the larger window, the first fit had already dropped history the second would have kept, the conversation forgot turns it did not need to forget, and `droppedTurns` recorded that on the user row as if it had been necessary. This predates #894 and ADR-188: every session opened explicitly against a criteria-mode configuration has behaved this way since ADR-121. What #894 changed is the population, because a session opened without a configuration now binds to the installation default and takes this path too. The turn now takes **one** routing decision, in `ConversationService`, and carries it to both halves: the resolved model goes to the fit, and the whole `ModelResolution` travels with the dispatch, so the manager's terminal records its routing summary and evaluates nothing a second time. Two evaluations moments apart can disagree about which model a turn runs on — the hazard `ConfigurationCallPlanner::resolveModel()` names in its own docblock — and one decision per turn is the only shape that cannot. The recording order ADR-174 fixes is unchanged: request facts are still formed before the pipeline, and the routing summary is still recorded from inside the terminal; only the evaluation moved. The handed-over decision is scoped to the configuration it was taken for — `FallbackMiddleware` retries through `ProviderCallContext::withConfiguration()`, so an attempt may be serving a configuration the caller never named, and reusing the primary decision there would send the fallback to the primary model, its adapter and its window, which is the one thing a fallback exists to avoid. A fixed-mode configuration is unaffected — it named its model, and both fits already used it.
- **A capability the enum declares but no discoverer assigns now fails the build.** `ModelCapabilityRegistrationTest` held the enum against its TCA items and its label files; it did not hold it against the discovery side, and that is where the expensive drift was. `json_mode` and `audio` were both declared, offered in the Models module and requirable in a configuration's criteria while no discoverer assigned either, so `EligibilityEvaluator::matchesCapabilities()` matched no model at all for a criteria set naming one. (`audio` is assigned as of the entry above; `json_mode` is the one that stays unassigned.) That is not hypothetical: `nr_repurpose_text` asked for `json_mode`, and the use-case pack carrying it could not be installed on any installation until the criterion was dropped. The known cases are listed with their reason rather than hidden, and a second assertion fails when a discoverer starts assigning one, so the list cannot outlive it — `audio` left the list the same day it was written, which is the mechanism working (#913).
- **A preset preflight names the capability that fails, not the whole requested set.** `capabilities: chat, json_mode` was the message an operator got when the criteria matched nothing, and it points at `chat`, which every model on the installation declares. Only `json_mode` was actionable. The preflight now narrows one capability at a time and reports the ones no active model declares — `capabilities: json_mode (declared by no active model)`. When each capability matches something alone and only the combination fails, it says that instead, because that is a different problem with a different fix. The remedy the result carries is unchanged; what changes is that the sentence sends the reader to the record they have to edit (#913).
- **`json_mode` is documented as the one capability that stays unassigned, and why (#913).** It is not the same kind of thing as the ten around it: it is a request option, not something a model can be asked to do. `ChatOptions` carries `responseFormat` to the provider unconditionally and no call path consults the capability, so as a selection criterion it can only ever subtract models — which is the incident that opened the ticket. Populating it would mean asserting per model that the provider honours `response_format`, and a declared capability the provider does not honour fails at call time instead of at selection time, which is worse than leaving it empty. Whether the case is removed outright is left to the 1.0 API freeze (#895), because the enum case and `Model::supportsJsonMode()` both sit on the frozen surface.
- **The dead-capability guard reads what the discoverers write, not what their sources say (ADR-189).** The check scanned `Classes/Service/SetupWizard/Discovery` for the quoted capability token, which cannot tell an assignment from an array subscript: OpenRouter's `$pricing['completion']` counted as evidence that `completion` was seeded, so the guard stayed silent about a capability no discoverer writes — a third case, beside `json_mode` and the `audio` that has since been seeded. It now lives in `CapabilitySeedTest`, runs every discoverer against its offline corpus and the recorded responses, and collects what actually lands in `DiscoveredModel::$capabilities`, where a subscript cannot be mistaken for a seed. `ModelCapability` documents per case who writes it and who reads it — including that `completion` is a synonym of `chat` here, since `CompletionService::complete()` delegates to `LlmServiceManager::chat()` and every adapter posts to `chat/completions`. ADR-189 states the rule the three surfaces had been following unevenly: criteria may require only what some producer writes. `OperationCapabilityMap` said `embeddings` was written by no discoverer; Gemini and Ollama both write it, and that paragraph is the argument for what gets enforced, so it is corrected (#913).


## [0.34.0] - 2026-09-03

### Added

- **`nrllm:outcome:derive` — what became of the records an AI run wrote (ADR-185).** The observed half of ADR-176's outcome signal, blocked until ADR-182 persisted a write target. It takes writes whose observation window has closed (seven days by default), asks `sys_history` what happened to those records afterwards, and records one outcome each: untouched is `ACCEPTED_UNCHANGED`, a later modification is `EDITED`, a deletion or a vanished record is `DISCARDED`. `CallOutcome` gains an `UNKNOWN` case for the answer that matters most — a record whose history has been purged looks exactly like one nobody touched, and reporting that as accepted would be this signal's most plausible lie. It reads no approval state and holds no collaborator that could, because ADR-176 keeps approval and quality apart. Two limitations are stated rather than discovered: the outcome is per RUN, because the correlation id is the run's uuid, and `EDITED` means "a human modified the record", not "a human changed our text" — the write target names a record and not the fields it wrote (#772).

- **An approval now binds to the state its preview showed (ADR-184).** ADR-136 refused this fence on the premise that "a writing tool here sets absolute values", and named what would reopen it: a writer whose change is relative. `attach_file_to_content_element` shipped ten days later and appends — its preview reads `field image: 2 reference(s) → 3, appended last`, and both halves of that line are operands of the write rather than decoration on it. When a run resumes, the loop re-runs the preview of every approved call and compares it line-for-line with what the approver was shown. Equal, the call executes as before. Different, and nothing is written: the run suspends for approval again, carrying the CURRENT preview and a marker naming the call that moved, and the card says why. The mechanism needs no new fingerprint — `SuspendedRunState` has stored the preview lines since ADR-136, so the preview IS what the approval is bound to. Only what was displayed counts: a field the preview never showed can change freely. A preview that failed at suspend binds nothing (the approver was told they were deciding blind); one that cannot be recomputed at resume refuses, because unknown is not equality. `ToolPreviewInterface` gains the contract that makes this work — a preview must be a pure function of the subject's state and the call's arguments, or every approval of that tool stales forever. `SuspendedRunState` gains one optional constructor parameter and the readonly property behind it, which is additive on the frozen surface (#887, #888).

- **A write tool names the record it wrote** — `ToolResult` gains an optional `writeTarget`, a two-scalar `RecordReference` (table and uid), and all seven writers now set it on success. The uid a write touched used to exist only as whatever the model had put in the tool arguments — free-form JSON, not a fact the runtime had established — so `ACCEPTED_UNCHANGED`, `EDITED` and `DISCARDED` had nothing to join `sys_history` against and `CallOutcome::isImplemented()` returned false for exactly those three. The run trace persists the target as a step of its own kind, `tool_write`, carrying an identity and nothing the record holds; it survives every privacy level for that reason, and the run timeline shows it so an operator can go and look at what the run actually changed. A read-only tool that claims a write target, and a declared writer that names no record, both fail `ToolEffectCoverageTest`. ADR-182 discharges the part of ADR-122 that now has a reader; the idempotency scope and the preview contract stay deferred with their reasons intact (#889, #890, #891, #892).

- **`nrllm:demo:seed` — the demo record graph ships with the extension** — providers, models, configurations, tasks and a span of usage history, written through the ConnectionPool so it runs on whatever DBMS the instance uses. It replaces two MySQL dumps and a raw-PDO script under `.ddev/` that were hard-wired to host `db`, database `v14` and root/root, which is why nothing but ddev could use them — not the functional suite, which runs on SQLite, and not a documentation screenshot run. Idempotent by identifier, and every value in the usage history is derived from `(seed, day, model)`, so the same `--days` reproduces the same figures on every machine. Refuses to run in Production context without `--force`. `ddev seed-demo` delegates to it (#812 follow-up).
- **A pack may ship snippets its own extension reads, and give them metadata (ADR-186).** `PackSnippet` gains two optional fields, both defaulting to today's behaviour. `metadata` is stored as the record's `metadata` JSON object — the column that already carries a persona's `voice` and a layout's `imageSize`, which a pack could not deliver at all before, so it could ship a persona's text and not its voice. `composedByConfiguration: false` declares a snippet the declaring extension resolves by uid instead of leaving it to ADR-031 tag composition; `UseCasePack::getSnippetTags()` skips those, so no tag is linked and the plan screen reports no configuration they reach. The flag sits on the snippet rather than the pack because that is where the property is — a snippet either is or is not meant to be read by tag, and a pack is the bundle it arrives in. The first consumer opts out for all five of its tags: `nr_repurpose` resolves audience and tone per job exactly as it resolves persona, layout and style, and linking `persona` would append every active persona to the system prompt of every completion on that configuration, on top of the one the editor picked for the job.
- **`nrllm:usecasepack:install <identifier>` — a pack without a backend session.** The Use Case Packs module shows a plan and waits for a confirmation, which a container entrypoint, a `make update` step or a CI provisioning run cannot give. The command writes through the same installer, so it creates only what is missing, and re-running is a no-op that reports what was already there — which is what makes it safe in a deploy step that runs every time, and the answer to an instance rebuilt from a database seed that predates the pack. An unknown identifier fails and lists the declared ones. Like the module, it enables no tool group, enables no editor action and applies no governance profile (ADR-168).
- **`Build/Scripts/screenshots.sh` — documentation screenshots without ddev** — installs TYPO3 on SQLite, seeds it, serves it with PHP's built-in server and drives Playwright against it. Every piece already existed; nothing tied them together, and `E2E_BASE_URL` pointing at a ddev site was the only local answer. The new `screenshots.spec.ts` captures the module IFRAME rather than the window, so a screenshot shows the module and nothing else: the sixteen full-window PNGs all went stale the day the modules moved into the AI section, because each showed `Administration > LLM` in the sidebar. A module-only shot cannot go stale that way.

### Changed

- **Thirteen `if (!isset(…))` assignments became `??=`.** `rector/rector` 2.6.5 widened `IfToNullCoalescingAssignRector`, and because this repository does not commit `composer.lock`, CI resolved the new release and the Rector gate went red on `main` without a line of ours moving — the same shape as #898 one release earlier, and it blocks every open pull request until it is fixed. Unlike that case the proposal is correct: `??=` assigns exactly when `isset()` is false, so the rewrite is behaviour-preserving, and applying it is cheaper than carrying an exemption.

- **The eight backend screenshots now show real, reproducible figures** — aggregated from the seeded rows and priced from each model's own `cost_input`/`cost_output`, with no module menu in frame.
- **BREAKING: the backend modules moved into a shared `AI` section** — nr_llm no longer registers a `nrllm` container under Administration. A top-level section `netresearch_ai` now holds five entries: the editor task module, the overview, and three subject containers (`nrllm_setup`, `nrllm_authoring`, `nrllm_operation`) holding the fourteen former flat entries. A section carries no access check of its own, which is the point: the module menu hides a top-level module whose access check fails together with all its children, so an admin-only container could never hold an editor surface — `nrllm_aitasks` had to sit under `web` for that reason, and every further editor surface would have landed there too. Submodule identifiers and paths are unchanged; `nrllm_overview` carries `'aliases' => ['nrllm']`, so backend shortcuts keep resolving and a foreign module anchored `['after' => 'nrllm']` keeps its position (the core rewrites `position` through aliases, not only `parent`). What does NOT survive is the container's own URL `/module/nrllm`, which had no successor by design. ADR-183 amends ADR-119; closes #812.

### Fixed

- **`AgentEventKind` knows the two kinds it is written with.** `dropped` has been persisted to `tx_nrllm_agentrun_event.kind` since ADR-179 and `tool_write` since ADR-182, and neither had a case. Nothing broke, which is why nobody noticed — the repository inserts the raw string with no validation — but `AgentRunEvent::kindEnum()` answered null for both, and anything filtering an event stream by typed kind silently lost exactly those rows. Two functional suites do that today, and the observed-outcome reader (#772) is going to join against one of the two. The enum now carries both, and a test holds it against `RunStep`'s own `KIND_*` constants by reflection, in both directions — so the next kind added fails there instead of three records later (#900).

- **`ProviderConnectionTest` no longer measures the runner.** Three of its cases asserted a wall-clock bound around a call to a non-routable address. They passed when run alone and failed under the four-way sharded functional run that gates every pull request — where the failure would have read as a provider regression on an unrelated change. A timing assertion on a shared runner measures the runner. What the bound was protecting is now asserted where no socket and no clock are involved: a unit test drives the registry with an adapter double whose connection always fails, and pins that the failure becomes a RESULT the backend can render rather than an exception the caller must catch. A second case on the same path pins something that had no test at all — a connection failure quotes the URL it failed on, and for a provider whose key travels in the query string that URL carries the key into a message the backend renders (#868).

- **The two OpenRouter capability filters declare their return type.** `rector/rector` 2.6.3 proposes `: false` for both — wrong about the expression, and fatal if applied: a callback declared `: false` makes `array_filter()` discard every model. The repository does not commit `composer.lock`, so CI resolves afresh and picked the new release up without anything here moving; the scheduled `main` run skips the Rector job, so it surfaced only inside a pull request and read as that pull request's fault. `: bool` is what the array shape already documents (`capabilities: array<string, bool>`), it matches the sibling filter three lines above, and it leaves the rule nothing to infer (#898).

- **The tool loop no longer rebuilds a tool's result from two of its properties.** `ToolLoopService` answered with `ToolResult::text($boundedContent, ...$boundedArtifacts)`, which dropped anything else the result carried — and every test asserting on the tool's own `execute()` return value would still have passed. It is the third time this shape has cost a value here (#844, #845, #846), so bounding is now a transformation that carries every other member forward, and a property added to `ToolResult` without a decision fails a test instead of vanishing (#890).

- **The `tx_nrllm_skill.identifier` index is actually created now** — its definition carried a column prefix length, `KEY identifier (identifier(191))`, which the TYPO3 Database Schema Analyzer rejects, so installs silently ran without the index. The prefix length was a legacy workaround for the 767-byte InnoDB limit; on the MariaDB 10.4+/MySQL 8.0+ floor TYPO3 v13 already requires, a full-column utf8mb4 index on `varchar(512)` (2048 bytes) fits within the 3072-byte DYNAMIC-row limit, so the definition now matches the sibling tables: `KEY identifier (identifier)`.

## [0.33.0] - 2026-08-21

### Added

- **`attach_file_to_content_element` references an existing file from a content element** — the seventh purpose-built writer and the first that creates a `sys_file_reference`. It appends one existing `sys_file` to a content element's `image`, `assets` or `media` field through the DataHandler as the acting backend user, in the live workspace and the default language. It never uploads, moves or renames anything: the file must already lie in a permitted storage inside the acting user's file mounts, and the element must sit on a page that user may edit — either failure is refused in the same words as an element that does not exist. The file's extension must be one the chosen field accepts, and the field is only inferred when the element's type offers exactly one candidate. Ships disabled, in the `editing` group, and pauses for approval on every call like every other writer (#834).

- **`nrllm:mcp:import` imports an MCP catalogue from the CLI**, so a seeded server gets its tools on deploy instead of waiting for somebody to press **Import catalogue** in the module. Takes a server identifier, or `--all` for every enabled server; prints imported, skipped and orphaned counts per server plus the reason for each skipped tool, and exits non-zero when a server refused. It is the module's button rather than a second path — the same refusals, the same guard rails and the same reconciliation, so a second run against an unchanged catalogue writes nothing. With `--all` a refusing server does not stop the others, and an installation with no enabled server is not a failure (#836).

### Fixed

- **A merge conflict marker shipped in the ADR index.** `Documentation/Adr/Index.rst` ended on `||||||| c6503022` — a hand-resolved merge kept both sides and left the diff3 base marker behind as the file's last line, so the toctree carried a stray entry through v0.32.0. Nothing failed: the other guards read structure (status fields, citations, a rendered page) and a stray line at the end of a toctree is none of those to any of them. `NoConflictMarkersTest` now reads the bytes, and both marker shapes were watched failing before it was trusted.
- **A resumed or queued agent run keeps the caller that started it.** The identity survived only while the `AgentRunRequest` was in memory: `AgentRunRequestCodec` persisted the options through `toArray()`, which omits the caller source by design, and the resume paths rebuilt them the same way. Every provider round-trip after an approval or an input submission was therefore unattributed, and a queued run was unattributed for its whole length even though the enqueuing request named its caller. That is worse than a missing row — the same logical run appeared partly under its extension and partly under *Unattributed*, so neither figure was the run's cost. For an agent whose writing tools all suspend for approval (ADR-134) it was most of the interesting traffic (#847).

  The pair now travels beside the serialised options rather than inside them, in the channel the codec already uses for `plannedCost` and the idempotency key, and the resume paths re-inject it exactly as they re-inject the acting user's uid (ADR-084). `toArray()` stays provider-clean: widening it would have sent the calling extension's key upstream and taken the reason those other fields are excluded down with it.
- **The specialized services attribute their spend.** Image generation, speech synthesis, transcription and DeepL translation inherit `withCallerSource()` from `AbstractOptions`, so a consumer could annotate them and the call compiled — and the value was then dropped, which is the worst shape a declaration can have. Two places lost it: `fromArray()` rebuilt the options object from its own keys only, and the services build their own `ProviderCallContext` instead of going through `LlmServiceManager`, where the identity is normally translated into call metadata. Both are closed, so `TelemetryMiddleware` persists `source_extension` / `source_operation` and `UsageMiddleware` aggregates the cost row on the same key (ADR-177/ADR-178). Image generation is among the most expensive operations an installation can trigger and was the line item that would have stayed in *Unattributed* while every text call moved out of it (#844).

  `toArray()` deliberately still omits the identity: it builds the provider payload, and the caller's extension key is attribution metadata that must never be sent upstream — the same reason `configuration` and the budget fields are absent there. A test asserts that absence so a later symmetry-minded change cannot turn it into a data leak.

  Not covered: `DallEImageService::variation()` and `::edit()` take no options object and stay unattributed, and DeepL's language-detection and metadata calls are internal sub-steps rather than consumer-attributable spend.
- **`vision()` and `embed()` look up the provider by adapter type, not by the configuration row's identifier.** 0.32.0 gave both methods the default-configuration fallback `chat()` already had, and then handed `KeyedProviderRegistry` the wrong kind of key: the registry is keyed by `ProviderInterface::getIdentifier()` — the adapter's own name, `openai` — while `Domain\Model\Provider::getIdentifier()` is the `tx_nrllm_provider` row's identifier, `openai-dcbd8f` on any installation set up through the wizard. Two namespaces behind one method name. The result was that 0.32.0 replaced *"No provider specified and no default provider configured"* with *"Provider … not found"* — a different message for the same dead end, on exactly the installations the fallback was written for (#873).

  The regression tests that were supposed to cover this could not: their fixture returned the same string for the row identifier and the adapter key, so nothing distinguished them. The fixture now uses different values, and with it the existing tests reproduce the production failure.

## [0.32.0] - 2026-08-21

### Added

- A forced source a queued run asked for and did not get is now recorded on the
  run (ADR-179).

  Switching a snippet or skill off between enqueue and start drops it — that is
  ADR-175's rule and stays — but until now nothing said so, and the only way to
  notice was to compare the queued request against the transcript.

  The run now carries a `dropped` step naming each source and why: `deactivated`
  for a record that is switched off, `gone` for one that no longer resolves.
  Those stay apart on purpose — a deactivated record can be switched back on, a
  removed one cannot, so a single "dropped" would send the reader looking.

  A run that dropped nothing records no step, so the step's presence is the
  signal. The resume path is untouched: ADR-166 and ADR-175 keep a deactivated
  source resolving there, so nothing is dropped and a report would imply
  otherwise.

  `RunAugmentation` gains a `droppedSources` parameter, appended with a default;
  `RunTrace` gains `recordDroppedSources()`. Both are additive.

### Fixed

- **`vision()` and `embed()` use the default configuration when no provider is pinned**, as `chat()` has since ADR-034. Handing them no provider used to throw "No provider specified and no default provider configured" on an installation that has a perfectly good default — which is what the feature services invite, since model selection is nr-llm's job. The resolved configuration drives the call (its model reaches the provider) and shows up in telemetry as itself rather than as an ad-hoc entry; a provider or model the caller named wins, and with no default configuration the call still refuses rather than picking one (#851).

### Changed

- **An MCP tool whose schema uses a union now imports.** `anyOf`, `oneOf`, `allOf` and `not` are carried to the provider verbatim instead of causing the whole tool to be skipped. The rule they were caught by protects against *dropping* a constraint — which would let a model produce arguments the server rejects — and carrying one unchanged does not do that. References (`$ref`, `$defs`) and the draft-2019/2020 applicators (`if`/`then`/`else`, `dependentRequired`, `unevaluatedProperties`, …) stay refused: the first would arrive dangling because the definition block is not carried, the second have no dependable provider support. Concretely, DeepWiki's `ask_question` imports now (#848).
- **An MCP tool that is skipped on import now says why.** The report used to state that a tool had "no usable parameter schema", which is true and unactionable: an operator could not tell a malformed schema from an oversized one from a well-formed one this import deliberately does not carry. It now names the reason — for the common case, the keyword (`anyOf`, `$ref`, …) whose removal would widen what the tool accepts. The rejections themselves are unchanged.

## [0.31.1] - 2026-08-20

### Changed
- **The MCP client talks to the public Streamable-HTTP servers** (ADR-181).
  It now offers both media types the transport requires
  (`Accept: application/json, text/event-stream`) — the reference servers
  answered the JSON-only header with 406 — and reads an answer a server
  frames as `text/event-stream` exactly like a plain JSON one: the single
  JSON-RPC response is unwrapped, server notifications on the same stream
  are passed over, a stream with no response is a malformed answer. Nothing
  else changes: no stream is held open or resumed, no server-initiated
  request is answered, stdio stays out of scope. Measured against
  `mcp.deepwiki.com`, `mcp.context7.com` and `learn.microsoft.com/api/mcp`
  before the change: 406 each.

## [0.31.0] - 2026-08-20

### Added
- **`create_page_draft` — the sixth writing tool, and the first that creates
  a page** (ADR-180). It creates ONE standard page under a parent page,
  always hidden, always in the default language, with title, navigation
  title and position as the whole field set; the URL segment comes from the
  DataHandler. Like every writer it ships disabled in the `editing` group,
  pauses for a human approval with a preview of the page it would create,
  writes through the DataHandler under the acting user's *new page*
  permission, and reads the row back — a page that came out visible (an
  installation with `TCAdefaults.pages.hidden = 0`) is deleted again rather
  than reported as a success. It creates the page and nothing on it: "a page
  with an introduction" is this tool followed by `create_content_element_draft`,
  two approvals each showing one record — ADR-146's one-record rule holds,
  and ADR-180 says why.

- **Analytics answers "which extension spent what"** (ADR-178). The usage
  table carries the caller's extension key next to the money, so the
  Analytics module gains a *By extension* chart and a per-extension table
  with cost, requests and tokens. Calls that name no caller — wizard
  tasks, scheduler runs, anything unannotated — are listed as
  *Unattributed*. `UsageTrackerServiceInterface::trackUsage()` grows one
  optional trailing `$sourceExtension` parameter (additive); rows written
  before this change stay unattributed.

- **Agent-harness verification.** `docs/ARCHITECTURE.md` (component map + phpat dependency-rule summary), `docs/exec-plans/` scaffold, `Build/Scripts/verify-harness.sh`, and a `harness-verify.yml` workflow — a thin caller of the shared `script-check` reusable — that fails CI on an AGENTS.md line-budget or dead-reference regression.

- A caller can choose the correlation id its call is traced under, through
  `ChatOptions::withCorrelationId()` and its siblings on `AbstractOptions`
  (ADR-176).

  Every send already got an id — the provider pipeline mints a UUID when none
  is passed — but it was minted inside and never handed back, so a caller could
  not say afterwards which telemetry row was its own call. Supplying it is the
  answer: the caller knows the id because it chose it.

  Inside an agent run the run's id still wins, so one run stays one trace. Like
  the idempotency key, the value never reaches a provider.

  This is what makes a per-call outcome recordable. It is an option rather than
  a return value because `CompletionResponse` is frozen, so growing it would
  have been a breaking change.

- The AI tasks module asks whether a result was useful, and stores the answer
  against the call that produced it (ADR-176).

  The rating lands on `tx_nrllm_call_outcome`, keyed on the same
  `correlation_id` the cost and pre-routing facts already sit on, so quality and
  cost join without a second identity. It carries no backend user and no
  per-editor readout exists: who ran the call is on the run record where budgets
  need it, and erasure rides on the installation's `be_users` lifecycle.

  An approval is never treated as a rating. It can be withheld for governance
  reasons that say nothing about the model, so folding it in would measure the
  gate instead of the answer.

### Changed
- **The api-surface snapshot freezes enum backing values** (`#815`). Backed
  cases render as `case Read = "read"` instead of the bare name, because for
  `@api` enums the values are the frozen vocabulary (persisted rows, wire
  formats, CSV round-trips) and a value change under a stable case name
  passed the snapshot byte-identical. A fixture enum plus two renderer tests
  prove the rendering and that a value change classifies as breaking. The
  committed snapshot is regenerated — 108 case lines gain their value, no
  other line moves, and no API changed; the rendering rule did. Ported back
  from nr-vault, which caught the gap in review
  (netresearch/t3x-nr-vault#319).

- **AGENTS.md files synchronized with the repository state.** Root slimmed from 356 to 119 lines by moving content into the scoped files it belongs to; stale inventories refreshed (TCA files, database tables, backend templates, JS modules, `Services.Dashboard.php`); phantom `TCA/Overrides/` and dead `MEMORY.md` references removed; generic workflow boilerplate in `.github/workflows/AGENTS.md` replaced with this repository's actual conventions (no local jobs, release flow, dependency automation).

## [0.30.0] - 2026-08-18

### Added
- **Telemetry rows can name their caller** (`#816`, ADR-177). A downstream consumer tags its calls with `->withCallerSource('my_extension', 'operation')` on any options object; the identity is persisted on the telemetry row as `source_extension` / `source_operation` and never sent to the provider. Unannotated calls keep writing `''`, so existing rows and consumers are untouched. Driving consumer: the nr-llm-compat bridge layer.
- **A self-approved run says so** (`#785`). An approval granted by the backend user who started the run is now labelled as such — on the run timeline, and in the *Recent runs* table of the Agent Runs inbox, which gains an *Approval* column. An approval granted by anybody else is labelled too, so the two are told apart at a glance instead of by comparing two uid numbers.

  Derived at read time from values that were already stored, so it is right for runs recorded before this change. The readout compares the two uids in one place, `Domain\Enum\ApprovalAttribution`, and both surfaces render its answer; ADR-172's four-eyes gate keeps its own, stricter comparison in `AiActorContext::isInitiatorOf()`.

  Granted approvals only: a denial carries no label, because ADR-172 lets an initiator deny their own run on purpose. Nothing reads *self* unless both uids are present and equal, and the two ways one can be missing are two labels rather than one: a run started by a service account and released by a backend user reads *Approved, but the record does not say who started the run*, while an approval whose decider was not recorded reads *Approved, but the record does not say by whom*. An empty cell is not the opposite of any of that — it means the run passed no fence, was denied, or its approvals could not be loaded or decoded.

  This is a readout and refuses nothing. Whether self-approval is allowed remains the `require_second_approver` switch (ADR-172). See ADR-173.


- **Per-call cost and real token counts on the telemetry row** (`#770`). Every
  provider call now records what it actually consumed — input tokens, output
  tokens, the model the provider named on the response, the cost derived from
  its pricing, and how many HTTP attempts had to be repeated — under the
  correlation id the call already carries.

  `tx_nrllm_service_usage` holds the same figures as a daily aggregate with no
  per-call key, so nothing there can be joined to a call, a request shape or a
  complexity bucket. That made ADR-156's third activation criterion, "real cost
  drops", not computable rather than merely awkward.

  `NULL`, never `0`, where nothing was measured. A model priced at zero —
  Ollama, Groq, anything local — used to record a cost of `0`, which is also
  what an unpriced model records; it now records real tokens and no cost. Token
  counts are `NULL` where the provider reported no usage block, and a recorded
  `0` is a measured zero. Streamed runs record no token counts at all: they
  carry an estimate, and an estimate does not belong in a column named
  `actual`. See ADR-174.

  Additive on the `@api` surface: `ProviderCallUsage`,
  `TelemetrySignals::recordCallUsage()`, and an optional trailing
  `ProviderRetryCounter` argument on `ProviderAdapterRegistry`'s constructor.

- **Request facts, measured before the model is chosen** (`#771`). Message
  count, turn count, tool count, payload bytes, a provider-independent token
  estimate and the request shape are now recorded for every
  configuration-driven send, formed before the pipeline runs — which is before
  any model resolution.

  The counts describe the transcript the caller sent. The configuration's system
  prompt is prepended later, from options built out of the resolved model, so it
  is in none of them — the same line the complexity record draws, which is what
  keeps the two comparable.

  The existing complexity record is measured *after* the model is chosen and
  partly *from* it: its size term is estimated tokens against the budget of the
  model already selected. It stays as it is and answers a different question;
  the new set is model-independent by construction and deliberately excludes
  context utilisation, the chosen model, its window and its price.

  Nothing routes on either set. ADR-156 keeps its observer-only status and its
  three activation criteria unchanged. See ADR-174.

  Additive on the `@api` surface: `RequestFacts` and
  `TelemetrySignals::recordRequestFacts()`.

- **Four-eyes approval, per configuration** (`#786`). A new configuration field,
  *Require a second approver*, refuses an approval from the backend user who
  started the run. Default off, so every existing record keeps the
  single-operator behaviour it has today.

  An approval only: the initiator can still deny their own run, because a denial
  never runs the pending call. No exemption for administrators — being allowed
  to act on every run does not make an admin a second pair of eyes on their own
  request. Service accounts are unaffected: a run they start records no backend
  user and matches nobody.

  The refusal reaches the operator as a flash message, the same way every other
  approval refusal in the module does; the run stays at the fence so a colleague
  can decide it. See ADR-172.

  Additive on the `@api` surface: `LlmConfiguration::getRequireSecondApprover()`,
  `::requiresSecondApprover()`, `::setRequireSecondApprover()` and
  `AiActorContext::isInitiatorOf()`.

- **A use-case pack can declare the editor actions it is built for** (`#769`).
  `UseCasePack::$recommendedEditorActions` names the editorial writes a pack was
  designed for. The install plan reports, per declared action, whether this
  installation has it, whether it is enabled, which record types it addresses,
  and links to the Tools module and the Editor Action Center.

  It is a declaration, not an execution contract: installing enables no action
  and runs none, and no field connects a pack task to a tool. A pack task still
  executes as a plain completion. See ADR-168 for why an apply path is
  deliberately absent, and `Documentation/Administration/UseCasePacks.rst`.

  The same screen now prints `recommendedToolGroups` with their live state
  instead of raw, so a group no registered tool carries is marked *Not available
  here* rather than looking like a real one. The constructor refuses blank and
  duplicate entries in the NEW list only — `recommendedToolGroups` reaches the
  frozen `@api` provider interface and keeps its contract, because every pack is
  built inside `UseCasePackRegistry`'s constructor and a new throw there would
  take down the backend of anyone shipping a pack with a repeated group. Unknown
  identifiers are surfaced on the plan rather than refused, for the same reason:
  both sets stay open for third-party packs.

  The one shipped pack, Editorial Starter, declares no editor action — its tasks
  are text transforms, and an editor action runs on the default configuration
  rather than on the pack's.

- **A refused unapproved write is now countable** (`#757`). The refusal added
  in 0.29.1 was visible only as an errored step in one run's timeline, so
  "did this ever fire" had no answer. It writes a `write_unapproved`
  governance event, which the Governance blocks widget and the run timeline
  pick up without further change.

  Its own decision case rather than a `tool_denied` with a reason: that value
  means "the gate did not offer this tool", and here the gate did — that is how
  the call reached the branch. The approval *trail* stays off this table and on
  the run, where its longer retention window is (`#754`).

### Changed

- **ADR-130's constraint 3 is amended by ADR-131** (`#787`). The record called
  `agent_approve` doubly unreachable for non-admins because it named two
  approval surfaces and both were admin-gated. Both still are: `nrllm_runs` is
  `access => 'admin'` and the Playground's resume path still calls
  `denyNonAdmin()`. The enumeration was what went out of date — the editor
  module `nrllm_aitasks` is `access => 'user'` and registers `approve` and
  `submitInput`, so a non-admin whose group has that module ticked and who holds
  the grant decides other users' runs today (both switches are required). The
  amendment states the three bounds that apply on top of module access — the
  module tick is required but bounds nothing on its own — in the order
  `ResumeCoordinator::approve()` evaluates them: `mayActOnRun()`, the opt-in
  four-eyes refusal (ADR-172), and the approver tool gate (ADR-133) that
  withholds a write the approver could not run themselves. That list is the
  approve path; `submitInput` is recorded next to it with the same first and
  last gate and no four-eyes check (ADR-150). The stale citations ADR-169 and
  ADR-171 carried into the same records are corrected with it. A new
  `ApprovalSurfaceInventoryTest` pins which modules register `approve` /
  `submitInput` under which `access`, which classes under `Classes/Controller`
  reach the approval runtime, and that ADR-130 names each module it finds — so a
  new approval module cannot be registered without editing the record. The ADR
  states what the three lists do not cover. No behaviour changes.

- **One MCP operation now has one timeout, not one per HTTP request** (`#773`,
  ADR-170). A tool call against an MCP server is three requests — the protocol
  handshake, its confirmation, then `tools/call` — and each carried a full
  15-second timeout of its own, so a server answering just inside its limit
  three times over stalled the call for about 45 seconds. A catalogue import
  was worse: up to 50 pages, 15 seconds each.

  An operation now opens one budget and every request spends from it, which
  bounds the operation at that budget plus under a second — no leg is ever
  granted less than one whole second, so the last one can overrun by a
  fraction. The default is 20 seconds, configurable as `mcpOperationTimeout`:
  the old per-request 15 with 5 on top for the handshake in front of the work.
  That is a composition, not a guarantee for the work request — it is granted
  what the handshake left. A healthy server answers `initialize` out of memory
  and the readiness notification with a 202, so the work request gets close to
  the full 20, more than the 15 it had; a handshake that costs more than 5
  seconds leaves it less than 15. When the budget runs out, the operation stops
  with a message naming the budget and the server and saying the server was not
  asked — distinct from every message about a server that answered badly.

  This is stricter for a slow server than before, in two ways. A catalogue that
  walks several pages can now be refused where it previously succeeded slowly.
  And a server that is slow to handshake *and* slow to work can be cut off on
  the leg where it is legitimately slow, which a fresh 15-second per-request
  timeout would have let through. Both refusals name the number, and raising
  `mcpOperationTimeout` is the answer. Nothing here cancels a request already in
  flight — the stall is reduced, not removed (`#774`). `McpClient` takes a third
  constructor argument and `McpHttpTransport::call()` / `::notify()` a fourth;
  neither class is on the `@api` surface.

- **A run's forced snippets and skills now bind against the ADR-144 trust
  ceiling** (`#731`, ADR-164). The Tool Playground injects a per-run forced set
  that reaches the wire like a configuration's own snippet; the ceiling asked
  `classify()`, which answers for the configuration alone, so it never saw
  them. The gate now folds the same source list the context readout shows.

  The playground is admin-only, so this was never a privilege escalation — it
  was an administrator able to send, on one run, context the configuration's
  trust zone would refuse. An installation that has classified nothing is
  unaffected; one that has may see a playground run refused, naming the forced
  snippet. Observe mode shows the decision without throwing.

  Not covered: a resumed run, whose suspended state does not persist the forced
  set (`#761`). New value object `InjectedContext`; `chatWithConfiguration()`
  and `chatWithToolsForConfiguration()` take it as a trailing optional
  parameter, additive on both.

- **A resumed run re-gates its forced sources** (`#761`, ADR-165). ADR-164 made
  a run's forced snippets and skills bind against the ADR-144 trust ceiling but
  could not reach a resume: `SuspendedRunState` carried no forced set, so a run
  that came back from an approval or an input pause was judged on its
  configuration alone.

  The state now carries `forcedSnippetUids` / `forcedSkillUids`, and the loop
  re-loads them on resume — so the ceiling is re-applied against the *live*
  trust zone, which is what can have changed while the run was suspended (the
  configuration re-pointed at a less trusted provider, or enforcement switched
  from observe to enforce).

  A row suspended before this change has neither key and resumes exactly as it
  did. A uid that no longer resolves — the snippet was deleted meanwhile —
  contributes nothing rather than stranding the run.
- A forced skill now resolves enabled-only where it is being composed, and by
  existence only where it is being re-gated — the rule ADR-166 already gave
  snippets, applied to skills (ADR-175).

  A run queued with a forced skill that an operator disabled before the run
  started used to keep that skill, while a forced snippet deactivated in the
  identical situation was dropped. The two source kinds now answer the same
  question the same way on the playground's synchronous send and on a queued
  run's dequeue: a source switched off does not enter a prompt being assembled
  now.

  A resume is unchanged and deliberately so — its text is already in the
  transcript, so dropping the source there would lower the ceiling of content
  still going out.

  `SkillRepository` gains `findByUids()` and `findExistingByUids()`. It is
  `@internal`, so no frozen surface moves.


### Fixed

- **The Governance blocks widget names every decision it can show** (`#763`).
  `context_blocked` (ADR-144, the input-context ceiling) had neither a colour
  nor a label, so its bar rendered grey and was captioned with the raw
  `LLL:EXT:nr_llm/…` path — what an operator saw the first time that gate
  fired. It now has both.

  Two guards so the next case cannot slip through the same way: one asserts
  every `GovernanceDecision` gets its own colour rather than the grey fallback,
  the other that each has an English and a German label. The widget
  description no longer enumerates the kinds — that prose had drifted twice.

- **Deactivating a forced snippet no longer lowers a suspended run's trust
  ceiling** (#766, ADR-166). The ADR-165 resume re-gate rebuilt a run's forced set
  through the active-only snippet lookup, so a snippet switched off while the
  run waited for its approver vanished from the ADR-164 ceiling — while its text
  stayed in the persisted transcript and went out on the very next send. The
  re-gate now uses a new `PromptSnippetRepository::findExistingByUids()`, which
  resolves an inactive or hidden record but still not a deleted one: "inactive"
  bars a snippet from new composition, it does not un-classify text already
  injected. ADR-165's three decisions are unchanged — the live record still
  wins over a frozen classification in both directions, a deleted source still
  contributes nothing, and a legacy suspended row with no uids still resumes.
  The skill half never had the filter and needed no change.

- **The run simulator no longer answers `Allowed` for a configuration the actor
  cannot use** (#767, ADR-167). The Governance tab asked four gates; configuration
  access (ADR-070) was not one of them, while the configuration picker filters
  nothing. A group-restricted configuration paired with a non-member therefore
  read `Allowed` on the page and was refused at runtime — a false positive on
  the one surface whose purpose is that an operator does not have to guess.

  It is now the fifth axis, asked through `ConfigurationResolver::actorMayUse()`
  — the same rule the runtime enforces, promoted to a public non-throwing
  predicate with `getActiveByIdentifierForActor()` as its other caller. The
  actor is built from the RESOLVED backend user, so an administrator and a group
  member still read `Allowed`; an unresolvable uid fails closed like every other
  axis. The scope column now carries two actor-scoped rows.

  Budget stays outside the simulation, deliberately: `BudgetCheckResult` reports
  usage and limit only when it refuses, so a row could not tell "near the limit"
  from "nothing measured".

- The governance link on a use-case pack page now carries the pack's
  recommended profile.

  The page names the recommendation and then invites the operator to compare it
  against what is in force. The link went to the readout with nothing selected,
  so the profile had to be found again by hand, one screen after reading its
  name. The readout has always honoured a `profile` query parameter; only the
  link never sent one.
- The same forced skill set is no longer ordered two different ways.

  Three places rebuilt it from persisted uids; two kept the order the run was
  started with and the resume path returned `name ASC`. On an equal data class
  the later source in the fold wins, so one run named one skill in a refusal
  before it suspended and a different one after it resumed — same ceiling, same
  outcome, different name in the message and in the governance row. All three
  now use the caller's order (ADR-175).




## [0.29.1] - 2026-08-13

### Fixed

- **An input-resume could execute a write nobody approved** (`#752`). The
  approval scan suspends only for a tool the gate actually OFFERS — correct
  while the turn is synchronous, because `invoke()` refuses an unoffered call
  a moment later for the same reason. The input suspend broke that pairing:
  the offered set is recomputed from the live configuration at resume, so a
  write tool enabled while the run waited for the human became offered and ran
  without ever passing an approval. `resumeWithInput()` now refuses an
  approval-bound pending call outright; the model re-requests in a fresh turn,
  which suspends for a real approval.

  Reaching it needed the model to name a tool it was not offered — the
  prose-steering case the approval scan is written for — and an operator
  toggling that tool on mid-run. Unreachable on the approval-resume path,
  which carries an approval by construction.

## [0.29.0] - 2026-08-12

### Added

- **One contract every provider adapter answers to** (ADR-160).
  `AbstractAdapterContractTestCase` fixes the identifier, the capability
  declaration, error normalisation per exception type, refusing to send without
  a credential, timeout behaviour, usage reporting and — where declared — the
  tool-call and structured-output request shapes, for all seven adapters. A
  capability an adapter does not have is skipped **by name**, so a reader of the
  run can tell "cannot" from "not tested". Three deviation hooks
  (`expectedServerErrorException()`, `retriesTransportFailures()`,
  `requiresApiKey()`) carry the differences that are real — the first two
  because `OpenRouterProvider` sends through its own request path, the third
  because a local Ollama authenticates nothing; overriding one is where that
  deviation is now written down. The suite lives in the `unit` testsuite
  deliberately — no CI job runs the `integration` one.

- **Capability provenance on `tx_nrllm_model`** (ADR-160). Three columns —
  `capabilities_discovered`, `capabilities_confirmed_at`, `capabilities_source`
  — record what the last provider discovery reported, when, and whether the
  capability tokens came from the provider's own response or from the bundled
  static catalog. Per-capability attribution is
  derived by comparing the declared set against the discovered one, so a
  capability only an operator ticked is attributed to the operator and a record
  written before provenance reads back as unconfirmed. The model backend module
  renders it: a warning badge and a tooltip naming the source for anything the
  provider never confirmed, a "last confirmed" line per row, and a "Confirm
  capabilities" row action that runs discovery and records the answer.
  `CapabilitySource::Catalog` is kept distinct from `Discovery` — a substituted
  catalog is an assumption, not a confirmation — and it follows the capability
  tokens rather than the model list, so OpenAI, Anthropic and Groq confirm as
  `Catalog` even against a reachable API: their model endpoints list ids and no
  capabilities, so the tokens are the bundled catalog on a live run too.
  Routing does not read provenance: gating eligibility on it would silently
  drop hand-declared models.

- A side-effecting tool that cannot be fenced is refused before it runs
  (`WriteWithoutDurableExecutionException`, ADR-141). The fencing hook is
  installed unconditionally now; a segment holding no persisted run or no lease
  used to get no hook at all, and its write proceeded silently. This is what
  makes the guarantee hold for entry points that do not exist yet: a new caller
  that forgets to claim its run cannot execute a write. Read-only tools are
  unaffected — repeating a read is always safe.

- `WritePathAcceptanceTest` asserts the fence on the segment that executes the
  write: stamped with the declared effect before the tool, cleared after, both
  under the lease the resume claimed. Its docblock carried a detailed account of
  why the fence could never arm; that account is now the history of what
  ADR-141 closed.

- `AgentRuntimeWiringTest` asks the container whether the write fence's effect
  resolver is actually injected. Without it every tool reads as READ_ONLY, so no
  write is fenced and none is refused — the axis fails open silently while every
  hand-wired test still passes.

- **An operator can declare that a snippet or a skill must not leave a trust
  zone** (ADR-144, closes #689). Tool OUTPUT has been data-classified since
  ADR-094; what a run puts IN was not, so a configuration in the least-trusted
  zone could receive any snippet and any skill. Both entities gain a
  `data_class` column on the same `ToolDataClass` scale, and a gate refuses a
  configuration-driven send whose injected context is classified above the trust
  zone it can reach — fallbacks included, because a configuration that can fail
  over to an external provider really can send there.
  - **Undeclared is not a class.** An empty value means no statement was made,
    and a source that made no statement places no constraint. An installation
    that has classified nothing behaves exactly as before, which is what makes
    the axis safe to ship enforcing: the migration risk was never in the switch,
    it is in guessing a value for data that already flows.
  - The gate reads the existing `tools.dataClassEnforcement` switch rather than
    adding a sibling — it is the same question (does a declared class bind
    against a provider's trust zone), asked in the other direction. Observe mode
    records the refusal and lets the call through, as it does for tools.
  - The refusal names the source and the zone, never the text. The governance
    audit gains a `context_blocked` decision, kept separate from `tool_denied`
    so "which direction leaks" stays answerable.
  - The system prompt and task input are deliberately not classified: neither
    has a per-record home for a declaration.

- **The Governance tab can compare against a named profile, and answer "would
  this be allowed"** (ADR-145). ADR-140 gave operators a read-only view of the
  effective governance and argued the apply path down. The two questions that
  follow — is this right, and would this specific call pass — are answerable
  without one.
  - Four profiles ship as pure definitions: `local-only`, `controlled-cloud`,
    `enterprise-strict`, `development`. A profile enforces nothing, resolves
    nothing and is never consulted at runtime. Selecting one compares its
    expected values against the rows already on the page and lists the
    differences, each with **where the value is set** — a deviation that only
    said "wrong" would be half an answer when there is deliberately no apply
    path.
  - A key a profile does not name is not compared. Silence is a position: a
    profile with an opinion on every key would force operators to disagree with
    it about things it never described.
  - The comparison takes the readout's rows as an argument rather than fetching
    them, so it compares exactly what the operator is looking at and cannot read
    the resolvers a second time and disagree with the table above it.
  - The simulator runs `ToolCallPolicy::decide()` — the call the runtime makes,
    not a copy of its rules — for a chosen configuration and tool, and renders
    the decision with the data class, the reachable trust zone and its ceiling.
    It answers for the operator running it, using their own permissions.
  - The profile values are judgement, not derivation. Nothing measured that 30
    days is right for a controlled cloud, and a deviation is a question worth
    asking rather than a defect.

- **Three more editorial writing tools** (ADR-146, closes #702). Two shipped;
  the write fence now arms on every executing segment (ADR-141), so a third,
  fourth and fifth inherit a fenced path rather than each re-establishing one.
  All three ship disabled, sit in the `editing` group, pause for a human
  decision, preview at suspend, write through the `DataHandler` as the acting
  user and verify their write by reading it back.
  - `move_content_element` moves one element to a page and a column. It creates
    nothing and destroys nothing — the record keeps its uid, content, language,
    history and references — which is why it is the only one of the three that
    is idempotent. **Both** pages are authorised: moving an element out of a
    page edits that page's content as much as moving one in. An anchor on the
    wrong page is refused rather than silently corrected.
  - `create_content_element_draft` creates one element, **always hidden**, with
    no argument to switch that off. The content type is an allow-list (`header`,
    `text`, `textmedia`, `bullets`) intersected with the live TCA, so `list`,
    `html` and `shortcut` are unreachable. If the acting user lacks the
    exclude-field grant for `hidden`, the `DataHandler` drops it silently and
    the element would be live — the read-back catches that and **deletes the
    element again**, because a half-made element nobody approved is worse than
    none.
  - `create_translation_draft` runs core's own `localize` command, so connected
    translations, inline children and localisation hooks behave as they do in
    the backend. It adds the part core does not: the result is hidden, since
    `localize` copies the source's visibility. An existing translation stops the
    call and is named; `overwrite` is the only way past it, deletes that
    translation recoverably, and gets its own line on the approval card.
  - The effects diverge for the first time: two of the three declare
    `NON_IDEMPOTENT_WRITE`. ADR-135 kept `getEffect()` per tool against exactly
    this possibility, so the prediction is now an observation — and the review
    that ADR scheduled for the third writer is recorded too. What the three new
    tools share because they were written together — the row lookup, the
    unknown-argument refusal and the viewer gate — is extracted into
    `PlansOneEditorialWriteTrait`. `WritesThroughDataHandlerTrait`, which carries
    what all five writers share, does not grow, and the two shipped writers are
    not touched.

- **A deprecation and removal policy, half of it enforced**
  (`Documentation/Api/Deprecation.rst`). From 1.0 a public removal needs a
  deprecation that ships in a minor and survives at least one further minor
  line, and it needs a written migration. The page says which half is a gate
  and which is a review duty rather than implying both: the snapshot test makes
  a removal impossible to land unread, and the new
  `Tests/Unit/Api/DeprecationInventoryTest` binds the inventory to the
  `@deprecated` docblocks in both directions — no deprecated `@api` member
  without a row whose "Use instead" cell names a replacement, no row for
  something the code no longer deprecates. All five declaration shapes count:
  method, constant, public property, enum case and the type itself.
  The notice period itself is *not* enforced and the page says so: nothing here
  knows in which release a docblock tag first appeared.

- **A support matrix that cannot drift** (`Documentation/Api/SupportMatrix.rst`)
  — TYPO3 13.4 LTS and 14.3 LTS, PHP 8.2–8.5, with the end of each upstream
  line. `VersionConsistencyTest` gains three assertions that pin its declared
  literals against `composer.json`, `ext_emconf.php` and the union of every
  matrix in `.github/workflows/ci.yml`, the same way it already pins the
  release-version surfaces against each other.

- **ADR-159 answers ADR-090's re-evaluation** at the API freeze, against the
  code rather than in principle: the core seam is enforced (`ModuleSeamTest`)
  but no consumer has asked for a subset; the agent runtime adds zero composer
  packages, so "heavy dependencies" is retired as a split argument; MCP is 10 of
  658 files and already inert without configured servers; and every recent minor
  touched a dozen module directories at once, so there is no independent cadence
  to separate. Outcome: one extension through 1.0, re-evaluated at the first
  minor after it. ADR-090 carries the matching `:Amended:` backlink.
- **A configuration can declare a data class for its system prompt** (ADR-155,
  closes #724, amends ADR-144). ADR-144 classified snippets and skills and
  declined the system prompt, because a system prompt sits on a configuration
  that already knows its provider — true of a fixed-mode record, and not of a
  criteria-mode one, which knows no provider until routing runs. Now that the
  zone comes from the resolved model (ADR-149), a declared class refuses a send
  whose resolved model sits in a weaker zone.
  - `tx_nrllm_configuration` gains `system_prompt_data_class` on the same
    `ToolDataClass` scale, with a TCA field beside `system_prompt`. Empty means
    undeclared and constrains nothing; nothing is guessed for existing rows.
  - It binds in the existing input-context gate, folded in beside the snippets
    and the skills, and the strictest declaration still decides. Routing
    eligibility was the alternative and is worse: it would let a governance
    declaration decide which model serves a call — the inversion ADR-149
    forbids — it would not bind in fixed mode, which never consults the
    eligibility evaluator, and the gate would still ask the same question
    afterwards. No new gate and no new switch.
  - The class classifies the TEXT: a configuration whose `system_prompt` is
    empty declares nothing whatever the column says.
  - **Task input stays unclassified.** ADR-144's second argument is untouched —
    the accepted input is a runtime string with no per-record home. `tx_nrllm_task`
    gains nothing.
  - `LlmConfiguration` is `@api` and gains three accessors
    (`getSystemPromptDataClass()`, `getSystemPromptDataClassEnum()`,
    `setSystemPromptDataClass()`). Additive; no existing signature changes.
- A routing readout on the Governance tab answers "why this model and not that
  one" (ADR-148). Pick a configuration, an operation and optionally a policy
  mode to try, and the page runs the SAME `RoutingDecisionService` the runtime
  runs: the selected model, the eligible candidates in rank order with their
  score and per-signal values, and every refused candidate with its reason. A
  fixed-mode configuration is reported as no decision — the operator named the
  model — rather than as a decision with one candidate. Trying a policy mode
  evaluates a hypothetical and never writes the install setting.
  `RoutingRejectionReason` and `RoutingPolicyMode` gained label keys (EN + DE);
  the dead `RoutingDecision::noCandidates()` was removed, and the empty-catalogue
  case it described now has a reader in `RoutingReadout::isEmptyCatalogue()`.
- **The Governance simulation covers the whole run, and answers for a backend
  user other than the one reading the page** (ADR-157, closes #721 and #722).
  ADR-145's simulator asked the tool gate alone, which is one of the four gates
  the tab now asks; a page saying "Allowed" while the
  input-context gate refuses the send is a wrong answer, not a partial one.
  - One verdict — `ALLOW` / `ALLOW + APPROVAL` / `BLOCK` — folded from four
    axes, each keeping its own row: the tool gate (ADR-094), the input-context
    gate (ADR-144), routing eligibility (ADR-142) and the approval requirement
    (ADR-134). Every axis is the runtime's own service, not a copy of its
    rules. `ALLOW + APPROVAL` is its own outcome because a call that waits for
    a human is not one that runs unattended.
  - `InputContextTrustGate::decide()` returns an `InputContextDecision`;
    `assertPermitted()` calls it, records the governance event and throws. One
    rule, two callers. Catching the exception would have been wrong: observe
    mode throws nothing for a send the runtime records as blocked, so the
    decision carries "the gate refused" and "the send proceeded" separately.
  - An actor picker resolves a backend user read-only through
    `ActingBackendUserResolverInterface` (ADR-083) — no session switch, no
    execution as the user, no write. Privilege comes from the fresh database
    record, so the picker can lower it but never mint it, and a uid that no
    longer resolves is reported instead of falling back to your own rights.
    `ToolCallPolicyInterface::decide()` is unchanged.
  - The readout states which axes are NOT actor-scoped. Routing reads the model
    catalogue with enable-fields ignored and no user context; the
    input-context gate and the approval requirement do not read a user either.
    Only `requiresAdmin()` does. A simulator that silently answered the same
    for every actor on three axes would imply a dimension that is not there.
  - The four gates are what the tab asks, not everything that can stop a call.
    Configuration access (ADR-070), the budget check and the guardrail pipeline
    are outside them, and the admin guide and ADR-157 say so next to the picker:
    the configuration list is unfiltered, so a group-restricted configuration
    paired with a non-member reads "Allowed" here and is refused at runtime.
  - **A simulation is not recorded**, deliberately. The audit's value is that
    every row is something the installation actually did; the cost is that "who
    checked what" is not answerable from it. The reasoning is in ADR-157.
- `tx_nrllm_telemetry` records WHY the model that served a call was chosen, and
  the Governance tab reads it back (ADR-156). Six new columns per row — policy
  mode, candidate count, the distinct rejection reasons, and whether the
  quality, health and cost signals actually moved the ranking — written from the
  one resolution the runtime already performs, on both the non-streaming and the
  streamed path. `Calls that were routed` on the Governance tab shows the last
  seven days of them, so "why model A" is answerable for a call that happened
  and not only for a hypothetical. The selected model and fallback hops are not
  duplicated: `served_model` and `fallback_attempts` already carry them, and the
  candidate model list is deliberately not stored. A run that chose nothing
  (fixed mode, or a path with no configuration) writes an empty policy mode
  rather than zeros, and the reader filters those out in SQL so a mostly
  fixed-mode installation cannot crowd its real decisions out of the window.
  **Breaking:** `ModelSelectionServiceInterface` gains `resolveModelForCall()`,
  which returns the model together with the decision that produced it — an
  implementation of the interface outside this extension has to add it.
  `resolveModel()` is unchanged and now delegates to it, so callers are
  unaffected. `ConfigurationCallPlanner::resolveModel()` takes an optional third
  argument (the telemetry scratchpad); existing calls are unchanged.
- Request complexity is measured on every configuration-driven send and
  recorded, and nothing routes on it (ADR-156). Six more telemetry columns: a
  0-100 structural score, the payload size in bytes, the token estimate, the
  tool count, the context utilisation and the request shape (single-turn /
  multi-turn / tool-assisted). The provider-pinned entry points measure nothing
  — `chatWithTools()`, `vision()`, and `chat()`/`complete()` where no default
  configuration resolves — as do embeddings and the specialized image and speech
  services; their rows carry an empty shape and the Governance readout says so
  instead of showing zeros.
  ADR-142 declined complexity routing for want of evidence that the score
  predicts anything; this collects that evidence and changes no behaviour —
  there is no new signal in `CandidateRanker`, no weight in `RoutingPolicyMode`,
  no predicate in `EligibilityEvaluator` and no flag that would add one. ADR-156
  writes down what has to hold before anything may route on it: cheaper models
  hold for simple requests, quality does not degrade, and real cost drops — all
  three, over a sample. The token and utilisation figures come from the context
  fit and stay SQL NULL where no fit ran, because an unmeasured send is not an
  empty one. Still prompt-free: sizes, counts and enum names only.
- **An editor action is declared metadata on a writing tool, not a second kind
  of thing** (ADR-152). The opt-in `EditorActionInterface` returns an
  `EditorAction` carrying a translatable label, a human description distinct
  from the model-facing one, an icon and the record types the action addresses;
  all five writing tools declare one. Nothing about execution changes — an
  editor action runs on the tool path, behind the same fence, approval pause and
  audit. Deliberately not built, each with its reason in the record:
  `bulkCapability`, a caller-facing preview service with a structured
  before/after diff, and a per-action grant.
- The Tools module renders a writing tool as its icon, translated name, human
  sentence and applicable record types instead of a bare wire name and the
  paragraph written for the language model. Tool groups have translatable names
  through the new `ToolGroup` enum; a third-party group keeps its raw
  identifier. `ToolInterface`'s docblock listed the group taxonomy without
  `editing` — the group every writer uses — which is fixed.
- **An editor can find and start an editor action** — the Editor Action Center
  (ADR-158) in the editor module `nrllm_aitasks`. A context-menu item on a page
  or content element opens a catalogue of the actions that apply to it; starting
  one creates an ordinary agent run restricted to that single tool, and the
  declared write suspends for approval on the existing inbox card with its
  preview. The catalogue is driven by `editorActions()`, the composite tool gate
  and access to the default LLM configuration itself (a user outside its allowed
  backend groups is offered nothing and can start nothing) — no permission rule
  is re-implemented, and no second executor exists.
  The catalogue never reads the record, so it shows `pages #42` rather than a
  title; the record is resolved and authorised later, by the preview.
  Deliberately not built: bulk, a record picker, and a grant of its own.
- **One editor action over several records, as N ordinary runs** (ADR-162).
  Once a record is selected — the Editor Action Center opened from that record's
  context menu — each action there offers "Run this on several records": a page
  that takes record numbers of one table, asks the catalogue again for every one
  of them, lists the ones it will not run on with the reason, shows a cost
  estimate derived from the requests it actually built, and then starts one
  ordinary agent run per record. Opened from the module menu the catalogue has no
  record and offers no bulk entry point either. No bulk runtime, no batch approval
  and no queue — N runs are N turns, so each write suspends for its own approval
  and gets its own inbox card with its own preview, and budget, audit, routing and
  the write fence are untouched. Bounded at 20 records because the runs execute
  inside one backend request, and at 100 parsed entries so that a pasted megabyte
  cannot become a page and a flash message nobody can read. The budget is hit once per run, so a batch can run out partway
  through: it stops at the first denial — detected on the run's
  `BUDGET_EXHAUSTED` termination reason, since the loop catches the denial and
  the run settles COMPLETED — and names the records the stop kept from starting.
  Runs that ended for another reason are counted by kind, so a batch in which
  everything failed does not read like one in which nothing needed changing. The
  estimate states how wrong it can be — the system prompt and skills the runtime
  adds are not counted, and the upper price assumes every request returns the
  configured token ceiling. It shows no price range unless the model carries both
  an input and an output price and the configuration sets an output ceiling.
- **An operator can tell whether an MCP server is alive** (ADR-154). Nothing in
  the installation measured or stored anything about the far side except how the
  last catalogue import went, so a server that had been answering `tools/call`
  for six weeks read as untouched since that import — and the only way to find
  out whether it was reachable was to run the import, the one action that also
  rewrites the catalogue.
  - `tx_nrllm_mcp_server` gains `last_contact` and `last_latency_ms`, written on
    every successful client operation: a tool call, an import or a connection
    test. A failed operation records nothing.
  - **Test connection** performs the handshake and stops — it writes no
    catalogue row and leaves the import status and the last import error
    exactly as they were. It reports the latency, the protocol revision the
    server chose and the server's own name, rendered onto the server's card:
    only the latency is stored, so this one action does not reload the page —
    a reload would destroy the answer. A failure is shown, never stored:
    `import_error` describes the last import and must not be overwritten by a
    probe.
  - The write can never fail the call it rides on. `McpHealthRecorder` swallows
    every failure into a warning, because it sits behind a tool call whose
    answer a backend user is waiting for.
  - The MCP Servers module shows status, last successful contact and latency,
    transport, authentication mode, tools discovered, data class, approval and
    the last error — without a reader the columns would be a declaration nobody
    consults.
- A direct `RemoteToolInterface` case in `ToolCallPolicyTest`: a remote tool
  above the trust-zone ceiling is refused even in `observe` mode (ADR-115). The
  branch was covered only indirectly, through the governance readout's fake
  tool, so it could have been deleted with the policy's own suite still green.
- **One conformance suite every MCP connection is held to** (ADR-161). The
  client was well covered by class and covered by nothing that asked whether
  what this extension supports as an MCP client is policy-, audit- and
  health-integrated. `AbstractMcpConformanceTestCase` holds the list — connect,
  capability discovery, tool discovery, schema normalisation, tool execution,
  timeouts, cancellation, server failure, invalid schema, oversized response,
  audit, data classification, trust-zone enforcement — and a concrete case
  supplies one connection profile and nothing else. Two ship (stateless and
  session-issuing HTTP); a new transport is a profile plus a three-line
  subclass. Everything runs through a faked PSR-18 client, so no check touches
  the network. The items that are claims about database rows are covered in the
  functional suite instead, and ADR-161's table says which and where: the audit
  half in `McpRunAuditTest`, and the two the catalogue resolves — a tool's data
  class against the annotations the server wrote about itself, and a stored
  schema that no longer decodes to an object — in `McpImportServiceTest`.
  - **Cancellation is recorded as a gap, not faked green.** The transport has no
    abort path, so a cancellation raised mid-call changes nothing and the run
    waits out the leg. There is no behaviour to assert, so the suite asserts the
    absence instead: neither the client nor the transport takes a cancellation
    collaborator or argument, or offers a method to abort what is open. That
    check goes red on the first commit that adds one, which makes building an
    abort path a deliberate change to a recorded decision.
  - **`McpRunAuditTest`** drives a real run through the real persister: an
    executed remote call becomes a TOOL event, and a run whose row cannot be
    written never reaches the server at all — the ADR-141 fence refuses a
    write-effect tool it cannot fence, and every imported MCP tool declares one.
    "An MCP tool ran unaudited" is therefore not a reachable state, which is why
    the client keeps no audit stream of its own and the governance log stays
    denial-only.
- **Context budget readout in the playground inspector** (ADR-151, #725).
  `ContextFitResult` said whether a transcript fit and how many turns were
  dropped; it never said what filled the window. It now carries a
  `ContextBudgetBreakdown`: window, reserved output, safety margin, budget, and
  four component lines — transcript, tool schema, system prompt, skills — plus
  the estimated total and what is left. The lines close by construction (the
  four components sum to the estimate the pruning decision used, and
  `contextLength − reservedOutput − safetyMargin` is the budget), because a
  breakdown a reader subtracts with must not drift from the figure the manager
  acted on.
  - The agent loop records it as a `context` run step ahead of each request
    step, and also when the floor overflows and the run stops. The playground
    inspector renders it, next to the ADR-144 classification of what the run
    injects: every snippet and skill by name with the class it declared, and
    the effective strictest one. `InputContextClassifier::classify()` is now the
    fold over its new `sources()`, so the panel and the input-context gate
    answer from one list. `sources()` also takes the per-run forced snippets and
    skills, which the playground really does inject — the panel would otherwise
    report "injects nothing" for a run carrying a classified forced snippet. The
    ADR-144 gate still asks `classify()` and therefore still answers for the
    configuration alone: a forced source is shown and is not gated.
  - The `context` step is a `RunStep`, so every traced run — interactive,
    queued or resumed, not only the playground's — persists it to
    `tx_nrllm_agentrun_event` like any other step, and `AgentEventKind` gains a
    `CONTEXT` case so the stored kind stays one the enum declares (amends
    ADR-081). Budget for roughly a third to a half more event rows per run, and
    for the per-step cancellation read and lease renewal that go with them. No
    surface renders the stored step yet.
  - Snippets get no line of their own: `ConfigurationSnippetResolver` composes
    them into the effective system prompt before the estimator sees them, so
    the line is labelled "System prompt (incl. snippets)" rather than merged
    silently. Nothing about the estimate changes — no run is pruned that was
    not pruned before.
  - **Two of the four component lines are always empty on the playground**, and
    the panel says so instead of showing an unexplained zero. The agent loop
    bakes the effective system prompt as message 0 and injects skill prose into
    the transcript before the fit runs, so on that path both are counted on the
    transcript line by construction. The rows stay because they are part of the
    sum; separating them at the loop's seam would change what the loop
    assembles, which is not an observability change.
  - **Breaking:** `ContextFitResult`'s constructor takes a ninth argument,
    `ContextBudgetBreakdown $breakdown`, required and positional. No default is
    offered: the breakdown restates `budget` and `estimatedTokens`, so a
    defaulted one would let a `ContextFitResult` exist whose two halves
    contradict each other, and every surface reading it would report "no
    accounting" for a fit that was measured. Construction is
    `ContextWindowManager`'s alone in production; a third party that builds the
    result itself must pass the breakdown the same fit produced.
- **One correlation per agent run, and the view that reads it (ADR-153).** A run
  made N provider calls under N unrelated correlation ids, because
  `ProviderCallContext::forConfiguration()` minted one internally and no caller
  could pass one in. It now accepts an existing id, and a run hands down its own
  uuid — which is already an RFC 4122 uuid in a `varchar(36)`, the same shape as
  `tx_nrllm_telemetry.correlation_id`, so no column was added to carry it.
  Passing nothing still mints per call. `::for()` and `::forService()` are
  unchanged: no agent-run path reaches either, and widening them for symmetry
  would add an argument nothing passes.
  - `tx_nrllm_governance_event.agentrun_uid` gets its first writer: all three
    write points stamp it — the tool gate from the run's execution context, the
    guardrail middleware from the pipeline metadata, the input-context gate from
    the manager. `0` now means "not inside a run" (a plain provider call, or a
    bare `ToolLoopServiceInterface` consumer), not "identity dropped".
  - New read-only run detail at `AgentRunController::showAction`, linked from the
    recent-runs table on the rows the viewer may open — the list is wider than
    the read, because the `agent_approve` grant lets a non-admin *decide*
    another user's run but not read its timeline. It consumes
    `AgentRuntimeInterface::events()` and
    `::status()` — the authorised API that until now had no caller — and renders
    the run's steps, its telemetry rows and its governance decisions as one
    ordered timeline. Metadata only: `RunTimelineFactory` renders an allow-list of
    non-content payload keys, so a raised privacy level cannot turn the page into
    a transcript viewer, and the verbatim `suspended_state` / `queued_request` are
    never shown.
  - `ext_tables.sql`: the comment claiming a governance row linked "via the run's
    correlation, to its agent run" was false and is corrected; a
    (`agentrun_uid`, `crdate`) index is added for the new query.
- **Setup can start from what you want to do.** A new admin module, "Get
  Started", asks the question before the technical one — editorial assistance,
  translation, metadata, media accessibility, agent workflows, developer
  integration — and answers it with a use-case pack: a named bundle of a
  configuration preset, tasks and prompt snippets, plus the governance posture
  and tool groups it was written for (ADR-163). The setup wizard is unchanged
  and every screen links to it; a use case with no pack says so rather than
  hiding itself.
  - *Editorial Starter* is the one pack that exists: four tasks (summarise,
    rewrite, proofread, headlines), a house-style and an audience snippet, and
    one configuration requiring nothing but `chat`, so it installs against a
    local Ollama as readily as a hosted provider. The other five use cases are
    not built.
  - A pack is data plus a small installer. Its configuration IS a
    ConfigurationPreset (ADR-056) rather than a second configuration shape, so
    the existing preflight, drift detection and update flow apply to it
    unchanged.
  - It recommends and never applies: the governance profile is rendered beside a
    link to the readout (ADR-145 is untouched), and the tool groups it names go
    through the Tools module's admin enable like any other. Nothing is written
    before the operator confirms, and the install action refuses a GET.
  - Installing twice is a no-op for everything already present. "Already
    installed" means a record with that identifier exists, including a disabled
    one — so a second install cannot resurrect what an operator switched off, or
    overwrite a task they rewrote.
  - The one field an install adds to on an existing record is the
    configuration's snippet-tag selection — the link that makes the pack's
    snippets reach its prompts. It is added whether the configuration was
    created by the pack or by importing its preset in the Configuration module,
    it never removes a tag the operator selected, and the plan screen lists what
    it would add. The success message names the tags it wrote, so a run that
    only added them is not reported as one that changed nothing.
  - Because snippets are selected by tag and not by owner (ADR-031), the link
    reaches both ways and the plan screen names both. Outwards: a pack's
    snippets also reach existing configurations that already select one of those
    tags. Inwards: existing snippets carrying one of the added tags are composed
    into the pack's own configuration — listed with their data class, because
    the strictest one among the composed snippets is what the input-context gate
    applies to every send through that configuration.
  - Packs install no skills. A skill carries provenance and a trust level from
    the source it was synced from, and a pack can produce neither; ADR-163 says
    why the pack points at the Skills module instead.

### Changed

- **An input submission is authorised against the tool it feeds, and bound to
  the turn its form was rendered from** (ADR-150, closes #690). `submitInput()`
  authorised the submitter with the `agent_approve` grant and nothing else,
  while the resumed call executes under the run OWNER's identity (ADR-083) — a
  non-admin could satisfy an admin-only tool that then ran on the owner's
  authority. Latent only because no builtin implements `RequiresInputInterface`.
  - The submitter now passes the same tool gate the execution would, on EVERY
    pending call plus the declared input tool. Not only the writing ones as on
    the approval path (ADR-133): an input-requiring tool declares no effect, so
    that filter would have selected nothing. A service account, and a uid that
    no longer resolves to an enabled user, are refused outright.
  - `InputSubmission` carries a `turnDigest`. Null and mismatching are refused
    alike — both mean the turn is not known. The digest is a second method on
    the existing `PendingTurnDigest` rather than a parallel one, and covers the
    pending calls plus the target tool and the declared input schema; the
    approval digest is byte-identical to before, so open approval cards stay
    valid.
  - Both gates judge the state loaded AFTER the claim, which is now also the
    state that executes. Previously the pre-claim copy ran, so a lost race fed
    the operator's values into a turn they were never shown. A refusal releases
    the run back to `WAITING_FOR_INPUT`; nothing runs, nothing settles.
  - The inbox's input form carries the digest in a hidden field like the
    approval form; the playground's `awaiting_input` payload emits it and
    `submitInputAction` reads it back (409 on a stale turn, 403 on a refused
    submitter).
  - **Breaking:** `InputSubmission` is `@api` and its constructor takes the
    turn digest. A caller outside this extension that omits it has every
    submission refused — the same shape ADR-132 gave `ApprovalDecision`, and
    refusing is the point: a submission that cannot name its turn is one this
    gate exists to stop.

- The `main-branch-rules` ruleset requires `All security checks` instead of the
  nine individual contexts that gate job already covers. gitleaks, zizmor,
  dependency-review, scorecard and pr-quality run on every pull request and
  could not block one; they can now. This is what `checks.yml`'s own header
  comment always described, and what this repository was not doing.

- `fuzz-mutation / Fuzz Tests` replaces `fuzz / Fuzz Tests` as a required
  context. The required one came from `checks.yml`, which passes no inputs to
  the fuzz reusable and is therefore always `skipped` — a requirement that
  enforced nothing. The fuzzy suite that actually runs is `ci.yml`'s, verified
  green on three merge-queue runs before it was required.

- `BASELINE.md`, `SECURITY_AUDIT.md` and the CI diagram state the new
  enforcement: 16 required contexts, and SonarCloud as the one check that
  reports without blocking.

- The four documentation diagrams that stood as `.. TODO:` placeholders are
  drawn: architecture overview, tool-calling sequence, streaming data flow, CI
  pipeline. Committed as SVG rather than PNG so they are reviewable in a diff
  and need no build step. Each was traced against the code it depicts, so the
  streaming figure shows the sliding redaction window and the tool figure shows
  the gate running before the model is offered anything.

- The PlantUML source block on the architecture page is marked `text`. It was
  labelled `plantuml`, which no highlighter in the docs build knows, and every
  render emitted a warning for it.

- **Every executing segment holds a lease, so writes are fenced wherever they
  run** (ADR-141). 0.27.0 shipped two writing tools and stated the gap in the
  same breath: the ADR-112 write fence armed only under a worker lease, and no
  shipped entry point produced one. The gap was wider than "the interactive path
  is unfenced" — `AgentRuntime::enqueue()` had no caller outside `Tests/`, so
  the queue, worker, lease and fence were a complete mechanism nothing entered;
  and because a declared write suspends BEFORE it runs (ADR-134), the tool
  executes on the resume, where `claimForResume()` explicitly *cleared*
  `claimed_by` and `lease_expires`. The one segment that ran side effects was
  the one segment that dropped its claim. Now a synchronous run claims at birth,
  a resume claims the run it continues, and both pass that identity to the
  executor — so `pending_effect` is stamped before the tool and cleared after,
  under the same ownership guard a queue worker uses. Identities name their
  segment (`resume:web-01:4711`, `interactive:…`, `worker:…`), so a lease left
  behind says which entry point abandoned it. Routing interactive writes through
  `enqueue()` instead was rejected: it loses the result and the `$onStep`
  closure the streamed Playground run is built on, and — decisively — it does
  not reach the resume at all, which is where writes actually execute.

- A stale RUNNING run that stored no request payload is dead-lettered rather
  than reclaimed onto the queue. A leased synchronous run or resume is now
  visible to `nrllm:agent:reap` (which is the point — an abandoned one settles
  instead of staying RUNNING forever), but neither stores a `queued_request`,
  and a worker refuses a QUEUED row it cannot rehydrate. Reclaiming one would
  strand it QUEUED forever. The fence check keeps priority, so a run caught mid
  non-idempotent write is still refused for that stronger reason first.

- An interactive run renews its lease at every step boundary. Previously only
  queue workers did, and a test pinned that as an invariant; it now pins the
  opposite, because the heartbeat is what an ownership-guarded fence write needs
  to match against.

- **An automatic model selection can say why** (ADR-142). Criteria-mode routing
  always had exactly one production path, but it returned a model and nothing
  else: a model that never appeared in a call was indistinguishable from one
  that lost on cost. It now produces a `RoutingDecision` naming the selected
  model and, for every other active model, either a score or the hard
  constraint that refused it. Eligibility and ranking are separate by
  construction — a rejected candidate carries no score at all, so no signal can
  bring it back. The rejection reasons have a deliberate order: the operator's
  own criteria are evaluated first and the operation capability (ADR-138) last,
  so `OPERATION_CAPABILITY_MISSING` means "would have served, but not this
  operation" and the misconfiguration error it raises cannot name a model the
  criteria excluded anyway.

- The routing predicates exist once. `ModelSelectionService::modelMatchesCriteria()`
  and the decision point share one `EligibilityEvaluator` instead of keeping two
  copies that could drift, and the candidate comparator moved into
  `CandidateRanker` with it. Behaviour is unchanged, which the existing suite
  passing untouched is the evidence for.

- Evaluation quality (ADR-060) and recent provider health (ADR-063) can now
  rank candidates, under a new `routing.policyMode` setting. It defaults to
  `providerPriority`, which reproduces the previous ordering exactly; the three
  measured modes (`balanced`, `quality`, `economy`) are opt-in because such
  signals change which model serves a call and an upgrade must not switch that
  on. Two rules keep them safe: provider priority outranks every measurement — a
  priority is an instruction, a score is evidence — and a model nobody measured
  contributes nothing rather than a zero, so an absence never reads as a bad
  score. `ProviderHealthService::reorder()` is untouched: it orders the fallback
  chain, which is a different axis.

- ADR-060 left first-class quality wiring as a follow-up and shipped
  `QualityAwareModelSelector` as an opt-in hook meanwhile. That follow-up is
  this. The hook is unchanged and still has no core consumer — its hard
  `minQuality` filter has no equivalent in the ranking on purpose, because a
  minimum quality is a constraint and constraints stay out of ranking.

- `TrustZoneResolver` and `DataClassEnforcementResolver` moved from
  `Service\Tool` to `Service\Governance`. Neither is about tools — a trust zone
  is a property of a provider, the enforcement switch governs an axis — and they
  sat in the tool namespace only because the tool gate was their first consumer.
  Core needs both to gate the send path, which turned the misfiling from
  cosmetic into load-bearing. `ModuleSeamTest`'s exception for
  `EffectivePolicyReadout` existed for the same reason and is gone with them, so
  the seam rule now passes with a shorter exception list than before. Both
  classes are `@internal`.

- `Skill` gains `getDataClass()` / `getDataClassEnum()` on the `@api` surface.

- **The `@api` snapshot records constructors, and classifies its own failure.**
  `Tests/Unit/Api/api-surface.txt` held no constructor at all, so a new required
  constructor argument on an `@api` class passed the gate in silence. It now
  renders a `constructor(...)` line for every `@api` class that has a public
  constructor — its own, or one inherited from a base inside
  `Netresearch\NrLlm` (70 lines on 97 classes, nothing removed or changed).
  Six of those come from a base rather than the class itself: the four
  `Specialized` image/speech services, which inherit a twelve-argument
  constructor from `AbstractSpecializedService`, and the two empty
  `ProviderResponseException` subclasses. A declared-only rule would have left
  those six blind — `new` binds to the inherited signature, so a required
  argument added to the base moves nothing in the snapshot. A constructor
  inherited from **outside** the repository (TYPO3 core's `AbstractEntity`,
  `\RuntimeException`) stays out: it is not ours and differs between the 13.4
  and 14.x legs. Service constructors are included even though `Stability.rst`
  puts them out of the caller contract: no mechanical rule separates a value
  object built with `new` from a service that is only ever injected, and
  recording none of them is what let the break through.

  The rendering moved to `Tests/Unit/Api/Support/ApiSurfaceRenderer` so it can be
  exercised against fixture classes — a snapshot can only ever show that today
  equals yesterday, never that a given break would be caught, and
  `ApiSurfaceRendererTest` now checks that claim. The mismatch message is
  produced by `ApiSurfaceDiff`, which matches members by name and reports
  *additive* (regenerate and note it) separately from *breaking* (removed or
  changed — decide first, then follow the deprecation policy). A changed
  signature is not automatically a break and the message says so: an added
  optional parameter breaks no caller, an added required one breaks every
  call, and the rendering marks optional parameters with ` = …`.
- The approval predicate is one resolver, `ToolApprovalRule::requiresApproval()`,
  asked by `ToolLoopService`'s approval scan, `ToolRegistry`'s boot validation
  and the Governance simulation (ADR-157). The two copies it replaced had
  drifted: the registry exempted every remote tool, including one carrying the
  `RemoteApprovalInterface` declaration the loop honours, so a remote tool the
  loop would suspend for approval was still registrable alongside
  `RequiresInputInterface` — the deadlock ADR-134's check exists to prevent.
  Such a tool is now rejected at the container boot. No shipped tool implements
  the combination, so nothing that registers today stops registering. The
  registry's second, narrower ban on the explicit `RequiresApprovalInterface`
  marker is gone with it: that marker is the shared rule's first branch, so one
  condition (code `1786226400`) now answers for every route into approval.
- The MCP import status no longer offers `importing` (ADR-154). It was declared
  in TCA and in both language files and written by nothing: the import runs to
  completion inside the request that starts it, so no reader could ever observe
  the state, and a request that died mid-import would have left a row stuck in
  it with nothing to clear it.
- `McpClient` takes a `McpHealthRecorderInterface`, and
  `McpHttpTransport::call()` returns a `durationMs` alongside the result. Both
  are `@internal` (ADR-127).
- **A remote tool result names the content blocks it could not carry**
  (ADR-161). MCP servers answer with typed blocks and this client reads text
  only; an image or an embedded resource was dropped and the caller was told
  nothing, so a model handed a partial answer could not tell — and a model
  handed only non-text blocks was told the tool "returned no textual content"
  about a call that returned an image. The answer now begins with a note
  counting the dropped blocks and naming their types — it leads rather than
  trails because a tool result is cut to 50 000 bytes before the model sees it,
  and a trailing note is removed by exactly the cut that makes the answer
  partial. The note is ours and carries none of the server's bytes: a dropped
  block is named by matching its type against the protocol's own non-text types
  (`image`, `audio`, `resource`, `resource_link`) and anything else is `other`.
  The count stays exact, so a server that invents a type per block moves the
  number and nothing else.

### Fixed

- **`OllamaProvider` denied a capability it has.** It implements
  `ToolCapableInterface` and `supportsTools()` returns true, but `tools` was
  missing from its declared feature list — so the service layer's `instanceof`
  gate let a tool call through while
  `LlmServiceManager::supportsFeature('tools', 'ollama')` denied the same
  capability to whoever asked. Found by the adapter-contract suite (ADR-160).
  `supportsFeature('tools', 'ollama')` now returns true.

- **A transport failure escaped `OpenRouterProvider` untyped.** Its private
  request path — needed for the attribution headers and the 402 mapping — did
  not go through `AbstractProvider::sendRequest()`, so a connection refusal or
  a cURL timeout left the adapter as a raw PSR-18 exception and reached the
  caller as an unhandled 500. It is now a `ProviderConnectionException`, like
  the unparseable-body case beside it. Found by the adapter-contract suite
  (ADR-160).

- **An unconfigured `OpenRouterProvider` sent a keyless request.** The same
  private request path never called `validateConfiguration()`, so an OpenRouter
  with no vault key fell through to the api-key-less HTTP client and the
  operator saw the provider's 401 instead of a `ProviderConfigurationException`
  naming the misconfiguration. `chatCompletion()`, `chatCompletionWithTools()`,
  `embeddings()` and `analyzeImage()` now refuse before building a request, as
  `streamChatCompletion()` already did. Found by the adapter-contract suite
  (ADR-160).

- **A criteria-mode configuration was sized against the wrong context window**
  (ADR-143). `ContextWindowManager` read the window from
  `$configuration->getLlmModel()`, but a criteria-mode record carries no model
  relation — `ConfigurationCallPlanner` deliberately does not write the
  resolution back, because that would mark the entity dirty and Extbase would
  persist `model_uid`, silently converting a dynamic configuration into a fixed
  one. So every dynamically-selected call fell through to the unknown-model
  fallback and budgeted against a number unrelated to the model on the wire; the
  response reserve came off the same empty relation. The window and the reserve
  now come from the model that actually serves the send. This is a behaviour
  change on the paths that already bound a window: a transcript that previously
  slipped through against a 128k assumption is pruned against the 4k model
  answering it.

- **Chat, tool calling and streaming through `LlmServiceManager` are bounded
  like a conversation or an agent loop** (ADR-143, closes #688). A tool-calling
  send counts its tool schemas against the same budget, because they are on the
  wire with the transcript. Embeddings are deliberately not bounded: they carry
  neither skills nor snippets nor a transcript, and their limit is the
  provider's own input limit rather than a window to prune turns out of. Only
  `ConversationService` and `ToolLoopService` bound their sends, so which API a
  consumer happened to call decided whether a long transcript was pruned or
  handed to the provider whole. The bind sits inside the middleware-pipeline
  terminal, the first point that knows the resolved model; for a stream it runs
  inside the opener, before the adapter is asked for the first chunk, because
  once a stream is open there is nothing left to prune.

- A completion **reports** rather than prunes. A raw prompt is a single unit —
  there are no older turns to drop, and shortening a caller's prompt behind
  their back would change what they asked for. An overflowing completion is now
  named, with the model and the budget it exceeded, instead of surfacing later
  as an opaque provider error.

- A payload that overflows even at its floor is still sent, matching what
  `ConversationService` already did: the estimate errs high, so it may well
  succeed, and if it does not the provider's own error is what the caller would
  have received anyway.

- `LlmServiceManager` gained two optional constructor arguments (the context
  window manager and a logger). Both default to null and every existing
  construction keeps its exact previous behaviour — a null context window means
  "bounded by the provider", which is what these paths did.

- **A criteria-mode configuration is judged against the model that will serve
  the call, not against a provider relation it does not have** (ADR-149, closes
  #723). The input-context trust gate read the zone through
  `LlmConfiguration::getProvider()`, which reads through the model relation a
  criteria-mode record leaves empty — so every such configuration answered
  `EXTERNAL_GLOBAL` and could not carry a classified snippet, however local the
  model routing actually picked. The resolved model is now threaded in from
  `LlmServiceManager`, which already knows the operation.
  - The gate does not resolve anything itself. Reaching routing from a
    governance check would let the check decide which model serves a call.
  - A routing failure is not a context failure: with no serving model there is
    no serving provider, `EXTERNAL_GLOBAL` stands — the same answer this path
    gave before — and the routing error is raised by the dispatch that follows.
  - One shape does newly refuse. A criteria-mode record that still carries a
    `model_uid` from an earlier fixed-mode edit was judged against that stale
    relation; it is now judged against the model the criteria select. Where the
    stale relation is local and the criteria select an external model, a send
    that was permitted throws. The TCA `displayCond` hides that column in
    criteria mode, it does not clear it, and nothing else clears it either.
  - Fixed mode is unchanged and asks routing nothing: its provider IS the
    model's provider, so a resolution there could only return what the gate
    already had.
  - The fallback hops keep reading their own relations. A criteria-mode
    fallback still contributes `EXTERNAL_GLOBAL`, because resolving per hop
    would run the routing decision once for every entry of a chain that may
    never be walked.
  - The `context_blocked` audit row now names the provider and model the zone
    was read from, instead of the empty relation.
- **A failed remote tool call was audited as a successful step** (ADR-161).
  `McpTool::execute()` returned a transport failure as ordinary text, so a
  server that was down became a persisted tool step with `isError = false`
  whose content merely read like an error — and "how often does this server
  fail" had no answer that was not a string search. The same held for MCP's own
  tool-level `isError`, which is how a *working* server reports a tool that
  failed and is the more common of the two: `McpClient::callTool()` folded it
  into a prefixed sentence and the flag was lost at the return type. Both are
  error results now. `callTool()` returns an `McpCallOutcome` instead of a
  string; the method is not part of the frozen API surface and `McpTool` is its
  only production caller. The run's control flow is unchanged: the loop still
  carries on and the model is still told plainly what failed.
- **Three backend status badges were unreadable** (`#746`). White on the
  danger red is 4.37:1 at the size a badge computes to, under the 4.5:1 WCAG
  AA needs for normal text; axe rates it `serious`. The circuit-open badge on
  Analytics and the sync-failed and orphaned badges on Skills now use the
  warning pairing, black on amber at 9.6:1 — the same substitution two
  configuration badges already had. None of these marks a failure of the
  system; each marks a state an operator resolves.

  They rendered only in states no accessibility fixture produces, so the suite
  was green because it never reached them. `composer ci:test:badges` now
  refuses `text-bg-danger` on a badge outright — it enforces the decision, it
  does not measure contrast, and it covers the states no fixture reaches.

## [0.28.0] - 2026-08-10
Four user-facing changes, three of them found by looking at the demo instance
rather than at the code: a backend module that told an administrator nothing
he could act on, a page that never said what its button would do, and a card
that drew a broken-image placeholder.

### Added

- The task execute form says what it is for before it asks for input. It
  states that the output is shown and stored nowhere — `TaskExecutionService`
  writes to no repository — and, more importantly, that the run is a real
  billed request counted against the budget, which nothing on the screen had
  said. It also names what the task expects and returns, taking the input
  wording from `requiresManualInput()` so it describes the field that is
  actually rendered.


- `Tests/Unit/AdrLifecycleTest.php` fails when a record uses an unknown status
  word, when a status names another record without the matching lifecycle
  field, when a cross-reference in a lifecycle field or a status line points at
  a record that does not exist, or when only one end of an ADR-to-ADR
  amend/supersede pair is written. Field values are read across RST
  continuation lines, so a wrapped field cannot hide a reference.
- `Tests/Unit/ProductFactsConsistencyTest.php` derives the tool count, group
  count and read/write split from `Classes/Service/Tool/Builtin/` and fails
  when the README, the administration guide or the landing-page data
  contradict it, or advertise a version other than `ext_emconf.php`'s.
- `Tests/Unit/BaselineConsistencyTest.php` fails when `BASELINE.md` names a
  TYPO3 matrix `ci.yml` does not run, or calls the MSI target a minimum while
  the mutation job is gated on the weekly schedule.
- `Tests/Unit/AgentDocsCountConventionTest.php` rejects a reintroduced file
  count in any `AGENTS.md` — both `<number> <file-noun>` and the
  `<noun> (<number>)` form the removed `Controller/Backend/` row used. It does
  not assert the counts: a number that changes when anyone adds a file would
  turn every new file into a red build.

### Fixed

- A misconfigured provider reports the setting at fault instead of "LLM
  provider error. See system log for details." REC #8b keeps raw provider
  response bodies out of the UI, and it still does; a
  `ProviderConfigurationException` is not one of those — every message of that
  type is authored here and names what to change ("API key identifier is
  required for provider OpenAI"). Applied at all five places that had the same
  gap. They do not sanitize alike: two reach the client through `ErrorResponse`
  and two do not, so the redaction now lives in one trait that every site goes
  through.
- The "AI Cost this month" dashboard card showed the missing-icon placeholder.
  `actions-currency` is not a registered identifier — the TYPO3 icon set has no
  money-themed icon at all, so the name could never have resolved. An
  unregistered identifier fails silently, so a test now asserts every `nrllm-*`
  widget icon against the `IconRegistry`.

### Changed

- Requires nr-vault `^0.15.0`. The previous cap held the whole dependency tree
  below it, not just this package.

- `ROADMAP.md` lists only unbuilt work, and every item in its two roadmap
  sections is an open issue. Its top "Next" entry claimed all 41 builtin tools
  were read-only and that the first writer had yet to arrive — two had shipped.
  Everything already released moved out to `CHANGELOG.md` and the ADRs.
- ADR-090 decides the package-split timing; the README repeats it where it
  explains the anticipated seams and must keep matching. `ROADMAP.md` said
  "only after 1.0" while ADR-090 and the README said "with or before 1.0", and
  cited ADR-090 for the opposite of what it decided.
- ADRs carry a lifecycle. `Documentation/Adr/Index.rst` documents the status
  vocabulary and the paired `:Amends:` / `:Amended:` and `:Supersedes:` /
  `:Superseded:` fields. ADR-122 stood at plain `Accepted` while asserting
  "all 44 builtin tools read"; it and ADR-084 now name what expired. The twelve
  early records that kept their status in a prose section were converted to the
  field form.
- `SECURITY_AUDIT.md` no longer presents the 2026-01-05 self-audit as current.
  That report is archived unchanged as
  `Audits/2026-01-05-internal-self-audit.md` with the list of statements that
  have expired — it attested `ApiKeyEncryptionService` and
  `sodium_crypto_secretbox`, neither of which exists since the move to
  nr-vault. The root file now states what is actually verified, and says
  outright that there is no current full-scope audit.
- `BASELINE.md` states what CI enforces instead of what it aims at: mutation
  testing is a weekly report-only target, not a "minimum MSI 70%" gate, and the
  TYPO3 matrix is `^13.4` / `^14.3`, not 13.4 / 14.0. Branch rules are read from
  rulesets — 23 required status contexts, one required approving review, thread
  resolution — because the legacy branch-protection endpoint reports `null` for
  all of them. The real gaps are admin bypass on both rulesets and the security
  checks that run without blocking.
- `SECURITY_AUDIT.md` marks per check whether it is one of the 23 required
  contexts. gitleaks, zizmor, dependency-review, scorecard and SonarCloud run
  but do not block. CodeQL analyses `actions` and `javascript-typescript`, not
  PHP; Opengrep is the PHP SAST. Tool egress is declared per tool *group*, and
  the four-layer tool gate is described as a narrowing cascade rather than
  fail-closed, because three of its four layers default open when unset.
- Landing-page copy matches the shipped tool set: 43 built-in tools in 9
  groups, 41 of them read-only. It advertised "41 read-only tools in 8
  toggleable groups" and version 0.22.0.
- The `AGENTS.md` files name what exists instead of counting it. Nine of the
  twelve hand-maintained file counts in them were wrong: 264 PHP source files
  against 638, 26 ADRs and 38 Architecture Decision Records against 139, 69 and
  86 RST files against 202, 9 API reference pages against 15, 7 workflow files
  against 12, 13 backend controllers against 21, 9 Response objects against 20,
  3 architecture test files against 5, 10 Playwright specs against 8. Three
  were right at the time — 4 request DTOs, 4 test-guide pages, 9 E2E backend
  files — and went with them, because the problem is the shape, not the
  arithmetic. Counts that do not move with a file stay and were verified: seven
  registered provider adapters, thirteen seeded demo tasks.
- The workflow tables in `AGENTS.md` and `.github/workflows/AGENTS.md` list the
  twelve workflows that exist. They named seven, two of which — `security.yml`
  and `ter-publish.yml` — are gone; the release note built on the latter now
  names `republish.yml`. The `Api/`, `Administration/` and `Developer/` rows in
  `Documentation/AGENTS.md` named 9, 5 and 4 pages against 15, 16 and 11, and
  ten rows of the `Classes/AGENTS.md` table were the same shape — `Domain/Enum/`
  named 5 of 32, `Exception/` 3 of 10, `Domain/Model/` 5 of 16. One of them said
  `ChatMessage` is "currently unused"; 32 classes use it.

## [0.27.0] - 2026-08-09

### Added

- A read-only **Governance** tab on the LLM Overview showing the effective
  value of the four governance keys that carry a decision —
  `privacy.level`, `privacy.retentionDays`, `tools.dataClassEnforcement`
  and `skills.minTrustLevel` — together with the FQCN of the resolver each
  value came from (ADR-140). Every value is read through the same resolver
  the runtime uses, so the view cannot drift from behaviour: a mistyped
  `tools.dataClassEnforcement` reads as `enforce` because that is what the
  gate applies. A resolver that cannot be asked yields "unknown", never a
  substituted default. There is deliberately no apply path and no
  provenance column — the Install Tool stays the place where instance-wide
  keys are set; ADR-140 records why. Two rows carry more than a value:
  `tools.dataClassEnforcement = observe` is annotated as applying to
  built-in tools only, because the gate enforces the trust-zone ceiling for
  every MCP tool regardless (ADR-115), and each
  `privacy.retention.<category>` override that deviates from
  `privacy.retentionDays` gets its own row — the overrides left at the
  shipped `0` resolve to the global window and stay out.

- **`set_file_alternative_text` — the second writing tool** (ADR-135). It sets
  the alternative text (`sys_file_metadata.alternative`) of exactly ONE managed
  file, identified by its `sys_file` uid, through the `DataHandler`, as the
  acting backend user — the accessibility gap editors most often leave behind.
  It joins the existing `editing` group on the same terms as the first writer:
  ships **disabled**, declares `IDEMPOTENT_WRITE`, so every call suspends for a
  human decision (ADR-134), live workspace only, no approval marker of its own,
  and a before/after on the approval card (ADR-136). Access is decided BEFORE
  the write by `FalStorageGate::isFileAccessible()` — the configured storage
  allow-list intersected with the user's file mounts, a barrier the `DataHandler`
  knows nothing about; core's own file-metadata permission check (a WRITABLE
  mount, plus `tables_modify`) then applies on top, so a read-only mount is
  refused there. Only the allow-list half of that gate asks about the explicit
  acting user; the file-mount half asks about the ambient backend user, because
  core attaches mounts to a request-shared storage object. That is pre-existing
  behaviour of `FalStorageGate`, shared with three read tools, and is tracked as
  issue #672. It **never creates** a metadata record: a file that carries none is
  refused, in the same neutral words as a file in a forbidden storage, a file
  outside the user's mounts and a uid no file carries — so a refusal cannot be
  used to probe `sys_file` for existence. It writes the **live**,
  **default-language** record only and takes no language argument: the metadata
  row is looked up by `file` rather than by uid, so the workspace, the language
  and the order are all pinned — otherwise a draft version of the same record
  could be written instead of the live one — exactly as core's
  `MetaDataRepository::findByFileUid()` pins them. The reasoning is in the
  ADR-135 amendment. An empty string is accepted and is the correct value for a
  decorative image. Success is verified by re-reading the record, as with the
  first writer, and `ToolEffectCoverageTest::DECLARED_WRITERS` now pins two
  names. With two writers in the tree, the errands they share — the
  backend-environment and live-workspace guards, the bounded `errorLog` summary,
  the TCA narrowing and the preview formatting — moved into a new
  `WritesThroughDataHandlerTrait`, following the `CollectsEnvironmentTrait`
  pattern. Deliberately NOT shared: the neutral refusal strings (each is paired
  with the READ tool of the same records), the authorisation, the read-back, the
  row lookup, and `isEnabledByDefault()` / `requiresAdmin()` / `getGroup()` /
  `getEffect()` — identical today, still declared per tool so a third writer
  decides rather than inherits.

- **A write preview, produced when the run suspends** (ADR-136). New opt-in
  `ToolPreviewInterface`: a tool that implements it describes, in plain lines,
  what the pending call would do. The lines are produced by `ToolLoopService` at
  the moment it suspends for approval — so the caller is the loop, the display
  is the approval card, and the reading identity is the RUN's actor context, not
  the reviewing administrator's request (which is what ADR-122 deferred the
  preview over). They are persisted as a new optional field on
  `SuspendedRunState` (`callPreviews`), inside the blob that ADR-114 already
  encrypts at rest, and are rendered in the approvals inbox and in BOTH
  playground approval responses (the JSON payload and the streamed
  `awaiting_approval` event) as `preview.lines` / `preview.failed`. A run
  suspended before this field existed still resumes: a missing or malformed
  value degrades to "no preview", never to an error. A preview that throws is
  caught, logged and rendered as a marked line stating that there is none — an
  approver must never mistake a broken preview for nothing to warn about. The
  exception text is withheld (only its class is shown), as everywhere else in
  the loop. `update_page_metadata` implements it with a field-by-field
  before/after: its arguments are the new values, and the card now also shows
  what they replace. The preview is a snapshot of the pause, NOT a precondition
  — a page edited by a human in between does not block the approval, because the
  tool writes absolute values; the ADR argues that case out in full. Reading a
  preview is authorised per record against the VIEWER, not only per tool:
  `agent_approve` (ADR-130) is a tool-level grant, so the card asks the tool
  whether the backend user it is being rendered for may see that record, and
  says the preview is withheld where the answer is no. It fails closed when the
  question cannot be asked — no viewer, or no registered tool under that name.

- **`update_page_metadata` — the first writing tool** (ADR-135). It sets a fixed
  allow-list of descriptive fields (`title`, `subtitle`, `nav_title`,
  `abstract`, `description`, `keywords`, plus the EXT:seo titles/descriptions
  when that extension is installed) on exactly ONE page, through the
  `DataHandler`, as the acting backend user. It ships **disabled** and sits in a
  NEW group `editing` — deliberately not `content`, so a configuration that
  already grants the read-only content group does not inherit write capability
  from an upgrade. Because it declares `IDEMPOTENT_WRITE`, every call suspends
  for a human decision (ADR-134); it carries no approval marker of its own. Any
  other page field is refused, and a call naming an unknown field is refused
  whole rather than applied in part. A page the acting user may not edit is
  refused with the same string as a page that does not exist. Writes outside
  workspace 0 are refused, and so is a process without the backend environment
  the `DataHandler` declares (`$GLOBALS['TCA']`, `$GLOBALS['LANG']`,
  `$GLOBALS['BE_USER']`) — the tool names the missing piece instead of
  populating globals it does not own. Success is verified by re-reading the
  record: the `DataHandler` silently drops a field the user lacks the
  "exclude field" grant for, and reporting that as a successful write would
  mislead the human who approved it. An empty value for a field the TCA marks
  `required` (`pages.title`) is dropped just as silently, so the argument gate
  refuses it up front rather than letting the read-back blame a field grant an
  admin cannot be missing; clearing an *optional* field still works.
  `ToolEffectCoverageTest::DECLARED_WRITERS`,
  empty since ADR-122, now pins this one name. **Not guaranteed:** the ADR-112
  write fence arms only under a lease owner, which only `AgentRuntime::enqueue()`
  produces — no shipped entry point calls it, so an interactive write runs
  unfenced. The fail-closed write audit and the approval pause hold everywhere.

- A configuration can attach prompt snippets by tag
  (`tx_nrllm_configuration.snippet_tags`, amendment to ADR-031). The
  active snippets carrying any selected tag are composed into the
  configuration's effective system prompt, so they reach chat,
  completion, streaming and the agent loop through one insertion point
  in `ConfigurationCallPlanner::callOptions()`. Before this the snippet
  library reached no production prompt at all — its only consumers were
  the tool playground's forced snippets and the codec that rehydrates
  them. The select lists the tags the snippet records actually carry, so
  the vocabulary stays consumer-owned; a snippet carrying two selected
  tags is composed once, and an unknown tag yields nothing rather than
  an error. Configurations without tags are unaffected. The `@api`
  surface gains `LlmConfiguration::getSnippetTags()`,
  `setSnippetTags()` and `getSnippetTagList()` (additive).
  A hidden snippet is not composed: the repository keeps ignoring enable
  fields (the backend module lists hidden records), so the filter sits in
  `ConfigurationSnippetResolver`, and `PromptSnippet::isHidden()` is
  mapped for it. In the tool playground a forced snippet the
  configuration already selects by tag is no longer added a second time.
  The composed prompt is passed to `ContextWindowManagerInterface::fit()`
  by `ToolLoopService` and `ConversationService` (new optional
  `$effectiveSystemPrompt` argument, defaulting to the previous
  behaviour), so the ADR-107 budget counts the snippet block that goes on
  the wire.

- New extension configuration key `skills.maxBytes` (default `24000`) for the
  byte budget of the composed skill block (ADR-036 §5). `SkillComposer` had
  accepted `maxBytes` as a constructor argument since the feature landed, but
  `SkillComposerFactory` — the only production construction path — never
  passed it, so the ceiling was fixed at the hardcoded default with no way for
  an operator to change it. The cap itself was never absent: the constructor
  default applied, so an unconfigured instance was capped at 24 000 bytes then
  and is capped at 24 000 bytes now. What changes is that it can be adjusted.
  A missing, unreadable, non-numeric or non-positive value falls back to
  24 000, so an emptied or fat-fingered field cannot remove the cap — `0`
  means "use the default", not "uncapped". This is the opposite fallback
  direction from `skills.minTrustLevel`, which fails towards the *lower* bar
  so a bad value cannot silently hide skills; a bad budget must not silently
  unbound the block. Lower `skills.maxBytes` to reserve more of the model's
  context window for the conversation itself.

- `InputPauseCoverageTest` pins that no builtin can suspend a run for
  operator input (#649). The input path authorises the submitter with
  `agent_approve` alone and never against the tool whose input they supply,
  while the resume executes under the run owner's context (ADR-083) — the
  confused deputy the approval path closed in #622. It is unreachable only
  because nothing implements `RequiresInputInterface`, so the first tool
  that does now turns a latent gap into a red build. The gate itself is
  deliberately not built ahead of that tool: #622's cannot be copied,
  because an input-requiring tool declares no effect to gate on (ADR-105
  makes the two markers mutually exclusive) and the input path has no turn
  digest (ADR-132).

- Telemetry records the configuration that actually SERVED a run, not only
  the one that was requested: `tx_nrllm_telemetry` gains
  `served_configuration_identifier`, `served_provider` and `served_model`.
  Until now a fallback showed only as `fallback_attempts > 0`, so the row
  credited a configuration that did not answer the call. Both paths write
  the new columns — the pipeline through a new `TelemetrySignals` signal
  (`recordServedBy()`, recorded in the API snapshot), the streaming
  lifecycle from the configuration `openWithFallback()` returns. A run
  nobody served (exhausted chain) keeps naming the requested configuration
  on both sides, and so does a run that needed no fallback, so "which
  configuration answered this call" is one column rather than a fallback
  chain of two. Rows written before this release carry an empty
  `served_configuration_identifier` and are not counted as a swap.
  The analytics module reads them back as a **Fallback rescues** list: the
  runs another configuration stepped in for, capped at the 200 newest. The
  cap counts rescues, not fallback attempts — the query narrows to the
  swaps, so an outage writing exhausted-chain rows in bulk cannot crowd the
  period's rescues out of the list. `ProviderHealthRepository` is
  unchanged — its scores deliberately count only `fallback_attempts = 0`
  rows, so a rescued run still counts against the primary.

- A **Provider health and circuits** table in the analytics module, the
  readout ADR-063 deferred: per provider the health score with the sample
  count and the rolling window it was taken over, plus the circuit state
  from the `nrllm_circuit` cache. A provider with no telemetry in the
  window shows "no data", never a zero — it was idle, not broken. Both
  gates are stated on the page, because a score that changes nothing is
  the likeliest misreading of such a panel: `health.reorderFallback` is
  off by default, and a disabled `circuitBreaker.enabled` means the
  circuit column is not being evaluated at all. No new backend module
  (ADR-119) — it is a section of the existing analytics view.
  `ProviderHealthServiceInterface` gains `windowSeconds()` and
  `reorderEnabled()` so the window and the switch are read from the
  advisor instead of restated by its consumers; neither the interface nor
  the new `Service\Analytics\ProviderHealthReport` is part of the `@api`
  surface, which is unchanged.
  The same "no data is not a zero" rule applies to the latency column: a
  provider present in the window whose every run a fallback rescued has no
  self-served run to measure, and the cell says so instead of showing
  `0 ms`. `ProviderHealthScore::$avgLatencyMs` is nullable for that case
  (the score is unchanged — an unknown latency carries no penalty, and the
  failure is already in the success rate). Circuits opened for direct calls
  with a pinned provider are NOT in the table: such a run records no
  provider and its circuit is keyed on the call identifier
  (`ad-hoc:chat:openai`); the limitation is stated on `providerKeys()` and
  in the administration docs instead of being claimed away.

- MCP servers carry an operator-declared `requires_approval` flag
  (ADR-134). When it is set, every tool imported from that server pauses
  the agent run for a human before it is called; the decision never comes
  from the server, whose `readOnlyHint` annotation stays unread. It is on
  by default for a newly configured server, and only a literal `0` reads
  as "no approval" — an unreadable or missing value means approval is
  required. The default reaches existing servers too: the schema update
  writes it on every pre-existing row, and no upgrade wizard switches it
  off again. Switch it off per server once you know what that server's
  tools do.

### Changed

- `ToolCallPolicy::enforcing()` moved verbatim into the new
  `Service\Tool\DataClassEnforcementResolver`, which the tool gate and the
  governance readout both ask. `ToolCallPolicy` no longer takes an optional
  `ExtensionConfiguration` and instead requires the resolver; behaviour is
  unchanged, including the fail-closed matrix of ADR-113.

- `SkillComposerFactory::minTrustLevel()` is public so the readout can show
  the level the composer is actually built with.

- The candidate walk over a primary configuration's fallback chain is
  implemented once, in the `@internal`
  `Provider\Fallback\FallbackCandidateResolver` (ADR-137). It owns the
  ADR-021 rules — shallow, no self-retry, missing and inactive entries
  skipped — while ordering, the primary attempt and the skip log lines stay
  with each caller: the health-aware reorder (ADR-063) remains on the
  pipelined path only, and streaming keeps the configured order.
  `FallbackMiddleware` and `StreamingDispatcher` now take the resolver in
  place of `LlmConfigurationRepository`; neither is part of the `@api`
  surface, which is unchanged. Streaming resolves the chain lazily now: when an
  early candidate serves, later entries are no longer looked up and a broken
  entry behind it no longer logs a skip warning.

- Internal signature change: `ModelSelectionServiceInterface::resolveModel()`
  and `ConfigurationCallPlanner::resolveModel()` take a required
  `?ProviderOperation`; `ConfigurationCallPlanner::adapterFor()` likewise.
  Neither class is part of the frozen `@api` surface. Callers with no
  operation pass `null` explicitly.

- A builtin tool that declares a write effect (`ToolEffectInterface`,
  ADR-111) now requires human approval in the agent loop even without the
  `RequiresApprovalInterface` marker (ADR-134). Both write cases count;
  `READ_ONLY` tools are unaffected, so nothing changes for the tools
  shipped today — every builtin reads. Remote (MCP) tools are exempt:
  `McpTool` declares `NON_IDEMPOTENT_WRITE` for every imported tool as a
  fail-closed assumption about a body that cannot be inspected, so
  coupling it to approval would suspend every remote call. The remote axis
  has an operator-declared server-level source instead, below.

- `ToolRegistry` now also rejects a non-remote tool that declares a write
  **and** implements `RequiresInputInterface`: the approval scan runs before
  the input scan, so such a tool would suspend for approval, be refused by
  the approval resume for its missing input, and suspend again — never
  executing. The existing `RequiresApprovalInterface` + `RequiresInputInterface`
  ban (ADR-105) now covers the implicit form as well.

### Fixed

- ADR-036 §5 claimed a ceiling derived from the model's context window ("with
  `Model::contextLength == 0` the absolute cap applies"). No such derivation
  was ever implemented. The section now says what the code does — the budget
  is instance-wide and window-independent — and records why deriving it per
  configuration is deliberately not done: `SkillComposer` is one shared
  service whose budget is fixed at construction, the configuration's
  `llmModel` is null in criteria selection mode (so the window read would not
  belong to the model that serves the call), and `ContextWindowManager`
  (ADR-107) already bounds the real send with a calibrated token estimator.

- The `allowed-tools` documentation claimed the tool union and the injected
  prompt block are the same set (`Tools.rst`, ADR-038 §5,
  `AllowedToolsResolver`'s docblock: "exactly what SkillComposer injects").
  They can differ: `effectiveSkills()` does not know the byte budget, which is
  applied afterwards in `composeBlock()`, so a budget-dropped skill still
  grants its tools while its usage rules never reach the model. Now that
  `skills.maxBytes` is operator-settable the divergence is reachable by
  configuration, so `Tools.rst`, `Skills.rst`, ADR-038 §5 and the resolver
  docblock now all state it. The resolver is deliberately left budget-blind:
  counting the budget there would let the drop of the last declaring skill
  collapse the allow-list to `null` ("no restriction" — every registered
  tool), making a tighter budget widen the gate.

- Criteria-mode configurations no longer resolve a model that cannot serve
  the running operation (ADR-138). The operation is merged into the criteria
  before selection, so a tool call picks a tool-capable model instead of
  failing later as a provider error. Only `chat`, `vision` and `tools` are
  enforced — no model discoverer writes `completion` or `embeddings`, and
  only four of seven write `streaming`, so requiring those would refuse
  working models. A model whose capability field is empty counts as
  undeclared and always passes. New extension setting
  `routing.operationCapabilityEnforcement` (default `enforce`, fail-closed
  like ADR-113) switches the axis to `observe`, which logs the mismatch and
  leaves selection untouched. Fixed-mode configurations are unaffected.

- `Model::$capabilities` was dropped on every load from the database.
  Extbase resolved the property as an array (Symfony PropertyInfo infers a
  collection from the `addCapability()` / `removeCapability()` pair) and its
  DataMapper has no array mapping, so every repository-loaded model came
  back with an empty capability set — which also made every `capabilities`
  selection criterion match nothing. Anything reading `getCapabilities()`
  off a repository-loaded model now sees the persisted value.

- The embedding cache key and the embedding call can no longer resolve
  different models for the same call. `embedForConfiguration()` resolves
  twice — once outside the pipeline for the key, once inside the terminal —
  and both now pass the same operation.

- Model discovery seeds capabilities the provider actually reports (#671).
  Six of the seven discoverers wrote tokens no response substantiated:
  Groq and OpenRouter a flat `chat`, Mistral `chat, tools` for every model
  including vision-only ones, Gemini `chat, vision` for any id outside its
  built-in table, and Ollama `tools` for any tag containing `qwen`,
  `llama3`, `mistral` or `mixtral` — a guess from the model NAME that was
  wrong in both directions. Mistral's per-model `capabilities` object,
  OpenRouter's `supported_parameters` and `architecture.input_modalities`,
  Ollama's `/api/show` `capabilities` array and Gemini's
  `supportedGenerationMethods` are read instead. Groq's listing carries no
  capability field, so its models stay `chat` and the administration
  chapter says so.
  This matters beyond the wizard: `Model::$capabilities` began reaching the
  entity in 0.26, so configurations selecting a model by criteria match
  against these values for the first time.
  Also dropped: the `reasoning` token, written by two discoverers, absent
  from `ModelCapability` — `CapabilitySet` discarded it and the TCA
  checkbox list could not show it.
  Existing `tx_nrllm_model` rows keep their values; re-run **Fetch Models**
  to refresh them.

- `OpenRouterProvider::fetchModels()` reported no capabilities for any
  model. It read `supports_function_calling`, which is not a field the
  catalogue returns, and compared `architecture.modality` against
  `"multimodal"`, which is not a value it takes — the field is a display
  string such as `text+image->text`. Measured against the live catalogue:
  400 models, 0 with either signal, against 333 that list `tools` among
  their supported parameters and 237 that accept image input.

- The tool-group table in the administration chapter renders its
  `configuration` row correctly (#673). The RST simple table's first column
  was two characters narrower than the longest key, so `render-guides`
  logged `Malformed table` and the row's closing backticks were swallowed:
  the group name printed as `` ``configuration `` in plain text instead of
  as inline code. The row itself was present — the render error is real,
  the missing row the issue suspected was not.

- `FalStorageGate::isFileAccessible()` enforces the mounts of the user it is
  passed, not of whoever is in `$GLOBALS['BE_USER']` (#672). The storage
  allow-list half already used the passed user; the mount half did not, and
  the two disagreed whenever the acting and ambient user differ — which is
  exactly the approval path, where a run resumes under its owner's identity
  (ADR-083) while the approver is ambient. A broader-mounted approver
  authorised a file the owner could not reach; a narrower one refused a
  legitimate read.
  Two request-shared caches caused it, and neither is reachable through a
  per-user API: `StorageRepository::findByUid()` returns the cached
  `ResourceStorage` whose mounts the core `StoragePermissionsAspect`
  attached once for the ambient user, and
  `BackendUserAuthentication::getFileMountRecords()` memoises into the
  runtime cache under one key with no user in it — so the first user to ask
  in a request answers for every later one. The gate now builds its own
  storage from the record via `createFromRecord()` (which dispatches no
  initialization event and never enters the instance cache) and reads the
  mount rows for that user's own mount uids.
  Behaviour is unchanged for the three read-only FAL tools shipped today:
  they run synchronously in their owner's request, where both users are the
  same person.

- The two FAL tools that read `sys_file_metadata` pin the live workspace
  (#674). The table carries `'versioningWS' => true`, so a file with a draft
  version has more than one row for the same `file` uid:
  - `read_fal_asset_meta` returned an arbitrary one — potentially an
    unpublished draft — as the current value, with nothing in the answer
    saying so. It now adds `WorkspaceRestriction(0)`, `ORDER BY uid ASC` and
    `setMaxResults(1)`, the same three things core's own
    `MetaDataRepository::findByFileUid()` pins.
  - `search_fal_files` joined the table without a workspace condition, so a
    search for text that exists only in a draft returned the file, and a file
    with a draft version was listed twice. The join now requires
    `t3ver_wsid = 0`.

  Both defects are read-only: the answer could be wrong, nothing was
  corrupted. The same defect in the writing tool is fixed separately in the
  `set_file_alternative_text` branch, where it mattered more.

- The Install Tool label for `tools.dataClassEnforcement` no longer promises
  a pin that usually does not happen (#675). It stated unconditionally that
  an upgraded install "is pinned to Observe by an upgrade wizard". The pin
  only happens if the wizard is run before the extension configuration is
  written: `updateNecessary()` requires a stored value of `null`, and
  `synchronizeExtConfTemplateWithLocalConfigurationOfAllExtensions()` —
  which runs on entering the Install Tool, on `extension:setup`, and from
  `ExtensionConfiguration::get()` for an absent key — writes the shipped
  `enforce` into exactly the place the wizard reads. After that it reports
  nothing to do, and the operator is on enforce while the label tells them
  otherwise, in the screen where they would look. The label now states the
  condition and says that the value shown is what applies.

- Three PHP test classes that no job executed now run in CI (#658).
  `Tests/E2E/TCA/` was in neither suite of `Build/FunctionalTests.xml`, and
  the two workflow tests directly under `Tests/E2E/` were in no suite at
  all — `Build/phpunit.xml` declares an `e2e` suite over that directory, but
  no `runTests.sh` selector invokes it (`-s e2e` runs Playwright). Verified
  rather than assumed: all three answered `No tests executed` before, and
  run now (15 + 11 tests). A test no job runs is worse than no test, because
  it reads as coverage — which is how a failing assertion sat in
  `TcaFieldCompletionTest` unnoticed.
  The parallel functional runner globs its directories separately, so
  `Tests/E2E/TCA` is added there too; without it the new suite would be
  silently skipped in that mode, exactly as the comment above that line
  warns.

- `TcaFieldCompletionTest` passes again. It flagged
  `tx_nrllm_configuration.preset_checksum` as label-less, which it is: the
  column is `type => passthrough`, written by the preset importer and never
  rendered by FormEngine, so a label would be a declaration nothing reads.
  Passthrough columns are now skipped by their TCA type rather than by name,
  so the rule holds for the next one instead of growing an exemption list.

- The skill block reaches a multimodal user turn (#645).
  `SkillInjectionService` recognised an array-shaped message as a user
  message only when its `content` was a **string**, so a conversation whose
  first user turn carries content as a list of parts had the block prepended
  to some later text turn — or, with no later text turn, not at all. Silently.
  Multimodal content is a supported input shape, not an accident:
  `MessageShaper::normalise()` converts only the exact 2-key string/string
  form into a `ChatMessage` and passes everything else through for the
  adapters to convert. The block is now prepended as a leading
  `{type: 'text'}` part, the shape every adapter reads
  (`ClaudeProvider::convertMultimodalContent()` translates it into Claude's
  own format). Existing parts keep their order and are never merged into,
  because a part may be an image.
  An associative content array is still not an injection site — prepending
  to it would produce a shape no adapter reads — so such a message is left
  for the next candidate.

- A composed skill block that finds no user message is logged instead of
  vanishing. The message list is still returned unchanged, since the block is
  never escalated into the system role, but skills carry instructions and
  constraints and "silently absent" is the failure mode that matters. A call
  with no skills stays silent — the warning marks a lost block, not every
  skill-less call.

- The conversation context budget counts the skill block (#625).
  `ConversationService` fitted the transcript and then dispatched into
  `LlmServiceManager::chatForConfiguration()`, which prepends up to 24 000
  bytes of skill block to the first user message — the fitted list and the
  sent list were different lists. A criteria-mode configuration has no model
  relation, so its window falls back to 8192 tokens, of which a full block is
  roughly 7 900 estimated tokens against a budget of 6 946 (8192 minus the
  1000-token response reserve minus the 3 % safety margin): the whole
  configuration class overran. `ContextWindowManagerInterface::fit()` takes an
  optional trailing `$injectedText` for payload that reaches the wire outside
  the message list, and the conversation path composes the block once and
  passes it. The injection stays where it is — the first user turn is the
  never-droppable head, so injecting before the fit would drop the entire
  history and still overflow. Known limit: a session opened without a
  configuration resolves the installation default inside the manager, so its
  block is still unaccounted for.

- **The approval of a write is fail-closed and bound to the turn that was
  reviewed** (ADR-132). Two defects on the same path:
  `AgentRunPersister::recordApproval()` swallowed a store error and
  `ResumeCoordinator::approve()` executed anyway, so a write could run with no
  record of who authorised it; and the stale-review digest existed only in the
  `AgentRunController`, so the Tool Playground could approve a turn it had never
  displayed. `recordApproval()` now returns `bool` (same shape as
  `recordStep()`), and `approve()` refuses to execute a turn declaring a write
  whose decision could not be recorded. The verified digest moved into
  `ApprovalDecision` and is compared — timing-safe — against the state loaded
  AFTER the resume claim, so a decision made on a turn a concurrent approval
  already replaced is refused as well. Read-only turns stay fail-soft
  (deliberately), and a denial still passes: it executes nothing, so refusing it
  would only leave the write pending. A refused decision RELEASES the run back
  to `WAITING_FOR_APPROVAL` — nothing runs, nothing settles, the operator can
  re-review and decide again. The playground's `awaiting_approval` payload and
  streaming event now carry `turnDigest`, and `resumeAction()` reads it back.
  **Breaking:** `ApprovalDecision`'s constructor takes a third argument,
  `?string $turnDigest`. It is optional in the signature for source
  compatibility but MANDATORY at runtime — a `null` is refused exactly like a
  wrong digest, so any third-party caller that constructs the decision itself
  must supply the digest of the turn it displayed or every approval will fail
  with `StaleApprovalTurnException`. `WaitingRunViewFactory::pendingTurnDigest()`
  and `WaitingRunViewFactory::turnDigestForRun()` are gone; the computation lives
  in the new `PendingTurnDigest` service, and the rendered card is the only
  carrier of the value. (Neither was tracked public API.)
  A run whose `suspended_state` is already unreadable is still refused BEFORE
  the resume claim, so it stays `WAITING_FOR_APPROVAL` with its state intact
  instead of being claimed and settled `FAILED` — the guarded terminal settle
  clears `suspended_state`, which would destroy the only copy a repair could
  work from. The decode after the claim remains and now covers only the race it
  is there for: the state CHANGED between the two reads and the row the claim
  won is the unreadable one.

- **An approver may only release a write they could run themselves** (ADR-133).
  A resumed turn executes under the run OWNER's identity (ADR-083, unchanged),
  but the approver was never checked against the tool they were releasing:
  `mayActOnRun()` grants the decision on the `agent_approve` grant alone, so a
  non-admin holding it could release an admin-only write that then ran with the
  owner's privileges — a confused deputy. `ResumeCoordinator::approve()` now
  resolves the APPROVER's live backend user and asks `ToolCallPolicy::decide()`
  about every pending call that declares a write; a denial refuses the release
  with `ApproverNotPermittedException` and RELEASES the run back to
  `WAITING_FOR_APPROVAL`, so somebody who does hold the permission can still
  decide it. A **service account may not release a write-declaring turn at
  all**: it has no backend-user uid and `hasGrant()` is false for it, so
  `decide()` would check only the `requiresAdmin` axis — refusing is the only
  fail-closed variant. Read-only turns and denials are unaffected (they execute
  nothing that needs the approver's authority), and no builtin declares a write
  today (ADR-122), so the shipped catalogue behaves as before. The module shows
  a new `runs.error.approverNotPermitted` flash; the playground answers 403 and
  re-signals `awaiting_approval`.

## [0.26.0] - 2026-08-06

### Added

- An editor-facing **AI Tasks** backend module in the Web area (ADR-131).
  Editors with the module permission AND the `Execute AI tasks` grant run
  prepared tasks (minus table-input tasks, whose record picker stays
  admin-only) through a slim surface without any management affordances;
  the approvals inbox is shared with the admin module and scopes
  visibility by actor — admins and `Approve suspended AI runs` holders
  see every run, everyone else only their own. Both ADR-130 grants are
  observable for the first time. The runs infobox now states the actual
  visibility rule instead of claiming to be admin-only.
- Capability grants for backend users (ADR-130). Two grants, assigned per
  backend group through TYPO3's own permission mechanism (`be_groups`
  access lists): `Execute AI tasks` opens the two task-execution AJAX
  endpoints to non-admins (bounded by the per-user budget), `Approve
  suspended AI runs` lets a granted user decide other users' suspended
  runs. Nothing changes for anyone until a grant is ticked; admins hold
  every grant implicitly. Grants live on `AiActorContext` — the door
  ADR-117 left open — and `backendUser()` gained an optional `$grants`
  parameter (additive; recorded in the API snapshot). The task module's
  management surface and a non-admin editing module are the committed
  follow-up milestone.
- Task execution enforces the executing user's budget (audit REC #4,
  closing the hook documented in `TaskExecutionService` since slice 13c).
  The controller passes the backend user's uid; the `BudgetMiddleware`
  pre-flights the per-user cap before the provider is paid and the
  recorded usage is attributed to that user. A denial surfaces as its own
  localized message instead of the generic failure text. Note: the task
  module is admin-only, so this can now block an administrator whose
  personal budget is exhausted — configuration limits applied before and
  still do.
- The `@api` surface (ADR-127) is frozen in `Tests/Unit/Api/api-surface.txt`:
  a snapshot test renders every marked class's declared public signatures and
  fails on an unintended change; the same pass asserts the closure rule —
  every type an `@api` signature mentions is `@api` itself.
- The wizard, JSON tasks and the LLM judge now use the structured-output
  pipeline (ADR-129). The wizard generates through strict-subset schemas
  (provider-enforced, locally validated, one repair round-trip) instead of
  scraping JSON out of prose; its generation configuration's skills and the
  budget middleware now apply, and a budget denial surfaces instead of
  degrading to the fallback answer. A task with `output_format: json` gets
  real JSON mode on every provider plus an explicit JSON instruction. The
  judge grader receives a schema-validated verdict. Schemas carry no
  numeric bounds — the existing clamps stay authoritative, so out-of-range
  numbers degrade gracefully instead of spending a repair round-trip.
- Every class states its API stability: `@api` for the callable surface
  (semver-covered, including every type its signatures mention), `@api`
  extension points for the interfaces third parties implement (no new
  abstract member within a major version), `@internal` for everything else.
  `Documentation/Api/Stability.rst` states the promise in consumer terms;
  ADR-127 records the rules. No runtime behaviour changes.
- Structured completions are enforced natively where the provider can
  (ADR-128). The pre-flighted schema rides along as
  `ChatOptions::withResponseSchema()` and each adapter emits its dialect:
  OpenAI/Groq/Mistral/OpenRouter send `json_schema` strict mode when the
  schema qualifies for it (JSON mode otherwise), Gemini sets
  `responseSchema` + `responseMimeType`, Ollama the `format` field, Claude
  a single forced tool whose input is the answer. Plain JSON mode
  (`completeJson()`) now reaches all seven providers instead of OpenAI
  alone. The local strict validation stays authoritative; the prompt
  instruction and repair round-trip are unchanged.
- Tools from an external MCP server can be used in an agent run. An
  administrator configures a server, imports the catalogue it advertises and
  enables individual tools; import is the only network call outside a run and
  happens on an explicit action, never because a page rendered. Each server
  declares what class of data its tools may see, and a server without that
  declaration supplies nothing rather than falling back to a default nobody
  chose. A remote tool always requires an administrator, counts as a write that
  is not replayed on a retry, and is never waved through the trust-zone gate in
  observe mode. The number of remote calls one run may make is bounded, because
  a remote call crosses the network while a backend user waits and nothing else
  limits how many a model asks for at once.

- `TranslationOptions::withTranslator()` forces a specific translator by
  identifier (e.g. `'deepl'`, `'llm'`) on `translateWithTranslator()` /
  `translateBatchWithTranslator()`, bypassing configuration-based resolution.
  Callers that already know which translator they want (e.g. having picked
  one via `TranslationService::findBestTranslator()`) previously had no way
  to act on that choice without pinning an entire `LlmConfiguration`. The new
  `$translator` constructor parameter is appended after the budget fields
  (`$beUserUid`/`$plannedCost`) rather than inserted before them, so a
  positional caller relying on those being the last two arguments is
  unaffected.

- `LlmTranslator::IDENTIFIER` — the translator registry identifier (`'llm'`)
  as a public constant, so a caller distinguishing "a specialized translator
  was selected" from "the universal fallback was selected" (e.g. after
  `TranslationService::findBestTranslator()`) doesn't have to hardcode the
  string.

- Translation and image generation can be tried from the backend. The test page
  gained two cards: translate a snippet with a chosen translator, or generate a
  single image with the OpenAI or the FAL service. Until now nothing in the
  backend reached these services — the Playground drives the agent runtime, and
  every "Test" button issues a plain chat completion — so an operator who
  configured a DeepL or FAL identifier had no way to find out whether it works
  short of writing consumer code. A missing credential is reported as such and
  names the Extension Configuration, rather than surfacing as a generic
  failure. Nothing is stored: the translation is text, the image is rendered
  from what the provider returned and is gone on reload. Taking an image into
  the file storage remains the consuming extension's job. See ADR-118.
- `ImageGeneratorInterface`, the one call `DallEImageService` and
  `FalImageService` have in common. Their `generate()` signatures differ beyond
  the prompt and stay that way; the interface serves callers that want the
  service's own defaults, and makes the two mockable.

- A long conversation now shortens instead of failing. `ConversationService`
  replays the whole history on every turn, so it was the one path that grew
  without bound until the provider refused it. It is now bounded against the
  model's context window, the same mechanism the agent loop already used: the
  oldest exchanges drop out of what is sent, while the system prompt, the
  opening exchange and the newest turn always survive.

  The stored history is never shortened — it is the audit record. What the model
  actually saw is recorded separately, as a count of dropped turns on the user
  row of each turn (`tx_nrllm_ai_session_message.dropped_turns`). NULL there
  means no fit was evaluated, 0 means it ran and kept everything. Without that
  a reader could not tell why an answer ignored an earlier turn. Run
  `extension:setup` or the Database Analyzer for the new column; no data
  migration is involved.

  When even the shortest permissible transcript does not fit, the request is
  sent anyway and a warning is logged. The estimate errs high on purpose, so
  this often succeeds; when it does not, the provider's own error is what the
  caller would have got before. See ADR-121.

### Changed

- **`netresearch/nr-vault` is now required at `^0.14.0`** (was `^0.13.0`). 0.14
  extends `VaultServiceInterface` with `retrieveForFrontend()`,
  `assertDeletable()` and `setEnabled()`, adds `$includeDisabled` to `list()`
  and removes `clearCache()`. No production class here implements that
  interface, so only the in-memory test double changed. Operators upgrading a
  site: 0.14 replaces nr-vault's admin-only model with grantable operation
  permissions — backend users who reach an API key through nr-llm need
  `tx_nrvault:secret.use`, and `secret.create` to store one. See nr-vault's
  0.14.0 migration notes.
- **BREAKING for external `completeStructured()` callers:** the schema is now
  validated against a named strict subset (ADR-126). Every subset keyword —
  enum, pattern, bounds, `oneOf` and friends — is enforced on the response,
  and a schema carrying unknown keywords (notably `$ref`) is rejected up
  front with its own error code, before any provider call. Annotations
  (`description`, `format`, `$schema`, …) stay accepted. The tool-input gate
  and the evaluation grader are unchanged. No in-repo caller is affected.

- OpenRouter's model routing lives in its own class
  (`Provider/OpenRouter/ModelRouter`), the first per-adapter collaborator
  (ADR-125). Same strategies, same keyword heuristics, same fallbacks; a call
  that names its model explicitly still triggers no catalogue fetch. Purely

- The byte caps on tool output live in their own class
  (`Service/Tool/ToolResultBounder`): UTF-8 coercion plus the independent
  content and artifact bounds, moved verbatim out of the agent loop. The loop
  still applies them at its single invoke seam; the bounder is a defaulted,
  non-nullable collaborator, so no wiring can leave the caps absent. Purely
  internal.

- Model discovery is split into one discoverer class per provider
  (`Classes/Service/SetupWizard/Discovery/`); `ModelDiscovery` remains as the
  facade with an unchanged interface and unchanged behaviour, including each
  provider's fallback policy and result order. Purely internal — nothing to
  reconfigure.

- The service manager's per-configuration call planning (model resolution,
  adapter choice, effective options) and its pipeline-metadata builders live in
  two collaborators (`ConfigurationCallPlanner`, `CallMetadataFactory`) —
  ADR-059's stage-2 seams, moved verbatim. The public API, the middleware
  metadata keys and their union semantics are unchanged. Purely internal.

- The agent loop's tool gate is no longer something a wiring can omit. The
  composite tool-call policy is a required constructor argument on
  `ToolLoopService`, the per-configuration allow-list resolver is gone, and the
  input schema validator is defaulted rather than optional. An absent policy
  used to fall through to a narrower legacy chain with no trust-zone axis — a
  weaker gate that nothing made visible. That chain is deleted, and with it the
  resolver, which only ever ran inside it and whose check the policy performs
  itself. The availability service also leaves the constructor: nothing in the
  loop read it once the chain was gone.

  No `Null` gate implementation was written — an allow-all one would have been
  weaker than the `null` it replaced, which is the failure mode the change
  exists to remove. Tests construct the real policy instead. Doing so revealed
  that fixtures passing a provider-less configuration were relying on a gate
  that was never wired: such a configuration fails closed to the external trust
  zone, so a real run withholds tools above the editor-content class. See
  ADR-120.

- The model backend controller no longer carries the provider round trips.
  Probing a model and discovering what a provider offers moved into
  `ModelTestController` and `ModelDiscoveryController`; `ModelController` keeps
  the record list and the state toggles. The three AJAX routes keep their
  identifiers and their paths, so nothing in the backend UI or in a consuming
  extension's route lookup changes — only the class behind the route does. A
  consumer calling one of the three action methods directly on
  `ModelController` has to call it on the new controller instead. Same split by
  request pathway as ADR-027.
- The agent runtime no longer carries the queued-request serialisation. Turning
  an `AgentRunRequest` into the JSON stored on a queued run row, and reading it
  back, moved into `AgentRunRequestCodec`. The two directions have to agree
  field for field — including the budget and idempotency values that
  `ToolOptions::toArray()` drops and the codec therefore carries out of band —
  and that agreement is now stated in one class and tested directly rather than
  inferred from a run. `AgentRuntime` loses its `SkillRepository` and
  `PromptSnippetRepository` constructor arguments, which only the serialisation
  used; the codec takes them instead. Consumers use `AgentRuntimeInterface` and
  are unaffected. First step of the runtime decomposition on the roadmap.
- What becomes of a failed queued run moved out of the agent runtime into
  `QueuedRunFailureRecovery`. Four independent conditions can each force a
  dead-letter instead of a retry — a non-retryable error class, a
  non-idempotent write fenced in flight, an exhausted requeue budget, and a
  lost claim on the row — and the order between them is the whole of the
  behaviour, which is easier to review in a class named after the decision than
  inside the run loop. The retry budget and the backoff stay `AgentRuntime`
  constants; only the decision reading them moved. Second step of the runtime
  decomposition.
- Driving a run from its first round to a settled outcome moved into
  `AgentRunExecutor`. This is the lifecycle ladder: the catch order ADR-084
  makes a hard guarantee, ADR-103's cancellation probe, ADR-104's lease
  heartbeat, ADR-111's write fence and fail-closed audit. It no longer knows
  where a run came from — a request, a claimed queue row and a resumed
  suspension all reach it as a handle, a trace and a closure producing the next
  tool-loop result, so the ordering guarantees hold identically on all three
  paths and can be exercised without a queue row, a resume claim or a provider.
  The two resume paths, which previously repeated trace-then-context-then-ladder
  each in their own method, now share one entry point that fixes that order in
  one place. Third step of the runtime decomposition.
- Putting a run on the queue and picking it back up in a worker moved into
  `QueuedRunCoordinator`. The two halves are one protocol and only make sense
  together: what `enqueue()` stores is what `runQueued()` has to be able to
  claim, position and rehydrate, and both are fail-closed in the same direction
  — a queued run that cannot be stored, dispatched, positioned or rehydrated is
  settled rather than left as an orphan a worker would later find in an
  impossible state. Fourth step of the runtime decomposition.
- Picking a suspended run back up moved into `ResumeCoordinator`. An approval
  and a submitted input follow the same claim protocol, and the order in it is
  the safety property: probe, win the atomic claim, then re-resolve the
  event-stream position from a fresh row because the claim moved it. The one
  deliberate divergence — a submitted input is validated against the tool's
  declared schema before anything is claimed, so a rejection leaves the run
  resumable — is now visible as a divergence inside one class instead of as a
  difference between two long methods. Fifth step of the runtime decomposition.

  `AgentRuntime` is now 266 lines, down from 1218. What remains is the
  interface contract, the published constants, the retry predicate and
  delegation; every algorithm lives in a class named after it.

### Removed

- **Breaking:** the backend capability permissions are gone —
  `CapabilityPermissionService`, `CapabilityPermissionServiceInterface`, the DI
  alias, the `customPermOptions` registration and the developer guide that
  described them. A consumer injecting either class must drop the dependency;
  nothing inside the extension called them.

  Every backend group record showed eleven checkboxes named after the model
  capabilities. They looked like an access control and changed nothing: ADR-023
  shipped the registration and the check primitive deliberately without gating
  any call, and the follow-up never came. Enforcing them was rejected rather
  than deferred again — streaming bypasses the pipeline so one capability would
  be unenforceable by construction, the check returns "allowed" when no backend
  user is present so a queued run would pass where the synchronous one failed,
  and every nr_llm module is admin-only, so the setting would only ever affect
  third-party consumers. See ADR-117.

  Ticked values stay in `be_groups.custom_options` as inert strings and are
  never read again. Access control is unchanged: the gate that works is the
  per-configuration `allowed_groups` relation.

### Fixed

- `DeepLTranslator` sent `preserve_formatting` as the string `"1"`/`"0"` in a
  JSON request body. DeepL's `/v2/translate` accepts that string form only on
  the classic form-encoded API (`PreserveFormattingOptionStr`); over JSON it
  expects a genuine boolean (`PreserveFormattingOption`) and rejects the
  string with `{"message":"Value for 'preserve_formatting' not supported."}`.
  Since `TranslationOptions` defaults `preserveFormatting` to `true`, this
  affected the specialized-translator path on effectively every call that
  reached DeepL with default options, not just callers who opted into
  formatting preservation explicitly. Both payload builders now pass the
  native `bool` through unchanged; verified against the live API.
  `split_sentences` is intentionally left as the string cast — DeepL's schema
  has no boolean variant for it in either request-body form
  (`SplitSentencesOption` is `'0'|'1'|'nonewlines'` for both).

- `LlmTranslator::getPriority()` returned `100`, higher than
  `DeepLTranslator`'s `90`. Per the "higher priority sorts first" contract
  on `TranslatorInterface::getPriority()`, that put the universal LLM
  fallback ahead of every specialized translator in the tagged iterator —
  and since `LlmTranslator::supportsLanguagePair()` always returns `true`,
  `TranslatorRegistry::findBestTranslator()` always returned it first,
  regardless of whether a specialized translator (DeepL) was actually
  available. Lowered to `-1000` so the fallback sorts last, as its name
  implies.

- `DeepLTranslator::supportsLanguagePair()` rejected `'auto'` as a source
  language — it isn't in `SUPPORTED_SOURCE_LANGUAGES` and
  `normalizeLanguageCode()` doesn't map it to a real code, so the check
  always failed and DeepL could never be selected by
  `TranslationService::findBestTranslator($sourceLanguage, ...)` for a
  caller doing source-language auto-detection. `'auto'` (case-insensitive)
  and `''` are now treated as "any source is fine" — DeepL already
  auto-detects whenever `source_lang` is omitted from the actual translate
  request, so this only affects the selection check, not the request
  itself. `TranslatorInterface::supportsLanguagePair()`'s docblock now
  documents this as part of the contract for other implementations.
- A requeued agent run no longer inherits the write fence of its previous
  attempt. The requeue cleared the worker claim and the lease but left
  `pending_effect` standing, so a later failure could be judged against a write
  that was no longer running — and a standing non-idempotent write dead-letters
  a run whatever its retry budget says. Narrow but reachable: a step naming a
  tool the registry no longer knows resolves fail-closed to non-idempotent, so
  a tool removed or renamed between attempts stamps the fence for real. See
  ADR-122.

- A configuration preset that cannot be imported now says what to do about it,
  and no longer renders a disabled button that looks exactly like the working
  one. Both branches used `btn btn-primary btn-sm` with the same "Import" label
  and the same download icon; the only difference was a `disabled` attribute
  and a tooltip, so an inert control was indistinguishable from a broken one —
  clicking it did nothing, by design, with no visible explanation.

  "Not satisfiable — missing: capabilities: chat, vision" also stated the
  diagnosis and left the operator to guess the cure. The preflight now
  distinguishes four cases from the records already present and names the
  action for each: a matching model exists but is switched off (activate it,
  with the model named); no model declares the capabilities (add one to a
  configured provider, or tick the capability on a model that has it, with the
  providers named); no provider is configured at all; or the capabilities are
  covered and a secondary requirement rules every model out. The first three
  link to the module that fixes them.
- A configuration in criteria mode can be tested again. The Test button
  resolved the model only through the direct relation, which criteria-mode
  records do not have (`model_uid = 0`), so it answered "Configuration has no
  model assigned" for a configuration that resolves and runs at call time —
  including every configuration created by a preset import. It now resolves
  through `ModelSelectionService`, the same path the runtime uses, which
  returns the directly configured model unchanged for fixed-mode records.
- The Test button on a model record no longer sends a chat prompt to a model
  that cannot answer one. A DALL-E or text-to-speech record got a chat
  completion, the provider rejected it, and the admin was shown "provider
  rejected the test request" — which says nothing about the model. The probe
  is now chosen from the record's declared capabilities: a chat-shaped model
  is prompted as before, an embedding model is embedded and reports the vector
  dimensions, and a model whose capabilities are served by the specialized
  services is not called at all. Those authenticate with the Extension
  Configuration rather than the provider record, so testing them from here
  would verify a different credential than the record declares; the message
  says so and points at the LLM test page. A record with no declared
  capabilities keeps the chat probe — the field is optional and routinely left
  empty.

## [0.25.1] - 2026-07-27

A translation fix reported from the field, plus Extension Configuration
settings that were unreadable or unsettable.

### Added

- Architecture tests for the horizontal module seams ADR-090 names. The
  specialized and tool/agent modules may no longer depend on each other in
  either direction, the guardrail module may depend on neither, and nothing
  outside the backend package may depend on controllers or dashboard widgets.
  Calls in the invoking direction stay allowed, since that is how the guardrail
  pipeline runs. ADR-090 kept these boundaries as a review responsibility and
  called extending phpat to cover them part of the split-readiness work;
  wrong-way coupling now fails CI. All four rules pass against the current tree
  without a baseline.

### Fixed

- Translation no longer requires a global default configuration.
  `translateForConfiguration()` auto-detects the source language when none is
  given, but the detection sub-call went through the default-resolving `chat()`
  entry point instead of the configuration the caller had passed. An instance
  with no configuration marked as default therefore failed with `No default LLM
  configuration found` even though a configuration was supplied explicitly. The
  configuration is now threaded through detection. Reported in #520, fixed in
  #524.
- `privacy.retention.governance` is now declared in `ext_conf_template.txt` and
  documented. The retention window added for governance events in 0.25.0 was
  read by the purge commands but had no Extension Configuration field, so the
  category silently fell back to the global `privacy.retentionDays` and the
  operator could neither see nor set it. A drift guard now asserts that every
  `PrivacyDataCategory` has both a template field and a documentation entry.
- Seven Extension Configuration settings showed a description truncated
  mid-sentence. TYPO3 splits an `ext_conf_template.txt` comment on `;` before
  splitting the label from its description, so a semicolon inside a label cuts
  everything after it — the DeepL identifier, minimum skill trust level,
  health-aware fallback, tool data-class enforcement, content privacy level and
  default retention window all lost part of their explanation in the Install
  Tool. A test now fails on a semicolon in any label.

## [0.25.0] - 2026-07-24

Backend dashboard widgets for the Agent Runtime, plus a queryable governance
audit trail.

### Added

- Agentic and telemetry dashboard widgets on existing data (no schema change):
  Agent runs by status (doughnut), Runs awaiting approval (count), Agent run
  outcomes / termination reasons (bar), and request success-rate + average
  latency (from `tx_nrllm_telemetry`). New read aggregates on
  `AgentRunRepository` (`countByStatus` / `countByTerminationReason` /
  `countInStatus`) and `TelemetryRepository` (`successRatePercent` /
  `averageLatencyMs`).
- Governance audit table `tx_nrllm_governance_event` (append-only) and the
  widgets it powers: governance blocks over time, tool denials by reason, and
  tool usage by name. Guardrail verdicts, tool-gate denials and provider
  content-filter blocks are now recorded (via `GuardrailMiddleware` and
  `ToolLoopService`) instead of only being reflected on an agent run — making
  blocked/flagged decisions and per-tool usage queryable.
- Retention coverage for the new table: `PrivacyDataCategory::GOVERNANCE`,
  `nrllm:governance:purge`, and `PurgePrivacyDataCommand` wiring.

## [0.24.0] - 2026-07-23

A focused hardening release for the Agent Runtime: identity and authorization,
queue delivery idempotency, fail-closed tool enforcement, and encryption of
queued/suspended state at rest.

### Security

- Agent-run identity and authorization (ADR-083/091/110): every stateful agent
  entry point now carries an explicit `AiActorContext` instead of reading the
  ambient `$GLOBALS['BE_USER']`, and authorizes it fail-closed — a run UUID or
  session UUID alone never suffices. Tools authorize against an explicit
  `ToolExecutionContext` resolved to the acting backend user, so a run authorizes
  identically synchronously and in a queue worker. Service accounts are limited
  to declared scopes and fail closed with none.
- Queue delivery idempotency (ADR-111/112): tools declare a `ToolEffect`
  (read-only / idempotent-write / non-idempotent-write). A writing tool's audit
  step is fail-closed, and a run reaped or failed mid non-idempotent-write is
  dead-lettered rather than retried — so an at-least-once retry never repeats a
  write that already ran once.
- Tool data-class enforcement is fail-closed and on by default (ADR-113/115): the
  trust-zone tool gate observes only on an explicit `observe`; a missing,
  malformed or unreadable setting now enforces. New installs enforce by default;
  existing installs are pinned to `observe` by an upgrade wizard so the change
  does not silently strip tools from a working setup.
- Agent run state encrypted at rest (ADR-114): the queued request and suspended
  transcript in `tx_nrllm_agentrun` are encrypted via nr-vault's managed-key
  envelope encryption (rotatable master key, per-column AAD). Rows written before
  this landed still rehydrate (no data migration).

### Changed

- **BREAKING** — Actor-context runtime surface (ADR-083): `AgentRuntimeInterface`
  `approve()`, `submitInput()`, `cancel()`, `status()` and `events()` take a
  required `AiActorContext` first parameter; `ToolInterface::execute()` takes a
  required `ToolExecutionContext`; `AgentRunPersister::recordStep()` returns
  `bool` (was `void`). In-tree callers are updated; out-of-tree consumers of
  these public surfaces must adapt.
- **BREAKING** — Per-configuration guardrail policies (ADR-106): `GuardrailInterface`
  and `InputGuardrailInterface` (the public `nr_llm.guardrail` /
  `nr_llm.input_guardrail` extension points) gained two methods via a shared
  `GuardrailIdentity` parent — `getIdentifier()` (a stable slug) and
  `isMandatory()`. An out-of-tree guardrail must implement both; input and
  output classes sharing a concept must return the same identifier and the same
  `isMandatory()` value (the container fails closed on disagreement). See the
  ADR-106 *Upgrading* note.

### Added

- Agent-loop context-window management (ADR-107): an optional
  `ContextWindowManager` keeps the tool loop's growing transcript within the
  model's context window by dropping the oldest whole tool-call turns —
  preserving the tool-call/tool-result pairing, the leading system/task
  messages and the newest turn — before each provider send. The token estimate
  errs high (a content-class-aware char heuristic that counts dense JSON/tool
  payloads more heavily, calibrated up against real usage), so it never
  under-prunes into an overflow. When even the pruned floor exceeds the window
  no request is sent: the run ends on the new non-retryable
  `AgentRunTerminationReason::CONTEXT_TRUNCATED` instead of a misclassified
  provider 4xx. Absent the collaborator (lean wiring) the loop is unchanged.
  Streaming is out of scope.
- Per-configuration guardrail policies (ADR-106): an `LlmConfiguration` can now
  select which OPTIONAL guardrails apply via a new `allowed_guardrails` field;
  MANDATORY guardrails (secret redaction) always run and are never selectable.
  The selection is honoured consistently on the output (`GuardrailMiddleware`),
  input (`InputGuardrailScreener`) and streaming (`StreamingDispatcher` — live
  redaction and end-of-stream audit) paths. Default-secure: an untouched
  configuration (empty selection) runs all guardrails exactly as before, and no
  selection value — empty, partial, unknown, or all-unknown — can drop a
  mandatory guardrail on any axis. The `provider-content-filter` guardrail is
  optional (it enforces the provider's own policy block, not secret leakage);
  secret redaction is mandatory. The TCA picker lists only optional guardrails,
  discovered from the registry. Schema: `allowed_guardrails` (additive,
  defaulted). New `GuardrailIdentity`, `GuardrailRegistry` (public, fail-closed
  on cross-side mandatory disagreement) and `GuardrailPolicyResolver`.

- Typed user-input suspension (ADR-105): a tool may implement the new
  `RequiresInputInterface` marker to declare an input schema and suspend the
  agent run WAITING_FOR_INPUT until the user supplies typed data — the input
  sibling of the ADR-084 approval flow. `AgentRuntimeInterface::submitInput()`
  validates the submission against the tool's schema BEFORE claiming the run
  (an invalid submission is rejected without consuming the claim, so it stays
  resubmittable), records an `INPUT` audit event, overlays the validated values
  onto the target tool's arguments (bounded to the schema-declared keys so
  neither the model nor the user can smuggle a value into the other's field),
  and resumes the loop. The playground exposes it at
  `POST /nrllm/tool/submit-input` (admin-gated; invalid input → 422 while
  re-signalling `awaiting_input`). Fail-closed throughout: a degenerate schema
  is treated as corruption (never "accept anything"), a tool may not be both
  approval- and input-gated (rejected at registration), and an unstorable
  suspension fails as `SUSPEND_FAILED`. `AgentRunOutcome` gained
  `AWAITING_INPUT`, `AgentEventKind` gained `INPUT`,
  `AgentRunRepositoryInterface` gained `suspendRunForInput()` and
  `claimForResumeFromInput()`, and `ToolLoopServiceInterface` gained
  `resumeWithInput()`. No schema change — the input schema rides inside the
  existing `suspended_state`.
- Worker heartbeat, stale-run reaper, retry and dead-letter (ADR-104): a queue
  worker now renews its lease at every step boundary; if the renewal fails
  (the run was reclaimed) it stops without settling — the run belongs to its
  new owner (`AgentRunOutcome::LEASE_LOST`). The new schedulable
  `nrllm:agent:reap` command finds RUNNING runs whose lease has expired (a
  dead worker) and either requeues them for another worker or, once the requeue
  budget is spent, dead-letters them; both mutations re-check staleness inside
  the UPDATE so a merely slow worker is left alone. A queued run that fails is
  classified through the `FailureClassifier` (extended so an exhausted fallback
  chain classifies by its most recent attempt): a non-retryable class
  dead-letters immediately (`AgentRunTerminationReason::NOT_RETRYABLE`), a
  retryable one is requeued with an exponential backoff `DelayStamp`
  (`AgentRunOutcome::REQUEUED`) until the budget is spent
  (`RETRIES_EXHAUSTED`). Dead-lettering stays on the existing FAILED status +
  reason axis — no new status, purge/retention untouched. Real backoff needs
  the doctrine transport (which honours the delay); the sync transport retries
  in-process, bounded by `AgentRuntime::MAX_REQUEUES` (3). Schema:
  `requeue_count`. `AgentRunRepositoryInterface` gained `renewLease()`,
  `requeue()`, `findStaleRunning()`, `requeueStale()` and `deadLetterStale()`.
- Cooperative cancellation (ADR-103): `nrllm:agent:cancel` (and any
  `AgentRuntimeInterface::cancel()` caller) now also stops an in-flight loop at
  its next step boundary — after the current provider response or tool
  execution, before the next one — instead of letting it run to completion
  with a discarded outcome. The boundary step stays on the audit stream; the
  run surfaces as the new `AgentRunOutcome::CANCELLED` (playground:
  `status: 'cancelled'` / `cancelled` stream event). The tool loop itself
  stays persistence-unaware; the probe lives in the runtime's trace hook.
- Queued agent runs (ADR-102): `AgentRuntimeInterface::enqueue()` persists a
  QUEUED run carrying its serialised request and dispatches a wake-up message
  on the TYPO3 message bus; `runQueued()` — behind the new
  `AgentRunQueuedMessage` handler — atomically claims the row (exactly one
  worker wins; a run cancelled while queued is unclaimable), rehydrates the
  request and drives the same fail-closed lifecycle as `run()`. On the default
  synchronous transport the run executes in-process; routing the message to the
  core doctrine transport plus `messenger:consume` makes it genuinely
  asynchronous — batch runs, review queues and scheduled agent work poll via
  `status()`/`events()`. Fail-closed on every seam: no orphaned QUEUED rows
  (a failed dispatch settles the row), no stranded RUNNING rows (rehydration
  failures settle the claimed run). Schema: `queued_request` (privacy-stripped
  from `status()` like the suspended state), `claimed_by`, `lease_expires`
  (worker lease, groundwork for the stale-run reaper).
  `AgentRunRepositoryInterface` gained `enqueueRun()` and `claimQueued()`.
- `AgentRuntimeInterface` (ADR-101): the agent-run lifecycle — begin, execute,
  persist, suspend for approval, approve/deny, cancel, event polling, status —
  as one public, fail-closed application service. The tool playground is now a
  UI adapter over it; scheduler tasks, queue workers and downstream extensions
  get the identical tested lifecycle instead of re-assembling loop + persister.
  Operator decisions are persisted as a new `approval` event
  (`AgentEventKind::APPROVAL`), a resume continues the event stream at
  `MAX(sequence)+1` (refused fail-closed when the position is unavailable), a
  failed re-suspension now fails the run on every path instead of promising an
  impossible resume, and `status()` never exposes the raw suspended transcript.
  Cancellation is now a real fence: a cancelled run can no longer be
  resurrected into the approval queue by an in-flight suspension
  (`suspendRun` became a guarded transition).
  **Breaking:** `ToolPlaygroundController`'s constructor takes the runtime
  instead of `ToolLoopService`/`AgentRunPersister`;
  `AgentRunPersister::resumeHandle()` returns `?AgentRunHandle`;
  `AgentRunRepositoryInterface` gained `maxEventSequence()` and
  `suspendRun()` returns `bool`.
- Specialized usage (images, characters, audio seconds) is now recorded by the
  pipeline through tagged `UsageMetricsExtractor`s instead of each service
  writing to the usage table itself (ADR-100). A service attaches a
  `SpecializedUsageIntent` before dispatch; the matching extractor (one per
  service, matched on operation and provider) reads it with the raw response and
  `UsageMiddleware` writes the row — one recorder for every AI call. The recorded
  rows are unchanged. DeepL's language-detection sub-call and the metadata calls
  set no intent and so record nothing (the double-count guard is now structural).
- The specialized HTTP egress fails closed (ADR-099): a provider call that
  dispatches without wrapping in `runLifecycle()` now throws a `LogicException`
  instead of silently spending against the provider with no telemetry, circuit
  breaker or usage. DeepL's `detectLanguage()` (a billable translate call) now
  routes through the pipeline too, and its `getUsage()` / `getGlossaries()`
  metadata lookups run under the new `ProviderOperation::Metadata` — observable
  and circuit-breaker guarded, labelled honestly rather than as a translation.
- The specialized services now screen their prompt through the input guardrails
  before it leaves the process (ADR-098): DALL·E (`generate` /
  `generateMultiple` / `edit`), FAL (`generate` / `generateMultiple`), TTS
  (`synthesize`) and DeepL (`translate` / `translateBatch`) run the same
  screening a chat prompt gets — a REDACT verdict rewrites the text that is sent,
  a DENY / REQUIRE_APPROVAL throws before any spend. `InputGuardrailScreener`
  gained `screenText(string)` for the single-string send path. Whisper is out of
  scope (its payload is audio, not a prompt). `AbstractSpecializedService` gained
  a required `InputGuardrailScreener` constructor parameter (**breaking** for a
  subclass or manual construction). With no input guardrails configured this is a
  pass-through — no behaviour change.
- `FailureClass` and `FailureClassifier` (ADR-095): one shared taxonomy behind
  the retry, circuit-breaker and streaming-retry decisions, which had each kept
  a private `instanceof` ladder that drifted. A 5xx is now classified as a
  provider-side fault.
- `SpecializedServiceException::getStatusCode()` exposes the upstream HTTP
  status the error carries (0 for a transport failure), so the specialized
  failures can be classified once they reach the shared pipeline.

- Tool egress is governed by a data classification instead of denylists alone:
  every tool has a `ToolDataClass` (from `publicContent` up to
  `secretAdjacent`), every provider declares a `TrustZone` (`local`,
  `privateHosted`, `externalEu`, `externalGlobal`) implying a ceiling, and the
  new public `ToolCallPolicyInterface` decides — registered, enabled, permitted,
  within the configuration's groups, within the ceiling — returning a typed
  reason instead of a silent absence (ADR-094).
  **Ships in observe mode**: `tools.dataClassEnforcement = observe` logs what
  enforcement would do without removing anything. Run the
  "Declare a trust zone for existing LLM providers" upgrade wizard and perform a
  database compare after upgrading; an un-stamped provider resolves to the
  strictest zone.
- `AgentRunTerminationReason` records **why** an agent run ended — completed,
  iteration cap, exhausted budget, policy denial, denied approval, provider
  failure or cancellation — in a new `termination_reason` column. A budget stop
  and an iteration cap were previously indistinguishable: both are completed
  and truncated (ADR-092).
- `nrllm:agent:cancel <uuid>` retires a run that is stuck queued, running or
  awaiting a decision. `CANCELLED` is now a state runs actually reach.
- `AiActorContext` — an explicit caller identity (backend user, service account
  or anonymous) for the stateful entry points, so a queue worker can act for the
  user who queued the work instead of inheriting the ambient backend user
  (ADR-091).
- `LlmServiceManagerInterface::chatForConfiguration()`, the message-list
  counterpart of `completeForConfiguration()`.
- `ConfigurationResolver::getActiveByIdentifierForActor()` evaluates activity
  and BE-group restrictions against a passed actor instead of
  `$GLOBALS['BE_USER']`.
- `AiSessionRepositoryInterface::appendMessageAtNextSequence()` allocates a
  message sequence race-free.
- Per-category data retention: `privacy.retention.conversation`,
  `.agentRun`, `.approval`, `.telemetry`, `.evaluation` and `.skillAudit`
  override the global `privacy.retentionDays` window, so conversation
  transcripts can expire long before telemetry does (ADR-064).
- `nrllm:privacy:purge` now covers **every** content-bearing table:
  conversation sessions (`tx_nrllm_ai_session`,
  `tx_nrllm_ai_session_message`) and agent runs (`tx_nrllm_agentrun`,
  `tx_nrllm_agentrun_event`) join evaluation results, the skill audit and
  telemetry. It reports the window and the row count per category.
- `AgentRunRepositoryInterface::purgeUnfinishedOlderThan()` reaps runs that
  never reached a terminal status on the separate, longer `approval` window.
- Administration guide "Data retention & purge"
  (`Documentation/Administration/DataRetention.rst`).

### Changed

- All five specialized services — DALL·E, FAL, Whisper, TTS, DeepL — dispatch
  through the shared middleware pipeline (ADR-097): each call now writes a
  telemetry row with a correlation id and is guarded by the provider circuit
  breaker, like a chat call. `AbstractSpecializedService` gained a required
  `MiddlewarePipeline` constructor parameter (**breaking** for a subclass or
  manual construction). Budget enforcement and usage recording are unchanged.

- The middleware pipeline's configuration moved from a separate parameter onto
  the call context: `MiddlewarePipeline::run(context, terminal)` and
  `ProviderMiddlewareInterface::handle(context, next)` no longer take a separate
  `LlmConfiguration`; it travels on `ProviderCallContext`, which gained a
  nullable `configuration` plus `provider`/`model`/`configurationIdentifier`
  strings and `for()`/`forConfiguration()`/`forService()` factories. This lets a
  caller without an `LlmConfiguration` entity (a specialized image/speech/
  translation service) drive the same pipeline. No behaviour change on the chat
  path. `ProviderOperation` gained the specialized cases. **Breaking** for a
  downstream custom middleware or a direct `run()` caller (ADR-096).

- A provider 5xx now triggers fallback to the next configuration and counts
  towards opening the provider's circuit breaker (ADR-095). Previously only a
  connection error and a 429 did, so a provider returning 500 repeatedly neither
  failed over nor tripped — the two "this provider is unhealthy" mechanisms both
  ignored the signal.
- **Breaking:** the specialized image/speech/translation services throw
  `ServiceQuotaExceededException` on HTTP 429 instead of the generic
  `ServiceUnavailableException`, so a rate limit is distinguishable from an
  outage. Both extend `SpecializedServiceException`; a catch on the base class is
  unaffected (ADR-095).

- **Breaking (tool contract):** the per-configuration tool gate — the skills'
  declared allow-list intersected with `allowed_tool_groups` — is applied inside
  `ToolLoopService` instead of in the tool playground. Every consumer of the
  published `ToolLoopServiceInterface` is now subject to it; previously only the
  playground was, so a downstream caller received the full globally-enabled set
  (ADR-093). The playground's own behaviour is unchanged.
- `get_tca` routes its table access through the shared `TableReadAccessService`
  like its sibling `get_full_tca`, and therefore no longer describes the
  extension's own or `nr_vault`'s tables — to anyone, administrators included.
  It previously checked `tables_select` directly, which every admin passes.
- The `rag` tool group declares a `configured_endpoint` egress scope and
  `SolrSearchBackend` validates its assembled URL against the configured host
  (http(s) only, no credentials in the URL, exact host:port). The policy
  previously claimed the group could not egress at all while the backend was
  issuing HTTP requests — an audit gate, not a new confidentiality boundary,
  since the host was always operator-supplied (ADR-093).
- A guardrail stop is recorded as a policy outcome (`policy_denied`, or
  `approval_denied` when an approval was required and never obtained) instead
  of as a provider failure, so a denial can no longer be mistaken for an outage
  in the run table (ADR-092).
- An agent run can no longer be settled twice: `finishRun()` transitions only
  non-terminal runs and reports whether it did. A late settle — for instance
  the streamed path's `finally` block after a client disconnect — previously
  overwrote a finished run's totals and error class.
- The playground now fails a run whose approval state could not be stored
  instead of answering "awaiting approval". An approval-gated tool is
  side-effecting; promising a resume that cannot happen is worse than an error.
- **Breaking:** `ConversationServiceInterface::startSession()` and `send()` take
  a leading `AiActorContext`. A session uuid is no longer sufficient to continue
  a conversation: the actor must own the session, be an administrator, or be a
  service account (ADR-091). Previously any caller holding a uuid could read and
  continue another backend user's conversation.
- A conversation turn now runs against the configuration the session was opened
  with, resolved fresh on every turn. Previously the stored identifier was never
  read and every turn silently used the installation default — a different
  model, budget and guardrail set than the session started with. A deactivated
  or newly restricted configuration now stops the session instead of falling
  back.
- Conversation turns are attributed to the acting backend user, so per-user
  budgets apply to conversations as they do to one-shot completions.
- **Schema:** `tx_nrllm_ai_session_message` gets a UNIQUE key on
  `(session, sequence)` and `tx_nrllm_ai_session` a UNIQUE key on `uuid`. An
  installation that already produced colliding rows through the sequence race
  must resolve those duplicates before the database analyzer can apply the
  index.

- Persisted agent-run steps follow the central privacy level. At the default
  metadata level the stored payload keeps timings, tokens, cost, tool names and
  sizes but no prompts, tool arguments, tool results or raw provider bodies;
  `redacted` masks them; `full` stores them verbatim. The live playground trace
  is unaffected — it renders from memory.
- `AgentRunRepositoryInterface::purgeOlderThan()` deletes only **terminal**
  runs. Previously a purge by age could delete a run suspended for a human
  approval, destroying work in flight together with its resumable state.
- `nrllm:session:purge` and `nrllm:telemetry:purge` take their default window
  from the central privacy policy instead of a hardcoded 30 days.
- Session and agent-run purges delete in chunks of 500 instead of building one
  unbounded `IN()` list on a long-neglected installation.

### Fixed

- `DeepLTranslator` now runs a budget pre-flight on `translate()` and
  `translateBatch()`. It was the last paid external call with no cap at all;
  `TranslationService` threads `plannedCost` and `configuration` through to it
  alongside the already-threaded `beUserUid` (ADR-078, amended).
- `FalImageService` passes the caller's configuration identifier into its budget
  check, so per-configuration caps apply to it and not only the per-user cap —
  it previously passed `null` and only the user cap could ever fire.
- Corrected the middleware ordering documented in four middleware docblocks
  (`BudgetMiddleware` claimed a "Guardrail outermost at 115" that does not
  exist; `Fallback`, `Usage` and `Cache` omitted Guardrail and Idempotency
  entirely) and removed the stale note in `GuardrailInterface` calling input
  guardrails an unimplemented follow-up — they shipped in ADR-087.
- Restored the missing `[0.23.0]` changelog link definition; `[Unreleased]` now
  compares against `v0.23.0` instead of `v0.22.0`.

## [0.23.0] - 2026-07-20

Adds a content-policy guardrail pipeline, human-in-the-loop tool approval,
persistent AI sessions and agent runs, schema-validated structured outputs, and
typed provider exceptions, alongside broad tool-egress hardening and a bilingual
documentation site.

### Added

- Content-policy guardrail pipeline screening outgoing prompts and responses,
  with end-of-stream auditing and live streaming redaction via a holdback buffer
  (ADR-085, ADR-087, ADR-088, ADR-089).
- Human-in-the-loop tool approval: the agent loop can suspend for a human
  decision and resume the run (ADR-084).
- Persistent AI sessions with memory (ADR-083) and durable agent-run persistence
  with a queryable event stream (ADR-081).
- Schema-validated structured outputs with automatic repair (ADR-082).
- Typed `ProviderAuthenticationException` (HTTP 401) and
  `ProviderRateLimitException` (HTTP 429) provider exceptions (ADR-080).
- `ToolLoopServiceInterface` so downstream extensions can inject and test-double
  the tool loop (`runLoop()` / `resume()`) without depending on the final
  `ToolLoopService`.
- Bilingual GitHub Pages documentation site with ADRs, search, developer
  feature deep-dives (streaming/tools, RAG, providers), and on-device AI answers
  rendered as Markdown.

### Changed

- On resume, the tool loop restores the suspended run's original allow-list and
  options and re-applies the tool gate (permission, global enablement, RBAC) to
  the pending calls, fail-closed (ADR-084).
- Keep the system prompt on every turn and advance the run sequence on a failed
  turn.

### Fixed

- Harden provider response parsing against malformed and hostile upstreams,
  including typed guards for the DALL-E and DeepL response shapes.
- Null-guard site-config key normalization; clamp `maxRetries` to its TCA upper
  bound.
- Purge agent-run events by run id.

### Security

- Tool egress hardening: enforce FAL file-mount boundaries and backend language
  access in read tools, exclude workspace-draft references, and broaden the
  credential egress denylist (digit-suffix and concatenated secret columns,
  `apitoken`, `sk-proj-` keys, and Composer `auth.json` in `read_source`).

## [0.22.0] - 2026-07-17

Pulls the retrieval/document capabilities forward that the 0.21.0 revisit issues
had deferred to a second consumer, and extends the named-configuration model to
completion and translation.

### Added

- **Per-configuration translation** (#428, #429, #430).
  `TranslationService::translateForConfiguration()` translates with a stored
  `LlmConfiguration`'s persona/tone — routing through `chatWithConfiguration()`
  so the configuration's `system_prompt`, model and provider apply while the
  translation task rides in the user message. The translation path now also
  forwards the configured `model` (previously dropped), and a `configuration`
  field on `TranslationOptions` makes the config-selected specialized translator
  reachable.
- **Named-configuration completion** (ADR-077, #423). `CompletionService` gains
  a `*ForConfiguration()` family (`completeForConfiguration()`,
  `completeJsonForConfiguration()`, …) so plain completions resolve a named
  `LlmConfiguration` (its provider/model/prompt) and run through the middleware
  pipeline, enforcing budgets and attributing cost per configuration — matching
  the existing chat/tools/embedding `*ForConfiguration` entry points.
- **Budget pre-flight for specialized image/speech services** (ADR-078, #425).
  The DALL-E/FAL/Whisper/TTS services dispatch HTTP directly and bypassed the
  provider middleware; they now enforce per-user and per-configuration spend
  ceilings before the provider request (previously usage was attributed but not
  enforced on this path).
- **First-party fakes for Completion, Vision and Budget services** (ADR-079,
  #427). Ready-made doubles under the runtime-autoloaded
  `Netresearch\NrLlm\Testing\` namespace, so consumers stop hand-rolling doubles
  that break when an interface grows.
- **Neutral cross-encoder reranker protocol** (ADR-075, #414). `Service\Rerank\`
  ships `RerankerInterface` (id/text in, id/score out — no consumer DTOs),
  `HttpReranker` speaking the sidecar contract (batch cap 128, configurable
  timeout, typed `RerankerException` on transport/status/protocol failures),
  `NullReranker`, and a factory selecting by the `rerankerEndpoint` extension
  setting. The sidecar (`Build/reranker/`: cross-encoder scoring service,
  Dockerfile, protocol README) moves in from nr_ai_search so client and server
  version together. Integer candidate ids (TYPO3 uids) are accepted and
  normalized. DTO mapping, ordering merge, degradation policy and threshold
  gates stay consumer-side.
- **Document understanding** (ADR-076, #416).
  `Specialized\Document\DocumentAnalysisService` analyzes a PDF via the
  provider's native document path (`DocumentCapableInterface`: whole-document
  reasoning in one call) and falls back to poppler rasterization plus per-page
  vision otherwise. `PdfRasterizerInterface` + `PopplerPdfRenderer` (hardened:
  concurrent pipe draining, stderr in failure exceptions, race-free temp-stub
  handling) come from nr_ai_search's proven pipeline; `poppler-utils` is an
  optional runtime dependency (composer suggest). Ingestion orchestration
  stays consumer-side.
- **Hosted rank fusion** (ADR-074, #415). `Service\Retrieval\ReciprocalRankFusion`
  ports nr_ai_search's fusion math with an identical `fuse()` signature, so
  hybrid consumers migrate by swapping the namespace import. Newable utility,
  not a DI service; ADR-049's first-available-wins cascade is unchanged.

## [0.21.0] - 2026-07-17

### Added

- **Public keyword-search facade** (ADR-071). New public contract
  `Service\Retrieval\KeywordSearchInterface` — `search(string $query, int $limit,
  ?int $languageId = null): list<KeywordHit>` plus `isAvailable()` — over the ADR-049
  site-search cascade, so downstream extensions no longer bind to private retrieval
  internals. Input is clamped (never throws), results are always public-only, and any
  backend failure degrades to an empty list. A second registration,
  `nr_llm.keyword_search.index_backed`, excludes the priority-0 database LIKE fallback
  for consumers that must treat "index unavailable" as empty (e.g. hybrid dense+sparse
  fusion). Documented in `Documentation/Api/KeywordSearch.rst`; audited public-service
  count 26 → 28.
- **Retrieval-quality evaluation** (ADR-072). Golden question sets (MATCH/GAP forms,
  hard-class taxonomy, multi-target relevance labels) scored by top-1/top-3
  document-level hit rate, mirroring the ADR-060 golden-prompt framework.
  `EvaluatableRetrieverInterface` makes the retriever pluggable, so the builtin lexical
  cascade and external retrievers are measured with the same protocol; results persist
  through the existing regression machinery. `RetrievalEvalRunCommand` runs a set from
  the CLI. No golden questions ship with the extension.
- **First-party test doubles** (ADR-073). `Testing\FakeToolCallingService` and
  `Testing\FakeEmbeddingService` in a runtime-autoloaded namespace, so consumers stop
  hand-rolling fakes that drift from the interface. Each implements the real interface;
  excluded from container autoconfiguration.
- **`ConfigurationResolver::getActiveByIdentifier()`** (ADR-070). Resolves a named
  configuration by identifier for user-less contexts (CLI, Messenger workers, anonymous
  frontend), applying the isActive and backend-group access guards a raw repository
  lookup skips. Throws typed `ConfigurationNotFoundException`,
  `ConfigurationInactiveException`, or `AccessDeniedException`.
- **Seeded embedding-model dimensions.** The ADR-055 `dimensions` column is populated for
  well-known embedding models on setup and back-filled on existing rows by an upgrade
  wizard (never overwriting a configured value), so consumers take the fast path instead
  of a paid calibration probe.
- **Consumer recipes** in the developer documentation: protecting anonymous
  LLM-cost-bearing endpoints (per-IP rate limiting, `Sec-Fetch-Site` checks) and
  rendering LLM markdown server-side safely.

### Fixed

- **Solr URL scoping for scheme-relative site bases.** A `base: //host/` site base has an
  empty scheme, so `SolrSearchBackend::siteScopedUrl()` emitted the degenerate
  `://host/path` in evidence URLs and citations; the scheme now defaults to `https`.
  Document URLs with an empty or unparseable host are dropped rather than emitted to a
  foreign origin.
- **Adjacent text nodes in tool excerpts.** `strip_tags()` glued adjacent text
  (`<td>Price</td><td>100</td>` → `Price100`) in the excerpts handed to the model; a
  space is now inserted before non-inline tags, keeping inline-joined words intact.

## [0.20.0] - 2026-07-16

Closes out the operator-config audit: every backend-visible provider/model/configuration
setting now either works or is gone. Three breaking changes — see below.

> Note: version 0.19.1 was prepared but never tagged; its two fixes first ship in this
> release.

### Added

- **Per-configuration daily limits are now enforced** (#389). The Configuration record's
  *Max requests / tokens / cost per day* fields were stored but never consulted;
  `BudgetService` now aggregates the dispatched configuration's current-day usage from
  `tx_nrllm_service_usage` and denies requests once a cap is exhausted, in addition to
  the existing per-user budget — most restrictive wins. Callers without a backend user
  (CLI, scheduler, frontend) are gated by configuration caps too, where they previously
  bypassed budgeting entirely.
- **Model limits act as call defaults** (#390). A model's *Max output tokens* becomes the
  effective `max_tokens` when neither the call options nor the configuration set one
  (precedence: per-call option > configuration > model > provider default), and an
  embedding model's *Dimensions* fills `EmbeddingOptions` when the caller left it unset.
- **Organization ID and custom headers are now sent** (#388). The provider's
  *Organization ID* is emitted as the `OpenAI-Organization` header (OpenAI-compatible
  adapter types included), and `options.customHeaders` is applied on every request path
  — streaming builders included — with header names/values sanitized (CR/LF-injection
  guarded). The `options.proxy` key is documented as not implemented; the global TYPO3
  HTTP proxy applies.
- **Upgrade wizard `nrLlm_providerApiTimeout120`** migrates provider rows persisted at
  the old `api_timeout` default of 30 to the new default 120 (part of #384).

### Changed

- **BREAKING: `api_timeout` is applied as a total-response timeout** (#384). The field
  was write-only, so every provider request ran unbounded (TYPO3's default HTTP timeout
  of 0) and a silent provider could pin a PHP-FPM worker indefinitely. Requests are now
  bounded by the per-request `timeout` option (from the configuration's effective
  timeout, ≥ 120s by default) with the provider's `api_timeout` as fallback; the default
  moves 30 → 120; timed-out requests are not retried; streaming aborts at the same total
  timeout. Calls that legitimately run longer need a raised configuration/model timeout.
- **BREAKING: `max_retries` counts retries after the initial attempt** (#387). `0` now
  sends exactly one request (previously: zero requests failing with *"after 0 attempts:
  Unknown error"*); the default of 3 now sends up to 4 requests on persistently failing
  providers. Negative values clamp to "no retries".
- **BREAKING: `BudgetServiceInterface::check()` gained an optional `?LlmConfiguration`
  parameter** (#389) — third-party implementations of the interface must update their
  signature.
- `LlmConfiguration::setMaxTokens()` accepts 0 as "no explicit limit" (clamp floor moved
  from 1); existing records are unaffected since the old floor made 0 unstorable (#390).

### Removed

- **BREAKING: the PromptTemplate stack** — entity, repository, service + interface,
  exception, DI alias and the `tx_nrllm_prompttemplate` table declaration (#399,
  ADR-069). It was never usable at runtime (the table had no TCA) and had no consumers;
  prompt snippets (ADR-031) and tasks superseded the concept. The orphaned table can be
  dropped via the database analyzer; the audited public-service count moves 27 → 26.

### Fixed

- Criteria-mode configurations no longer share embedding cache entries under an empty
  model id — the cache key resolves the concrete model when the configuration has no
  direct model relation (#390 follow-up).
- `max_retries = 0` no longer disables a provider with a misleading connection error
  (#387, see Changed).

## [0.19.1] - 2026-07-15

### Fixed

- **Criteria-mode configurations could not be used by `*ForConfiguration()`.** `getAdapterFromConfiguration()` read the concrete model relation directly, which is null for criteria-mode configurations (`model_selection_mode = 'criteria'`, `model_uid = 0`), so every `embedForConfiguration()` / `chatWithConfiguration()` / tool call on such a configuration threw `Configuration "…" has no model assigned`. The model is now resolved through `ModelSelectionService` (which returns the directly configured model unchanged for fixed-mode configs), covering the embed / chat / tools / complete / stream paths through the single choke point. The configuration entity is deliberately not mutated — doing so would mark a repository-managed Extbase record dirty and persist `model_uid`, silently converting a criteria-mode record into a fixed-mode one (#372).
- The embedding cache tag built from the configuration identifier (`nrllm_configuration_<identifier>`) is now sanitized via the new `CacheManagerInterface::sanitizeCacheTag()`. A dotted preset identifier (`nr_ai_search.embeddings`) otherwise made the cache frontend reject the tag on `set()` when `cache_ttl > 0` — the same class as the cache key/tag sanitization shipped in 0.19.0 (#372).

## [0.19.0] - 2026-07-14

### Added

- **Per-user usage attribution for the specialized speech and image services** (ADR-057, the ADR-052 follow-up): `TranscriptionOptions`, `SpeechSynthesisOptions` and `ImageGenerationOptions` implement `BudgetAwareOptionsInterface` via `BudgetFieldsTrait` (optional `beUserUid`/`plannedCost` constructor params and `fromArray` keys, negative-value validation), and `WhisperTranscriptionService`, `TextToSpeechService` and `DallEImageService` forward the resolved uid to `trackUsage()` — so transcription, synthesis and image generation are attributed to the calling backend user instead of the ambient `be_user = 0` bucket for FE/CLI/worker callers. `FalImageService` reads a documented `beUserUid` options-array key (no DTO exists), `DallEImageService::createVariations()`/`edit()` gain an optional trailing `?int $beUserUid`. The budget fields stay out of `toArray()`, so they never reach the provider APIs. Attribution only — these services bypass the middleware pipeline, so per-user budget ceilings are still not enforced there (out of scope in ADR-057) (#362).

### Fixed

- **LLM configuration identifiers with dots crashed every cached call.** `CacheManager::generateCacheKey()` and the provider-derived cache tags used the raw provider/configuration identifier, but TYPO3 cache frontends only accept `A-Za-z0-9_%-&` in entry identifiers and tags. The documented preset naming scheme uses dots (e.g. `nr_ai_search.embeddings`), so every completion/embedding call for such a configuration threw `"… is not a valid cache entry identifier"` — found live on the first 0.18 deployment. The provider segment is now sanitized in both the key and every tag (#365).
- `LlmTranslator`'s underlying chat calls (translation and language detection) built their `ChatOptions` without the `beUserUid` that `TranslationService` attaches per ADR-052, so the pipeline-recorded chat row — which carries all tokens and cost — landed in the ambient bucket and `BudgetMiddleware` skipped per-user enforcement. The uid is now threaded into both `ChatOptions` constructions; the public `detectLanguage()` signature stays ambient (#361).
- Backend `Test.js` is loaded as an ES module, fixing the model-test button in the backend module (#363).

## [0.18.0] - 2026-07-14

### Added

- **Configuration presets module UI** (the ADR-056 follow-up): the Configurations backend module surfaces pending presets — one row per preset with name, identifier, description, and the preflight result (the model the criteria currently match, or the missing requirement) — and imports one via the existing `nrllm_preset_import` endpoint with a single click; the panel renders only while presets are pending. Imported records whose declaration changed since import are flagged with a non-blocking "Preset changed" hint (checksum comparison via the new `ConfigurationPresetRegistry::drifted()`), and `nrllm_preset_list` returns these as a new `drifted` list. The checksum-driven update flow remains future work (ADR-056).

### Changed

- The specialized translators forward the caller-supplied `beUserUid` to usage tracking: `TranslationService` re-attaches the resolved uid to the options array handed to `TranslatorInterface` implementations (`beUserUid` key — budget fields are deliberately excluded from `TranslationOptions::toArray()`), and `DeepLTranslator` / `LlmTranslator` pass it on to `trackUsage()`, so translator usage rows are attributed like the middleware-pipeline paths. The speech/image services (Whisper, TTS, DALL-E, FAL) keep ambient attribution — their option shapes carry no budget fields (ADR-052).
- The remaining validation errors thrown with PHP's global `InvalidArgumentException` (record table reader, retrieval queries, vision content, embedding responses, provider response parsing, backend response DTOs, provider vault-key checks, usage analytics) now throw nr_llm's `Exception\InvalidArgumentException`, so they are catchable via `NrLlmExceptionInterface` too. Backwards compatible: the nr_llm class extends `\InvalidArgumentException`, existing catches keep matching (ADR-053).

## [0.17.0] - 2026-07-13

### Added

- **Configuration presets**: consuming extensions declare the `LlmConfiguration` records they need via the `nr_llm.configuration_preset` DI tag (`ConfigurationPresetProviderInterface` + `ConfigurationPreset` value objects). Presets express requirements as `ModelSelectionCriteria` — never providers, models, or API keys — and a backend admin imports a pending preset with one confirmation through the new admin-gated AJAX endpoints `nrllm_preset_list` (pending presets incl. a per-preset preflight against the configured models) and `nrllm_preset_import`. Imported records are active criteria-mode configurations resolved at runtime by `ModelSelectionService`; the new `preset_checksum` column makes a changed declaration detectable (ADR-056) (#347).
- `ToolCallingService` / `ToolCallingServiceInterface` — the feature-service pair for tool-calling chat (`chatWithTools()`, `chatWithToolsForConfiguration()`), completing the narrow-interface catalogue so consumers no longer need to depend on the 19-method `LlmServiceManagerInterface` for tool calling (ADR-051).
- `NrLlmExceptionInterface` — a marker interface implemented by every exception thrown on the public API surface, so consumers can write a single `catch (NrLlmExceptionInterface $e)` instead of enumerating concrete classes. `ChatMessage`/`ToolSpec`/`ToolCall::fromArray()` normalisation errors now throw nr_llm's `Exception\InvalidArgumentException` (a subclass of PHP's, so existing catches keep matching) and are covered by the marker too (ADR-053).
- `ChatMessage` models the two tool-loop turns as typed value objects: an assistant turn carrying `$toolCalls` (`list<ToolCall>`) and a tool turn carrying `$toolCallId`, built via the new `ChatMessage::assistantToolCalls()` / `ChatMessage::toolResult()` factories. `toArray()`/`jsonSerialize()` emit the OpenAI wire shape (`tool_calls` with JSON-string `function.arguments`, empty arguments as `{}`; `tool_call_id`), `fromArray()` accepts the keys back (including `content: null` alongside `tool_calls`), and invalid combinations — tool calls on a non-assistant role, a `tool_call_id` on a non-tool role, an empty id — are rejected with nr_llm's `InvalidArgumentException`. `ToolLoopService` builds its turns through the factories instead of raw wire arrays, and the tool-calling developer docs are rewritten on top of the value objects (ADR-054) (#345).
- Configuration-record path for embeddings: `LlmServiceManager::embedForConfiguration()` and `EmbeddingService::embedForConfiguration()` / `embedBatchForConfiguration()` resolve the adapter from a DB-backed `LlmConfiguration` (vault key + model + pricing) and run through the middleware pipeline, so embedding consumers get per-configuration budgets and cost attribution like every chat-shaped capability. Per-call `EmbeddingOptions` override the configuration's stored defaults (an options `model` wins over the configuration's model id). Note: `LlmServiceManagerInterface` and `EmbeddingServiceInterface` gained these methods — implementers outside this repo must add them. New `dimensions` field on model records (`tx_nrllm_model`, 0 = unknown) so consumers can validate a persisted vector index against the configured model without a live calibration probe (ADR-055) (#346).

- Reasoning toggle for hybrid-thinking models (Ollama `think`) (#341).

### Changed

- Usage attribution honours the caller-supplied `beUserUid`: `UsageMiddleware` forwards the uid the options carry (`withBeUserUid()`, the same metadata the budget gate enforces against) to `UsageTrackerService`, instead of always reading the ambient `backend.user` aspect. Frontend/CLI callers that pass a uid no longer need to impersonate a technical backend user just to get correct `be_user` rows; without a caller uid the ambient fallback behaves as before. `UsageTrackerServiceInterface::trackUsage()` gains an optional trailing `?int $beUserUid = null` parameter — implementers outside this repo must add it (ADR-052).

### Fixed

- Ollama's native `message.thinking` is surfaced on completion responses (`CompletionResponse::$thinking` / `hasThinking()`) (#342).

## [0.16.1] - 2026-07-10

### Fixed

- The setup wizard's AJAX persist path now enforces the column limits FormEngine would apply: names are clamped to 255 characters, identifiers to 100, and caller-provided identifiers get the TCA contract (`alphanum_x`, lowercase). Strict-mode MySQL/MariaDB previously rejected overlong values with a 500 where SQLite silently truncated. Generated identifier suffixes are now random — the `time()`-based suffix collided for same-named records created in one batch (#335, #339).
- Decimal-backed model values (`temperature`, `top_p`, penalties, cost ceilings) are rounded to their column scale in the setters, so every DBMS stores and returns the identical value (#336, #339).

### Changed

- The MariaDB CI leg runs the full functional configuration (functional + e2e-backend suites) now that the strict-mode incompatibilities are fixed (#339).

## [0.16.0] - 2026-07-10

### Added

- **RAG site-search tools** (41 tools / 8 groups): new `rag` tool group with `site_rag_query` — cited evidence about the website's own public content (`source_id`, title, URL, match excerpt), retrieved through a priority cascade over whichever search index is installed (EXT:solr via its HTTP select API, ke_search, indexed_search) with an always-available pages/tt_content database fallback — and `site_fetch_source` to read a source's full indexed text. Index-level filtering is strictly public-only (what the anonymous visitor could read); the answering backend is named in every evidence package (ADR-049). The database fallback matches natural-language questions word-wise and ranks pages by how many query words they cover (#332, #333).

### Changed

- Functional tests additionally run against MariaDB in CI (one matrix cell), keeping the MySQL-only retrieval branches exercised; two pre-existing MySQL incompatibilities in the e2e-backend suite surfaced by this are tracked in #335/#336 (#334, #337).

## [0.15.0] - 2026-07-09

### Added

- **Playground run inspector ("glass box").** The admin Tool Playground was rebuilt around a full run trace: every outbound request (messages sent, tools offered), every model response (structured view, raw JSON, extracted thinking), every tool execution with arguments/result/duration, and the final answer appear as an ordered step list with a summary strip (rounds, tool calls, prompt/completion token split, estimated cost, wall time). Includes a dry-run mode that assembles and shows the exact prompt without calling the model, optional raw provider-response capture, and per-run overrides for skills, snippets and the system prompt (ADR-040) (#314).
- **Live streaming.** The inspector streams from the moment Run is clicked — the outbound request appears before the model answers, then responses and tool executions arrive as they happen (NDJSON over a padded stream that defeats proxy buffering). The run form collapses on Run and the layout stacks form above inspector; max-tokens and temperature are exposed as run controls, and a truncation warning appears when the model hits the token limit (ADR-041) (#317, #320).
- **28 new built-in tools** (39 total), organised in groups, covering the diagnostic questions "who changed this?", "why is this page broken?", "check my TCA/TypoScript":
  - *content:* `search_records`, `get_page_content`, `read_records`, `get_record_history` (sys_history: who changed what, `old → new` per field) (#321, #325)
  - *structure:* `get_full_tca` (navigable TCA index), `get_table_schema` (relations surfaced), `get_flexform_schema`, `resolve_url` (URL → page, routing only), `validate_tca` (structural checks: dangling `foreign_table`, showitem/palette references, v14 `ds_pointerField`) (#324, #325)
  - *configuration:* `get_typoscript`, `get_tsconfig` (page-effective, drill-down, redacted), `fluid_resolve`, `check_typoscript` (core syntax scanner over constants+setup, incl. site-set TypoScript), `get_site_config` (credential-keys redacted) (#321, #325, #328)
  - *code:* `get_last_exception` (parsed stack trace + source context from the TYPO3 logs), `read_source` (path-guarded), `search_code` (value-redacting) (#323)
  - *files:* `list_fal_storages`, `browse_fal_folder`, `search_fal_files` (case-insensitive on every DBMS), `get_fal_references`, `find_missing_files` (#327)
  - *system:* `probe_url` (GET against this instance only, 5xx auto-correlates the matching log exception), `list_extensions`, `list_scheduler_tasks` (never unserializes task blobs), `get_system_status`, `list_deprecations`, `list_middlewares` (#323, #328)
- **Tool groups.** Every tool declares a group; whole groups can be toggled centrally in the Tools module, restricted per LLM configuration (`allowed_tool_groups`), and (de)selected per run in the playground. Enablement cascades fail-closed: a tool runs only when group, tool and configuration all permit it (ADR-043) (#322).
- **Backend overview facelift.** The LLM module landing page is now a real starting point: a usage-and-cost band on top (30-day KPIs + a 7-day provider breakdown), a single unified "Set up & manage" card grid, and a "For developers" teaser. Setup guidance is folded onto the module cards themselves — each card shows its state (ready / next / empty / locked) so the recommended next step is always visible, without a separate stepper. The Providers card carries live, **token-free** reachability dots (a cached model-list/health ping, never a completion). Cards are whole-card links. New `OverviewReadinessService` (state matrix) and `ProviderReachabilityService` (cached probe over configured provider records). (#313)
### Changed

- **BREAKING:** `ToolInterface` now requires a `getGroup(): string` method. Every implementer must declare its group — third-party extensions are recommended to use their extension key, so an admin can disable an extension's whole tool family with one toggle (ADR-043, #322).

### Fixed

- Non-UTF-8 bytes anywhere in a run — tool output, provider request/response bodies or the trace itself — no longer crash the playground with an opaque 500; invalid sequences are substituted on every boundary (#315, #316).
- Out-of-range temperature values are clamped instead of raising an uncaught exception, and the run round count is capped server-side (#314, #317).
- The playground system-prompt placeholder renders as text instead of raw Fluid markup (#319).
- `FlexFormTools` calls are version-gated: TYPO3 v14 requires the schema argument the 13.4 signatures do not have, and the two majors expect opposite `ds` shapes (#324).
- `validate_tca` no longer flags core-managed (auto-created) columns declared via `ctrl` — enablecolumns, language fields, `origUid` — and `check_typoscript` scans site-set/site-local TypoScript instead of reporting "no template" on sys_template-less v13+ sites (#326).
- `resolve_url` handles relative site bases (`base: /`) and schemeless path input (#325).
- Scheduler tasks report their last run time; the middleware listing survives resolver changes and reports exact counts (#328).

### Security

- `probe_url` matches allowed hosts on exact scheme-defaulted `host:port` (a bare-host match would have let `localhost:6379` through), rejects userinfo URLs and strips credentials before echoing anything back (#323).
- `get_record_history` requires PAGE_SHOW on the record's page for non-admins — history values cannot leak from unreadable pages (fail-closed for unresolvable records) (#325).
- `browse_fal_folder` enforces folder-level file-mount boundaries for non-admins on top of the storage allow-list; outside a backend request FAL access fails closed rather than mount-blind. Server paths never egress from any FAL tool (#327).
- `check_typoscript` reports source + line + error kind only — never the offending line's content (a broken constants line may carry an API key); `get_site_config` redacts credential-like keys including camelCase forms (#325, #328).

### Documentation

- ADR-040 through ADR-048; the Tools guide covers all 39 built-ins, the group taxonomy and the playground inspector; a tip advises narrow tool groups for small local models — verified live: the seeded `qwen3:4b` makes no tool call when offered the full set, and picks correctly when restricted to a group (#329).

## [0.14.1] - 2026-07-05

### Fixed

- Tool calling with parameterless tools now works. A tool that takes no arguments declared its JSON-Schema `properties` as an empty PHP array, which serialises to `[]` — but JSON Schema requires an object, and strict providers (Ollama) reject the whole request with HTTP 400 (`Value looks like object, but can't find closing '}' symbol`). The same applied to a parameterless tool call's empty `{}` arguments when the agent loop replayed them (`json_decode('{}', true) === []`). Both are now emitted as `{}`, so the bounded agent loop and the Tool Playground work when a parameterless tool — environment, PHP info or backend user/group introspection — is offered (#308).

### Documentation

- Refreshed the Skills, Tools and Playground admin guide: corrected the LLM module section count, replaced the outdated built-in tool list with the full catalogue, documented the two-tier (admin / non-admin) tool authorization, clarified that skill injection is eager and complete, and updated the screenshots (#307).

## [0.14.0] - 2026-07-04

### Added

- **Skills.** Ingest `SKILL.md` from GitHub sources with SHA-pinned sync, disabled-by-default and orphan/auto-disable lifecycle, and an admin backend module for sources and review; marketplace `marketplace.json` / `{source: git, url}` parsing; attach skills to tasks and configurations and inject them into text-generation prompts with a token budget and integrity verification (ADR-035, ADR-036) (#259, #261, #263, #273, #277, #295, #297).
- **Tools.** Function-calling tool runtime — a bounded agent loop, a DI-tagged tool registry, Ollama tool support and per-run allow-list gating; per-tool enable/disable with a built-in system tool set; an interactive admin tool playground; the Playground and Tools backend modules are separate (ADR-038) (#262, #264, #265, #274, #276, #296).
- Together AI, Fireworks AI and Perplexity are now first-class OpenAI-compatible adapter types with canonical endpoints (#300, #304).
- Backend module UX overhaul (help, glossary, readiness checks, enablement flow), accessibility text alternatives and screen-reader status text, and EN/DE translations across backend/AJAX/wizard strings (#275, #280, #288).

### Changed

- **BREAKING:** `ToolInterface` now requires a `requiresAdmin(): bool` method. Every implementer must declare it — return `true` for tools exposing system/host/cross-user data (logs, environment, phpinfo, backend-user/group listings), `false` for tools that self-enforce the acting user's TYPO3 permissions. Without it, the tool fatals at runtime on instantiation (ADR-038, #262).
- CI now runs the functional + e2e-backend suites on every event, so they gate merges (previously skipped entirely; closes #272) (#298).
- TYPO3 v15 forward-compatibility declared via composer package metadata, with a version-drift guard (#271).
- Dependencies upgraded (non-framework); `symfony/yaml` to v8; Node/Playwright/axe-core bumps (#251, #252, #253, #260, #301).
- ADRs audited against the code — drift corrected, ADR-039 added (#302).

### Fixed

- Provider endpoints are canonicalized on save on both write paths — the Setup Wizard (#98, #299) and the manual TCA record editor via a DataHandler hook (#300, #303) — so a bare host gains the adapter's API version path (e.g. OpenAI `/v1`) instead of breaking unversioned.
- The configuration system prompt is now applied on all completion paths, including streaming (#292).
- Per-configuration backend-group access control now works. The `beGroups` MM relation on `LlmConfiguration` had no Extbase mapping, so `LlmConfigurationRepository::findAccessibleForGroups()` raised `MissingColumnMapException` for any backend user in a group, and the in-PHP fallback check always saw an empty group list. Present since at least v0.13.0 (#289).
- Skill sync no longer wedges on a crashed run (stale-lock recovery), the skill-source list status/type badges render again, and `SkillSource.githubToken` is hydrated so sync can authenticate (#295, #297).
- Fluid 5 strict compound-condition mis-evaluation in backend status warnings (#294).
- Backend TCA `ORDER BY` SQL error, the task Run button target, and the wizard "Go to Configurations" link (#291, #293).
- Functional test debt cleared — backend controller test construction repaired after the #256 refactor, and the remaining assertion failures resolved (#267, #269).
- Model/completion cache tags sanitized and capped to TYPO3's 250-char limit; usage keyed on configuration and the response model recorded when the configuration carries none (#292).

### Security

- Gemini API key sent via the `x-goog-api-key` header on all calls instead of the URL query string, so it no longer leaks into logs, history or the Referer header (#286, #292).
- CSRF tokens required on backend AJAX endpoints; middleware order pinned; all backend AJAX endpoints require an admin backend user (#262, #278).
- SSRF hardening — schemeless-endpoint bypass closed, empty-username credential leak fixed, api-key-less provider endpoints gated against the host filter (#292).
- Acting-user RBAC enforced on tool execution; surfaced exception messages redacted; tool-result size bounded (#276, #292).
- Input clamps (temperature, maxTokens, token counts, retry backoff) across providers and the wizard; API key cleared from Setup Wizard memory after save (#285, #286, #292).

## [0.13.0] - 2026-06-26

### Changed

- **BREAKING:** `LlmServiceManager::getProvider(null)` now throws
  `ProviderException` (4867297358) instead of falling back to an
  extension-config default provider.

  **Migration:** select a provider in one of the two supported ways —
  pin it per call via the options object's `provider` field
  (`new ChatOptions(provider: 'openai')`, likewise `EmbeddingOptions`/
  `VisionOptions`/`ToolOptions`), or mark a Configuration *active* and
  *default* in the LLM backend module so the generic `chat()`/`complete()`/
  `embed()` entry points resolve it automatically. To read the configured
  default programmatically, use
  `LlmConfigurationService::getDefaultConfiguration()` (access-checked) or
  `LlmConfigurationRepository::findDefault()` (raw).

### Removed

- **BREAKING:** `setDefaultProvider()` and `getDefaultProvider()` removed from
  `LlmServiceManagerInterface` (and its implementation), and the
  `ExtensionConfiguration['nr_llm']['defaultProvider']` setting is no longer
  read. These were a vestige of the pre-database provider-centric design and
  had no effect in production (the key was never exposed in
  `ext_conf_template.txt`). See ADR-034.

### Fixed

- Removed the orphaned `plugin.tx_nrllm` TypoScript constants/setup that were
  registered but never read by any code, and which misleadingly implied that
  provider selection was TypoScript-driven. The "No provider specified and no
  default provider configured" exception now carries actionable guidance
  pointing to the backend module, and the configuration docs describe the
  database-backed setup. (#254, #255)

## [0.12.0] - 2026-06-11

### Added

- **Prompt-snippet library.** New `tx_nrllm_promptsnippet` entity with a
  backend module tab: editors manage small named prompt fragments (personas,
  tones of voice, audiences, image styles, layouts) with free-form tags and
  optional metadata JSON; consuming extensions query them by tag and compose
  them into their prompts (`findActiveByTag()`, `findByUids()`,
  `PromptSnippetComposer`). See ADR-031.
- **Specialized usage and cost tracking.** Image, TTS and transcription calls
  now record real units (images, characters, audio seconds), token usage from
  gpt-image responses, the model id, and an estimated cost via a documented
  OpenAI price catalog with a model-row-first cascade — the Analytics module,
  cost widgets and budget windows finally see the full spend. Usage rows link
  `model_uid` and `configuration_uid` for per-model / per-configuration
  breakdowns. See ADR-032.
- **Specialized models join the model registry.** New model capabilities
  `image`, `text_to_speech` and `transcription`; the specialized services
  resolve their default model from active registry records
  (`resolveDefaultModel()`), guarded by a per-service vocabulary check so an
  OpenAI default never reaches the FAL endpoint and vice versa. See ADR-033.
- **Configuration-based resolution for specialized services.**
  `resolveModelForConfiguration()` and `getConfigurationSystemPrompt()` make
  `tx_nrllm_configuration` records the stable indirection layer for image and
  speech calls too: administrators swap models and maintain prompt preambles
  centrally; the `configuration` option attributes usage per configuration.
- **Per-request timeouts on the secure-client path.** The services' timeout
  now reaches the wire via nr-vault's new `withTimeout()`; the image default
  rose to 300s — large gpt-image-2 generations no longer die at the global
  HTTP timeout.
- **Arbitrary gpt-image sizes.** `ImageGenerationOptions` accepts any
  `WIDTHxHEIGHT` for gpt-image-* models (divisible by 16, aspect 1:3-3:1,
  max 3840x2160) alongside the documented standard sizes.

### Fixed

- **Name-style nr-vault identifiers work as API keys.** `Provider` accepted
  only UUID-v7 vault identifiers; name-style identifiers were misread as
  legacy plaintext, breaking key decryption (silent model-discovery fallback
  to a stale catalog) and even re-saving the provider record.
- **Model discovery is honest about fallbacks.** tts/whisper/dall-e models are
  no longer filtered out, the static fallback catalog is current (gpt-5.5,
  specialized entries), discovery failures are logged, and the model-fetch
  response flags `source: fallback` with a visible notice in the form.
- **Vault audit log readability.** Audit reasons carry the actual model and
  purpose (e.g. "OpenAI Images API call (gpt-image-2, generate)"), and the
  per-request audit context is consumed so later requests cannot inherit it.
- The Snippets module no longer crashes on inactive snippets (Fluid getter
  pair for the is-active flag), and the snippet count honours the hidden
  enable-field contract.

### Changed

- **nr-vault requirement raised to `^0.10.0`.** The secure-client integration
  now relies on the current nr-vault API surface (per-request `withTimeout()`,
  header-placement options); older constraint branches were untested claims.
- Overview module cards gained "+ New record" quick actions plus Snippets and
  Analytics cards.
- `runTests.sh` defaults to PHP 8.5, the upper supported bound.

## [0.11.1] - 2026-06-10

### Security

- **Setup-wizard requests go through the nr-vault secure HTTP client.**
  `ModelDiscovery` and `ConfigurationGenerator` now dispatch via the
  SSRF-guarded vault client with an `isHostAllowed()` pre-gate, so a
  malicious endpoint URL can no longer point the wizard at private
  networks or cloud metadata.
- **Streaming errors are no longer swallowed.** All seven provider
  adapters validate the streaming response status: 4xx raises a typed,
  credential-sanitized provider exception, other non-2xx a connection
  exception (previously failures could surface as empty streams).
- Provider error messages consistently redact credential query
  parameters (`?key=…` → `key=***`) on error and retry-exhaustion paths;
  `testConnection()` returns a generic client-facing message and logs
  the sanitized detail server-side.

### Fixed

- TTS hard-splitting of over-limit text is multibyte-safe
  (`mb_str_split`), so UTF-8 sequences are no longer cut mid-character.
- FAL polling clamps `pollInterval` to ≥1ms (a `0` setting busy-looped /
  divided by zero) and reports validation errors with explicit context.
- Whisper configuration values are type-guarded; an empty base URL falls
  back to the OpenAI default instead of producing invalid requests.

## [0.11.0] - 2026-06-10

### Added

- **The backend module's default Configuration now drives generic completion.**
  When a caller invokes `chat()`, `complete()`, or `streamChat()` without
  pinning a provider, the manager first resolves the active *default*
  database-backed `LlmConfiguration` (Provider → Model → Configuration, as
  managed in the backend module) and routes the call through it — provider
  adapter, model, and vault-backed credentials all come from the module's
  records. Per-call `ChatOptions` (temperature, response format, system
  prompt, …) override the configuration's stored defaults, so JSON mode and
  per-call prompts keep working unchanged.
- `chatWithConfiguration()`, `completeWithConfiguration()` and
  `streamChatWithConfiguration()` accept an `$optionOverrides` array whose
  entries take precedence over the configuration's stored options.

### Changed

- The extension-configuration `defaultProvider` is now a *fallback*: it is
  used only when no usable default configuration exists in the database. A
  default configuration is skipped (falling back) when it has no model
  assigned or when it is access-restricted to specific backend groups —
  group-restricted configurations are never auto-applied to callers without
  a backend-user context (e.g. the CLI messenger worker).

## [0.10.0] - 2026-06-09

### Changed

- **Specialized services authenticate through nr-vault.** The DALL-E, FAL,
  Whisper, TTS, and DeepL specialized services no longer read a plaintext API
  key. Each stores an nr-vault secret *identifier* and authenticates through
  the audited secure HTTP client (`$vault->http()->withAuthentication(...)`),
  mirroring the database-backed providers (ADR-012). The secret is resolved,
  injected, audited, and memory-scrubbed inside the vault and never surfaces in
  this extension. FAL (`Authorization: Key …`) and DeepL
  (`Authorization: DeepL-Auth-Key …`) use the nr-vault 0.8.0 `prefix` option;
  DeepL's Free/Pro routing stays automatic by retrieving the key once, lazily,
  only to test the `:fx` suffix, then scrubbing it. See ADR-030.

### Removed

- **Plaintext API keys for the specialized services.** The extension-configuration
  keys are now nr-vault identifiers: `providers.openai.apiKeyIdentifier`
  (DALL-E/Whisper/TTS), `image.fal.apiKeyIdentifier`, and
  `translators.deepl.apiKeyIdentifier`. Host applications that wrote plaintext
  keys into these settings must store a vault secret and write its identifier
  instead. Requires `netresearch/nr-vault ^0.8.0` (composer floor raised from
  `^0.6.0 || ^0.7.0`).

## [0.9.0] - 2026-06-08

### Added

- **gpt-image-\* model family support for image generation.** OpenAI retired
  DALL·E-3; accounts now expose the `gpt-image-*` family (`gpt-image-1`,
  `gpt-image-1-mini`, `gpt-image-1.5`, `gpt-image-2`, …). `ImageGenerationOptions`
  accepts these models by prefix and validates their size set
  (`1024x1024` / `1536x1024` / `1024x1536` / `auto`); `DallEImageService` maps the
  whole family to a shared capability profile and sends a minimal
  `model`/`prompt`/`n`/`size` payload (no `response_format`/`style`/`quality`,
  which gpt-image rejects), reading the returned `b64_json`.

### Fixed

- **Chat JSON mode was never requested.** `CompletionService::completeJson()` asks
  for `response_format=json` and then strictly decodes the reply, but
  `OpenAiProvider` dropped the option, so the model could return prose/Markdown-
  fenced JSON and the decode failed. The provider now maps `response_format=json`
  to OpenAI's `{"type":"json_object"}` in `chatCompletion()` /
  `chatCompletionWithTools()`.
- **Empty `baseUrl` broke the specialized services.** An empty ext_conf
  `image.dalle.baseUrl` / `image.fal.baseUrl` / `speech.tts.baseUrl` (the documented
  "use the provider default" value) was used verbatim as the request URL, producing
  a scheme-less URL and a Guzzle failure on a stock install. Empty now falls back to
  the provider default via a shared `nonEmptyStringOrDefault()` helper.

## [0.8.0] - 2026-06-02

### Added

- **Usage Analytics dashboard** — new *Admin Tools → LLM → Analytics* submodule with cost/usage trends, breakdowns by provider/model/service, KPI tiles, and per-user usage with budget consumption.
- **Real cost tracking** — `UsageMiddleware` now computes `estimated_cost` from model pricing (prompt/completion split); the `tx_nrllm_service_usage` table gained `model_uid`, `model_id`, `prompt_tokens`, `completion_tokens`.
- **Per-list usage columns** — the Providers, Models, Configurations, and Tasks list views show *Cost / Requests / Tokens (last 30 days)* per row.
- **Per-task usage tracking** — task executions record their `task_uid` (threaded through the provider middleware pipeline), so usage rolls up per task.
- **`ddev seed-usage`** — dev-only generator for ~90 days of realistic historic demo usage (creates paid demo providers/models/configurations/tasks so every list column and the dashboard have content).

### Fixed

- Cost was never recorded for LLM calls (`estimated_cost` was always `0.00`); the *AI cost this month* dashboard widget now shows real figures.
- **Mutation testing tool error (audit 2026-04-30, deferred item):**
  `Build/Scripts/runTests.sh -s mutation` previously errored out
  partway through Infection's initial test suite phase with an
  opaque `[ERROR]` and never reached the mutation step. Root cause:
  three test classes carried `#[CoversClass(...)]` attributes
  pointing at classes that are excluded from the coverage source
  in `Build/phpunit.xml` — `MessageRole` (an enum; the whole
  `Classes/Domain/Enum/` directory is excluded), `ProviderResponseException.php`
  excluded as a specific file (alongside most other files in
  `Classes/Provider/Exception/`, but not all — e.g.
  `FallbackChainExhaustedException.php` is not on the exclude
  list), and the `MessageRole` reference on `ChatMessageTest`.
  PHPUnit 12 raises "Class … is not a valid target for code
  coverage" warnings for those, and `failOnWarning=true` turns
  them fatal under `--coverage` runs only — which is what
  Infection does. Replaced the offending `#[CoversClass]`
  attributes with `#[CoversNothing]` on `MessageRoleTest` and
  `ProviderResponseExceptionTest`, and dropped the
  `#[CoversClass(MessageRole::class)]` line from `ChatMessageTest`
  (the `#[CoversClass(ChatMessage::class)]` attribution stays).
  The warnings drop from 39 to 0 under the `unitCoverage` suite;
  Infection can now run end-to-end. Mirrors the guidance already
  in `Tests/AGENTS.md`: "use `#[CoversNothing]` for
  enums/exceptions".
- **Audit-review-followup (audit 2026-04-30):** Four review
  comments left by Copilot and gemini-code-assist on the
  audit-merged PRs (#202 and #203) were missed in the merge
  rush — the merge queue does not gate on review-thread
  resolution and the threads were not cleared before merge.
  Addressed in this slice:
  (a) `TaskInputResolver::resolveTable()` — the comment on the
  `catch (InvalidArgumentException)` arm previously said the
  exception text was "safe to surface", which conflicted with
  the REC #11b contract that error-arm output never surfaces
  `$e->getMessage()` regardless of type. Comment rewritten to
  match what the code actually does.
  (b) `Tests/Unit/Provider/Exception/ProviderResponseExceptionTest.php`
  docblock — clarified that the coverage exclusion is per-file
  in `Build/phpunit.xml`, not directory-wide
  (`FallbackChainExhaustedException.php` is in the same directory
  but is not excluded).
  (c) `Tests/Unit/Domain/ValueObject/ChatMessageTest.php` — the
  inline note about why `MessageRole` is no longer attributed
  via `#[CoversClass]` is now a DocBlock (matches the rest of
  the test suite), with bare class names rather than path-like
  syntax.
  (d) The CHANGELOG entry for the mutation-tool fix above is
  rewritten not to overstate the directory-wide exclusion.
  Pure follow-up — no code behaviour change.

### Changed

- **REC #11b (audit 2026-04-30, follow-up to REC #11):**
  `TaskInputResolver` no longer interpolates `$e->getMessage()` into
  the LLM input string when sys_log or record-table reads fail.
  Three behaviour changes, all in
  `Classes/Service/Task/TaskInputResolver.php`:
  1. The constructor takes a new `LoggerInterface` parameter (autowired
     by Symfony DI — no `Services.yaml` change needed).
  2. The two `catch (Throwable $e)` arms now `$this->logger->warning(...)`
     the full exception together with task-uid / table / limit context,
     and return a generic localised "see system log" message instead
     of the raw exception text. The previous behaviour leaked DBAL
     error fragments (table names, column hints, sometimes SQL) into
     the LLM prompt and onward to user-visible task output.
  3. The table branch grew a dedicated `catch (InvalidArgumentException)`
     arm in front of the broad Throwable arm — picker-policy
     rejections (table on the exclusion list) are not runtime errors
     and now route through `$this->logger->info(...)` instead of
     `warning`. The user-facing string is the same generic
     "see system log" message.
  XLIFF: `task.syslog.readError` and `task.table.readError` lost
  their `: %s` placeholder — the new source / target strings are
  "Error reading X. See system log for details." (EN) and
  "Fehler beim Lesen ... Details siehe Systemlog." (DE). Plus a
  new private `translate()` helper wraps `LocalizationUtility::translate()`
  in a defensive try/catch so the resolver stays unit-testable
  without bootstrapping `LanguageServiceFactory` (which
  `LocalizationUtility::translate()` instantiates eagerly and
  which throws when called outside the TYPO3 framework
  bootstrap). New
  `Tests/Unit/Service/Task/TaskInputResolverTest.php` provides 8
  unit tests / 64 assertions covering the happy paths, both
  read-failure regression contracts (no message leak + warning
  emitted), and the picker-policy info-log routing.
- **REC #11 (audit 2026-04-30, partial):** Bare `catch (Throwable)`
  cleanup outside REC #8b's admin-controller scope. Two surgical
  changes:
  - `OllamaProvider::getAvailableModels()` — the catch arm that
    falls back to a hardcoded model list when the Ollama server is
    unreachable now logs a `warning` (with `exception` and
    `baseUrl` context) before returning the defaults. Operators
    can see when their endpoint is silently down instead of
    discovering it later via "the model picker only shows five
    options". `$this->logger` is already injected by
    `AbstractProvider`.
  - `Provider::getDecryptedApiKey()` — the silent
    `catch (Throwable) { return ''; }` is **kept** but the comment
    is sharpened to document why: the empty-string return is
    load-bearing for `isFullyConfigured()`, `toFullArray()`, and
    the two `ModelController` adapter-construction sites; adding a
    logger here trips `failOnWarning=true` in unit-test paths that
    construct providers without a vault service. The operational
    signal belongs at the controller call sites — deferred to a
    follow-up. Two other sites flagged by the audit
    (`TaskInputResolver:59,133`, `TextToSpeechService:429`) are
    not touched in this slice — see audit doc for the rationale
    (TaskInputResolver needs a test-first refactor; TextToSpeechService
    is already a typed-final-arm pattern that matches REC #8b's
    intent).
- **REC #8b (slice 23b):** Replaced catch-all `catch (Throwable $e)`
  blocks with typed exception handlers across the four admin
  controllers (`ProviderController`, `ModelController`,
  `ConfigurationController`, `LlmModuleController`). 13 catch sites
  updated. Provider errors (`ProviderResponseException`, base
  `ProviderException`) and Doctrine DBAL errors now route to specific
  arms with appropriate HTTP statuses (502 for upstream provider
  failures); the final `Throwable` arm logs full exception detail and
  surfaces a generic message instead of leaking `$e->getMessage()`
  (which can carry SQL error text or provider response bodies). All
  four controllers gained a `LoggerInterface` constructor parameter
  (autowired by Symfony DI). The `ConfigurationController::testConfigurationAction`
  intentionally still surfaces `ProviderResponseException::getMessage()`
  with the upstream HTTP status — the message is already sanitised
  by `AbstractProvider::sanitizeErrorMessage()` and the frontend toast
  needs the model-specific text to be useful for diagnostics. Unit
  test assertions updated to assert "See system log" instead of the
  raw exception text — verifying the new generic-message contract.

### Removed

- `ProviderAdapterRegistryInterface::registerAdapter()` and the
  matching `ProviderAdapterRegistry::registerAdapter()` public
  mutator have been removed (audit 2026-04-23 REC #3, slice 22).
  The registry now exposes a read-only contract: the adapter map
  is fixed at construction time as the union of the built-in
  `ADAPTER_CLASS_MAP` and an optional `array $adapterOverrides`
  constructor argument (defaults to `[]`; production wiring uses
  the empty default). Custom-adapter / built-in-override registration
  is therefore a constructor concern rather than a runtime
  service-locator call. There were no production callers of the
  removed method (the search yielded only test usages). The
  `customAdapters` private property is gone; the per-call
  "Registered custom adapter" debug log is gone with it (registration
  is now construction-time and side-effect-free for valid input).
  Validation of override classes (must extend `AbstractProvider`)
  still throws `ProviderConfigurationException` — the same exception
  type that was thrown by `registerAdapter()`, raised from the
  constructor instead. The `ProviderAdapterRegistry` class stays
  `final`, public-in-DI (so the backend module can resolve it for
  diagnostics — REC #9c is a separate slice).

### Added

- **REC #15 (audit 2026-04-30):** ADR-026 gains a new
  "Diagnostic / connectivity calls intentionally bypass the pipeline"
  section. Documents the three actual call paths used by the
  test-action controllers — `ProviderController::testConnectionAction`
  goes through `ProviderAdapterRegistry::testProviderConnection()` →
  `ProviderInterface::testConnection()` (with an inline
  `preg_replace` sanitiser that mirrors
  `AbstractProvider::sanitizeErrorMessage()`'s shape but is
  implemented locally so the registry stays independent of the
  provider base class), while
  `ConfigurationController::testConfigurationAction` and
  `ModelController::testModelAction` go through
  `ProviderAdapterRegistry::createAdapterFromModel()` →
  `ProviderInterface::complete()` (sanitisation happens inside the
  adapter via `AbstractProvider::sanitizeErrorMessage()` before the
  `ProviderResponseException` reaches the controller). All three
  bypass `MiddlewarePipeline::run()` deliberately — Budget would
  mis-charge, Usage would distort dashboards, Fallback would mask
  the very condition the probe was designed to detect, and Cache
  would defeat the purpose of probing. Together with streaming
  (already documented in ADR-026 step 5), these three diagnostic
  actions are the documented exemptions from the "productive
  provider calls go through the pipeline" rule. New non-streaming
  productive entry points still go through the pipeline. Pure
  documentation slice — no code change.
- **REC #13 (audit 2026-04-30):** New
  `Tests/Architecture/ServiceLayerTest.php` (phpat) codifies the
  Service-layer rules previously enforced by convention only:
  (1) `Service\*` must not depend on `Controller\*` (reverse-dependency
  guard); (2) `Service\*` must not depend on concrete provider adapter
  classes (`OpenAiProvider`, `ClaudeProvider`, …) — provider invocation
  goes through `Provider\Contract\ProviderInterface` /
  `Provider\Middleware\MiddlewarePipeline` /
  `ProviderAdapterRegistry`, never via direct adapter imports
  (ADR-026). Cross-feature `Service\Feature\*` coupling is still
  convention-guarded — a precise rule is left to a follow-up because
  the obvious form would also forbid each service depending on its
  own `*ServiceInterface` in the same namespace. No code changes were
  required: both new rules pass against the current tree.
- **REC #9c (slice 25):** ADR-028 documents the
  `Configuration/Services.yaml` `public: true` policy. The 37
  current overrides are categorised (public LLM API surface,
  specialized services, test-resolvable repositories, SetupWizard
  collaborators) and each carries a load-bearing reason for being
  public. New `Tests/Unit/Configuration/PublicServicesPolicyTest`
  asserts the count and the ADR's presence — so a future
  `public: true` addition either matches the documented set or the
  PR fails with a prompt to update both the ADR and the test
  expectation. Audit recommendation: "reduce to only those genuinely
  needed". Resolution: the count is the deliberate set, locked in
  the ADR + test rather than mass-reduced (which would break
  ~22 functional tests that resolve repositories/wizard services
  via `$this->get()` — see ADR-028 "Alternative considered").
- `Classes/Domain/DTO/ProviderOptions` — typed value object for
  `Provider::$options` (REC #6 slice 20, closes the typed-DTO follow-up
  to slice 16f). `final readonly class` with three fields: `proxy`
  (`?string`), `customHeaders` (`array<string, string>`), and `extra`
  (`array<string, mixed>`) for everything else. The well-known fields
  cover the transport-level options that real adapters consume today
  (the TCA placeholder is `{"custom_header": "value"}` and existing
  test fixtures use `proxy`); the rest of the open-ended JSON column
  flows through `$extra` so a hand-edited DB row never silently loses
  data. Permissive parsing — `fromArray()` / `fromJson()` drop
  type-mismatched well-known fields rather than throwing; sibling
  helpers (`get()`, `has()`, `withProxy()`, `withCustomHeaders()`,
  `withExtra()`) mirror the read patterns existing
  `getOptionsArray()` callers already use so migration is a straight
  substitution. The DTO is the typed application-level surface; the
  entity still persists JSON to keep Extbase property mapping working
  unchanged.
- `Provider::getOptionsObject(): ProviderOptions` and
  `Provider::setOptionsObject(ProviderOptions): void` — typed accessors
  on the entity (REC #6 slice 20). The DTO is built fresh from the
  persisted JSON on each `get` call (cheap — single `json_decode` plus
  a few key extractions) and never throws on malformed input.
  `setOptionsObject()` collapses an empty DTO to the empty-string
  sentinel `''` rather than persisting `'[]'`, matching how
  `setOptions('')` historically cleared the field. The legacy string
  / array accessors do NOT route through the typed accessor — they
  preserve their pre-REC-#6 behaviour byte-for-byte.
- Five typed Response DTOs for the Setup Wizard backend AJAX
  endpoints (slice 21, REC #5b — closes the audit gap left over
  from the slice-13 `TaskController` split):
  `Response/ProviderDetectionResponse` (wraps a `DetectedProvider`
  for `detectAction`), `Response/WizardTestConnectionResponse`
  (slim `{success, message}` shape for `testAction` — distinct from
  the existing `TestConnectionResponse` that also carries a model
  list), `Response/DiscoveredModelsResponse` (wraps the
  `DiscoveredModel` list from `discoverAction`),
  `Response/GeneratedConfigurationsResponse` (wraps the
  `SuggestedConfiguration` list from `generateAction`), and
  `Response/WizardSaveResponse` (success payload for `saveAction`
  with the persisted-provider summary). Each DTO follows the
  established `final readonly` + `implements JsonSerializable` +
  typed `jsonSerialize()` return shape pattern. The wire shape
  consumed by `Backend/SetupWizard.js` is preserved byte-for-byte
  — every new DTO's `jsonSerialize()` returns exactly the array
  shape the previous inline literal produced.
- `Classes/Specialized/AbstractSpecializedService` — base class for
  every single-task AI service that talks to a provider over HTTP
  (DALL-E, FAL, Whisper, TTS, DeepL — slice 18, REC #7). Concentrates
  the HTTP scaffolding that each service was reimplementing
  separately: extension-config loading (with fail-soft logging),
  availability check, JSON POST, status-code → typed-exception
  mapping (`ServiceConfigurationException` for 401/403,
  `ServiceUnavailableException` for 429 / 5xx / network errors),
  endpoint URL construction. Subclasses declare their identity
  (`getServiceDomain()` / `getServiceProvider()` for exception
  payloads, `getProviderLabel()` for log messages) and the auth
  scheme (`buildAuthHeaders()` — three are in active use today:
  `Bearer ` (OpenAI), `Key ` (FAL), `DeepL-Auth-Key ` (DeepL)).
- `Classes/Specialized/MultipartBodyBuilderTrait` — multipart/form-data
  body construction for services that upload files
  (`WhisperTranscriptionService`, `DallEImageService`). Kept out of
  the base class so JSON-only services don't carry the trait's
  footprint. Pure body builder (`encodeMultipartBody()`) plus a
  full request dispatcher (`sendMultipartRequest()`) that ties into
  the base's `executeRequest()`.

### Changed

- **REC #8b (slice 23a):** Replaced catch-all `catch (Throwable $e)`
  blocks with typed exception handlers across the three Task pathway
  controllers (`TaskExecutionController`, `TaskRecordsController`,
  `TaskWizardController`). Seven catch sites updated. Provider errors
  (`ProviderResponseException`, base `ProviderException`), Doctrine
  DBAL errors, and domain `InvalidArgumentException` now route to
  specific arms with appropriate HTTP statuses; the final `Throwable`
  arm logs full exception detail and surfaces a generic message
  instead of leaking `$e->getMessage()` (which can carry SQL error
  text or provider response bodies). All three controllers gained a
  `LoggerInterface` constructor parameter (autowired by Symfony DI;
  TYPO3 v13's container handles `Psr\Log\LoggerInterface` natively).
  No HTTP-status changes for AJAX paths — `TaskExecutionController`
  keeps its intentional 200-with-`success:false` envelope so the
  frontend `AjaxRequest` can read the JSON.
- **REC #2 (slice 24):** Feature services (`CompletionService`,
  `TranslationService`) now build typed `ChatMessage` VOs at the
  point of construction instead of inline associative arrays.
  `LlmServiceManager` would normalise either shape via
  `ChatMessage::fromArray()`, but typed-from-the-source means
  PHPStan catches role/content drift earlier and the call site is
  self-documenting. The provider/manager interfaces keep accepting
  the `list<ChatMessage|array<string, mixed>>` union for back-compat
  with third-party callers — that's the intentional end-state
  documented on the interface itself. Tests updated to assert
  `instanceof ChatMessage` + `->role` / `->content` field access
  instead of `$messages[0]['role']` array shape.
- `SetupWizardController` (`detectAction`, `testAction`,
  `discoverAction`, `generateAction`, `saveAction`) now returns
  every JSON body through a typed `Response/*` DTO instead of an
  ad-hoc `new JsonResponse([...])` literal. Ten call sites
  migrated total (five success replies + five error/exception
  replies; `ErrorResponse` was reused for every error branch).
  Closes the REC #5 follow-up audit item; brings the wizard
  controller in line with the
  `ConfigurationController` / `ProviderController` /
  post-split task controllers precedent. No behaviour change —
  the AJAX wire format consumed by `Backend/SetupWizard.js` is
  byte-identical to the pre-DTO output. Slice 21.
- `DallEImageService`, `FalImageService`, `WhisperTranscriptionService`,
  `TextToSpeechService`, and `DeepLTranslator` now extend
  `AbstractSpecializedService` instead of carrying their own copies
  of `loadConfiguration()`, `ensureAvailable()`, `executeRequest()`,
  and the auth-header / JSON-POST boilerplate. **Public API is
  unchanged** — every public method on every service keeps its
  signature, and the constructor signature is identical (Symfony DI
  autowires the same dep set as before). Whisper and TTS retain
  their own request-execution path (Whisper because text/srt/vtt
  formats return raw strings, not JSON; TTS because the response
  is binary audio bytes); the rest of the scaffolding still comes
  from the base. Per-service variation points (DALL-E's 400
  validation branch, FAL's 422 branch, DeepL's 456 quota branch,
  FAL's `detail`/`message` error shape, DeepL's top-level `message`
  error shape) override `mapErrorStatus()` / `decodeErrorMessage()`
  hooks on the base. Closes REC #7. Net per-service LOC reduction
  averages ~12% (2828 → 2491 across the five services), but the
  real win is centralisation: a future bug in HTTP error handling
  or auth-header threading lives in one place to fix instead of
  five.
- `ModelSelectionService::modelMatchesCriteria()` now routes capability
  membership through the typed `Model::getCapabilitySet()->has()` instead
  of the legacy string-CSV `Model::hasCapability()`. The legacy strict
  `in_array(... , true)` over `explode(',')` already returned `false`
  for unknown criteria tokens, so the observable outcome is unchanged
  for every previously-valid input. The behavioural delta is in two
  edge cases: capability tokens from external input are now trimmed and
  enum-validated consistently (so `' chat'` resolves the same as
  `'chat'`), and unknown tokens that may exist in the persisted CSV
  (schema drift, removed-but-still-stored capabilities) are dropped at
  parse time rather than matched against an equally-unknown criteria
  string. Coverage:
  `modelMatchesCriteriaTrimsCapabilityTokensFromExternalInput` (the
  trim case) and `modelMatchesCriteriaRejectsUnknownCapabilityToken`
  (documents the no-change-for-unknowns contract). REC #6 slice 16b.

### Deprecated

- `Provider::getOptionsArray(): array<string, mixed>` and
  `setOptionsArray(array<string, mixed>)` are now also deprecated
  since 0.8.0 in favour of the typed
  `getOptionsObject(): ProviderOptions` /
  `setOptionsObject(ProviderOptions)` accessors (REC #6 slice 20 —
  follow-up to slice 16f). Slice 16f had stopped at the array-typed
  surface on the rationale that the `options` column was too
  open-ended for a typed DTO; that argument was reconsidered against
  the parallel `Capabilities`/`FallbackChain`/`ModelSelectionCriteria`
  DTOs and the small but well-defined transport keys actually used
  in production (TCA placeholder `{"custom_header": "value"}`, test
  fixtures `proxy`, `custom_param`). The new `ProviderOptions` DTO
  types those well-known keys (`proxy`, `customHeaders`) and routes
  everything else through an `extra: array<string, mixed>` bag so no
  existing data is lost. The array accessor is retained for
  back-compat with the `ProviderAdapterRegistry::buildAdapterConfig()`
  call site that merges it into the adapter-init config; that call
  site will migrate in a follow-up slice. The string and array
  accessors will not be removed before a major version bump.
- `Provider::getOptions(): string` and `setOptions(string)` are
  deprecated since 0.8.0 in favour of the typed
  `getOptionsObject(): ProviderOptions` /
  `setOptionsObject(ProviderOptions)` accessors (REC #6 slice 20,
  updated rationale from slice 16f). The legacy raw-JSON methods
  remain for Extbase property mapping (the framework hydrates the
  entity through this getter / setter pair) and will not be removed
  before a major version bump. REC #6 slice 16f — superseded by
  slice 20.
- `LlmConfiguration::getOptions(): string` and `setOptions(string)` are
  deprecated since 0.8.0 in favour of the typed
  `getOptionsArray(): array<string, mixed>` /
  `setOptionsArray(array<string, mixed>)` accessors. The `options`
  field carries provider-specific extras beyond the typed entity
  columns (`temperature`, `maxTokens`, `topP`, `frequencyPenalty`,
  `presencePenalty`, `systemPrompt`, …) — its shape is open-ended by
  design and varies per provider, so REC #6 stops at the array-typed
  surface rather than introducing a typed DTO that would impose
  false structure. The legacy raw-JSON methods remain for Extbase
  property mapping (the framework hydrates the entity through this
  getter / setter pair) and will not be removed before a major
  version bump. REC #6 slice 16e.
- `LlmConfiguration::getModelSelectionCriteria(): string` and
  `setModelSelectionCriteria(string)` are deprecated since 0.8.0 in
  favour of the typed `getModelSelectionCriteriaDTO(): ModelSelectionCriteria` /
  `setModelSelectionCriteriaDTO(ModelSelectionCriteria)` accessors
  (the typed `ModelSelectionCriteria` DTO has lived in
  `Classes/Domain/DTO/` for a while and is the documented
  application-level surface). The legacy methods remain for Extbase
  property mapping (the framework hydrates the entity through this
  getter / setter pair) and will not be removed before a major
  version bump. Production callers that consume the array shape
  (`ModelSelectionService::resolveModel()` via
  `getModelSelectionCriteriaArray()`) are NOT migrated in this slice
  — `findMatchingModel(array $criteria)` keeps its array signature
  for now; a future slice can adopt the typed DTO end-to-end. REC #6
  slice 16d.
- `LlmConfiguration::getFallbackChain(): string` and
  `setFallbackChain(string)` are deprecated since 0.8.0 in favour of
  the typed `getFallbackChainDTO(): FallbackChain` /
  `setFallbackChainDTO(FallbackChain)` accessors (the typed `FallbackChain`
  DTO has lived in `Classes/Domain/DTO/` since the middleware-pipeline
  rework — see ADR-026 — and every production caller already routes
  through it; the slice's only delta is to nudge new application code
  off the raw JSON string surface). The legacy methods remain for
  Extbase property mapping (the framework hydrates the entity through
  this getter / setter pair) and will not be removed before a major
  version bump. REC #6 slice 16c.
- `Model::getCapabilities()`, `getCapabilitiesArray()`,
  `getCapabilitiesAsEnums()`, `setCapabilities()`,
  `setCapabilitiesArray()`, `hasCapability()`, `addCapability()`,
  `removeCapability()` are deprecated since 0.8.0 in favour of
  `getCapabilitySet()` / `setCapabilitySet()` (typed
  `Domain\DTO\CapabilitySet`). The legacy accessors remain functional
  and are not removed before a major version bump — TCA-driven
  persistence still hands the entity raw CSV strings, and the
  duplicate-preserving semantics of the legacy accessors
  (relevant when callers iterate the CSV directly) are kept
  byte-for-byte. REC #6 slice 16b.

### Added

- `Domain/DTO/CapabilitySet` — typed value object wrapping a deduplicated,
  order-preserving `list<ModelCapability>` for the model's capability set.
  `Model` gains `getCapabilitySet(): CapabilitySet` and
  `setCapabilitySet(CapabilitySet)` accessors; the legacy
  `getCapabilities()` / `getCapabilitiesArray()` / `getCapabilitiesAsEnums()`
  / `setCapabilities()` / `setCapabilitiesArray()` accessors remain
  byte-for-byte unchanged (they do NOT route through the new DTO so
  duplicate-preserving semantics survive intact). CSV serialisation of
  the entity field is unchanged (`Model::$capabilities` stays `string`);
  the DTO is the typed runtime representation. Slice 16a of REC #6;
  slice 16b will migrate callers to the typed accessors. The DTO's
  factories `fromCsv()` and `fromArray()` defensively drop unknown
  tokens (schema drift, stray whitespace via trim) so an old DB row
  carrying a capability that has since been removed from the enum
  cannot crash readers. Token matching is case-sensitive — the
  persisted CSV is always lowercase (TCA `eval=trim,lower`).
- `CHANGELOG.md`, `CODEOWNERS`, GitHub issue templates (bug report, feature request).
- External JavaScript files for the Test and WizardChainPreview backend templates
  (replaces inline `<script>` tags to satisfy Content Security Policy).
- Canonical sections in `AGENTS.md` (Commands, Testing, Development Workflow,
  Architecture, File Map, Critical Constraints, Heuristics, Shared Utilities,
  Golden Samples).
- `Service/Budget/BackendUserContextResolverInterface` (with default
  implementation `BackendUserContextResolver`) — single seam for resolving
  the active TYPO3 backend user uid out of `$GLOBALS['BE_USER']`. The
  resolver returns `null` (rather than `0`) when no BE user is in scope
  so `BudgetMiddleware`'s "skip the check" branch fires for CLI /
  scheduler / FE callers without faking an unauthenticated principal.
  `CompletionService`, `EmbeddingService`, `VisionService` and
  `TranslationService` inject the resolver and auto-populate
  `beUserUid` on their respective options when the caller did not set
  one — slices 15a (`CompletionService`) and 15b (`EmbeddingService` /
  `VisionService` / `TranslationService`) of REC #4 (automatic budget
  pre-flight wiring across all feature services).
  `ChatOptions` (and by extension `ToolOptions`) gained typed
  `beUserUid` / `plannedCost` fields with `withBeUserUid()` /
  `withPlannedCost()` setters; slice 15b extends the same fields to
  `EmbeddingOptions`, `VisionOptions` and `TranslationOptions`.
  `LlmServiceManager::chat()` / `complete()` / `chatWithTools()` /
  `embed()` / `vision()` translate the values into
  `BudgetMiddleware::METADATA_BE_USER_UID` /
  `METADATA_PLANNED_COST` on the `ProviderCallContext` so the existing
  middleware reads them without changes; the helper
  `buildBudgetMetadata()` takes raw nullable values rather than a
  typed option object so every option type can reuse it without a
  marker interface. Fields are deliberately kept off every option
  type's `toArray()` — they are pipeline metadata, not provider-side
  options, and must never reach the provider wire payload.
  `TranslationService` is the only service that builds `ChatOptions`
  internally (translate / detectLanguage / scoreTranslationQuality);
  each construction site forwards `beUserUid` (resolver-resolved or
  explicit) and `plannedCost` so the BudgetMiddleware sees them.
  Specialized translators (DeepL et al.) bypass `LlmServiceManager`
  entirely and are not subject to BudgetMiddleware in this slice.

### Changed

- `Build/captainhook.json` is now the documented default location for git
  hooks (configured via `composer.json` `extra.captainhook.config`).
- `Makefile` test/quality targets delegate to `Build/Scripts/runTests.sh -s
  <suite>` instead of invoking PHPUnit / PHPStan / Rector directly.
- `Build/FunctionalTests.xml` testsuite names normalised to `functional` and
  `e2e-backend` (lowercase, conventional).
- E2E test fixtures use vault-UUID-style placeholders or runtime-built
  prefix concatenations rather than literal API-key strings.
- `TaskController` no longer carries inline SQL or filesystem reads.
  The eight `ConnectionPool` / `QueryBuilder` call sites and the
  `var/log/typo3_deprecations.log` read move to three new
  reader services under `Classes/Service/Task/`:

  - `RecordTableReader` (with `RecordTableReaderInterface`) — owns
    the schema-introspection + query work for the record-picker
    (list allowed tables, format table label, detect label field,
    fetch a record sample, load records by uid, fetch all rows for
    the table-input branch).
  - `SystemLogReader` (with `SystemLogReaderInterface`) — wraps
    the `sys_log` query used by the syslog input branch.
  - `DeprecationLogReader` (with `DeprecationLogReaderInterface`) —
    wraps the deprecation-log filesystem read.

  `TaskController`'s constructor loses the `ConnectionPool` and
  `TcaSchemaFactory` dependencies; it now injects the three reader
  interfaces. Behaviour is unchanged. This is slice 13a of the
  `TaskController` split (ADR-027).
- `TaskController` no longer carries the input-source dispatch logic.
  The `getInputData()` / `getSyslogData()` / `getTableData()` private
  helpers move into a new `Service/Task/TaskInputResolver` (with
  `TaskInputResolverInterface`). The resolver owns the `Task::INPUT_*`
  match plus the per-source formatting (timestamp + type-label
  localisation for syslog rows, "no table configured" / "read failed"
  placeholders for the table source) and delegates the actual data
  fetching to the slice-13a reader services. The controller's
  `getInputData()` becomes a single delegation; the `SystemLogReader`
  and `DeprecationLogReader` are no longer injected directly into the
  controller (the resolver owns them). Behaviour is unchanged. Slice
  13b of the `TaskController` split (ADR-027).
- `TaskController::executeAction()` no longer carries the LLM
  orchestration logic. Prompt building, configuration lookup, and
  dispatch to `LlmServiceManager` move into a new
  `Service/Task/TaskExecutionService` (with
  `TaskExecutionServiceInterface`). The service returns a typed
  `TaskExecutionResult` (`content`, `model`, `outputFormat`, `usage`)
  rather than a `CompletionResponse` so future Task-specific fields
  can attach without leaking into the LLM abstraction. The controller
  loses its direct `LlmServiceManagerInterface` injection (the service
  owns it now); the new service is the natural seam for the future
  REC #4 budget pre-flight, with the hook point documented in the
  service's class docblock. Behaviour is unchanged. Slice 13c of the
  `TaskController` split (ADR-027).
- `ProviderResponseException` carries typed `httpStatus`,
  `responseBody`, and `endpoint` properties so callers can branch on
  the actual HTTP semantics rather than re-parsing the message string.
  The previous positional constructor signature
  `(string $message, int $httpStatus = 0, ?Throwable $previous = null)`
  is preserved verbatim — the new `responseBody` and `endpoint`
  fields are appended after `$previous`, so existing callers writing
  `new ProviderResponseException($msg, $status, $previous)` keep
  working without silent type confusion. New callers populate the
  typed fields by name. Production call sites
  (`AbstractProvider::sendRequest()`, `OpenRouterProvider::handleOpenRouterError()`)
  populate the new fields; OpenRouter's handler now also receives the
  actual endpoint so non-`chat/completions` calls (e.g. `embeddings`)
  carry correct metadata. The `endpoint` field is sanitised before
  storage — any query string is stripped so providers like Gemini
  (which embed the API key as `?key=<secret>`) cannot leak
  credentials through exception logging or telemetry. Demonstrated
  the new typed-catch pattern in
  `ConfigurationController::testConfigurationAction()`, which now
  catches `ProviderResponseException` ahead of the generic
  `Throwable` and surfaces the upstream HTTP status as the AJAX
  response status (was always 500). REC #8 from the audit.
- `TaskController` is split into four per-pathway controllers,
  closing REC #5 and the entire ADR-027 work:

  - `TaskListController` (135 LOC, 4 deps) — `list`.
  - `TaskWizardController` (270 LOC, 9 deps) — `wizardForm`,
    `wizardGenerate`, `wizardGenerateChain`, `wizardCreate`.
  - `TaskExecutionController` (210 LOC, 8 deps) — `executeForm`,
    `executeAction`, `refreshInputAction`.
  - `TaskRecordsController` (135 LOC, 1 dep) — `listTablesAction`,
    `fetchRecordsAction`, `loadRecordDataAction`.

  AJAX route identifiers and paths are unchanged; only the route
  `target:` field repoints to the new controllers, so the JS
  frontend (resolved via `PageRenderer::addInlineSettingArray`)
  needs no update. Backend module identifier `nrllm_tasks` is
  unchanged; `controllerActions` now distributes the action names
  across the three render-controllers. The original
  `Controller/Backend/TaskController.php` is removed. Slice 13e
  of the `TaskController` split (ADR-027), and the closure of the
  audit's REC #5.
- Every Task AJAX action now returns a typed `Response/*` DTO instead
  of a raw `JsonResponse([...])` literal — five new responses join the
  existing `ConfigurationController` / `ProviderController` precedent:
  `TableListResponse` (picker dropdown), `RecordListResponse` (picker
  fetch), `RecordDataResponse` (picker load by uid),
  `TaskExecutionResponse` (execute success; static `fromResult()`
  factory adapts the service-layer `TaskExecutionResult`),
  `TaskInputResponse` (refresh-input). All error branches now use the
  existing `ErrorResponse`. The wire shape consumed by
  `Backend/TaskExecute.js` and friends is preserved byte-for-byte.
  Slice 13d of the controller split (ADR-027); after slice 13e these
  actions live on `TaskExecutionController` and `TaskRecordsController`.
- Specialized translators register via the new `#[AsTranslator]` marker
  attribute, mirroring the `#[AsLlmProvider]` pattern used for LLM
  providers. The attribute carries no fields — translator identifier
  comes from `TranslatorInterface::getIdentifier()` (existing) and
  registration order from the new `TranslatorInterface::getPriority()`
  method (used by Symfony's `#[TaggedIterator(defaultPriorityMethod:
  'getPriority')]` in `TranslatorRegistry`). `TranslatorCompilerPass`
  auto-tags matching services so the existing `Services.yaml` `tags:`
  entries on `LlmTranslator` / `DeepLTranslator` are no longer needed
  (and were removed). Third-party translators outside the
  `Netresearch\NrLlm\Specialized\Translation\` namespace can keep using
  the legacy yaml-tag path; both mechanisms remain supported.

### Fixed

- `Resources/Public/Icons/Extension.svg` brand colour corrected to the official
  Netresearch teal `#2F99A4` (was `#2999a4` typo).

### BREAKING

- The eight `Model::CAPABILITY_*` legacy public class constants
  (`CAPABILITY_CHAT`, `CAPABILITY_COMPLETION`, `CAPABILITY_EMBEDDINGS`,
  `CAPABILITY_VISION`, `CAPABILITY_STREAMING`, `CAPABILITY_TOOLS`,
  `CAPABILITY_JSON_MODE`, `CAPABILITY_AUDIO`) have been REMOVED. They
  have been marked `@deprecated` since the introduction of the
  `Domain\Enum\ModelCapability` backed enum, and the architecture
  audit (REC #10) flagged the parallel-truths state as a structural
  debt to clear. Downstream consumers must migrate references to the
  enum value: `Model::CAPABILITY_CHAT` → `ModelCapability::CHAT->value`
  (or pass the enum directly anywhere that accepts
  `string|ModelCapability` — e.g. `CapabilitySet::has()`,
  `with()`, `without()`). The `Model::getAllCapabilities()` static
  helper (used by `ModelController` to populate the BE list view's
  capability label dropdown) is unchanged — it is keyed on the enum
  values, not on the removed constants. REC #10.
- The following classes are now `final` (and `final readonly` where applicable)
  and can no longer be subclassed by downstream extensions: the four leaf
  provider exceptions (`ProviderConfigurationException`,
  `ProviderConnectionException`, `ProviderResponseException`,
  `UnsupportedFeatureException`); the four feature services
  (`Service/Feature/CompletionService`, `EmbeddingService`,
  `TranslationService`, `VisionService`); the two supporting services
  (`Service/ModelSelectionService`, `Service/PromptTemplateService`).
  Downstream consumers that extended any of these classes should switch to
  composition or open an issue if a documented extension point is needed.
  The base `ProviderException` is the only deliberately non-final class
  remaining (it parents the leaf exceptions); `LlmConfigurationService` and
  `BudgetService` are still non-final pending the same interface-extract
  pattern applied to the registry below.
- `ProviderAdapterRegistry` is now `final` and implements the new
  `ProviderAdapterRegistryInterface`. Downstream consumers that
  constructor-injected the concrete class should typehint the interface
  instead. The Symfony alias
  `ProviderAdapterRegistryInterface → ProviderAdapterRegistry` is wired
  in `Configuration/Services.yaml` so existing autowiring keeps working.
- `BudgetService` is now `final readonly` and implements the new
  `BudgetServiceInterface`. The DB-aggregation step previously embedded
  in the service's `aggregateWindowUsage()` method moved to a separate
  collaborator: `Service/Budget/UserBudgetUsageWindows` implementing
  `BudgetUsageWindowsInterface`. `BudgetService::__construct()` now
  takes `(UserBudgetRepository, BudgetUsageWindowsInterface)` rather
  than `(UserBudgetRepository, ConnectionPool)`. Symfony aliases
  `BudgetServiceInterface → BudgetService` and
  `BudgetUsageWindowsInterface → UserBudgetUsageWindows` keep autowiring
  transparent for callers that injected via `BudgetService`. Direct
  instantiation (rare) needs the new constructor signature.
- `LlmConfigurationService` is now `final readonly` and implements the
  new `LlmConfigurationServiceInterface`. Same migration story as the
  registry above: typehint the interface in constructor injection; the
  `LlmConfigurationServiceInterface → LlmConfigurationService` Symfony
  alias keeps autowiring transparent.

## [0.7.0] - 2026-04-22

Initial public release. See git history for prior commits.

[Unreleased]: https://github.com/netresearch/t3x-nr-llm/compare/v0.55.2...HEAD
[0.55.2]: https://github.com/netresearch/t3x-nr-llm/compare/v0.55.1...v0.55.2
[0.55.1]: https://github.com/netresearch/t3x-nr-llm/compare/v0.55.0...v0.55.1
[0.55.0]: https://github.com/netresearch/t3x-nr-llm/compare/v0.54.0...v0.55.0
[0.54.0]: https://github.com/netresearch/t3x-nr-llm/compare/v0.53.0...v0.54.0
[0.53.0]: https://github.com/netresearch/t3x-nr-llm/compare/v0.52.1...v0.53.0
[0.52.1]: https://github.com/netresearch/t3x-nr-llm/compare/v0.52.0...v0.52.1
[0.52.0]: https://github.com/netresearch/t3x-nr-llm/compare/v0.51.1...v0.52.0
[0.51.1]: https://github.com/netresearch/t3x-nr-llm/compare/v0.51.0...v0.51.1
[0.51.0]: https://github.com/netresearch/t3x-nr-llm/compare/v0.50.0...v0.51.0
[0.50.0]: https://github.com/netresearch/t3x-nr-llm/compare/v0.49.1...v0.50.0
[0.49.1]: https://github.com/netresearch/t3x-nr-llm/compare/v0.49.0...v0.49.1
[0.49.0]: https://github.com/netresearch/t3x-nr-llm/compare/v0.48.0...v0.49.0
[0.48.0]: https://github.com/netresearch/t3x-nr-llm/compare/v0.47.0...v0.48.0
[0.47.0]: https://github.com/netresearch/t3x-nr-llm/compare/v0.46.1...v0.47.0
[0.46.1]: https://github.com/netresearch/t3x-nr-llm/compare/v0.46.0...v0.46.1
[0.46.0]: https://github.com/netresearch/t3x-nr-llm/compare/v0.45.0...v0.46.0
[0.45.0]: https://github.com/netresearch/t3x-nr-llm/compare/v0.44.0...v0.45.0
[0.42.0]: https://github.com/netresearch/t3x-nr-llm/compare/v0.41.18...v0.42.0
[0.41.18]: https://github.com/netresearch/t3x-nr-llm/compare/v0.41.17...v0.41.18
[0.41.17]: https://github.com/netresearch/t3x-nr-llm/compare/v0.41.16...v0.41.17
[0.41.16]: https://github.com/netresearch/t3x-nr-llm/compare/v0.41.15...v0.41.16
[0.41.15]: https://github.com/netresearch/t3x-nr-llm/compare/v0.41.14...v0.41.15
[0.41.14]: https://github.com/netresearch/t3x-nr-llm/compare/v0.41.13...v0.41.14
[0.41.13]: https://github.com/netresearch/t3x-nr-llm/compare/v0.41.12...v0.41.13
[0.41.12]: https://github.com/netresearch/t3x-nr-llm/compare/v0.41.11...v0.41.12
[0.41.11]: https://github.com/netresearch/t3x-nr-llm/compare/v0.41.10...v0.41.11
[0.41.10]: https://github.com/netresearch/t3x-nr-llm/compare/v0.41.9...v0.41.10
[0.41.9]: https://github.com/netresearch/t3x-nr-llm/compare/v0.41.8...v0.41.9
[0.41.8]: https://github.com/netresearch/t3x-nr-llm/compare/v0.41.7...v0.41.8
[0.41.7]: https://github.com/netresearch/t3x-nr-llm/compare/v0.41.6...v0.41.7
[0.41.6]: https://github.com/netresearch/t3x-nr-llm/compare/v0.41.5...v0.41.6
[0.41.5]: https://github.com/netresearch/t3x-nr-llm/compare/v0.41.4...v0.41.5
[0.41.4]: https://github.com/netresearch/t3x-nr-llm/compare/v0.41.3...v0.41.4
[0.41.3]: https://github.com/netresearch/t3x-nr-llm/compare/v0.41.2...v0.41.3
[0.41.2]: https://github.com/netresearch/t3x-nr-llm/compare/v0.41.1...v0.41.2
[0.41.1]: https://github.com/netresearch/t3x-nr-llm/compare/v0.41.0...v0.41.1
[0.41.0]: https://github.com/netresearch/t3x-nr-llm/compare/v0.40.0...v0.41.0
[0.40.0]: https://github.com/netresearch/t3x-nr-llm/compare/v0.39.0...v0.40.0
[0.39.0]: https://github.com/netresearch/t3x-nr-llm/compare/v0.38.2...v0.39.0
[0.38.2]: https://github.com/netresearch/t3x-nr-llm/compare/v0.38.1...v0.38.2
[0.38.1]: https://github.com/netresearch/t3x-nr-llm/compare/v0.38.0...v0.38.1
[0.38.0]: https://github.com/netresearch/t3x-nr-llm/compare/v0.37.6...v0.38.0
[0.37.6]: https://github.com/netresearch/t3x-nr-llm/compare/v0.37.5...v0.37.6
[0.37.5]: https://github.com/netresearch/t3x-nr-llm/compare/v0.37.4...v0.37.5
[0.37.4]: https://github.com/netresearch/t3x-nr-llm/compare/v0.37.3...v0.37.4
[0.37.3]: https://github.com/netresearch/t3x-nr-llm/compare/v0.37.2...v0.37.3
[0.37.2]: https://github.com/netresearch/t3x-nr-llm/compare/v0.37.1...v0.37.2
[0.37.1]: https://github.com/netresearch/t3x-nr-llm/compare/v0.37.0...v0.37.1
[0.37.0]: https://github.com/netresearch/t3x-nr-llm/compare/v0.36.0...v0.37.0
[0.36.0]: https://github.com/netresearch/t3x-nr-llm/compare/v0.35.0...v0.36.0
[0.35.0]: https://github.com/netresearch/t3x-nr-llm/compare/v0.34.0...v0.35.0
[0.34.0]: https://github.com/netresearch/t3x-nr-llm/compare/v0.33.0...v0.34.0
[0.33.0]: https://github.com/netresearch/t3x-nr-llm/compare/v0.32.0...v0.33.0
[0.32.0]: https://github.com/netresearch/t3x-nr-llm/compare/v0.31.1...v0.32.0
[0.31.1]: https://github.com/netresearch/t3x-nr-llm/compare/v0.31.0...v0.31.1
[0.31.0]: https://github.com/netresearch/t3x-nr-llm/compare/v0.30.0...v0.31.0
[0.30.0]: https://github.com/netresearch/t3x-nr-llm/compare/v0.29.1...v0.30.0
[0.29.1]: https://github.com/netresearch/t3x-nr-llm/compare/v0.29.0...v0.29.1
[0.29.0]: https://github.com/netresearch/t3x-nr-llm/compare/v0.28.0...v0.29.0
[0.28.0]: https://github.com/netresearch/t3x-nr-llm/compare/v0.27.0...v0.28.0
[0.27.0]: https://github.com/netresearch/t3x-nr-llm/compare/v0.26.0...v0.27.0
[0.26.0]: https://github.com/netresearch/t3x-nr-llm/compare/v0.25.1...v0.26.0
[0.25.1]: https://github.com/netresearch/t3x-nr-llm/compare/v0.25.0...v0.25.1
[0.25.0]: https://github.com/netresearch/t3x-nr-llm/compare/v0.24.0...v0.25.0
[0.24.0]: https://github.com/netresearch/t3x-nr-llm/compare/v0.23.1...v0.24.0
[0.23.1]: https://github.com/netresearch/t3x-nr-llm/compare/v0.23.0...v0.23.1
[0.23.0]: https://github.com/netresearch/t3x-nr-llm/compare/v0.22.0...v0.23.0
[0.22.0]: https://github.com/netresearch/t3x-nr-llm/compare/v0.21.0...v0.22.0
[0.21.0]: https://github.com/netresearch/t3x-nr-llm/compare/v0.20.0...v0.21.0
[0.20.0]: https://github.com/netresearch/t3x-nr-llm/compare/v0.19.0...v0.20.0
[0.19.0]: https://github.com/netresearch/t3x-nr-llm/compare/v0.18.0...v0.19.0
[0.18.0]: https://github.com/netresearch/t3x-nr-llm/compare/v0.17.0...v0.18.0
[0.17.0]: https://github.com/netresearch/t3x-nr-llm/compare/v0.16.1...v0.17.0
[0.16.1]: https://github.com/netresearch/t3x-nr-llm/compare/v0.16.0...v0.16.1
[0.16.0]: https://github.com/netresearch/t3x-nr-llm/compare/v0.15.0...v0.16.0
[0.15.0]: https://github.com/netresearch/t3x-nr-llm/compare/v0.14.1...v0.15.0
[0.14.1]: https://github.com/netresearch/t3x-nr-llm/compare/v0.14.0...v0.14.1
[0.14.0]: https://github.com/netresearch/t3x-nr-llm/compare/v0.13.0...v0.14.0
[0.13.0]: https://github.com/netresearch/t3x-nr-llm/compare/v0.12.0...v0.13.0
[0.12.0]: https://github.com/netresearch/t3x-nr-llm/compare/v0.11.1...v0.12.0
[0.11.1]: https://github.com/netresearch/t3x-nr-llm/compare/v0.11.0...v0.11.1
[0.11.0]: https://github.com/netresearch/t3x-nr-llm/compare/v0.10.0...v0.11.0
[0.10.0]: https://github.com/netresearch/t3x-nr-llm/compare/v0.9.0...v0.10.0
[0.9.0]: https://github.com/netresearch/t3x-nr-llm/compare/v0.8.0...v0.9.0
[0.8.0]: https://github.com/netresearch/t3x-nr-llm/compare/v0.7.0...v0.8.0
[0.7.0]: https://github.com/netresearch/t3x-nr-llm/releases/tag/v0.7.0
