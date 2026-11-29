<?php

/*
 * Copyright (c) 2025-2026 Netresearch DTT GmbH
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Netresearch\NrLlm\Tests\Unit\Provider\Claude;

use Netresearch\NrLlm\Provider\Claude\ClaudeSamplingSupport;
use Netresearch\NrLlm\Tests\Unit\AbstractUnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(ClaudeSamplingSupport::class)]
final class ClaudeSamplingSupportTest extends AbstractUnitTestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function modelsReleasedBeforeClaude47(): iterable
    {
        yield 'Claude 2.1' => ['claude-2.1'];
        yield 'Claude Instant' => ['claude-instant-1.2'];
        yield 'Claude 3 Opus' => ['claude-3-opus-20240229'];
        yield 'Claude 3.5 Sonnet' => ['claude-3-5-sonnet-20241022'];
        yield 'Claude 3.5 Haiku alias' => ['claude-3-5-haiku-latest'];
        yield 'Claude 3.7 Sonnet' => ['claude-3-7-sonnet-20250219'];
        yield 'Claude Opus 4' => ['claude-opus-4-20250514'];
        yield 'Claude Sonnet 4 alias' => ['claude-sonnet-4-0'];
        yield 'Claude Opus 4.1' => ['claude-opus-4-1-20250805'];
        yield 'Claude Opus 4.5' => ['claude-opus-4-5-20251124'];
        yield 'Claude Sonnet 4.5' => ['claude-sonnet-4-5-20250929'];
        yield 'Claude Haiku 4.5 alias' => ['claude-haiku-4-5'];
        yield 'Claude Sonnet 4.6' => ['claude-sonnet-4-6'];
        yield 'Claude Opus 4.6' => ['claude-opus-4-6'];
        yield 'Vertex spelling' => ['claude-sonnet-4-5@20250929'];
        yield 'Bedrock spelling' => ['anthropic.claude-sonnet-4-5-20250929-v1:0'];
        yield 'Bedrock cross-region inference profile' => ['us.anthropic.claude-sonnet-4-5-20250929-v1:0'];
        yield 'upper case and blanks' => ['  Claude-Sonnet-4-5  '];
    }

    #[Test]
    #[DataProvider('modelsReleasedBeforeClaude47')]
    public function acceptsSamplingParametersForModelsReleasedBeforeClaude47(string $modelId): void
    {
        self::assertTrue(ClaudeSamplingSupport::acceptsSamplingParameters($modelId));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function modelsThatRejectSamplingParameters(): iterable
    {
        yield 'Claude Opus 4.7' => ['claude-opus-4-7'];
        yield 'Claude Opus 4.8' => ['claude-opus-4-8'];
        yield 'Claude Sonnet 5' => ['claude-sonnet-5'];
        yield 'Claude Opus 5' => ['claude-opus-5'];
        yield 'Claude Sonnet 5.5' => ['claude-sonnet-5-5'];
        yield 'Claude Haiku 5.5' => ['claude-haiku-5-5'];
        yield 'Claude Opus 5.5' => ['claude-opus-5-5'];
        yield 'Claude Fable 5.2' => ['claude-fable-5-2'];
        yield 'Claude Mythos' => ['claude-mythos-5'];
        yield 'Bedrock Claude Sonnet 5.5' => ['anthropic.claude-sonnet-5-5'];
        yield 'Bedrock global Fable' => ['global.anthropic.claude-fable-5-2'];
        yield 'a two-digit Claude 4 minor version' => ['claude-opus-4-10'];
        yield 'a Claude 3 lookalike of a later major' => ['claude-30-opus'];
        yield 'a gateway deployment name' => ['my-claude-deployment'];
        yield 'a gateway deployment name that ends in a Claude id' => ['my-claude-sonnet-4-5'];
        yield 'no Claude id at all' => ['gpt-4o'];
        yield 'empty' => [''];
    }

    #[Test]
    #[DataProvider('modelsThatRejectSamplingParameters')]
    public function refusesSamplingParametersForEveryOtherModel(string $modelId): void
    {
        self::assertFalse(ClaudeSamplingSupport::acceptsSamplingParameters($modelId));
    }
}
