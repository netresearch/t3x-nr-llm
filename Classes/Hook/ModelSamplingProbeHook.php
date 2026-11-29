<?php

/*
 * Copyright (c) 2025-2026 Netresearch DTT GmbH
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Netresearch\NrLlm\Hook;

use Netresearch\NrLlm\Domain\Model\Model;
use Netresearch\NrLlm\Domain\Repository\ModelRepository;
use Netresearch\NrLlm\Provider\Claude\ClaudeSamplingProbe;
use Netresearch\NrLlm\Provider\Claude\ClaudeSamplingResolver;
use Netresearch\NrLlm\Provider\Claude\SamplingProbeOutcome;
use Netresearch\NrLlm\Service\Model\SamplingProbeMessage;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Messaging\FlashMessage;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Core\Utility\MathUtility;

/**
 * Measures whether a Claude model record accepts `temperature` after the
 * record is created or changes its model id or provider (ADR-330).
 *
 * Registered after {@see ModelIdentityChangeHook}, which has cleared the old
 * measurement by the time this hook runs. The probe never fails the save; its
 * outcome is queued as a flash message for the record form.
 *
 * @internal not part of the @api surface; may change without notice (ADR-127)
 */
final readonly class ModelSamplingProbeHook
{
    private const TABLE = 'tx_nrllm_model';

    public function __construct(
        private ModelRepository $modelRepository,
        private ClaudeSamplingProbe $probe,
        private SamplingProbeMessage $message,
        private FlashMessageService $flashMessageService,
    ) {}

    /**
     * @param array<string, mixed> $fieldArray the changed fields only
     */
    public function processDatamap_afterDatabaseOperations(
        string $status,
        string $table,
        string|int $id,
        array $fieldArray,
        DataHandler $dataHandler,
    ): void {
        if ($table !== self::TABLE) {
            return;
        }

        $uid = $this->uidOf($status, $id, $dataHandler);
        if ($uid === null) {
            return;
        }

        if ($status === 'update'
            && !array_key_exists('model_id', $fieldArray)
            && !array_key_exists('provider_uid', $fieldArray)) {
            return;
        }

        $model = $this->modelRepository->findOneByUid($uid);
        if (!$model instanceof Model || !ClaudeSamplingResolver::appliesTo($model)) {
            return;
        }

        $outcome = $this->probe->measure($model);
        if ($outcome instanceof SamplingProbeOutcome) {
            $this->flash($model, $outcome);
        }
    }

    private function uidOf(string $status, string|int $id, DataHandler $dataHandler): ?int
    {
        if ($status === 'new') {
            $id = $dataHandler->substNEWwithIDs[$id] ?? null;
        } elseif ($status !== 'update') {
            return null;
        }

        return MathUtility::canBeInterpretedAsInteger($id) && (int) $id > 0 ? (int) $id : null;
    }

    private function flash(Model $model, SamplingProbeOutcome $outcome): void
    {
        $this->flashMessageService
            ->getMessageQueueByIdentifier()
            ->enqueue(new FlashMessage(
                $this->message->describe($model, $outcome),
                $this->message->title(),
                $outcome->isMeasurement() ? ContextualFeedbackSeverity::INFO : ContextualFeedbackSeverity::WARNING,
                true,
            ));
    }
}
