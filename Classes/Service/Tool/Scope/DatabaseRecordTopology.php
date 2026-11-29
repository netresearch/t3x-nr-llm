<?php

/*
 * Copyright (c) 2025-2026 Netresearch DTT GmbH
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Netresearch\NrLlm\Service\Tool\Scope;

use Netresearch\NrLlm\Domain\ValueObject\RecordReference;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * The topology read from the database (ADR-295).
 *
 * A row is read without the delete and hidden restrictions, because a scope
 * decides about a deleted or hidden row the same as about a live one, and then
 * overlaid with its version in the run's workspace, so a page a draft moved is
 * where the draft put it.
 *
 * @internal
 */
final readonly class DatabaseRecordTopology implements RecordTopologyInterface
{
    /** Table and field names are identifiers; the pattern is matched against their concatenation. */
    private const IDENTIFIER_PATTERN = '/\A\w+\z/';

    public function __construct(private ConnectionPool $connectionPool) {}

    public function row(string $table, int $uid, int $workspace): ?RecordFacts
    {
        $allTca = is_array($GLOBALS['TCA'] ?? null) ? $GLOBALS['TCA'] : [];
        $tca    = $allTca[$table] ?? null;
        if (!is_array($tca) || $uid < 1) {
            return null;
        }

        $query = $this->connectionPool->getQueryBuilderForTable($table);
        $query->getRestrictions()->removeAll();
        $row = $query->select('*')->from($table)->where($query->expr()->eq('uid', $query->createNamedParameter($uid, Connection::PARAM_INT)))->executeQuery()->fetchAssociative();
        if (!is_array($row)) {
            return null;
        }

        // A workspace version is its live record: the hook and the history name the
        // version's own uid, and the overlay below only maps a live one.
        $liveUid = $this->int($row['t3ver_oid'] ?? 0);
        if ($liveUid > 0 && $liveUid !== $uid) {
            $live = $this->connectionPool->getQueryBuilderForTable($table);
            $live->getRestrictions()->removeAll();
            $liveRow = $live->select('*')->from($table)->where($live->expr()->eq('uid', $live->createNamedParameter($liveUid, Connection::PARAM_INT)))->executeQuery()->fetchAssociative();
            if (is_array($liveRow)) {
                $row = $liveRow;
            }
        }

        BackendUtility::workspaceOL($table, $row, $workspace);
        if (!is_array($row)) {
            return null;
        }

        $ctrl          = is_array($tca['ctrl'] ?? null) ? $tca['ctrl'] : [];
        $languageField = is_string($ctrl['languageField'] ?? null) ? $ctrl['languageField'] : '';
        $originField   = is_string($ctrl['transOrigPointerField'] ?? null) ? $ctrl['transOrigPointerField'] : '';
        $origin        = $originField !== '' ? $this->int($row[$originField] ?? 0) : 0;
        $sourceField   = is_string($ctrl['translationSource'] ?? null) ? $ctrl['translationSource'] : '';
        $source        = $sourceField !== '' ? $this->int($row[$sourceField] ?? 0) : 0;

        return new RecordFacts(
            $this->int($row['uid'] ?? 0),
            $this->int($row['pid'] ?? 0),
            $languageField !== '' ? $this->int($row[$languageField] ?? 0) : 0,
            $origin > 0 ? $origin : null,
            $table === 'sys_file_metadata' && $this->int($row['file'] ?? 0) > 0 ? new RecordReference('sys_file', $this->int($row['file'])) : ChildRelations::host($table, $row),
            $source > 0 ? $source : null,
        );
    }

    public function languagesOnPage(int $pageUid, int $workspace): array
    {
        $languages = [];
        $tca       = is_array($GLOBALS['TCA'] ?? null) ? $GLOBALS['TCA'] : [];
        foreach ($tca as $table => $schema) {
            $ctrl  = is_array($schema) && is_array($schema['ctrl'] ?? null) ? $schema['ctrl'] : [];
            $field = $ctrl['languageField'] ?? null;
            if (!is_string($table) || !is_string($field) || preg_match(self::IDENTIFIER_PATTERN, $table . $field) !== 1) {
                continue;
            }

            // Every table that has a language, translations of free mode (no
            // translation parent) included; for the pages themselves the overlays.
            $where = $table === 'pages' ? 'l10n_parent' : 'pid';
            $query = $this->connectionPool->getQueryBuilderForTable($table);
            $query->getRestrictions()->removeAll();
            $query->select($field)->from($table)->where($query->expr()->eq($where, $query->createNamedParameter($pageUid, Connection::PARAM_INT)));
            if (($ctrl['versioningWS'] ?? false) === true) {
                $query->andWhere($query->expr()->in('t3ver_wsid', $query->createNamedParameter([0, $workspace], Connection::PARAM_INT_ARRAY)));
            }

            foreach ($query->executeQuery()->fetchFirstColumn() as $language) {
                $languages[] = $this->int($language);
            }
        }

        return array_values(array_unique($languages));
    }

    public function storedValue(string $table, int $uid, string $field): ?string
    {
        if (preg_match(self::IDENTIFIER_PATTERN, $table . $field) !== 1 || $uid < 1) {
            return null;
        }

        $query = $this->connectionPool->getQueryBuilderForTable($table);
        $query->getRestrictions()->removeAll();
        $value = $query->select($field)->from($table)->where($query->expr()->eq('uid', $query->createNamedParameter($uid, Connection::PARAM_INT)))->executeQuery()->fetchOne();

        // `fetchOne()` gives false for no row, which is a scalar.
        return $value !== false && is_scalar($value) ? (string) $value : null;
    }

    public function translationLanguages(string $table, int $uid, int $workspace): array
    {
        $allTca = is_array($GLOBALS['TCA'] ?? null) ? $GLOBALS['TCA'] : [];
        $tca    = is_array($allTca[$table] ?? null) ? $allTca[$table] : [];
        $ctrl   = is_array($tca['ctrl'] ?? null) ? $tca['ctrl'] : [];
        $origin = $ctrl['transOrigPointerField'] ?? null;
        $field  = $ctrl['languageField'] ?? null;
        if (!is_string($origin) || !is_string($field) || preg_match(self::IDENTIFIER_PATTERN, $origin . $field) !== 1) {
            return [];
        }

        $query = $this->connectionPool->getQueryBuilderForTable($table);
        $query->getRestrictions()->removeAll();
        $rows = $query
            ->select($field)
            ->from($table)
            ->where($query->expr()->eq($origin, $query->createNamedParameter($uid, Connection::PARAM_INT)))
            ->executeQuery()
            ->fetchFirstColumn();

        return array_values(array_unique(array_map($this->int(...), $rows)));
    }

    public function sourcedTranslationLanguages(string $table, int $uid, int $workspace): array
    {
        $allTca = is_array($GLOBALS['TCA'] ?? null) ? $GLOBALS['TCA'] : [];
        $tca    = is_array($allTca[$table] ?? null) ? $allTca[$table] : [];
        $ctrl   = is_array($tca['ctrl'] ?? null) ? $tca['ctrl'] : [];
        $source = $ctrl['translationSource'] ?? null;
        $field  = $ctrl['languageField'] ?? null;
        if (!is_string($source) || !is_string($field) || preg_match(self::IDENTIFIER_PATTERN, $source . $field) !== 1) {
            return [];
        }

        $query = $this->connectionPool->getQueryBuilderForTable($table);
        $query->getRestrictions()->removeAll();
        $rows = $query
            ->select($field)
            ->from($table)
            ->where($query->expr()->eq($source, $query->createNamedParameter($uid, Connection::PARAM_INT)))
            ->executeQuery()
            ->fetchFirstColumn();

        return array_values(array_unique(array_map($this->int(...), $rows)));
    }

    public function descendantPages(int $pageUid, int $workspace, int $limit): ?array
    {
        $found    = [];
        $frontier = [$pageUid];
        while ($frontier !== []) {
            $query = $this->connectionPool->getQueryBuilderForTable('pages');
            $query->getRestrictions()->removeAll();
            $rows = $query
                ->select('uid', 'l10n_parent', 't3ver_oid')
                ->from('pages')
                ->where(
                    $query->expr()->in('pid', $query->createNamedParameter($frontier, Connection::PARAM_INT_ARRAY)),
                    $query->expr()->in('t3ver_wsid', $query->createNamedParameter([0, $workspace], Connection::PARAM_INT_ARRAY)),
                    $query->expr()->eq('deleted', 0),
                )
                ->executeQuery()
                ->fetchAllAssociative();

            $next = [];
            foreach ($rows as $row) {
                // A version, a move row included, is its live page: the children of the
                // page keep the live uid as their pid.
                $live    = $this->int($row['t3ver_oid'] ?? 0);
                $own     = $live > 0 ? $live : $this->int($row['uid'] ?? 0);
                $default = $this->int($row['l10n_parent'] ?? 0) > 0 ? $this->int($row['l10n_parent']) : $own;
                if ($default < 1 || $default === $pageUid || isset($found[$default])) {
                    continue;
                }

                $found[$default] = true;
                $next[]          = $default;
                if (count($found) > $limit) {
                    return null;
                }
            }

            $frontier = $next;
        }

        return array_keys($found);
    }

    private function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
