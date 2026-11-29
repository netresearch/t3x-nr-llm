<?php

/*
 * Copyright (c) 2025-2026 Netresearch DTT GmbH
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Netresearch\NrLlm\Provider\Claude;

/**
 * Whether a Claude model still accepts the sampling parameters
 * `temperature` and `top_p`.
 *
 * Anthropic's "API parameter deprecations" table (read on 2026-11-28, not
 * measured against the API) states that `temperature`, `top_p` and `top_k`
 * return HTTP 400 when set to a non-default value on Claude 4.7 and later
 * models, and that API version 2026-10-21 removes them for every model.
 *
 * The check is an allow-list of the families released before Claude 4.7:
 * Claude 1 to 3.x and Claude 4 to 4.6 in their Anthropic, Vertex (`@date`)
 * and Bedrock (`-v1:0`) spellings. Every other id gets no sampling
 * parameters: Claude 4.7 and later, Fable, Mythos, a model released after
 * this table, and a deployment name a gateway made up. Leaving a parameter
 * out of a request costs at most the effect of that setting; sending it to a
 * model that rejects it fails the whole request.
 */
final class ClaudeSamplingSupport
{
    public static function acceptsSamplingParameters(string $modelId): bool
    {
        $model = strtolower(trim($modelId));

        // Only Bedrock's `anthropic.` prefix is removed, optionally behind an
        // inference-profile region (`us.`, `global.`). Any other text before
        // `claude-` is a deployment name, and the model behind it is unknown.
        $model = (string) preg_replace('/^(?:[a-z]+\.)?anthropic\./', '', $model);
        if (!str_starts_with($model, 'claude-')) {
            return false;
        }

        // Claude Instant, 1, 2 and 3.x (`claude-2.1`, `claude-3-5-sonnet-…`).
        if (preg_match('/^claude-(?:instant|[1-3](?!\d))/', $model) === 1) {
            return true;
        }

        // Claude 4 to 4.6: `claude-opus-4-20250514`, `claude-opus-4-1-20250805`,
        // `claude-sonnet-4-6`, `claude-sonnet-4-5@20250929`. A minor version of
        // 7 or more (`claude-opus-4-7`) does not match.
        return preg_match(
            '/^claude-(?:opus|sonnet|haiku)-4(?:-[0-6](?!\d))?(?:$|-\d{8}|-latest|-v\d|@)/',
            $model,
        ) === 1;
    }
}
