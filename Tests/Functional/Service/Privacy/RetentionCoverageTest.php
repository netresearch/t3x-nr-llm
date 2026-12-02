<?php

/*
 * Copyright (c) 2025-2026 Netresearch DTT GmbH
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Netresearch\NrLlm\Tests\Functional\Service\Privacy;

use Netresearch\NrLlm\Command\PurgePrivacyDataCommand;
use Netresearch\NrLlm\Domain\Enum\AgentRunStatus;
use Netresearch\NrLlm\Service\Session\AiSessionRepository;
use Netresearch\NrLlm\Service\Tool\AgentRunRepository;
use Netresearch\NrLlm\Service\Tool\AgentStateCodec;
use Netresearch\NrLlm\Tests\Fixture\AgentRunRepositoryFactory;
use Netresearch\NrLlm\Tests\Functional\AbstractFunctionalTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * Proves the central retention promise: no content-bearing table sits outside
 * the privacy purge (ADR-064).
 *
 * Three guarantees are asserted here.
 * 1. Every content-bearing table is emptied by one run of `nrllm:privacy:purge`.
 * 2. A new content-bearing table cannot be added unnoticed — the schema is
 *    enumerated and each table must be declared covered or explicitly exempt.
 * 3. Agent-run retention distinguishes finished runs from runs still awaiting a
 *    human decision: purging by age alone would destroy work in flight.
 */
#[CoversClass(PurgePrivacyDataCommand::class)]
#[CoversClass(AgentRunRepository::class)]
#[CoversClass(AiSessionRepository::class)]
final class RetentionCoverageTest extends AbstractFunctionalTestCase
{
    /**
     * Tables holding per-request content or attributable activity. Each one is
     * deleted by the central purge; the test below proves it.
     */
    private const CONTENT_TABLES = [
        // Ratings of single calls. Purged on the telemetry window, since a
        // rating without its telemetry row cannot be read (ADR-176).
        'tx_nrllm_call_outcome',
        'tx_nrllm_eval_result',
        // The skill versions an evaluation measured go with it (ADR-322).
        'tx_nrllm_eval_skill_version',
        'tx_nrllm_skill_audit',
        'tx_nrllm_telemetry',
        'tx_nrllm_ai_session',
        'tx_nrllm_ai_session_message',
        'tx_nrllm_agentrun',
        'tx_nrllm_agentrun_event',
        // An A2A task bound to a run, and its projected events, go with the
        // run (ADR-282).
        'tx_nrllm_a2a_task',
        'tx_nrllm_a2a_event',
        // A task's push configs, with their sealed credentials, and their
        // delivery jobs go with the task (spec 051 A2A-PUSH1, A2A-PUSH3).
        'tx_nrllm_a2a_push_config',
        'tx_nrllm_a2a_push_outbox',
        // A file an A2A message carried goes with its task, and on its own
        // expiry before that (spec 051 A2A-FILE4).
        'tx_nrllm_a2a_file',
        'tx_nrllm_governance_event',
        // Who switched a tool or a tool group in the Tools module.
        'tx_nrllm_tool_audit',
    ];

    /**
     * Tables the retention policy deliberately does not purge, with the reason.
     * Configuration records are operator-managed master data, and usage rows are
     * the billing ledger the budget module reports on.
     */
    private const EXEMPT_TABLES = [
        'tx_nrllm_provider'                  => 'configuration record',
        'tx_nrllm_model'                     => 'configuration record',
        'tx_nrllm_configuration'             => 'configuration record',
        'tx_nrllm_configuration_begroups_mm' => 'relation of a configuration record',
        'tx_nrllm_configuration_skill_mm'    => 'relation of a configuration record',
        'tx_nrllm_task'                      => 'configuration record',
        'tx_nrllm_task_skill_mm'             => 'relation of a configuration record',
        'tx_nrllm_promptsnippet'             => 'configuration record',
        'tx_nrllm_glossary'                  => 'configuration record',
        'tx_nrllm_term_list'                 => 'configuration record',
        'tx_nrllm_skill'                     => 'configuration record',
        'tx_nrllm_skill_source'              => 'configuration record',
        'tx_nrllm_skill_approval'            => 'approval of a skill version (ADR-214): purging one would silently revoke an instruction and break the pins of running conversations; it carries skill text, no run or user content',
        'tx_nrllm_tool_state'                => 'configuration record',
        'tx_nrllm_tool_group_state'          => 'configuration record',
        'tx_nrllm_user_budget'               => 'configuration record',
        'tx_nrllm_mcp_server'                => 'configuration record',
        'tx_nrllm_mcp_tool'                  => 'imported tool catalogue of an MCP server; derived from that configuration record and rewritten by every import, carries no run or user data',
        'tx_nrllm_a2a_agent'                 => 'configuration record (spec 051 A2A-C1)',
        'tx_nrllm_a2a_send'                  => "send-intent journal (spec 051 A2A-C4 to A2A-C7): ids, a sha256 and states, no message text; a row is the owner's handle of a remote task and what stops a resend under the same message id, so purging it would break both; retention is not specified yet",
        'tx_nrllm_a2a_client'                => 'configuration record of the A2A server role (ADR-280): a token prefix and hash, no clear token',
        'tx_nrllm_a2a_profile'               => 'configuration record of the A2A server role (spec 051 A2A-SV4)',
        'tx_nrllm_a2a_dedup'                 => 'ids and a sha256 of an accepted message, no message text; removed with its task when the run purge removes the task (spec 051 A2A-SV6)',
        'tx_nrllm_a2a_write'                 => 'the identity of a record an A2A task wrote (table, uid, workspace, kind), never a field value; removed with its task when the run purge removes the task (spec 051 A2A-MT6)',
        'tx_nrllm_a2a_wait_slot'             => 'one row per waiting slot of the installation, a random holder and an expiry; no request or user data',
        'tx_nrllm_a2a_push_registration'     => 'a push registration of the client role: ids, a credential prefix and hash, a state, no content; deleted when the delegation resolves and with its run by the run purge (spec 051 A2A-PUSH7)',
        'tx_nrllm_a2a_push_inbox'            => 'a sealed push callback body of the client role; deleted by the next look of the worker at the remote task, with its registration when the delegation resolves, and with its run by the run purge (spec 051 A2A-PUSH8)',
        'tx_nrllm_a2a_stream_slot'           => 'one row per stream slot of the installation: a random holder, the client uid and task id of the stream that holds it, and a lease of seconds; no content, and a slot is free again when the lease runs out (spec 051 A2A-SSE3)',
        'tx_nrllm_mcp_oauth_grant'           => "the OAuth connection of an MCP server (ADR-259): Vault references and endpoint metadata, one row per server, removed by Disconnect; the connecting administrator's uid is the only user datum",
        'tx_nrllm_service_usage'             => 'billing ledger the budget module reports on; retention is tracked as a follow-up',
        'tx_nrllm_worker_heartbeat'          => 'anonymous process liveness only; independently pruned after 24 hours by worker heartbeats (ADR-219)',
    ];

    #[Test]
    public function everyExtensionTableIsEitherPurgedOrExplicitlyExempt(): void
    {
        $declared = array_merge(self::CONTENT_TABLES, array_keys(self::EXEMPT_TABLES));

        foreach ($this->schemaTables() as $table) {
            self::assertContains(
                $table,
                $declared,
                sprintf(
                    'Table %s is neither covered by the retention purge nor declared exempt. '
                    . 'Add it to PurgePrivacyDataCommand (and CONTENT_TABLES here), or list it in EXEMPT_TABLES with a reason.',
                    $table,
                ),
            );
        }
    }

    #[Test]
    public function oneRunOfThePurgeCommandEmptiesEveryContentTable(): void
    {
        $connectionPool = $this->connectionPool();
        $old            = time() - (10 * 86400);

        $this->seedContentRows($old);

        foreach (self::CONTENT_TABLES as $table) {
            self::assertSame(
                1,
                $connectionPool->getConnectionForTable($table)->count('*', $table, []),
                sprintf('Seeding %s failed; the coverage assertion below would be vacuous.', $table),
            );
        }

        $command = $this->get(PurgePrivacyDataCommand::class);
        self::assertInstanceOf(PurgePrivacyDataCommand::class, $command);

        $tester = new CommandTester($command);
        $exit   = $tester->execute(['--days' => '1']);

        self::assertSame(Command::SUCCESS, $exit, $tester->getDisplay());

        foreach (self::CONTENT_TABLES as $table) {
            self::assertSame(
                0,
                $connectionPool->getConnectionForTable($table)->count('*', $table, []),
                sprintf('%s still holds rows past the retention window.', $table),
            );
        }
    }

    #[Test]
    public function finishedRunsArePurgedWhileRunsAwaitingADecisionSurvive(): void
    {
        $connectionPool = $this->connectionPool();
        $connection     = $connectionPool->getConnectionForTable('tx_nrllm_agentrun');
        $old            = time() - (10 * 86400);

        $connection->insert('tx_nrllm_agentrun', $this->runRow('completed-run', AgentRunStatus::COMPLETED, $old));
        $connection->insert('tx_nrllm_agentrun', $this->runRow('failed-run', AgentRunStatus::FAILED, $old));
        $connection->insert('tx_nrllm_agentrun', $this->runRow('waiting-run', AgentRunStatus::WAITING_FOR_APPROVAL, $old));
        $connection->insert('tx_nrllm_agentrun', $this->runRow('running-run', AgentRunStatus::RUNNING, $old));

        $repository = AgentRunRepositoryFactory::create(
            $connectionPool,
            $this->get(AgentStateCodec::class),
        );
        $deleted = $repository->purgeOlderThan(time() - (5 * 86400));

        self::assertSame(2, $deleted, 'Only the two terminal runs are eligible.');
        self::assertSame(0, $connection->count('*', 'tx_nrllm_agentrun', ['uuid' => 'completed-run']));
        self::assertSame(0, $connection->count('*', 'tx_nrllm_agentrun', ['uuid' => 'failed-run']));
        self::assertSame(1, $connection->count('*', 'tx_nrllm_agentrun', ['uuid' => 'waiting-run']), 'An approval in flight must survive.');
        self::assertSame(1, $connection->count('*', 'tx_nrllm_agentrun', ['uuid' => 'running-run']));
    }

    #[Test]
    public function unfinishedRunsArePurgedOnTheirOwnWindowTogetherWithTheirEvents(): void
    {
        $connectionPool  = $this->connectionPool();
        $connection      = $connectionPool->getConnectionForTable('tx_nrllm_agentrun');
        $eventConnection = $connectionPool->getConnectionForTable('tx_nrllm_agentrun_event');
        $old             = time() - (200 * 86400);

        $connection->insert('tx_nrllm_agentrun', $this->runRow('abandoned-run', AgentRunStatus::WAITING_FOR_APPROVAL, $old));
        $runUid = (int) $connection->lastInsertId();
        $eventConnection->insert('tx_nrllm_agentrun_event', $this->eventRow($runUid, $old));

        $repository = AgentRunRepositoryFactory::create(
            $connectionPool,
            $this->get(AgentStateCodec::class),
        );
        $deleted = $repository->purgeUnfinishedOlderThan(time() - (180 * 86400));

        self::assertSame(1, $deleted);
        self::assertSame(0, $connection->count('*', 'tx_nrllm_agentrun', ['uuid' => 'abandoned-run']));
        self::assertSame(0, $eventConnection->count('*', 'tx_nrllm_agentrun_event', ['run' => $runUid]), 'Events must not outlive their run.');
    }

    /**
     * One row per content-bearing table, all aged past any sane window.
     */
    private function seedContentRows(int $timestamp): void
    {
        $connectionPool = $this->connectionPool();

        $connectionPool->getConnectionForTable('tx_nrllm_eval_result')->insert('tx_nrllm_eval_result', [
            'pid'            => 0,
            'set_identifier' => 'old.set',
            'model_id'       => 'm',
            'grader'         => 'deterministic',
            'prompt_count'   => 1,
            'passed_count'   => 1,
            'pass_rate'      => 1,
            'mean_score'     => 1,
            'details'        => '[]',
            'run_date'       => $timestamp,
            'tstamp'         => $timestamp,
            'crdate'         => $timestamp,
        ]);

        $connectionPool->getConnectionForTable('tx_nrllm_eval_skill_version')->insert('tx_nrllm_eval_skill_version', [
            'pid'            => 0,
            'eval_result'    => 1,
            'skill_uid'      => 3,
            'source_uid'     => 1,
            'version_digest' => '1:' . str_repeat('a', 64),
            'role'           => 'instruction',
            'run_date'       => $timestamp,
            'crdate'         => $timestamp,
        ]);

        $connectionPool->getConnectionForTable('tx_nrllm_call_outcome')->insert('tx_nrllm_call_outcome', [
            'pid'            => 0,
            'correlation_id' => 'aged-call',
            'outcome'        => 'helpful',
            'crdate'         => $timestamp,
            'tstamp'         => $timestamp,
        ]);

        $connectionPool->getConnectionForTable('tx_nrllm_skill_audit')->insert('tx_nrllm_skill_audit', [
            'pid'              => 0,
            'crdate'           => $timestamp,
            'event'            => 'ingest_created',
            'source_uid'       => 1,
            'skill_identifier' => 'old',
            'source_sha'       => '',
            'body_checksum'    => '',
            'trust_level'      => 'verified',
            'scan_result'      => '',
            'actor_uid'        => 0,
            'detail'           => '',
        ]);

        $connectionPool->getConnectionForTable('tx_nrllm_telemetry')->insert('tx_nrllm_telemetry', [
            'pid'            => 0,
            'correlation_id' => 'c-1',
            'operation'      => 'chat',
            'provider'       => 'openai',
            'model'          => 'gpt',
            'success'        => 1,
            'latency_ms'     => 10,
            'crdate'         => $timestamp,
        ]);

        $sessionConnection = $connectionPool->getConnectionForTable('tx_nrllm_ai_session');
        $sessionConnection->insert('tx_nrllm_ai_session', [
            'pid'                      => 0,
            'uuid'                     => 'session-1',
            'be_user'                  => 1,
            'configuration_identifier' => 'default',
            'title'                    => 'old session',
            'message_count'            => 1,
            'last_activity'            => $timestamp,
            'tstamp'                   => $timestamp,
            'crdate'                   => $timestamp,
        ]);
        $sessionUid = (int) $sessionConnection->lastInsertId();

        $connectionPool->getConnectionForTable('tx_nrllm_ai_session_message')->insert('tx_nrllm_ai_session_message', [
            'pid'      => 0,
            'session'  => $sessionUid,
            'sequence' => 0,
            'role'     => 'user',
            'content'  => 'an old prompt',
            'model'    => 'gpt',
            'crdate'   => $timestamp,
        ]);

        $runConnection = $connectionPool->getConnectionForTable('tx_nrllm_agentrun');
        $runConnection->insert('tx_nrllm_agentrun', $this->runRow('run-1', AgentRunStatus::COMPLETED, $timestamp));

        $runUid = (int) $runConnection->lastInsertId();

        $connectionPool->getConnectionForTable('tx_nrllm_agentrun_event')
            ->insert('tx_nrllm_agentrun_event', $this->eventRow($runUid, $timestamp));

        $taskConnection = $connectionPool->getConnectionForTable('tx_nrllm_a2a_task');
        $taskConnection->insert('tx_nrllm_a2a_task', [
            'task_id'    => 'task-1',
            'context_id' => 'context-1',
            'run_uid'    => $runUid,
            'state'      => 'TASK_STATE_COMPLETED',
            'history'    => '[]',
            'artifacts'  => '[]',
            'revision'   => 1,
            'crdate'     => $timestamp,
            'tstamp'     => $timestamp,
        ]);

        $taskUid = (int) $taskConnection->lastInsertId();
        // Not yet expired: it goes because its task goes.
        $connectionPool->getConnectionForTable('tx_nrllm_a2a_file')->insert('tx_nrllm_a2a_file', [
            'file_id'          => 'file-1',
            'owner_client_uid' => 1,
            'task_uid'         => $taskUid,
            'origin'           => 'raw',
            'content'          => 'sealed',
            'expires'          => time() + 86400,
            'crdate'           => $timestamp,
        ]);

        $connectionPool->getConnectionForTable('tx_nrllm_a2a_event')->insert('tx_nrllm_a2a_event', [
            'task_uid' => $taskUid,
            'revision' => 1,
            'kind'     => 'status',
            'payload'  => '{}',
            'crdate'   => $timestamp,
        ]);

        $pushConnection = $connectionPool->getConnectionForTable('tx_nrllm_a2a_push_config');
        $pushConnection->insert('tx_nrllm_a2a_push_config', [
            'config_id'        => 'c-1',
            'task_uid'         => $taskUid,
            'owner_client_uid' => 1,
            'url'              => 'https://93.184.215.14/hook',
            'state'            => 'active',
            'crdate'           => $timestamp,
            'tstamp'           => $timestamp,
        ]);

        $connectionPool->getConnectionForTable('tx_nrllm_a2a_push_outbox')->insert('tx_nrllm_a2a_push_outbox', [
            'config_uid' => (int) $pushConnection->lastInsertId(),
            'task_uid'   => $taskUid,
            'revision'   => 1,
            'state'      => 'pending',
            'crdate'     => $timestamp,
            'tstamp'     => $timestamp,
        ]);

        $this->seedAuditRows($timestamp);
    }

    /**
     * The two audit rows: one governance decision and one tool switch.
     */
    private function seedAuditRows(int $timestamp): void
    {
        $connectionPool = $this->connectionPool();

        $connectionPool->getConnectionForTable('tx_nrllm_governance_event')->insert('tx_nrllm_governance_event', [
            'pid'                      => 0,
            'crdate'                   => $timestamp,
            'correlation_id'           => 'c-1',
            'decision'                 => 'tool_denied',
            'reason'                   => 'trustZone',
            'provider'                 => 'openai',
            'model'                    => 'gpt',
            'configuration_identifier' => 'default',
            'be_user'                  => 1,
            'tool_name'                => 'fetch_logs',
            'agentrun_uid'             => 0,
            'guardrail'                => '',
            'detail'                   => 'zone=externalGlobal;ceiling=editorContent;observedOnly=0',
        ]);

        $connectionPool->getConnectionForTable('tx_nrllm_tool_audit')->insert('tx_nrllm_tool_audit', [
            'pid'         => 0,
            'crdate'      => $timestamp,
            'scope'       => 'tool',
            'name'        => 'fetch_logs',
            'old_enabled' => 1,
            'new_enabled' => 0,
            'actor_uid'   => 1,
        ]);
    }

    /**
     * @return array<string, float|int|string>
     */
    private function runRow(string $uuid, AgentRunStatus $status, int $timestamp): array
    {
        return [
            'pid'                      => 0,
            'uuid'                     => $uuid,
            'status'                   => $status->value,
            'configuration_uid'        => 0,
            'configuration_identifier' => 'default',
            'be_user'                  => 1,
            'iterations'               => 1,
            'truncated'                => 0,
            'total_prompt_tokens'      => 0,
            'total_completion_tokens'  => 0,
            'total_tokens'             => 0,
            'estimated_cost'           => 0.0,
            'error_class'              => '',
            'started_at'               => $timestamp,
            'finished_at'              => $status->isTerminal() ? $timestamp : 0,
            'tstamp'                   => $timestamp,
            'crdate'                   => $timestamp,
        ];
    }

    /**
     * @return array<string, float|int|string>
     */
    private function eventRow(int $runUid, int $timestamp): array
    {
        return [
            'pid'         => 0,
            'run'         => $runUid,
            'sequence'    => 0,
            'kind'        => 'llm',
            'round'       => 1,
            'duration_ms' => 1.0,
            'payload'     => '{"kind":"llm"}',
            'crdate'      => $timestamp,
        ];
    }

    /**
     * Every `tx_nrllm_*` table declared in ext_tables.sql.
     *
     * @return list<string>
     */
    private function schemaTables(): array
    {
        $schema = file_get_contents(__DIR__ . '/../../../../ext_tables.sql');
        self::assertIsString($schema);

        preg_match_all('/CREATE TABLE (tx_nrllm_[a-z0-9_]+)/', $schema, $matches);

        return array_values(array_unique($matches[1]));
    }

    private function connectionPool(): ConnectionPool
    {
        $connectionPool = $this->get(ConnectionPool::class);
        self::assertInstanceOf(ConnectionPool::class, $connectionPool);

        return $connectionPool;
    }
}
