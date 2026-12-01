<!-- SPDX-License-Identifier: GPL-2.0-or-later -->
<!-- SPDX-FileCopyrightText: Netresearch DTT GmbH -->
<!-- Managed by agent: keep sections and order; edit content, not structure. Last updated: 2026-08-19 -->

# AGENTS.md — Tests

<!-- AGENTS-GENERATED:START overview -->
## Overview
Comprehensive test suite: PHPUnit 11/12/13 (cross-compatible), TYPO3 Testing Framework, PHPat architecture tests, Eris property tests, Infection mutation tests, Playwright E2E. All run via Docker-based `runTests.sh`.
<!-- AGENTS-GENERATED:END overview -->

<!-- AGENTS-GENERATED:START setup -->
## Setup
```bash
# ALWAYS use runTests.sh — NEVER run phpunit directly
./Build/Scripts/runTests.sh -s unit              # Unit tests
./Build/Scripts/runTests.sh -s integration       # Integration tests
./Build/Scripts/runTests.sh -s functional        # Functional tests
./Build/Scripts/runTests.sh -s functional -d mariadb  # With MariaDB
./Build/Scripts/runTests.sh -s functional -d postgres -i 17  # With PostgreSQL
./Build/Scripts/runTests.sh -s fuzzy             # Property-based tests
./Build/Scripts/runTests.sh -s mutation          # Mutation testing
./Build/Scripts/runTests.sh -s architecture      # PHPat layer tests
ddev e2e                                         # Playwright E2E (supplies TYPO3_BASE_URL)
./Build/Scripts/runTests.sh -s unitCoverage      # Unit with coverage
./Build/Scripts/runTests.sh -p 8.3               # Pin a PHP version. Omit it unless you have a
                                                 # named reason: the default is derived from
                                                 # composer.json and is the highest supported
                                                 # version the constraint allows (8.5 here).
```
<!-- AGENTS-GENERATED:END setup -->

<!-- AGENTS-GENERATED:START filemap -->
## Build/Tests

| Directory | Framework | Purpose |
|-----------|-----------|---------|
| `Unit/` | PHPUnit 11/12/13 | Fast isolated unit tests |
| `Integration/` | PHPUnit + PSR-18 mocking | API client tests |
| `Functional/` | TYPO3 Testing Framework | Database, repositories, controllers |
| `Architecture/` | PHPat | Layer boundary enforcement |
| `Fuzzy/` | Eris | Property-based/fuzz testing |
| `E2E/Backend/` | PHPUnit | Backend E2E tests |
| `E2E/TCA/` | PHPUnit | TCA field tests |
| `E2E/Playwright/` | Playwright (TS) | Browser-based UI tests |

### Functional suite runtime

The full `./Build/Scripts/runTests.sh -s functional` run includes ~34 provider-connection smoke tests that make REAL outbound HTTPS calls to unreachable providers (deliberate 502 mapping) — the full run takes ~35 min locally while per-class runs stay fast. Scope local runs to the touched test classes; leave the full matrix to CI.

### Runner environment traps (worktrees, Rector, matrix)

- **A fresh worktree needs its own dependency resolution.** `.Build/` is not tracked; copying it from `main/.Build` is the usual shortcut (avoids the WSL2 segfault on a fresh composer resolve), but the copy can be OLDER than `main`'s code — after a dependency bump, PHPStan aborts with an internal error like `Interface "…ForeignEnvelopeRotatorInterface" not found` while analysing an unrelated test. That is a stale `.Build`, not a code defect: run `./Build/Scripts/runTests.sh -s composerUpdate` and re-run the gate. **Without `-p`** — the runner derives the default from `composer.json` and picks the highest supported version the constraint allows, which is 8.5 here. Pinning a lower one for no reason is what creates the `platform_check` collision described two entries below.
- **Without any `.Build/`, `-s composerUpdate` never reaches the runner.** `Build/Scripts/runTests.sh` is only a bootstrap stub, a copy of `assets/Build/Scripts/runTests.stub.sh` from `netresearch/typo3-ci-workflows`: when `.Build/bin/runTests.sh` is missing it runs `composer install` with the HOST's PHP before it reads any option, so `-p` cannot help. On a host PHP above a dev dependency's cap that install exits 2 — on PHP 8.6: `thieleundklose/autotranslate v3.6.0 requires php >= 8.1 <= 8.5.99 -> your php version (8.6.0) does not satisfy that requirement`. Bootstrap with `composer install --ignore-platform-req=php` on the host, which only has to put the runner in place, then run `./Build/Scripts/runTests.sh -s composerUpdate`: it deletes that vendor tree and resolves again inside the PHP 8.5 container. Measured 2026-11-30 in a fresh worktree with host PHP 8.6.0 and composer 2.11.3: both steps exit 0. No copy of another worktree's `.Build/` is needed.
- **The INSTALLED phpunit decides the PHPUnit-BOUND Rector rules, and only those — `-p` decides nothing directly.** `-p` merely chooses which phpunit `composer` resolves; `PHPUnitSetList::COMPOSER_BASED` then binds its rules to what sits in `vendor/`. Measured on ONE checkout in ONE container (PHP 8.5) with `rector/rector` held at 2.6.6 and only the installed phpunit swapped: **13.3.2 reports `RenameMethodRector`, `AllowMockObjectsForDataProviderRector` and `IfToNullCoalescingAssignRector`**; **11.5.56 reports `IfToNullCoalescingAssignRector` alone**, and its hits are the same ones, unchanged in number. The swap moves the two `PHPUnitSetList` rules and leaves the PHP rule untouched; that is the whole of what it decides. Re-running the 11.5.56 build in the 8.2 container gives the identical 13, so the container's PHP is not the variable either. So `-p 8.2` on a tree whose `vendor/` was resolved at the default buys nothing: either `platform_check` aborts it, or it runs the phpunit-13 rules anyway. You need both — resolve under 8.2 (`-s composerUpdate -p 8.2`) AND run under it.
- **Hold the rector version constant across such a comparison, or it invents a mechanism.** A `.Build` from an earlier day knows a different rule set from a freshly resolved one, and nothing in the output says so: `IfToNullCoalescingAssignRector` only arrived in `rector/rector` 2.6.4, and until 2.6.5 it never converted an `isset` guard — so a stale build cannot report those findings whatever phpunit it carries. The first version of the entry above compared a stale build against a fresh one, got two result sets that did not overlap at all, and explained the gap with phpunit. That explanation was false; the second variable was rector. Read `jq -r '.packages[]|select(.name=="rector/rector")|.version' .Build/vendor/composer/installed.json` on both sides before believing a pair of counts.
- **`git status` in the measurement tree, before you believe a clean result.** A gate that finds nothing because its findings are already applied to the working tree looks exactly like a gate that finds nothing because the code is fine, and the output cannot tell you which you have. This is not hypothetical and the reference checkout is where it happens: `~/projects/t3x-nr-llm/main` sat for a week carrying the applied output of a Rector run — the gate had been invoked without `-n` — and a later run there reported clean while a correctly resolved run on the same code reported plenty. Three separate reasons made that one measurement worthless: an old commit, an old rector, and a dirty tree. The two entries above catch the first two; this catches the third, and it is the only one `-s composerUpdate` does not fix.
- **A default-PHP Rector count is unclassified, not clean, and not noise.** The obvious next thought once the phpunit-13 tally above is explained is "the gate is noise, skip it". It is not: on #906 the same shape left exactly one finding under a correctly resolved 8.2 run, and that one was genuine and had to be fixed. Read the rule names, not the count.
- **Run the Rector gate in the LOWEST matrix cell — `-p 8.2` — and nowhere else.** This is not a rule about old PHP, and reading it that way sends you to 8.5. `Build/rector/rector.php` loads `PHPUnitSetList::COMPOSER_BASED`, whose rules bind to the phpunit version composer *installed*, so the PHP version only decides which phpunit that is: 8.2 resolves phpunit 11, 8.3 resolves 12, and **8.4 and 8.5 both resolve 13**. The blocking matrix still runs an 8.2 leg on phpunit 11, so Rector has to reason under 11 or it proposes API that leg cannot compile — `expectExceptionMessage` → `expectExceptionMessageIsOrContains` is bound to `phpunit/phpunit >=13.2`, and every `expectExceptionMessage()` call in the suite would be rewritten to a method phpunit 11 does not have. CI pins the job with `rector-php-version: '8.2'` in `ci.yml`. Running it on 8.4 reports dozens of files CI will never flag — applying those "fixes" breaks the blocking matrix with `Call to an undefined method expectExceptionMessageIsOrContains()` (observed 2026-08-04; a control run on unmodified `main` reproduced the identical finding list, proving the finding was the environment, not the code).
- **And in a worktree it may not run at all.** `composer install` writes `.Build/vendor/composer/platform_check.php` from the PHP it resolved under, and that file FATALS on an older runtime — a `.Build` resolved at the default (8.5, or anything above 8.2) makes the pinned `-p 8.2` die with `Composer detected issues in your platform: … require a PHP version ">= 8.4.1"`. The suite did not fail; it never started. `make gate` names that case explicitly. Either keep a second `.Build` resolved at 8.2 for this one gate or accept CI as the only place it runs — and **say so** when reporting which gates were run. The floor is set by `phpunit/phpunit` 13.3.x and six `symfony/*` v8.1 components (`cache`, `clock`, `event-dispatcher`, `stopwatch`, `type-info`, `var-exporter`), which all declare `php >=8.4.1`; `doctrine/instantiator` 2.1.0 looks like the culprit and is not — its `^8.4` would give 8.4.0. Naming them saves the next reader from hunting a tool bug: it is an ordinary dependency floor, and `-s composerUpdate -p 8.2` in a second worktree resolves phpunit 11.5.56 instead.
- **`Process "…" not found` from Rector is a worker the kernel killed, not a Rector bug.** Rector runs in parallel worker processes; when the host runs out of memory, the kernel's OOM killer ends one of them and Rector reports `In ProcessPool.php line 28: Process "<id>" not found` with no finding and no verdict. Measured on 2026-11-29 on a 31 GB WSL2 host with 32 cores and a full swap: `-s rector -n -p 8.2` failed this way three times in a row, with `.Build` resolved under 8.2. During two of the runs `journalctl -k` (or `dmesg`) shows `Out of memory: Killed process … (php)` inside the runner's container; during the third the OOM killer ended other processes on the host. Check the kernel log first; then free memory (stop other containers and test runs) and run the gate again, or report that Rector reached no verdict here and that CI (`ci / Quality checks (compact)`, step "Run Rector") is where it ran.
- **Keep that second `.Build` outside the checkout.** A copy moved aside inside the worktree (`.Build-8.5`, `.Build.old`) is a second vendor tree to every test that walks the repository: `AgentDocsCountConventionTest` and `AdrCodeCitationTest` skip only the directory named `.Build`, so the unit suite reads the vendored `AGENTS.md` files in the copy and finds two files behind a basename an ADR cites. Those failures have nothing to do with the change. Resolve the 8.2 set in a second worktree as above, or move the copy out of the checkout before running `-s unit`.
- **`thieleundklose/autotranslate` is absent on the PHP 8.6 cells** (it caps at PHP <= 8.5.99; `remove-dev-deps` in `ci.yml`). Its tests skip themselves when its classes are missing — functional ones before `parent::setUp()`, which would load the extension. `ApiSurfaceSnapshotTest` and `NrLlmExceptionInterfaceTest` leave out `AutotranslateTranslator`, which extends `DeepL\Translator`, only while that class is missing. Reproduce a cell locally with `composer remove --dev --no-update thieleundklose/autotranslate` in a scratch worktree, then `runTests.sh -p 8.6 -s composerUpdate`.
- **A local gate run covers one matrix cell; CI covers ten** (PHP 8.2–8.6 × TYPO3 13.4/14.3). A PHPStan finding can be invisible locally and red across all ten legs — e.g. a `willReturnCallback` closure type that resolves differently under another PHPUnit version. Green locally means "no reason to push a known failure", not "CI will pass".
- **"Works locally but breaks in CI"?** Reproduce inside `./Build/Scripts/runTests.sh -s <suite>` first — it uses the same Docker PHP image as CI.
- **`-t <version>` rewrites `composer.json` and does not restore it.** The shared runner runs `composer require --no-update typo3/cms-core:<constraint>` against the repository's own `composer.json`, then resolves. The narrowed constraint stays in the working tree whether the resolve succeeds or fails, and a commit that picks it up ships a release without the other TYPO3 line. `VersionConsistencyTest` cannot catch it: it accepts any single alternative of the documented range, because the CI workflow narrows the same way before installing. After a `-t` run, `git diff composer.json` before anything else; to reproduce a matrix cell without touching your branch, use a throwaway `git worktree add --detach`.
- **A runner killed before its EXIT trap leaves its containers running.** SIGINT and SIGTERM end in `clean_up`; a SIGKILL does not. Two functional runs then compete for the same tmpfs database. Check `docker ps --filter name=functional-` and remove the orphan before the next run.

### Gate order: apply, then re-check

`rector` (apply) and `cgl` (fix) both modify the tree, so any later edit invalidates an earlier green — including an edit by the other gate (Rector adds an import, PHP-CS-Fixer has to sort it) or a `#[CoversClass]` added by hand. Order: `rector` → `cgl` → `rector -n` and `cgl -n` both clean → unit → commit; after any manual edit, start again. If a second round shows each gate exactly undoing the other, stop applying and change the construct they argue about: a closure with an early return made `NewlineAfterStatementRector` demand a blank line that PHP-CS-Fixer removed, and an arrow function satisfied both. A private static helper called only from an instance method trips `LocallyCalledStaticMethodToNonStaticRector`; make it non-static rather than suppressing the rule.

### Functional and integration test traps

- An Extbase backend controller fetched from the container needs `$GLOBALS['TYPO3_REQUEST']` with the backend application type plus `setUpBackendUser()`; a hand-built `BackendUserAuthentication` does not work.
- A PSR-18 test double should record the raw request body and tests should assert on that string: decoding turns JSON `{}` into PHP `[]`. The MCP fixture server is `Fixtures/Mcp/McpTestServer.php`.
- New admin-only AJAX routes get their guard case in `Functional/Controller/Backend/BackendAjaxAdminGuardTest.php`, the central file for those route guards.
- The suite runs on SQLite, MariaDB and PostgreSQL. A trigger that plays a database failure or a concurrent write goes through `Tests/Fixtures/Database/TestTrigger.php`, never through hand-written SQLite/MySQL trigger SQL. A row inserted with a fixed `uid` is fine: on PostgreSQL `ExplicitUidSequenceMiddleware` moves the uid sequence after it, as MySQL's AUTO_INCREMENT does; `lastInsertId()` after such an insert does not return that row's uid on PostgreSQL (it fails, or returns the uid another table's sequence last gave out), so use the uid you inserted.
- A tool over an optional table answers one "not installed" text from both of its catches, on purpose (`ListSchedulerTasksTool` on `tx_scheduler_task`). Splitting the second catch into an "installed but unreadable" message passed locally and failed every SQLite functional job in CI: there a missing table does not make the schema lookup throw, it surfaces only at the `SELECT`, so the second catch is reached for absence too. `DiagnosticsToolsFunctionalTest::schedulerAbsenceDegradesGracefully` pins the single message.
- A uid taken from a request body is validated with `FILTER_VALIDATE_INT`, never cast: `is_numeric('1.9')` is true and `(int) '1.9'` is 1, which addresses a record nobody named. A test for that needs a real row at the coerced uid, or the case fails for the wrong reason (404).
<!-- AGENTS-GENERATED:END filemap -->

<!-- AGENTS-GENERATED:START code-style -->
## Code style
- PHPUnit attributes: `#[Test]`, `#[CoversClass(...)]`, `#[DataProvider(...)]`
- PHPUnit 11/12/13 cross-compatibility: use `#[CoversNothing]` for enums/exceptions
- Argument expectations need an invocation rule: `$mock->expects(self::once())->method('x')->with(...)`. Without `expects()`, `method()` returns an `InvocationStubber`, which has `with()` in PHPUnit 12.5 and no longer in 13 (absent in 13.1 and 13.3), so a bare `method()->with()` fails on the 8.4 and 8.5 legs. `composer.lock` is not committed, so a fresh resolve is what brings 13 in.
- `failOnWarning=true` in phpunit.xml
- One resource per test: never share fixtures between tests
- CI is authoritative: local DDEV for debugging only
<!-- AGENTS-GENERATED:END code-style -->

<!-- AGENTS-GENERATED:START coverage -->
## Coverage Requirements
- MSI target: 70% — a goal, not a gate. Mutation runs weekly and report-only (`run-mutation-tests` is gated on `schedule` in `ci.yml`, and the Infection step is `continue-on-error`).
- Covered MSI target: 74%
- `Domain\Model` excluded from mutation testing
- Use `assert(isset($result['key']))` for PHPStan array narrowing (not `assertArrayHasKey`)
<!-- AGENTS-GENERATED:END coverage -->

<!-- AGENTS-GENERATED:START security -->
## Security
- Never use real API keys in tests
- Mock HTTP clients for integration tests
- Functional test fixtures use CSV datasets
<!-- AGENTS-GENERATED:END security -->

<!-- AGENTS-GENERATED:START checklist -->
## PR Checklist
- [ ] New code has unit tests
- [ ] API interactions have integration tests
- [ ] TYPO3 features have functional tests
- [ ] Architecture rules pass
- [ ] Mutation testing MSI >= 70%
- [ ] Tests run via `runTests.sh`, not phpunit directly
<!-- AGENTS-GENERATED:END checklist -->

<!-- AGENTS-GENERATED:START examples -->
## Examples
> **Look at real tests:**
> - Unit: `Unit/Service/Feature/CompletionServiceTest.php`
> - Functional: `Functional/Repository/` (CSV fixtures in `Functional/Fixtures/`)
> - Architecture: `Architecture/ControllerLayerTest.php`
> - E2E (Playwright): `E2E/Playwright/wizard.spec.ts`
> - E2E (PHP): `E2E/Backend/SetupWizardE2ETest.php`
<!-- AGENTS-GENERATED:END examples -->

<!-- AGENTS-GENERATED:START help -->
## When Stuck
- Test docs: `Documentation/Testing/` — UnitTesting, FunctionalTesting, EndToEndTesting, CiConfiguration
- PHPUnit 11/12/13 compat notes: `Documentation/Testing/CiConfiguration.rst`
- Run with `-v` for verbose: `./Build/Scripts/runTests.sh -s unit -v`
<!-- AGENTS-GENERATED:END help -->
