<?php

/*
 * Copyright (c) 2025-2026 Netresearch DTT GmbH
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Netresearch\NrLlm\Tests\Unit\Provider\Claude;

use Netresearch\NrLlm\Domain\Model\Model;
use Netresearch\NrLlm\Domain\Model\Provider;
use Netresearch\NrLlm\Provider\Claude\ClaudeSamplingDecision;
use Netresearch\NrLlm\Provider\Claude\ClaudeSamplingResolver;
use Netresearch\NrLlm\Provider\Claude\SamplingDecisionSource;
use Netresearch\NrLlm\Provider\ClaudeProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The resolution order of ADR-330 section 4: the record's measurement under
 * the adapter's API version, then the table (spec 066 R5).
 */
#[CoversClass(ClaudeSamplingResolver::class)]
#[CoversClass(ClaudeSamplingDecision::class)]
final class ClaudeSamplingResolverTest extends TestCase
{
    #[Test]
    public function aMeasuredYesOutranksATableThatSaysNo(): void
    {
        $decision = ClaudeSamplingResolver::resolve($this->model('claude-sonnet-5-5', 'yes', ClaudeProvider::API_VERSION));

        self::assertTrue($decision->acceptsSampling);
        self::assertSame(SamplingDecisionSource::Probe, $decision->source);
        self::assertSame('probe', $decision->getSourceValue());
    }

    #[Test]
    public function aMeasuredNoOutranksATableThatSaysYes(): void
    {
        $decision = ClaudeSamplingResolver::resolve($this->model('claude-sonnet-4-5', 'no', ClaudeProvider::API_VERSION));

        self::assertFalse($decision->acceptsSampling);
        self::assertSame(SamplingDecisionSource::Probe, $decision->source);
    }

    /**
     * A gateway deployment name gets its parameters back from a measurement;
     * the table refuses every id it does not list.
     */
    #[Test]
    public function aMeasuredGatewayNameIsSentSamplingParameters(): void
    {
        self::assertTrue(ClaudeSamplingResolver::resolve($this->model('my-claude-sonnet-4-5', 'yes', ClaudeProvider::API_VERSION))->acceptsSampling);
        self::assertFalse(ClaudeSamplingResolver::resolve($this->model('my-claude-sonnet-4-5', '', ''))->acceptsSampling);
    }

    #[Test]
    public function anUnmeasuredRecordGoesByTheTable(): void
    {
        $older = ClaudeSamplingResolver::resolve($this->model('claude-sonnet-4-5', '', ''));
        $newer = ClaudeSamplingResolver::resolve($this->model('claude-sonnet-5-5', '', ''));

        self::assertTrue($older->acceptsSampling);
        self::assertFalse($newer->acceptsSampling);
        self::assertSame(SamplingDecisionSource::Table, $older->source);
        self::assertSame(SamplingDecisionSource::Table, $newer->source);
    }

    /**
     * API version 2026-10-21 refuses the parameters for every model, so a
     * "yes" measured under another version must not count (ADR-330).
     */
    #[Test]
    public function aMeasurementUnderAnotherApiVersionIsIgnored(): void
    {
        $decision = ClaudeSamplingResolver::resolve($this->model('my-claude-sonnet-4-5', 'yes', '2026-10-21'));

        self::assertFalse($decision->acceptsSampling);
        self::assertSame(SamplingDecisionSource::Table, $decision->source);
    }

    /**
     * A provider custom header can replace the adapter's version; a
     * measurement counts only under the version the requests carry now.
     */
    #[Test]
    public function aMeasurementCountsOnlyUnderTheVersionTheProviderHeaderSends(): void
    {
        $stale = $this->model('my-claude-sonnet-4-5', 'yes', ClaudeProvider::API_VERSION);
        $stale->getProvider()?->setOptions('{"customHeaders":{"anthropic-version":"2026-10-21"}}');
        $current = $this->model('my-claude-sonnet-4-5', 'yes', '2026-10-21');
        $current->getProvider()?->setOptions('{"customHeaders":{"anthropic-version":"2026-10-21"}}');

        self::assertSame(SamplingDecisionSource::Table, ClaudeSamplingResolver::resolve($stale)->source);
        self::assertSame(SamplingDecisionSource::Probe, ClaudeSamplingResolver::resolve($current)->source);
    }

    #[Test]
    public function onlyTheAnthropicAdapterTypeIsCovered(): void
    {
        self::assertTrue(ClaudeSamplingResolver::appliesTo($this->model('claude-sonnet-5-5', '', '')));
        self::assertFalse(ClaudeSamplingResolver::appliesTo($this->model('claude-sonnet-5-5', '', '', 'openrouter')));
        self::assertFalse(ClaudeSamplingResolver::appliesTo(new Model()));
    }

    #[Test]
    public function theListHoldsTheClaudeModelsOnly(): void
    {
        $claude = $this->model('claude-sonnet-5-5', 'yes', ClaudeProvider::API_VERSION, 'anthropic', 7);
        $other  = $this->model('gpt-6', '', '', 'openai', 8);

        $list = ClaudeSamplingResolver::resolveForList([$claude, $other, 'not a model']);

        self::assertSame([7], array_keys($list));
        self::assertTrue($list[7]->isAcceptsSampling());
    }

    private function model(string $modelId, string $measured, string $apiVersion, string $adapterType = 'anthropic', int $uid = 1): Model
    {
        $provider = new Provider();
        $provider->setAdapterType($adapterType);

        $model = new Model();
        $model->_setProperty('uid', $uid);
        $model->setModelId($modelId);
        $model->setProvider($provider);
        $model->_setProperty('samplingMeasured', $measured);
        $model->_setProperty('samplingApiVersion', $apiVersion);
        $model->_setProperty('samplingMeasuredAt', $measured === '' ? 0 : 1764403200);

        return $model;
    }
}
