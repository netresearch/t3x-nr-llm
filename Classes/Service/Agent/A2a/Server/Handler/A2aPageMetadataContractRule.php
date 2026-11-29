<?php

/*
 * Copyright (c) 2025-2026 Netresearch DTT GmbH
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Netresearch\NrLlm\Service\Agent\A2a\Server\Handler;

use Closure;
use Netresearch\NrLlm\Domain\ValueObject\AgentRunReference;
use Netresearch\NrLlm\Domain\ValueObject\AssignmentScope;
use Netresearch\NrLlm\Domain\ValueObject\ObservedState;
use Netresearch\NrLlm\Domain\ValueObject\ScopeRefusal;
use Netresearch\NrLlm\Domain\ValueObject\ToolInvocationDecision;
use Netresearch\NrLlm\Service\Agent\A2a\Server\A2aSkillProfileRepository;
use Netresearch\NrLlm\Service\Agent\A2a\Task\A2aTaskStore;
use Netresearch\NrLlm\Service\Tool\AgentStateCodec;
use Netresearch\NrLlm\Service\Tool\InvocationDigests;
use Netresearch\NrLlm\Service\Tool\PreApprovalInvocationRuleInterface;
use Netresearch\NrLlm\Service\Tool\Scope\AssignmentScopeChecker;
use Netresearch\NrLlm\Service\Tool\Scope\DatabaseRecordTopology;
use Netresearch\NrLlm\Service\Tool\ToolExecutionContext;
use Netresearch\NrLlm\Service\Tool\ToolInvocationContext;
use Netresearch\NrLlm\Service\Tool\ToolInvocationRuleInterface;
use Throwable;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * The deterministic conditions a write of the page metadata skill must meet
 * before it reaches an approval (ADR-297, spec 055 PC1 to PC3 and PC6). It holds a
 * call of `update_page_metadata` in a run whose A2A task belongs to a profile
 * with the handler `nr_llm.page_metadata.v1` to the request the client sent:
 *
 * - the row the request names (the page, or its translation in the
 *   requested language) still exists, and the call names its live uid; a
 *   row the scope refuses is left to the scope of the run (ADR-295), which
 *   refuses it with its own reason, and every other row is refused;
 * - it sets only fields the request names, each as text within its length.
 *
 * It answers from the call, the task and the database, never from the
 * invocation history, so the loop asks it before the approval card
 * (ADR-293). That a passed check of exactly this proposal precedes the write,
 * on the record as it still is, depends on the history and is
 * {@see A2aPageMetadataBindingRule}'s, asked when the call runs (ADR-298).
 *
 * The check tool `check_page_metadata` judges a proposal with the same
 * conditions ({@see self::proposalRefusal()}), and the check and the binding
 * rule observe the same record and fields ({@see self::observe()}).
 *
 * The request is read from the task's first message, the one the handler
 * checked, with the same parser. A run of any other origin, and any other
 * tool, is not this rule's business. The values are fixed here, not in the
 * prompt and not in a configuration.
 *
 * @internal not part of the @api surface; may change without notice (ADR-127)
 */
final readonly class A2aPageMetadataContractRule implements ToolInvocationRuleInterface, PreApprovalInvocationRuleInterface
{
    public const IDENTIFIER = 'page_metadata_contract';

    public const REASON_UNREADABLE = 'request_unreadable';

    public const REASON_ROW = 'not_the_requested_row';

    public const REASON_FIELD = 'field_not_requested';

    public const REASON_VALUE = 'value_not_allowed';

    /**
     * The longest value per field, in characters. Titles follow what search
     * results and social cards show; the rest follow the columns.
     *
     * @var array<string, int>
     */
    public const MAX_LENGTH = [
        'title'               => 255,
        'subtitle'            => 255,
        'nav_title'           => 255,
        'abstract'            => 1000,
        'description'         => 300,
        'keywords'            => 255,
        'seo_title'           => 100,
        'og_title'            => 100,
        'og_description'      => 300,
        'twitter_title'       => 100,
        'twitter_description' => 300,
        'twitter_card'        => 255,
    ];

    public function __construct(
        private ConnectionPool $connectionPool,
        private AgentStateCodec $codec,
        private A2aPageMetadataRows $rows,
        private InvocationDigests $digests,
    ) {}

    public function identifier(): string
    {
        return self::IDENTIFIER;
    }

    public function requiresCompleteHistory(): bool
    {
        return false;
    }

    /**
     * Whether a call is a write of a run of this skill: the write tool in a
     * run whose A2A task belongs to a profile with this skill's handler, or
     * whose profile row is gone (which this rule refuses).
     */
    public function holds(ToolInvocationContext $context): bool
    {
        $run = $context->execution->run;
        if ($context->toolName !== A2aPageMetadataDomainHandler::WRITE_TOOL || !$run instanceof AgentRunReference) {
            return false;
        }

        $task = $this->task($run->uid);
        if ($task === null) {
            return false;
        }

        $handler = $this->handlerOf(A2aPageMetadataRows::int($task['profile_uid'] ?? 0));

        return $handler === null || $handler === A2aPageMetadataDomainHandler::IDENTIFIER;
    }

    /**
     * Whether the scope of the run refuses the row the call names, so that
     * the refusal and its reason are the scope's (ADR-295).
     */
    public function scopeRefuses(ToolInvocationContext $context): bool
    {
        $uid = $context->arguments['uid'] ?? null;
        $uid = match (true) {
            is_int($uid)    => $uid,
            is_string($uid) => filter_var($uid, FILTER_VALIDATE_INT),
            default         => false,
        };

        $scope = $context->execution->actor->assignmentScope;

        return $uid !== false && $scope instanceof AssignmentScope
            && (new AssignmentScopeChecker(new DatabaseRecordTopology($this->connectionPool)))->recordRefusal($scope, 'update', 'pages', $uid, $context->execution->actor->workspaceId ?? 0) instanceof ScopeRefusal;
    }

    public function decide(ToolInvocationContext $context): ToolInvocationDecision
    {
        if ($context->toolName !== A2aPageMetadataDomainHandler::WRITE_TOOL) {
            return ToolInvocationDecision::allow();
        }

        $request = $this->requestFor($context->execution->run);
        if (!$request instanceof A2aPageMetadataRequest) {
            return $request ?? ToolInvocationDecision::allow();
        }

        return $this->proposalRefusal($request, $context->arguments, $context->execution, fn (): bool => $this->scopeRefuses($context))
            ?? ToolInvocationDecision::allow();
    }

    /**
     * The request of a run of this skill, read from its task; null for a run
     * without an A2A task or whose task belongs to another handler; the
     * refusal `request_unreadable` when the profile row is gone or the
     * request cannot be read.
     */
    public function requestFor(?AgentRunReference $run): A2aPageMetadataRequest|ToolInvocationDecision|null
    {
        $task = $run instanceof AgentRunReference ? $this->task($run->uid) : null;
        if ($task === null) {
            return null;
        }

        $handler = $this->handlerOf(A2aPageMetadataRows::int($task['profile_uid'] ?? 0));
        if ($handler === null) {
            return ToolInvocationDecision::deny(self::REASON_UNREADABLE, 'The skill of this task can no longer be read, so no write is allowed. Nothing was changed.');
        }

        if ($handler !== A2aPageMetadataDomainHandler::IDENTIFIER) {
            return null;
        }

        return $this->request($task) ?? ToolInvocationDecision::deny(self::REASON_UNREADABLE, 'The request of this task cannot be read, so no write is allowed. Nothing was changed.');
    }

    /**
     * The state of the record a proposal of this request is bound to: the
     * requested row, as the run's workspace shows it, with the fields the proposal sets
     * (ADR-298). The check tool reports it and the binding rule compares it,
     * so both observe the same record and the same fields. Null when the row
     * no longer exists or the proposal sets no field.
     *
     * @param array<array-key, mixed> $arguments
     */
    public function observe(A2aPageMetadataRequest $request, array $arguments, ToolExecutionContext $execution): ?ObservedState
    {
        $target = $this->rows->target($request, $execution->actor->workspaceId ?? 0);
        $fields = self::proposedFields($arguments);

        return $target === null || $fields === [] ? null : $this->digests->observe('pages', $target, $fields, $execution);
    }

    /**
     * The fields a proposal sets: every argument but `uid`.
     *
     * @param array<array-key, mixed> $arguments
     *
     * @return list<string>
     */
    public static function proposedFields(array $arguments): array
    {
        $fields = [];
        foreach (array_keys($arguments) as $key) {
            if ($key !== 'uid') {
                $fields[] = (string) $key;
            }
        }

        return $fields;
    }

    /**
     * The refusal of a proposal under PC1 to PC3, or null when it passes:
     * the requested row, only requested fields and each value text within its
     * length. `$leftToTheScope` answers whether a row other than the
     * requested one is the scope's to refuse; the check tool passes none,
     * and refuses every other row itself.
     *
     * @param array<array-key, mixed> $arguments
     * @param ?Closure(): bool        $leftToTheScope
     */
    public function proposalRefusal(A2aPageMetadataRequest $request, array $arguments, ToolExecutionContext $execution, ?Closure $leftToTheScope = null): ?ToolInvocationDecision
    {
        $workspace = $execution->actor->workspaceId ?? 0;
        $target    = $this->rows->target($request, $workspace);
        $uid       = $arguments['uid'] ?? null;
        $uid       = match (true) {
            is_int($uid)    => $uid,
            is_string($uid) => filter_var($uid, FILTER_VALIDATE_INT),
            default         => false,
        };
        if ($target === null) {
            return ToolInvocationDecision::deny(self::REASON_ROW, sprintf(
                'The %s of page %d no longer exists in this workspace. Nothing was changed.',
                $request->language === 0 ? 'default-language row' : sprintf('translation in language %d', $request->language),
                $request->page,
            ));
        }

        // update_page_metadata takes the live uid only: a version uid would
        // be approved and then refused by the tool.
        if ($uid === false || $uid !== $target) {
            // A row the scope refuses is the scope's (ADR-295), with its own
            // reason. A row it admits that is not the requested row is
            // refused here, whatever path the scope admitted it by.
            if ($leftToTheScope instanceof Closure && $leftToTheScope()) {
                return null;
            }

            return ToolInvocationDecision::deny(self::REASON_ROW, sprintf('This task may only write pages:%d. Nothing was changed.', $target));
        }

        $fields = self::proposedFields($arguments);
        foreach ($fields as $field) {
            if (!in_array($field, $request->fields, true)) {
                return ToolInvocationDecision::deny(self::REASON_FIELD, sprintf('This task may only set %s. Nothing was changed.', implode(', ', $request->fields)));
            }

            $value = $arguments[$field];
            $limit = self::MAX_LENGTH[$field] ?? 0;
            if (!is_string($value) || preg_match('/[^\s\p{Z}\p{Cf}]/u', $value) !== 1 || mb_strlen($value) > $limit) {
                return ToolInvocationDecision::deny(self::REASON_VALUE, sprintf('The value of %s must be non-empty text of at most %d characters. Nothing was changed.', $field, $limit));
            }
        }

        if ($fields === []) {
            return ToolInvocationDecision::deny(self::REASON_FIELD, sprintf('This task sets %s; the call names none of them. Nothing was changed.', implode(', ', $request->fields)));
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function task(int $runUid): ?array
    {
        if ($runUid < 1) {
            return null;
        }

        $query = $this->connectionPool->getQueryBuilderForTable(A2aTaskStore::TABLE);
        $query->getRestrictions()->removeAll();
        $row = $query->select('profile_uid', 'history')->from(A2aTaskStore::TABLE)
            ->where($query->expr()->eq('run_uid', $query->createNamedParameter($runUid, Connection::PARAM_INT)))
            ->executeQuery()
            ->fetchAssociative();

        return is_array($row) ? $row : null;
    }

    /**
     * The handler of the task's profile, read whether or not the profile was
     * hidden or deleted since; null when there is no such profile row.
     */
    private function handlerOf(int $profileUid): ?string
    {
        if ($profileUid < 1) {
            return null;
        }

        $query = $this->connectionPool->getQueryBuilderForTable(A2aSkillProfileRepository::TABLE);
        $query->getRestrictions()->removeAll();
        $handler = $query->select('handler')->from(A2aSkillProfileRepository::TABLE)
            ->where($query->expr()->eq('uid', $query->createNamedParameter($profileUid, Connection::PARAM_INT)))
            ->executeQuery()
            ->fetchOne();

        return is_string($handler) ? $handler : null;
    }

    /**
     * The request of the task's first message, read as the handler read it.
     *
     * @param array<string, mixed> $task
     */
    private function request(array $task): ?A2aPageMetadataRequest
    {
        $stored = is_string($task['history'] ?? null) ? $task['history'] : '';
        if ($stored === '') {
            return null;
        }

        try {
            $history = json_decode($this->codec->decode($stored, AgentStateCodec::PURPOSE_A2A_TASK_CONTENT), true, 64, JSON_THROW_ON_ERROR);

            // A full history may have dropped the first message, and a later
            // message of the client is not the request.
            if (!is_array($history) || count($history) >= A2aTaskStore::MAX_HISTORY) {
                return null;
            }

            $parts = is_array($history[0] ?? null) && is_array($history[0]['parts'] ?? null) ? $history[0]['parts'] : [];

            // The text parts joined as A2aMessage::text() joins them; the
            // server accepts no other part kind.
            $texts = [];
            foreach ($parts as $part) {
                if (is_array($part) && is_string($part['text'] ?? null)) {
                    $texts[] = $part['text'];
                }
            }

            return $texts === [] ? null : A2aPageMetadataRequest::fromText(implode("\n\n", $texts));
        } catch (Throwable) {
            return null;
        }
    }
}
