<?php

/*
 * Copyright (c) 2025-2026 Netresearch DTT GmbH
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Netresearch\NrLlm\Provider\Claude;

/**
 * Whether a Claude model record is sent `temperature` and `top_p`, and
 * which source decided it (ADR-330).
 *
 * @internal not part of the @api surface; may change without notice (ADR-127)
 */
final readonly class ClaudeSamplingDecision
{
    public function __construct(
        public bool $acceptsSampling,
        public SamplingDecisionSource $source,
    ) {}

    public function isAcceptsSampling(): bool
    {
        return $this->acceptsSampling;
    }

    /**
     * The source as a plain string, for the model list template.
     */
    public function getSourceValue(): string
    {
        return $this->source->value;
    }
}
