<?php

/*
 * Copyright (c) 2025-2026 Netresearch DTT GmbH
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Netresearch\NrLlm\Service;

use Netresearch\NrLlm\Domain\Enum\ServiceAccountScope;
use Netresearch\NrLlm\Domain\Model\LlmConfiguration;
use Netresearch\NrLlm\Domain\Model\Model;
use Netresearch\NrLlm\Domain\Repository\LlmConfigurationRepository;
use Netresearch\NrLlm\Domain\ValueObject\AiActorContext;
use Netresearch\NrLlm\Domain\ValueObject\ConfigurationIdentifier;
use Netresearch\NrLlm\Exception\AccessDeniedException;
use Netresearch\NrLlm\Exception\ConfigurationInactiveException;
use Netresearch\NrLlm\Exception\ConfigurationNotFoundException;
use Netresearch\NrLlm\Service\Site\SiteLlmSettings;

/**
 * Resolves the backend-module-managed default configuration for generic
 * (provider-agnostic) completion / chat / stream calls, and named
 * configurations by identifier for user-less contexts (ADR-070).
 *
 * Extracted from {@see LlmServiceManager} so the "which configuration drives
 * this call" decision — and the guards around an access-restricted or
 * model-less default — live in one collaborator that the generic dispatch
 * methods share. The repository is optional so unit constructions that do not
 * exercise the default-configuration path can omit it (matching the manager's
 * former nullable dependency).
 */
final readonly class ConfigurationResolver
{
    public function __construct(
        private ?LlmConfigurationRepository $configurationRepository = null,
        // What a site names for its calls (ADR-244). Optional like the
        // repository: without it no site names anything, which is the
        // behaviour before site settings existed.
        private ?SiteLlmSettings $siteSettings = null,
    ) {}

    /**
     * Resolve the effective configuration for a configuration-driven completion.
     *
     * Returns the explicitly passed configuration when set, otherwise the
     * backend-module-managed active default — resolved through the very same
     * guards the generic complete()/chat() path uses (see
     * {@see self::resolveDefaultConfiguration()}), so callers never duplicate
     * that logic. Returns null when neither resolves; the caller must then
     * dispatch through the generic path so the existing "no provider specified"
     * error is raised.
     */
    public function resolveEffectiveConfiguration(?LlmConfiguration $configuration = null): ?LlmConfiguration
    {
        return $configuration ?? $this->resolveDefaultConfiguration(null);
    }

    /**
     * Resolve the backend-module-managed default configuration for a generic
     * (provider-agnostic) completion/chat call. Returns null when the caller
     * pinned an explicit provider, when no repository is wired (unit tests), or
     * when no active default configuration exists — in which case the generic
     * path requires a per-call pinned provider and otherwise throws (there is
     * no extension-config default-provider fallback; see ADR-034).
     *
     * Uses the repository directly rather than LlmConfigurationService, whose
     * getDefaultConfiguration() enforces a backend-user access check that the
     * CLI worker (Symfony Messenger consumer) has no user for.
     */
    public function resolveDefaultConfiguration(?string $providerKey, ?string $siteIdentifier = null): ?LlmConfiguration
    {
        if ($providerKey !== null) {
            return null;
        }

        // The configuration the call's site names replaces the installation
        // default, and nothing else (ADR-244). A site that names one that cannot
        // be used fails the call here instead of falling back.
        $siteConfiguration = $this->resolveForSite($siteIdentifier);
        if ($siteConfiguration instanceof LlmConfiguration) {
            return $siteConfiguration;
        }

        $configuration = $this->configurationRepository?->findDefault();

        // Treat as "no default" when the default configuration is missing, is in fixed mode
        // without a model (getAdapterFromConfiguration() would throw), or is access-restricted
        // to specific BE groups. A criteria-mode default stores no model (ADR-333) and is
        // used: the call selects its model as for any criteria-mode configuration (#1507).
        // Returning null here means the generic call needs a per-call pinned provider —
        // otherwise getProvider(null) throws. The generic chat()/complete()/streamChat()
        // path has no backend-user context to enforce group membership against (notably the CLI
        // worker), so an access-restricted default must not be auto-applied to arbitrary callers.
        if (!$configuration instanceof LlmConfiguration
            || (!$configuration->usesCriteriaSelection() && !$configuration->getLlmModel() instanceof Model)
            || $configuration->hasAccessRestrictions()
        ) {
            return null;
        }

        return $configuration;
    }

    /**
     * The configuration a site names in its settings (ADR-244), or null when it
     * names none — no setting, an unknown site, no site given.
     *
     * Null is the caller's cue to make its own choice: an extension with its
     * own fallback puts the site's configuration between its explicit choice
     * and the installation default. A site that names a configuration that
     * cannot be used is NOT null: falling back to the installation default
     * would send the site's text to a provider the site was set up to avoid.
     * The same guards as the identifier lookups apply — without an actor a
     * group-restricted configuration is refused, with one it is evaluated.
     *
     * @throws ConfigurationNotFoundException when the named configuration does not exist
     * @throws ConfigurationInactiveException when it is deactivated
     * @throws AccessDeniedException          when it is restricted and the actor (or a user-less call) may not use it
     */
    public function resolveForSite(?string $siteIdentifier, ?AiActorContext $actor = null): ?LlmConfiguration
    {
        $identifier = $this->siteSettings?->configurationIdentifier($siteIdentifier) ?? '';
        if ($identifier === '') {
            return null;
        }

        return $actor instanceof AiActorContext
            ? $this->getActiveByIdentifierForActor(new ConfigurationIdentifier($identifier), $actor)
            : $this->getActiveByIdentifier(new ConfigurationIdentifier($identifier));
    }

    /**
     * Resolve an active configuration by its identifier for user-less contexts
     * (CLI, Symfony Messenger consumers, anonymous frontend requests).
     *
     * Counterpart of LlmConfigurationServiceInterface::getConfiguration(),
     * which enforces a backend-user access check that user-less callers cannot
     * satisfy. Applies the same refusal policy as
     * {@see self::resolveDefaultConfiguration()}: an access-restricted
     * configuration is not resolvable without a user to check the BE group
     * membership against (ADR-070). Unlike the default path this does not
     * require a directly assigned model — criteria-mode configurations resolve
     * their model at call time via the *ForConfiguration() entry points
     * (ADR-066).
     *
     * @throws ConfigurationNotFoundException when no configuration with the identifier exists (or no repository is wired)
     * @throws ConfigurationInactiveException when the configuration exists but is deactivated
     * @throws AccessDeniedException          when the configuration is restricted to BE groups (ADR-070)
     */
    public function getActiveByIdentifier(ConfigurationIdentifier $identifier): LlmConfiguration
    {
        $configuration = $this->configurationRepository?->findOneByIdentifier($identifier->value);

        if (!$configuration instanceof LlmConfiguration) {
            throw new ConfigurationNotFoundException(
                sprintf('LLM configuration "%s" not found', $identifier->value),
                1784211001,
            );
        }

        if (!$configuration->isActive()) {
            throw new ConfigurationInactiveException(
                sprintf('LLM configuration "%s" is not active', $identifier->value),
                1784211002,
            );
        }

        if ($configuration->hasAccessRestrictions()) {
            throw new AccessDeniedException(
                sprintf(
                    'LLM configuration "%s" is restricted to backend groups'
                    . ' and cannot be resolved without a user context',
                    $identifier->value,
                ),
                1784211003,
            );
        }

        return $configuration;
    }

    /**
     * Resolve an active configuration by identifier for a known actor.
     *
     * The counterpart of {@see self::getActiveByIdentifier()} for callers that
     * do have a caller identity: a group-restricted configuration resolves when
     * the actor is an administrator, a service account that declares the
     * {@see ServiceAccountScope::CONFIGURATION_USE}
     * scope (ADR-110), or a member of one of the configuration's backend groups.
     * Unlike {@see LlmConfigurationService::hasAccess()},
     * the check runs against the passed actor rather than the ambient
     * `$GLOBALS['BE_USER']`, so a worker can act for the user who queued the
     * work (ADR-070, ADR-083).
     *
     * @throws ConfigurationNotFoundException when no configuration with the identifier exists (or no repository is wired)
     * @throws ConfigurationInactiveException when the configuration exists but is deactivated
     * @throws AccessDeniedException          when the actor is not entitled to the restricted configuration
     */
    public function getActiveByIdentifierForActor(ConfigurationIdentifier $identifier, AiActorContext $actor): LlmConfiguration
    {
        $configuration = $this->configurationRepository?->findOneByIdentifier($identifier->value);

        if (!$configuration instanceof LlmConfiguration) {
            throw new ConfigurationNotFoundException(
                sprintf('LLM configuration "%s" not found', $identifier->value),
                1784211001,
            );
        }

        if (!$configuration->isActive()) {
            throw new ConfigurationInactiveException(
                sprintf('LLM configuration "%s" is not active', $identifier->value),
                1784211002,
            );
        }

        if (!$this->actorMayUse($configuration, $actor)) {
            throw new AccessDeniedException(
                sprintf(
                    'LLM configuration "%s" is restricted to backend groups %s is not a member of',
                    $identifier->value,
                    $actor->describe(),
                ),
                1784211004,
            );
        }

        return $configuration;
    }

    /**
     * Whether this actor may use this configuration at all (ADR-070, ADR-167).
     *
     * The same rule {@see self::getActiveByIdentifierForActor()} enforces, as a
     * predicate over an entity the caller already holds: an unrestricted
     * configuration is usable by anyone, a restricted one by an administrator, by
     * a service account carrying the
     * {@see ServiceAccountScope::CONFIGURATION_USE} scope (ADR-110), or by a
     * member of one of its backend groups.
     *
     * Public because a readout has to be able to ASK the rule without triggering
     * it. Routing the Governance tab's simulator through the throwing entry point
     * would have meant re-querying by identifier and catching one of three
     * exception types to tell "refused" from "not found" — and a second copy of
     * the group comparison in the simulator would be the copy that ages
     * (the warning {@see Tool\EditorActionCatalogue}
     * already carries). One implementation, two callers.
     *
     * An anonymous actor — the fail-closed context a uid that no longer resolves
     * produces — is a member of no group, so a restricted configuration is
     * refused for it and an unrestricted one is not.
     */
    /**
     * The installation default, for an actor who is actually present (ADR-188).
     *
     * The sibling {@see self::resolveDefaultConfiguration()} refuses an
     * access-restricted default outright, and that is right where it is used:
     * the generic chat()/complete() path has no backend user to check group
     * membership against, so applying a restricted default there would hand it
     * to arbitrary callers, the CLI worker included. A conversation is the
     * opposite situation — it always has an actor — so the restriction is
     * evaluated instead of used as a reason to give up.
     *
     * Activity is not checked here because
     * {@see LlmConfigurationRepository::findDefault()}
     * already matches on `isActive = true` — a deactivated default is not a
     * default. That matters more than it looks: binding a session to an
     * inactive configuration would open the session and then kill its first
     * turn, because {@see self::getActiveByIdentifierForActor()} refuses one.
     *
     * Null when there is no default, when a fixed-mode default carries no
     * model, or when this actor may not use it. The caller decides what that means; here it is not
     * an error, because "this installation has no default yet" is a setup state
     * rather than a failure.
     */
    public function resolveDefaultForActor(AiActorContext $actor): ?LlmConfiguration
    {
        $configuration = $this->configurationRepository?->findDefault();

        if (!$configuration instanceof LlmConfiguration) {
            return null;
        }

        // A model is required of a FIXED-mode configuration and of nothing
        // else. A criteria-mode one has no `llm_model` by design — it picks one
        // per call from its criteria — and {@see self::getActiveByIdentifierForActor()},
        // which every later turn of the session goes through, does not ask for
        // one either. Demanding it here would make a valid criteria default
        // unable to open a session at all, while the identical configuration
        // works for every session that names it explicitly.
        if (!$configuration->usesCriteriaSelection() && !$configuration->getLlmModel() instanceof Model) {
            return null;
        }

        return $this->actorMayUse($configuration, $actor) ? $configuration : null;
    }

    public function actorMayUse(LlmConfiguration $configuration, AiActorContext $actor): bool
    {
        if (!$configuration->hasAccessRestrictions()) {
            return true;
        }

        if ($actor->isAdmin) {
            return true;
        }

        if ($actor->isServiceAccount()) {
            return $actor->hasScope(ServiceAccountScope::CONFIGURATION_USE);
        }

        $allowed = [];
        foreach ($configuration->getBeGroups() as $group) {
            $uid = $group->getUid();
            if ($uid !== null) {
                $allowed[] = $uid;
            }
        }

        return array_intersect($actor->backendGroupIds, $allowed) !== [];
    }
}
