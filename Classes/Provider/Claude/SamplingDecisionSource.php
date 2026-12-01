<?php

/*
 * Copyright (c) 2025-2026 Netresearch DTT GmbH
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Netresearch\NrLlm\Provider\Claude;

/**
 * Which source decided whether a Claude model record is sent `temperature`
 * and `top_p` (ADR-330).
 *
 * @internal not part of the @api surface; may change without notice (ADR-127)
 */
enum SamplingDecisionSource: string
{
    /**
     * The record's own measurement, taken under the API version the adapter sends.
     */
    case Probe = 'probe';

    /**
     * {@see ClaudeSamplingSupport}, the table in code.
     */
    case Table = 'table';
}
