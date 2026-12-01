<?php

/*
 * Copyright (c) 2025-2026 Netresearch DTT GmbH
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Netresearch\NrLlm\Service\Model;

use Netresearch\NrLlm\Domain\Model\Model;
use Netresearch\NrLlm\Provider\Claude\SamplingProbeOutcome;
use Throwable;
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;

/**
 * The sentence an editor reads about one sampling probe (ADR-330), shared by
 * the record form's flash message and the "Test model" answer.
 *
 * Every sentence is true whatever was stored before: an outcome that is no
 * measurement keeps an earlier one, so the text names both cases.
 *
 * @internal not part of the @api surface; may change without notice (ADR-127)
 */
final class SamplingProbeMessage
{
    private const KEY_PREFIX = 'LLL:EXT:nr_llm/Resources/Private/Language/locallang.xlf:model.sampling.probe.';

    private const FALLBACKS = [
        'title'           => 'Sampling parameters',
        'accepted'        => 'Model "%s" accepts temperature, so nr_llm sends it.',
        'rejected'        => 'Model "%s" refuses temperature, so nr_llm leaves it out.',
        'inconclusive'    => 'The test request for model "%s" said nothing about temperature. nr_llm keeps the earlier result; without one, the table in code decides.',
        'provider_failed' => 'The provider of model "%s" did not answer the test request. nr_llm keeps the earlier result; without one, the table in code decides. The system log has the details.',
        'paused'          => 'nr_llm sent no test request for model "%s", because its provider did not answer one a moment ago. nr_llm keeps the earlier result; without one, the table in code decides.',
    ];

    public function title(): string
    {
        return $this->localize('title');
    }

    public function describe(Model $model, SamplingProbeOutcome $outcome): string
    {
        return sprintf($this->localize($outcome->value), $model->getName());
    }

    private function localize(string $key): string
    {
        $fallback = self::FALLBACKS[$key] ?? '';

        try {
            $translated = LocalizationUtility::translate(self::KEY_PREFIX . $key);
        } catch (Throwable) {
            return $fallback;
        }

        return is_string($translated) && $translated !== '' ? $translated : $fallback;
    }
}
