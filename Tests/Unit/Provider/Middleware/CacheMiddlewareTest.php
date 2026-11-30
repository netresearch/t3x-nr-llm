<?php

/*
 * Copyright (c) 2025-2026 Netresearch DTT GmbH
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Netresearch\NrLlm\Tests\Unit\Provider\Middleware;

use Netresearch\NrLlm\Domain\DTO\FallbackChain;
use Netresearch\NrLlm\Domain\Model\LlmConfiguration;
use Netresearch\NrLlm\Domain\Repository\LlmConfigurationRepository;
use Netresearch\NrLlm\Provider\Exception\ProviderConnectionException;
use Netresearch\NrLlm\Provider\Fallback\FallbackCandidateResolver;
use Netresearch\NrLlm\Provider\Middleware\CacheMiddleware;
use Netresearch\NrLlm\Provider\Middleware\FallbackMiddleware;
use Netresearch\NrLlm\Provider\Middleware\MiddlewarePipeline;
use Netresearch\NrLlm\Provider\Middleware\ProviderCallContext;
use Netresearch\NrLlm\Provider\Middleware\ProviderOperation;
use Netresearch\NrLlm\Service\CacheManagerInterface;
use Netresearch\NrLlm\Service\Health\ProviderHealthServiceInterface;
use Netresearch\NrLlm\Tests\Unit\AbstractUnitTestCase;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\NullLogger;

#[CoversClass(CacheMiddleware::class)]
#[AllowMockObjectsWithoutExpectations]
final class CacheMiddlewareTest extends AbstractUnitTestCase
{
    private CacheManagerInterface&MockObject $cache;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cache = $this->createMock(CacheManagerInterface::class);
    }

    #[Test]
    public function passesThroughWhenNoCacheKeyOnContext(): void
    {
        $this->cache->expects(self::never())->method('get');
        $this->cache->expects(self::never())->method('set');

        $result = $this->pipeline()->run(
            context: ProviderCallContext::forConfiguration(ProviderOperation::Chat, $this->configuration()),
            terminal: static fn (): string => 'ran',
        );

        self::assertSame('ran', $result);
    }

    #[Test]
    public function passesThroughWhenCacheKeyIsEmptyString(): void
    {
        $this->cache->expects(self::never())->method('get');
        $this->cache->expects(self::never())->method('set');

        $result = $this->pipeline()->run(
            context: $this->context(key: '')->withConfiguration($this->configuration()),
            terminal: static fn (): string => 'ran',
        );

        self::assertSame('ran', $result);
    }

    #[Test]
    public function passesThroughWhenCacheKeyIsNonString(): void
    {
        $this->cache->expects(self::never())->method('get');

        $context = new ProviderCallContext(
            operation: ProviderOperation::Embedding,
            correlationId: 'test',
            metadata: [CacheMiddleware::METADATA_CACHE_KEY => 42],
        );

        $this->pipeline()->run(
            context: $context->withConfiguration($this->configuration()),
            terminal: static fn (): array => ['stored' => false],
        );
    }

    #[Test]
    public function returnsCachedValueAndSkipsTerminalOnHit(): void
    {
        $cached = ['vector' => [0.1, 0.2, 0.3]];
        $this->cache->expects(self::once())
            ->method('get')
            ->with('embed:abc')
            ->willReturn($cached);
        $this->cache->expects(self::never())->method('set');

        $terminalCalled = false;
        $result         = $this->pipeline()->run(
            context: $this->context(key: 'embed:abc')->withConfiguration($this->configuration()),
            terminal: static function () use (&$terminalCalled): array {
                $terminalCalled = true;

                return ['vector' => [0.9]];
            },
        );

        self::assertSame($cached, $result);
        self::assertFalse($terminalCalled, 'Terminal must not run on cache hit.');
    }

    #[Test]
    public function flagsCacheHitOnTelemetrySignals(): void
    {
        $this->cache->method('get')->willReturn(['vector' => [0.1]]);

        $context = $this->context(key: 'embed:abc');
        $this->pipeline()->run(
            context: $context->withConfiguration($this->configuration()),
            terminal: static fn (): array => ['vector' => [0.9]],
        );

        self::assertTrue($context->telemetrySignals->cacheHit, 'A cache hit must be flagged for TelemetryMiddleware.');
    }

    #[Test]
    public function doesNotFlagCacheHitOnMiss(): void
    {
        $this->cache->method('get')->willReturn(null);

        $context = $this->context(key: 'embed:new');
        $this->pipeline()->run(
            context: $context->withConfiguration($this->configuration()),
            terminal: static fn (): array => ['x' => 1],
        );

        self::assertFalse($context->telemetrySignals->cacheHit);
    }

    #[Test]
    public function storesArrayResultOnMiss(): void
    {
        $produced = ['vector' => [0.4, 0.5]];

        $this->cache->expects(self::once())
            ->method('get')
            ->with('embed:new')
            ->willReturn(null);
        $this->cache->expects(self::once())
            ->method('set')
            ->with('embed:new', $produced, 3600, []);

        $result = $this->pipeline()->run(
            context: $this->context(key: 'embed:new')->withConfiguration($this->configuration()),
            terminal: static fn (): array => $produced,
        );

        self::assertSame($produced, $result);
    }

    #[Test]
    public function usesCustomTtlFromMetadata(): void
    {
        $this->cache->method('get')->willReturn(null);
        $this->cache->expects(self::once())
            ->method('set')
            ->with('key', ['x' => 1], 86400, []);

        $this->pipeline()->run(
            context: $this->context(key: 'key', ttl: 86400)->withConfiguration($this->configuration()),
            terminal: static fn (): array => ['x' => 1],
        );
    }

    /**
     * Non-integer / non-positive TTL values all fall back to the default.
     * PHP's loose-typing conventions make it easy for a consumer to pass
     * a numeric string (`'3600'`), a float (`1.5`), a boolean (`true` — 1
     * under int-coercion), or any other shape through an options bag; the
     * middleware must treat every non-strict-int-positive value as "use
     * the default", never silently coercing.
     *
     * @return array<string, array{0: mixed}>
     */
    public static function nonIntegerOrNonPositiveTtlProvider(): array
    {
        return [
            'zero (explicit ignore)' => [0],
            'negative'               => [-1],
            'numeric string'         => ['3600'],
            'float'                  => [1.5],
            'bool true'              => [true],
            'bool false'             => [false],
            'null'                   => [null],
            'array'                  => [[3600]],
        ];
    }

    #[Test]
    #[DataProvider('nonIntegerOrNonPositiveTtlProvider')]
    public function nonIntegerOrNonPositiveTtlFallsBackToDefault(mixed $ttl): void
    {
        $this->cache->method('get')->willReturn(null);
        $this->cache->expects(self::once())
            ->method('set')
            ->with('key', ['x' => 1], 3600, []);

        $context = new ProviderCallContext(
            operation: ProviderOperation::Embedding,
            correlationId: 'test',
            metadata: [
                CacheMiddleware::METADATA_CACHE_KEY => 'key',
                CacheMiddleware::METADATA_CACHE_TTL => $ttl,
            ],
        );

        $this->pipeline()->run(
            context: $context->withConfiguration($this->configuration()),
            terminal: static fn (): array => ['x' => 1],
        );
    }

    #[Test]
    public function passesCacheTagsThroughToSet(): void
    {
        $this->cache->method('get')->willReturn(null);
        $this->cache->expects(self::once())
            ->method('set')
            ->with('key', ['x' => 1], 3600, ['nr_llm_embed', 'user_42']);

        $this->pipeline()->run(
            context: $this->context(key: 'key', tags: ['nr_llm_embed', 'user_42'])->withConfiguration($this->configuration()),
            terminal: static fn (): array => ['x' => 1],
        );
    }

    #[Test]
    public function filtersNonStringAndEmptyTags(): void
    {
        $this->cache->method('get')->willReturn(null);
        $this->cache->expects(self::once())
            ->method('set')
            ->with('key', ['x' => 1], 3600, ['good']);

        $context = new ProviderCallContext(
            operation: ProviderOperation::Embedding,
            correlationId: 'test',
            metadata: [
                CacheMiddleware::METADATA_CACHE_KEY  => 'key',
                CacheMiddleware::METADATA_CACHE_TAGS => ['good', '', 42, null, false],
            ],
        );

        $this->pipeline()->run(
            context: $context->withConfiguration($this->configuration()),
            terminal: static fn (): array => ['x' => 1],
        );
    }

    #[Test]
    public function doesNotStoreNonArrayResult(): void
    {
        $this->cache->method('get')->willReturn(null);
        $this->cache->expects(self::never())->method('set');

        $result = $this->pipeline()->run(
            context: $this->context(key: 'key')->withConfiguration($this->configuration()),
            terminal: static fn (): string => 'not-an-array',
        );

        self::assertSame('not-an-array', $result);
    }

    /**
     * The key names the configuration that was asked (identifier plus its
     * model), so a vector a fallback sibling produced must not be stored under
     * it: a later call on the primary would get the sibling's vectors, which
     * can have another dimension or come from another vector space.
     */
    #[Test]
    public function doesNotStoreAResultAFallbackConfigurationServed(): void
    {
        $alt = $this->makeConfig('alt');
        $this->cache->method('get')->willReturn(null);
        $this->cache->expects(self::never())->method('set');

        $result = $this->pipelineWithFallback($alt)->run(
            context: $this->context(key: 'embed:primary')->withConfiguration($this->makeConfig('primary', new FallbackChain(['alt']))),
            terminal: static function (ProviderCallContext $ctx): array {
                if ($ctx->configuration?->getIdentifier() === 'primary') {
                    throw new ProviderConnectionException('down', 0);
                }

                return ['vector' => [0.9, 0.8]];
            },
        );

        self::assertSame(['vector' => [0.9, 0.8]], $result, 'The caller still gets the fallback answer.');
    }

    #[Test]
    public function storesAResultThePrimaryServedDespiteAFallbackChain(): void
    {
        $this->cache->method('get')->willReturn(null);
        $this->cache->expects(self::once())
            ->method('set')
            ->with('embed:primary', ['vector' => [0.1]], 3600, []);

        $this->pipelineWithFallback($this->makeConfig('alt'))->run(
            context: $this->context(key: 'embed:primary')->withConfiguration($this->makeConfig('primary', new FallbackChain(['alt']))),
            terminal: static fn (): array => ['vector' => [0.1]],
        );
    }

    // -----------------------------------------------------------------------
    // Test helpers
    // -----------------------------------------------------------------------

    private function pipelineWithFallback(LlmConfiguration $sibling): MiddlewarePipeline
    {
        $repository = self::createStub(LlmConfigurationRepository::class);
        $repository->method('findOneByIdentifier')->willReturn($sibling);
        $health = self::createStub(ProviderHealthServiceInterface::class);
        $health->method('reorder')->willReturnArgument(0);

        return new MiddlewarePipeline([
            new CacheMiddleware($this->cache),
            new FallbackMiddleware(new FallbackCandidateResolver($repository), new NullLogger(), $health),
        ]);
    }

    private function makeConfig(string $identifier, ?FallbackChain $chain = null): LlmConfiguration
    {
        $config = new LlmConfiguration();
        $config->setIdentifier($identifier);
        $config->setIsActive(true);
        if ($chain instanceof FallbackChain) {
            $config->setFallbackChainDTO($chain);
        }

        return $config;
    }

    private function pipeline(): MiddlewarePipeline
    {
        return new MiddlewarePipeline([new CacheMiddleware($this->cache)]);
    }

    /**
     * @param array<int, string>|null $tags
     */
    private function context(string $key, ?int $ttl = null, ?array $tags = null): ProviderCallContext
    {
        $metadata = [CacheMiddleware::METADATA_CACHE_KEY => $key];
        if ($ttl !== null) {
            $metadata[CacheMiddleware::METADATA_CACHE_TTL] = $ttl;
        }

        if ($tags !== null) {
            $metadata[CacheMiddleware::METADATA_CACHE_TAGS] = $tags;
        }

        return new ProviderCallContext(
            operation: ProviderOperation::Embedding,
            correlationId: 'test',
            metadata: $metadata,
        );
    }

    private function configuration(): LlmConfiguration
    {
        $config = new LlmConfiguration();
        $config->setIdentifier('primary');

        return $config;
    }
}
