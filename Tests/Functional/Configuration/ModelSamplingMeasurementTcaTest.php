<?php

/*
 * Copyright (c) 2025-2026 Netresearch DTT GmbH
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Netresearch\NrLlm\Tests\Functional\Configuration;

use Netresearch\NrLlm\Tests\Functional\AbstractFunctionalTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;

/**
 * The model record editor shows the three sampling fields read-only
 * (ADR-330, spec 066 R8). Read from the loaded TCA, not from the PHP file.
 */
#[CoversNothing]
final class ModelSamplingMeasurementTcaTest extends AbstractFunctionalTestCase
{
    private const FIELDS = ['sampling_measured', 'sampling_api_version', 'sampling_measured_at'];

    #[Test]
    public function theSamplingFieldsAreReadOnly(): void
    {
        foreach (self::FIELDS as $field) {
            self::assertTrue($this->array($this->array($this->section('columns'), $field), 'config')['readOnly'] ?? false, $field);
        }
    }

    #[Test]
    public function theSamplingFieldsAreOnTheFormWithATranslatedLabel(): void
    {
        $showitem = $this->array($this->section('types'), '0')['showitem'] ?? null;
        self::assertIsString($showitem);
        self::assertStringContainsString('--palette--;;sampling_provenance', $showitem);

        $palette = $this->array($this->section('palettes'), 'sampling_provenance')['showitem'] ?? null;
        self::assertIsString($palette);

        $language = $this->get(LanguageServiceFactory::class)->create('default');

        foreach (self::FIELDS as $field) {
            self::assertStringContainsString($field, $palette, $field);
            $label = $this->array($this->section('columns'), $field)['label'] ?? null;
            self::assertIsString($label);
            self::assertNotSame('', $language->sL($label), $label);
        }
    }

    /**
     * @return array<array-key, mixed>
     */
    private function section(string $name): array
    {
        $tca = $GLOBALS['TCA'] ?? null;
        self::assertIsArray($tca);

        return $this->array($this->array($tca, 'tx_nrllm_model'), $name);
    }

    /**
     * @param array<array-key, mixed> $parent
     *
     * @return array<array-key, mixed>
     */
    private function array(array $parent, string $key): array
    {
        $value = $parent[$key] ?? null;
        self::assertIsArray($value, $key . ' is missing from the TCA');

        return $value;
    }
}
