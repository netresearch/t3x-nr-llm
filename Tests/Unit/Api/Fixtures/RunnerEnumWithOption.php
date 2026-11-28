<?php

/*
 * Copyright (c) 2025-2026 Netresearch DTT GmbH
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Netresearch\NrLlm\Tests\Unit\Api\Fixtures;

/**
 * RunnerEnum with an optional parameter: an enum cannot be extended, so
 * nothing overrides run().
 */
enum RunnerEnumWithOption: string
{
    case One = 'one';

    public function run(string $a, int $limit = 0): string
    {
        return $a . $limit;
    }
}
