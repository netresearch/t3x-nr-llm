<?php

/*
 * Copyright (c) 2025-2026 Netresearch DTT GmbH
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Netresearch\NrLlm\Provider\Claude;

use Netresearch\NrLlm\Domain\Model\Model;
use Netresearch\NrLlm\Provider\ClaudeProvider;

/**
 * Decides whether a Claude model record is sent `temperature` and `top_p`
 * (ADR-330).
 *
 * The order is: the measurement stored on the record, then
 * {@see ClaudeSamplingSupport}. A measurement counts only when the probe sent
 * the `anthropic-version` the record's requests carry now (the adapter's, or
 * the provider's custom header); one taken under another version is ignored,
 * because `2026-10-21` refuses the parameters for every model.
 *
 * Static like {@see \Netresearch\NrLlm\Provider\OpenAi\ModelRecordProfileResolver}:
 * it reads only the record and the table.
 *
 * @internal not part of the @api surface; may change without notice (ADR-127)
 */
final class ClaudeSamplingResolver
{
    /** The only adapter type the probe and this decision cover (ADR-330). */
    public const ADAPTER_TYPE = 'anthropic';

    public static function appliesTo(Model $model): bool
    {
        return $model->getProvider()?->getAdapterType() === self::ADAPTER_TYPE;
    }

    public static function resolve(Model $model): ClaudeSamplingDecision
    {
        $measured = $model->getSamplingMeasuredFlag();
        if ($measured !== null && $model->getSamplingApiVersion() === self::apiVersionOf($model)) {
            return new ClaudeSamplingDecision($measured, SamplingDecisionSource::Probe);
        }

        return new ClaudeSamplingDecision(
            ClaudeSamplingSupport::acceptsSamplingParameters($model->getModelId()),
            SamplingDecisionSource::Table,
        );
    }

    /**
     * The `anthropic-version` the record's requests carry, as
     * {@see ClaudeProvider::apiVersionFor()} reads it from the provider options.
     */
    private static function apiVersionOf(Model $model): string
    {
        $headers = $model->getProvider()?->getOptionsArray()['customHeaders'] ?? [];

        return ClaudeProvider::apiVersionFor(is_array($headers) ? $headers : []);
    }

    /**
     * The decision per model uid, for the Claude models in the list.
     *
     * @param iterable<mixed> $models
     *
     * @return array<int, ClaudeSamplingDecision>
     */
    public static function resolveForList(iterable $models): array
    {
        $resolved = [];
        foreach ($models as $model) {
            if (!$model instanceof Model) {
                continue;
            }
            $uid = $model->getUid();
            if ($uid !== null && self::appliesTo($model)) {
                $resolved[$uid] = self::resolve($model);
            }
        }

        return $resolved;
    }
}
