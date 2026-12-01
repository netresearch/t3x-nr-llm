<?php

/*
 * Copyright (c) 2025-2026 Netresearch DTT GmbH
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Netresearch\NrLlm\Provider\Claude;

/**
 * What one sampling probe of a Claude model record found (ADR-330).
 *
 * Only {@see self::Accepted} and {@see self::Rejected} are measurements.
 * The two other cases store nothing, so an earlier measurement stays and a
 * record that was never measured stays empty.
 *
 * @internal not part of the @api surface; may change without notice (ADR-127)
 */
enum SamplingProbeOutcome: string
{
    /**
     * HTTP 200 with a Messages response: the model accepts `temperature`.
     */
    case Accepted = 'accepted';

    /**
     * HTTP 400 whose error names `temperature`: the model refuses it.
     */
    case Rejected = 'rejected';

    /**
     * An answer about the model that says nothing about sampling: 404, a 403
     * (a gateway key can be limited to some models), a 400 about another field.
     */
    case Inconclusive = 'inconclusive';

    /**
     * An answer about the provider: 401, 429, 5xx, a timeout, a transport or configuration error.
     */
    case ProviderFailed = 'provider_failed';

    /**
     * Nothing was sent: the provider gave an answer about itself a moment
     * ago, so the probe leaves it alone for a while.
     */
    case Paused = 'paused';

    /**
     * Classify a 4xx answer to the probe from its status and raw body.
     *
     * The raw body is read because the exception message passes through the
     * provider's error sanitiser.
     */
    public static function fromClientError(int $httpStatus, string $responseBody): self
    {
        return match (true) {
            $httpStatus === 400 && stripos($responseBody, 'temperature') !== false => self::Rejected,
            in_array($httpStatus, [401, 429], true)                                => self::ProviderFailed,
            default                                                                => self::Inconclusive,
        };
    }

    public function isMeasurement(): bool
    {
        return $this === self::Accepted || $this === self::Rejected;
    }
}
