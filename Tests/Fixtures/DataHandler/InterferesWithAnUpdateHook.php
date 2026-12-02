<?php

/*
 * Copyright (c) 2025-2026 Netresearch DTT GmbH
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Netresearch\NrLlm\Tests\Fixtures\DataHandler;

use TYPO3\CMS\Core\DataHandling\DataHandler;

/**
 * A DataHandler hook that interferes with an UPDATE of `pages` or
 * `tt_content`, the way an installation's own hook can: after every check,
 * without an error of the kind the writers pre-check (ADR-198).
 *
 * What it does is chosen per test through the static switches below, and the
 * test resets them in tearDown:
 *
 * - `$keepVisible` turns every `hidden = 1` back to 0 — on the row core
 *   creates for a copy, on the paste update that hides it and on the second
 *   write that hides its translations alike, so `copy_record` must take the
 *   copy back;
 * - `$dropColumn` removes that column from every update, as a missing grant
 *   would, while the rest of the update is written;
 * - `$fileOnCreate` points a NEW `sys_file_reference` row at that file
 *   instead of the one asked for, as a hook that swaps an image would;
 * - `$dropColumnOnCreate` removes that column from a NEW row of any table, as
 *   a hook that empties a field on create would — the one switch that is not
 *   limited to `pages` and `tt_content`;
 * - `$dropFileReferenceColumn` removes that column from every update of a
 *   `sys_file_reference` row, as a hook that empties a field of an image use
 *   would; `$dropMetadataColumn` does the same for `sys_file_metadata`;
 * - `$complain` adds an entry to the DataHandler's error log while the update
 *   is still written, as a hook that logs and carries on does — on every
 *   update, or with `$complainWithField` only on one that writes that field;
 * - `$complainOnEveryRecord` does the same for every record of every table
 *   the datamap writes, new or updated — the one complaint switch that is
 *   not limited to `pages` and `tt_content`;
 * - `$complainOnCommand` does the same after every command (a move, a
 *   delete) of the cmdmap, which still runs;
 * - `$keepRecord` names one `table:uid` whose delete the hook takes over and
 *   does not carry out, as an installation's hook that vetoes a delete can —
 *   the record stays live while the rest of the command runs;
 * - `$keepInPlace` names one `table:uid` whose move the hook takes over and
 *   does not carry out, so a page translation stays where it was while its
 *   default-language page moves;
 * - `$keepDraftsOf` names a table whose workspace rows the hook takes over
 *   discarding and does not discard, as a hook that vetoes a discard can;
 * - `$alsoWritePage` names a page the hook adds to the datamap of every run
 *   before it starts, as an installation's hook that writes another page
 *   along with the record being saved can. Where the acting user may not
 *   edit that page, or it does not exist, core logs its own refusal into the
 *   run's error log while the asked write lands.
 *
 * Registered per test under
 * `$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']`
 * under `processDatamapClass`, `processCmdmapClass` and `moveRecordClass`,
 * and removed again in the test's tearDown.
 */
final class InterferesWithAnUpdateHook
{
    public static bool $keepVisible = false;

    public static ?string $dropColumn = null;

    /** A file uid a NEW `sys_file_reference` row is pointed at instead of the one asked for. */
    public static ?int $fileOnCreate = null;

    /** A column dropped from a NEW row of any table, as a hook that empties a field on create would. */
    public static ?string $dropColumnOnCreate = null;

    /** A column dropped from every update of a `sys_file_reference` row. */
    public static ?string $dropFileReferenceColumn = null;

    /** A column dropped from every update of a `sys_file_metadata` row. */
    public static ?string $dropMetadataColumn = null;

    /** A column dropped from every update of a `sys_redirect` row. */
    public static ?string $dropRedirectColumn = null;

    public static bool $complain = false;

    public static ?string $complainWithField = null;

    public static bool $complainOnCommand = false;

    /** A complaint about every record the datamap writes, of any table. */
    public static bool $complainOnEveryRecord = false;

    public static ?string $keepRecord = null;

    public static ?string $keepInPlace = null;

    public static ?string $keepDraftsOf = null;

    /** A page uid written along with every datamap, as a hook of the installation can. */
    public static ?int $alsoWritePage = null;

    public static function reset(): void
    {
        self::$keepVisible             = false;
        self::$dropColumn              = null;
        self::$dropColumnOnCreate      = null;
        self::$fileOnCreate            = null;
        self::$dropFileReferenceColumn = null;
        self::$dropRedirectColumn      = null;
        self::$dropMetadataColumn      = null;
        self::$complain                = false;
        self::$complainWithField       = null;
        self::$complainOnCommand       = false;
        self::$complainOnEveryRecord   = false;
        self::$keepRecord              = null;
        self::$keepInPlace             = null;
        self::$keepDraftsOf            = null;
        self::$alsoWritePage           = null;
    }

    public function processDatamap_beforeStart(DataHandler $dataHandler): void
    {
        if (self::$alsoWritePage !== null) {
            $dataHandler->datamap['pages'][self::$alsoWritePage] = ['title' => 'Written along by a hook'];
        }
    }

    /**
     * @param array<string, mixed> $fieldArray
     */
    public function processDatamap_postProcessFieldArray(string $status, string $table, string|int $id, array &$fieldArray, DataHandler $dataHandler): void
    {
        if (self::$complainOnEveryRecord) {
            $dataHandler->log($table, is_int($id) ? $id : 0, 2, null, 1, 'A test hook complains about a record and carries on');
        }

        $this->replaceOrDropOnAnyTable($status, $table, $fieldArray);

        if (!in_array($table, ['pages', 'tt_content'], true)) {
            return;
        }

        // On the new row too: core writes a copy hidden already
        // (`hideAtCopy`), and an update that sets an unchanged value never
        // reaches this hook.
        if (self::$keepVisible && in_array($fieldArray['hidden'] ?? null, [1, '1'], true)) {
            $fieldArray['hidden'] = 0;
        }

        if ($status !== 'update') {
            return;
        }

        if (self::$dropColumn !== null) {
            unset($fieldArray[self::$dropColumn]);
        }

        if (self::$complain && (self::$complainWithField === null || array_key_exists(self::$complainWithField, $fieldArray))) {
            $dataHandler->log($table, (int) $id, 2, null, 1, 'A test hook complains and carries on');
        }
    }

    /**
     * The switches that are not limited to `pages` and `tt_content`: the file
     * of a new file reference, and the column dropped from a new row or from an
     * update of a file reference, file metadata or redirect.
     *
     * @param array<string, mixed> $fieldArray
     */
    private function replaceOrDropOnAnyTable(string $status, string $table, array &$fieldArray): void
    {
        if ($status === 'new' && $table === 'sys_file_reference' && self::$fileOnCreate !== null) {
            $fieldArray['uid_local'] = self::$fileOnCreate;
        }

        if ($status === 'new' && self::$dropColumnOnCreate !== null) {
            unset($fieldArray[self::$dropColumnOnCreate]);
        }

        if ($status === 'update' && $table === 'sys_file_reference' && self::$dropFileReferenceColumn !== null) {
            unset($fieldArray[self::$dropFileReferenceColumn]);
        }

        if ($status === 'update' && $table === 'sys_file_metadata' && self::$dropMetadataColumn !== null) {
            unset($fieldArray[self::$dropMetadataColumn]);
        }

        if ($status === 'update' && $table === 'sys_redirect' && self::$dropRedirectColumn !== null) {
            unset($fieldArray[self::$dropRedirectColumn]);
        }
    }

    public function processCmdmap_postProcess(string $command, string $table, string|int $id, mixed $value, DataHandler $dataHandler): void
    {
        if (self::$complainOnCommand) {
            $dataHandler->log($table, (int) $id, 2, null, 1, 'A test hook complains about a command and carries on');
        }
    }

    /**
     * @param array<string, mixed> $record
     */
    public function processCmdmap_discardAction(string $table, int $uid, array $record, bool &$recordWasDiscarded): void
    {
        if (self::$keepDraftsOf === $table) {
            $recordWasDiscarded = true;
        }
    }

    /**
     * @param array<string, mixed> $record
     */
    public function processCmdmap_deleteAction(string $table, string|int $id, array $record, bool &$recordWasDeleted, DataHandler $dataHandler): void
    {
        if (self::$keepRecord === $table . ':' . $id) {
            $recordWasDeleted = true;
        }
    }

    /**
     * @param array<string, mixed> $propArr
     * @param array<string, mixed> $moveRec
     */
    public function moveRecord(string $table, string|int $uid, mixed $destPid, array $propArr, array $moveRec, mixed $resolvedPid, bool &$recordWasMoved, DataHandler $dataHandler): void
    {
        if (self::$keepInPlace === $table . ':' . $uid) {
            $recordWasMoved = true;
        }
    }
}
