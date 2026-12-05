<!-- SPDX-License-Identifier: GPL-2.0-or-later -->
<!-- SPDX-FileCopyrightText: Lufox Digital GmbH -->
# Contributing to nr_llm

Thank you for your interest in contributing to the TYPO3 LLM extension!

## Development Setup

### Prerequisites

- PHP 8.2+
- [DDEV](https://ddev.readthedocs.io/) for local development
- Composer
- Node.js 20+ (for E2E tests)

### Getting Started

```bash
# Clone the repository
git clone https://github.com/lufox-digital/t3x-nr-llm.git
cd t3x-nr-llm

# Start DDEV
ddev start

# Install dependencies
ddev composer install

# Run tests
ddev exec ".Build/bin/phpunit -c Build/phpunit.xml"
```

## Code Quality

Before submitting a PR, ensure all checks pass:

```bash
# Code style, PHPStan, unit, integration and fuzzy tests.
# Rector and the functional tests are not part of this script — CI runs those
# too, so run them individually before pushing.
ddev exec "composer ci"

# Or run individually:
ddev exec ".Build/bin/php-cs-fixer fix --config=.php-cs-fixer.dist.php --dry-run"
ddev exec ".Build/bin/phpstan analyse -c Build/phpstan/phpstan.neon"
ddev exec ".Build/bin/phpunit -c Build/phpunit.xml"
ddev exec ".Build/bin/rector process --config=Build/rector/rector.php --dry-run"
```

## API Stability Markers

Every class-level docblock carries `@api`, `@api Extension point: …` or
`@internal` (ADR-127, `Documentation/Api/Stability.rst`). New classes pick a
marker at creation time. `@api` means the semver promise covers it — every
type in its method signatures must be `@api` too. Extension-point interfaces
must not gain a new abstract member within a major version. Everything else
is `@internal`.

The rendered `@api` surface — constructors included — is frozen in
`Tests/Unit/Api/api-surface.txt`. The snapshot test classifies its own
failure: **additive** (a new class, interface or enum, a new concrete method or
a property of a class, a new constant, an abstract class made concrete, a
final class made non-final, an abstract method given a body, trailing parameters with a default value or a parameter that gains a
default on a constructor, a method of a `final` class or an
enum, or a `final` method, an interface a class now implements without
leaving methods open) means
regenerate the file and note it in an `added` fragment; **breaking** (anything
removed or changed, a new required parameter, a new optional one on an
overridable, interface or abstract method, a class or method made `final` and a changed
`extends` or a removed
`implements` included, a new method on an `@api` interface, a new public,
protected or (on a trait) private abstract method on an `@api` abstract class or trait, a new case of an `@api`
enum) means stop and decide; **check by hand** (a vanished protected or private
abstract method, a third-party interface added to an abstract class) means read the
class, since the snapshot cannot tell a body from a deletion or see the
methods such an interface leaves open.

Removing or narrowing something `@api` follows
`Documentation/Api/Deprecation.rst`: deprecate in a minor, keep it working
through one further minor line, remove in the next major, and add the
migration row the inventory test requires. Which TYPO3 and PHP versions the
promise is made on is `Documentation/Api/SupportMatrix.rst`, and it is
asserted against `composer.json`, `ext_emconf.php` and the CI matrix.

## Testing Requirements

**All contributions MUST include appropriate tests.**

| Change Type | Required Tests |
|-------------|----------------|
| New feature | Unit tests + Integration tests |
| Bug fix | Regression test (proves the fix) |
| Refactoring | Existing tests must pass |
| New provider | Unit tests + Integration tests |
| API changes | Update affected tests |

### Test Types

```bash
# Unit tests
composer ci:test:php:unit

# Integration tests
composer ci:test:php:integration

# Functional tests (requires DDEV)
ddev exec "composer ci:test:php:functional"

# Fuzzy/Property-based tests
composer ci:test:php:fuzzy

# Mutation tests (code quality)
composer ci:test:php:mutation

# E2E tests (requires DDEV + Playwright)
npm run test:e2e
```

### Coverage Requirements

- New code should have reasonable test coverage
- Critical paths (security, API calls) require high coverage
- Run `composer test -- --coverage-html=coverage` to view coverage report

## Security Guidelines

- **Never commit secrets** (API keys, passwords, tokens)
- **Escape all output** - use `htmlspecialchars()` for HTML, Fluid auto-escaping
- **Validate all input** - use DTOs with type-safe extraction
- **Use parameterized queries** - Extbase Query or QueryBuilder
- **Report vulnerabilities** privately via [GitHub Security Advisories](https://github.com/lufox-digital/t3x-nr-llm/security/advisories/new)

See [SECURITY.md](SECURITY.md) for vulnerability reporting.

## Pull Request Process

1. Fork the repository
2. Create a feature branch (`git checkout -b feature/amazing-feature`)
3. Make your changes
4. **Write/update tests** (required)
5. Ensure all tests pass
6. Commit using [conventional commits](https://www.conventionalcommits.org/)
7. Push and open a Pull Request

### PR Checklist

- [ ] Tests added/updated
- [ ] All CI checks pass
- [ ] Documentation updated (if applicable)
- [ ] Changelog fragment added under `changelog.d/`
- [ ] ADR added under `Documentation/Adr/` if the public surface changed
- [ ] No secrets committed
- [ ] Follows existing code style

### Changelog and ADRs

Every change that a consumer or an integrator can notice gets a changelog
fragment: one file `changelog.d/<branch-slug>.<section>.md` holding the bullet
or bullets, where `<section>` is the Keep a Changelog section that fits
(`added` / `changed` / `deprecated` / `removed` / `fixed` / `security`), or
`upgrading` for an upgrade instruction. Do not edit `## [Unreleased]` in
`CHANGELOG.md` directly: every PR that did conflicted with every other open
PR as soon as one of them merged. `changelog.d/README.md` describes the format;
`composer ci:test:changelog` checks it. The release commit folds the fragments
into `CHANGELOG.md` with `composer changelog:collect`. Version bumps belong to
the release commit, never to a feature PR.

A breaking change gets a top-level bullet that opens with `- **BREAKING`
(upper case, then no letter, digit or underscore) and says what a consumer has
to change, in whichever fragment section fits (often `changed`, `removed` or
`upgrading`). In a fragment, in `[Unreleased]` and in a release after 0.55.1
the word `breaking` (any case) may stand only there, once, as that marker;
`composer ci:test:changelog:sections` refuses every other occurrence, inline
code and fenced code included: `**Breaking:**`, a nested bullet, the word
quoted as code and prose such as "not a breaking change". Write the marker or
reword the line. Breaking means a breaking
diff of `Tests/Unit/Api/api-surface.txt` (a new method on an `@api` interface,
a new abstract method on an `@api` abstract class and a new case of an `@api`
enum included) or a behaviour change consumers
have to handle, such as a new run status they must know.

A change to the public surface also gets an Architecture Decision Record under
`Documentation/Adr/`, named `Adr<N><Description>.rst` — take the next free
number and follow the format of an existing one. Add the file name to the
`toctree` at the bottom of `Documentation/Adr/Index.rst` as well; that toctree
is explicit, so an unregistered ADR renders as an orphan page nothing links to.
Public surface means anything
a consumer builds against: an interface, a DI-tagged extension point, a database
table, a TCA field, an Extension Configuration key, a console command, or the
behaviour of any of them. Recording *why* matters more than recording what; the
diff already shows what.

### Versioning during 0.x

In 0.x.y the middle number x rises **only** for a breaking change, and then by
one, to 0.x+1.0. New features, fixes, additive API changes (a new class,
interface or enum, a new concrete method of a class) and additive database changes (new
columns or tables with defaults) raise only y. A new method on an `@api`
interface, a new abstract method on an `@api` abstract class and a new case of
an `@api` enum are breaking. The reason is the
caret: `^0.54` admits only 0.54.*, so every rise of x makes each extension that
depends on nr_llm widen its constraint and release. Before choosing the
version, read `[Unreleased]` and the pending `changelog.d/` fragments for
`- **BREAKING` bullets, and diff `Tests/Unit/Api/api-surface.txt` against the
last tag. `composer ci:test:changelog` (and `make changelog`) refuses a release
after 0.55.1 that raises x without a `- **BREAKING` bullet or by more than one,
or keeps x with one. The full rule is `Documentation/Api/Stability.rst`,
"Versioning during 0.x".

## Commit Messages

We use conventional commits:

- `feat:` New features
- `fix:` Bug fixes
- `docs:` Documentation changes
- `refactor:` Code refactoring
- `test:` Test changes
- `chore:` Maintenance tasks
- `security:` Security fixes

## Adding a New Provider

1. Create a new class extending `AbstractProvider`
2. Implement required methods
3. Add unit tests in `Tests/Unit/Provider/`
4. Add integration tests in `Tests/Integration/Provider/`
5. Update documentation in `Documentation/`
6. Add to TCA adapter type options

## Code Review

All PRs require review by a code owner before merging. Reviews focus on:

- Code quality and maintainability
- Test coverage and quality
- Security considerations
- Documentation completeness

## Governance and policies

This extension follows the organisation-wide Lufox policies wherever it
has no file of its own:

- [Governance](https://github.com/lufox-digital/.github/blob/main/GOVERNANCE.md): ownership, the roles (organisation owner, repository admin, maintainer, contributor) and their responsibilities for reviews, merges, releases and vulnerability reports, how decisions are made and how disagreements are resolved.
- [Roadmap](https://github.com/lufox-digital/.github/blob/main/ROADMAP.md): the maintenance commitment for all repositories. The feature roadmap of this extension is [ROADMAP.md](ROADMAP.md), which takes precedence.
- [Handling of dependency and code analysis findings](https://github.com/lufox-digital/.github/blob/main/SECURITY.md#handling-of-dependency-and-code-analysis-findings): which vulnerability, licence and static-analysis findings must be fixed, by when, and how exceptions are recorded.
- [Secret management](https://github.com/lufox-digital/.github/blob/main/SECURITY.md#secret-management): where CI and release credentials are stored, who may use them, and when they are rotated.
- [Access roster](https://github.com/lufox-digital/.github/blob/main/docs/access-roster.md): every account with admin, maintain or write access to this repository, by role.

Review assignment in this repository is [.github/CODEOWNERS](.github/CODEOWNERS):
every path is owned by the `@lufox-digital/typo3` team. Supported versions and
the vulnerability reporting process are in [SECURITY.md](SECURITY.md).

## Questions?

Open an issue or start a discussion!

## Commit Signing

All commits must be cryptographically signed and carry a DCO sign-off: `git commit -S --signoff`. The `require-signed-commits` ruleset on the default branch enforces the signature (the "Verified" badge on GitHub); the DCO check enforces the `Signed-off-by` trailer — these are two different things and both are required. Quickest setup is SSH signing: register your SSH key as a *signing key* on your GitHub account, then `git config --global gpg.format ssh && git config --global user.signingkey ~/.ssh/<key>.pub`.
