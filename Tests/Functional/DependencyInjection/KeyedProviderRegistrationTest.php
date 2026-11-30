<?php

/*
 * Copyright (c) 2025-2026 Netresearch DTT GmbH
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Netresearch\NrLlm\Tests\Functional\DependencyInjection;

use Netresearch\NrLlm\DependencyInjection\ProviderCompilerPass;
use Netresearch\NrLlm\Provider\AzureOpenAiProvider;
use Netresearch\NrLlm\Provider\OpenAiProvider;
use Netresearch\NrLlm\Service\LlmServiceManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

use const E_WARNING;

/**
 * The compiled container registers every shipped chat adapter in the keyed
 * registry, the Azure OpenAI adapter included.
 *
 * `AzureOpenAiProvider` extends `OpenAiProvider`, and PHP does not inherit
 * attributes, so it needs its own `#[AsLlmProvider]` for
 * {@see ProviderCompilerPass} to tag it. Without it a call pinned to
 * `azure_openai`, and `configureProvider('azure_openai', ...)`, fail with
 * "Provider "azure_openai" not found".
 *
 * Extends {@see FunctionalTestCase} directly rather than the project base,
 * whose setUp() turns a container-compile failure into a skipped test; same
 * scoped HashService suppression as {@see RetryCounterWiringTest}.
 */
#[CoversClass(ProviderCompilerPass::class)]
final class KeyedProviderRegistrationTest extends FunctionalTestCase
{
    /** @var non-empty-string[] */
    protected array $testExtensionsToLoad = [
        'netresearch/nr-vault',
        'netresearch/nr-llm',
    ];

    /** @var non-empty-string[] */
    protected array $coreExtensionsToLoad = [
        'extbase',
        'fluid',
    ];

    protected function setUp(): void
    {
        set_error_handler(
            static fn (int $errno, string $errstr, string $errfile): bool => str_contains($errfile, 'Crypto/HashService.php')
                && (str_contains($errstr, 'TYPO3_CONF_VARS') || str_contains($errstr, 'array offset')),
            E_WARNING,
        );

        try {
            parent::setUp();
        } finally {
            restore_error_handler();
        }
    }

    #[Test]
    public function theKeyedRegistryHoldsTheAzureOpenAiAdapter(): void
    {
        $manager = $this->get(LlmServiceManager::class);

        self::assertSame('Azure OpenAI', $manager->getProviderList()['azure_openai'] ?? null);
        self::assertInstanceOf(AzureOpenAiProvider::class, $manager->getProvider('azure_openai'));
    }

    #[Test]
    public function theAzureAdapterDoesNotReplaceTheOpenAiAdapter(): void
    {
        $provider = $this->get(LlmServiceManager::class)->getProvider('openai');

        self::assertInstanceOf(OpenAiProvider::class, $provider);
        self::assertNotInstanceOf(AzureOpenAiProvider::class, $provider);
    }
}
