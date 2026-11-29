<?php

/*
 * Copyright (c) 2025-2026 Netresearch DTT GmbH
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Netresearch\NrLlm\Service\Tool\Change;

use Netresearch\NrLlm\Domain\Enum\ChangeCoverage;
use Netresearch\NrLlm\Domain\ValueObject\AssignmentScope;
use Netresearch\NrLlm\Domain\ValueObject\ObservedChange;
use Netresearch\NrLlm\Domain\ValueObject\ObservedChangeSet;
use Netresearch\NrLlm\Domain\ValueObject\RecordReference;
use Netresearch\NrLlm\Domain\ValueObject\ScopeRefusal;

/**
 * What the tool loop does with an {@see ObservedChangeSet}: judge it against
 * the tool's own statement, mark the target and word it for the model
 * (ADR-292). Kept out of the value objects so that their @api surface is the
 * shape a consumer reads and nothing the loop needs.
 *
 * @internal not part of the @api surface; may change without notice (ADR-127)
 */
final class ChangeSets
{
    /** Identities the note a failed call gets names at most. */
    private const NOTE_LIMIT = 10;

    /** Tail of a note that names fewer items than there are. */
    private const MORE_SUFFIX = ' and %d more';

    public static function isEmpty(ObservedChangeSet $set): bool
    {
        return $set->changes === [] && $set->omitted === 0 && $set->refused === [];
    }

    /**
     * Whether the set holds the record a tool stated as its write: by its uid,
     * or by the live uid of the version that was written.
     */
    public static function holdsTarget(ObservedChangeSet $set, RecordReference $target): bool
    {
        foreach ($set->changes as $change) {
            if (self::isTarget($change, $target)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The set with the change that is the tool's own write target marked.
     */
    public static function withTargetMarked(ObservedChangeSet $set, ?RecordReference $target): ObservedChangeSet
    {
        if (!$target instanceof RecordReference) {
            return $set;
        }

        $marked = array_map(
            static fn (ObservedChange $change): ObservedChange => new ObservedChange(
                $change->record,
                $change->action,
                $change->workspace,
                $change->liveUid,
                $change->language,
                self::isTarget($change, $target),
                $change->hidden,
                $change->restrictions,
            ),
            $set->changes,
        );

        return new ObservedChangeSet($marked, $set->coverage, $set->omitted, $set->refused, $set->refusedOmitted, $set->rollbackUnconfirmed);
    }

    public static function withCoverage(ObservedChangeSet $set, ChangeCoverage $coverage): ObservedChangeSet
    {
        return new ObservedChangeSet($set->changes, $coverage, $set->omitted, $set->refused, $set->refusedOmitted, $set->rollbackUnconfirmed);
    }

    /**
     * The call's set with the records a later capture of the same call saw,
     * such as the DataHandler runs of the listeners of its write: a record
     * both name is kept once, as the call's set states it, with the stronger
     * of the two actions, and a capture that missed writes makes the whole set
     * one that did.
     */
    public static function merged(ObservedChangeSet $set, ObservedChangeSet $later): ObservedChangeSet
    {
        $changes = [];
        foreach ([...$set->changes, ...$later->changes] as $change) {
            $key = self::identity($change);
            $was = $changes[$key] ?? null;
            // As the collector keeps it: the stronger of two actions on a record.
            $changes[$key] = $was === null ? $change : new ObservedChange(
                $was->record,
                ToolChangeCollector::stronger($was->action, $change->action),
                $was->workspace,
                $was->liveUid,
                $was->language,
                $was->isWriteTarget,
                $was->hidden,
                $was->restrictions,
            );
        }

        $coverage = $set->coverage === ChangeCoverage::DATAHANDLER && $later->coverage === ChangeCoverage::DATAHANDLER
            ? ChangeCoverage::DATAHANDLER
            : ChangeCoverage::NOT_CAPTURED;

        return new ObservedChangeSet(
            array_values($changes),
            $coverage,
            $set->omitted + $later->omitted,
            [...$set->refused, ...$later->refused],
            $set->refusedOmitted + $later->refusedOmitted,
            $set->rollbackUnconfirmed || $later->rollbackUnconfirmed,
        );
    }

    /**
     * The set with the writes the scope of the assignment refused in this call
     * (ADR-295).
     *
     * @param list<ScopeRefusal> $refused
     */
    public static function withRefused(ObservedChangeSet $set, array $refused): ObservedChangeSet
    {
        return new ObservedChangeSet($set->changes, $set->coverage, $set->omitted, [...$set->refused, ...$refused], $set->refusedOmitted, $set->rollbackUnconfirmed);
    }

    /**
     * The set of a call that wrote outside the scope and whose rollback could
     * not be confirmed (ADR-295): the database ended the transaction itself,
     * with an implicit commit or a rollback of its own, or the rollback failed.
     * What the set refused may stand.
     */
    public static function withRollbackUnconfirmed(ObservedChangeSet $set): ObservedChangeSet
    {
        return new ObservedChangeSet($set->changes, $set->coverage, $set->omitted, $set->refused, $set->refusedOmitted, true);
    }

    /**
     * One bounded line for the model after a call that failed: what the call
     * changed before it did. Identities only; empty for an empty list.
     */
    public static function failureNote(ObservedChangeSet $set): string
    {
        if ($set->changes === []) {
            return '';
        }

        $parts = array_map(
            static fn (ObservedChange $change): string => sprintf('%s (%s)', $change->record, $change->action->value),
            array_slice($set->changes, 0, self::NOTE_LIMIT),
        );
        $more = $set->omitted + max(0, count($set->changes) - self::NOTE_LIMIT);

        return sprintf(
            'Before it failed this call changed: %s%s. Check these records before retrying.',
            implode(', ', $parts),
            $more > 0 ? sprintf(self::MORE_SUFFIX, $more) : '',
        );
    }

    /**
     * What the model reads when the scope of the run's assignment stopped
     * writes of a call (ADR-295): which ones, and that they did not happen.
     * Empty when nothing was refused.
     *
     * @param list<ScopeRefusal> $refused
     */
    public static function refusalNote(AssignmentScope $scope, array $refused): string
    {
        if ($refused === []) {
            return '';
        }

        $parts = array_map(
            static fn (ScopeRefusal $refusal): string => sprintf('%s of %s (%s)', $refusal->operation, $refusal->subject(), $refusal->reason),
            array_slice($refused, 0, self::NOTE_LIMIT),
        );
        $more = max(0, count($refused) - self::NOTE_LIMIT);

        return sprintf(
            'The assignment of this run (%s) refused %s%s. These writes did not happen. Work only inside the assignment.',
            $scope->describe(),
            implode(', ', $parts),
            $more > 0 ? sprintf(self::MORE_SUFFIX, $more) : '',
        );
    }

    /**
     * What the model reads when a call wrote outside the scope of the run's
     * assignment although neither check before it refused the write (ADR-295):
     * which records, and what became of them.
     *
     * @param list<array{refusal: ScopeRefusal, workspace: int}> $violations
     */
    public static function effectNote(AssignmentScope $scope, array $violations, bool $rolledBack): string
    {
        return self::violationNote('This call wrote outside the assignment of this run (%s): %s. %s Work only inside the assignment.', $scope, $violations, $rolledBack);
    }

    /**
     * What the model reads when a listener of the call's write (AI Label, a
     * provenance marker, an installation's own) wrote outside the scope of the
     * run's assignment (ADR-295, #1438): which records, by which rule, and what
     * became of the call.
     *
     * @param list<array{refusal: ScopeRefusal, workspace: int}> $violations
     */
    public static function listenerEffectNote(AssignmentScope $scope, array $violations, bool $rolledBack): string
    {
        $unreadable = array_filter($violations, static fn (array $violation): bool => $violation['refusal']->reason === ScopeRefusal::UNRESOLVABLE);
        if ($unreadable !== [] && count($unreadable) === count($violations)) {
            return self::violationNote('The write of this call was inside the assignment of this run (%s), but what code of this TYPO3 installation that runs after such a write wrote could not be checked: %s. %s The call can be tried again.', $scope, $violations, $rolledBack);
        }

        return self::violationNote('The write of this call was inside the assignment of this run (%s), but code of this TYPO3 installation that runs after such a write wrote or tried to write outside it: %s. %s Only the developer of that code can allow such a write, in the code; until then the call cannot be made as it is.', $scope, $violations, $rolledBack);
    }

    /**
     * A note in $format with the scope, the records and their rule, and what
     * became of the call; empty for no violation.
     *
     * @param list<array{refusal: ScopeRefusal, workspace: int}> $violations
     */
    private static function violationNote(string $format, AssignmentScope $scope, array $violations, bool $rolledBack): string
    {
        if ($violations === []) {
            return '';
        }

        $parts = array_map(
            static fn (array $violation): string => sprintf('%s (%s)', $violation['refusal']->subject(), $violation['refusal']->reason),
            array_slice($violations, 0, self::NOTE_LIMIT),
        );
        $more = max(0, count($violations) - self::NOTE_LIMIT);

        return sprintf(
            $format,
            $scope->describe(),
            implode(', ', $parts) . ($more > 0 ? sprintf(self::MORE_SUFFIX, $more) : ''),
            $rolledBack
                ? 'All database changes of this call were rolled back.'
                : 'These changes were NOT rolled back (no transaction held them, or it could not be rolled back) and have to be reviewed.',
        );
    }

    private static function identity(ObservedChange $change): string
    {
        return $change->record->table . ':' . $change->record->uid . ':' . $change->workspace;
    }

    private static function isTarget(ObservedChange $change, RecordReference $target): bool
    {
        return $change->record->table === $target->table && ($change->record->uid === $target->uid || $change->liveUid === $target->uid);
    }
}
