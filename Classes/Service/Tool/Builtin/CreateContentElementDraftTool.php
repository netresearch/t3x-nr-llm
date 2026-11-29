<?php

/*
 * Copyright (c) 2025-2026 Netresearch DTT GmbH
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Netresearch\NrLlm\Service\Tool\Builtin;

use Netresearch\NrLlm\Domain\Enum\ToolEffect;
use Netresearch\NrLlm\Domain\Enum\WriteCompleteness;
use Netresearch\NrLlm\Domain\Enum\WriteKind;
use Netresearch\NrLlm\Domain\ValueObject\EditorAction;
use Netresearch\NrLlm\Domain\ValueObject\PendingWriteTarget;
use Netresearch\NrLlm\Domain\ValueObject\RecordReference;
use Netresearch\NrLlm\Domain\ValueObject\ToolResult;
use Netresearch\NrLlm\Domain\ValueObject\ToolSpec;
use Netresearch\NrLlm\Service\Tool\ApprovalPreviewLabel;
use Netresearch\NrLlm\Service\Tool\ApprovalPreviewTranslator;
use Netresearch\NrLlm\Service\Tool\EditorActionInterface;
use Netresearch\NrLlm\Service\Tool\Exception\PlanRefusedException;
use Netresearch\NrLlm\Service\Tool\PageTsConfigReader;
use Netresearch\NrLlm\Service\Tool\PageTsConfigReaderInterface;
use Netresearch\NrLlm\Service\Tool\PendingTargetInterface;
use Netresearch\NrLlm\Service\Tool\RecordCreatorInterface;
use Netresearch\NrLlm\Service\Tool\RefusesBeforeApprovalInterface;
use Netresearch\NrLlm\Service\Tool\Scope\ScopedDestination;
use Netresearch\NrLlm\Service\Tool\Scope\ScopedWrite;
use Netresearch\NrLlm\Service\Tool\Scope\ScopedWriteInterface;
use Netresearch\NrLlm\Service\Tool\ToolEffectInterface;
use Netresearch\NrLlm\Service\Tool\ToolExecutionContext;
use Netresearch\NrLlm\Service\Tool\ToolInterface;
use Netresearch\NrLlm\Service\Tool\ToolPreviewInterface;
use Netresearch\NrLlm\Utility\SafeCastTrait;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Type\Bitmask\Permission;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Create ONE hidden content element on a page, through the DataHandler, as the
 * acting backend user (ADR-146).
 *
 * The fourth writing tool and the first that CREATES a record. Everything about
 * it is arranged so that the creation is the smallest possible commitment:
 *
 * - **The element is always hidden.** "Draft" is the whole proposition — a
 *   model-drafted element must be read by a human in the page module before any
 *   visitor sees it, and the approval that let the tool run approved a draft,
 *   not a publication. There is no argument to switch this off; publishing is a
 *   separate act with a separate audience, and this tool does not perform it.
 * - **The content types are read from the live TCA under an exclusion rule
 *   (ADR-196).** Every `CType` an installation declares is offered unless it is
 *   on the deny-list — `list` (the legacy plugin element), `html` (raw output),
 *   `shortcut`, `div`, every `menu_*` — or it is a plugin, known by its Extbase
 *   registration or its `plugins` or `forms` item group, or its form holds a column whose
 *   payload is not prose: a slug, a password. A FlexForm's simple fields and
 *   plain child records can be given (ADR-324, ADR-326). File, group, folder, category and link relations do not
 *   exclude a type; the draft leaves them empty (`textmedia` gets its media
 *   from {@see AttachFileToContentElementTool}).
 * - **The field set is the type's own scalar columns.** Header, body text,
 *   column, language and position as arguments; every other scalar column of
 *   the chosen type's form through `fields`, validated against its TCA type.
 *   Still not a generic record API: the table is fixed, the identity, position,
 *   visibility, publication, audience and translation columns are refused by
 *   name, and a relation is never an argument.
 *
 * The element is created in the language it is asked for, WITHOUT a translation
 * parent. In a connected-mode installation that is a free-mode element, which
 * is a legitimate but different thing from a translation of an existing one —
 * {@see CreateTranslationDraftTool} is the tool for that, and the description
 * says so on the wire so a model can choose.
 *
 * One page is closed to it (ADR-193): a page that already holds CONNECTED
 * translations in that language. A standalone element beside them is what the
 * page module reports as "Inconsistent content detected", so the call is
 * refused and the model is sent to the default language and the translation
 * tool — unless the page's TSconfig sets
 * `mod.web_layout.allowInconsistentLanguageHandling`, the switch that silences
 * the same warning in core.
 *
 * `bodytext` reaches the DataHandler and its RTE transformation exactly as any
 * editor's input does, so it is bounded in length here and nowhere else
 * sanitised: an editor may write the same markup by hand, and a tool that
 * filtered it would be enforcing a rule the CMS itself does not have.
 */
final readonly class CreateContentElementDraftTool implements ToolInterface, ToolEffectInterface, ToolPreviewInterface, PendingTargetInterface, ScopedWriteInterface, EditorActionInterface, RecordCreatorInterface, RefusesBeforeApprovalInterface
{
    use SafeCastTrait;
    // The errands, not the decisions (ADR-135).
    use WritesThroughDataHandlerTrait;
    use CreatesRecordsInTheRunsWorkspaceTrait;
    use DraftsOneRecordOfItsTableTrait;
    // The shape the three ADR-146 writers share.
    use PlansOneEditorialWriteTrait;
    // The content-type exclusion rule, the form reading and the value checks
    // (ADR-196), shared with the updating writer (ADR-198).
    use ReadsContentTypeFormsTrait;
    // The plan's checks throw their refusal instead of returning it.
    use RefusesPlanStepsTrait;

    /**
     * One string for "no such page", "deleted" and "you may not edit content
     * there", so a refusal never confirms that a page uid exists. Shared with
     * {@see UpdatePageMetadataTool} and the page-reading tools.
     */
    private const NOT_PERMITTED = 'Page not found or not permitted.';

    private const TABLE = 'tt_content';

    private const PAGES_TABLE = 'pages';

    /** Arguments of their own; refused as `fields` keys so a value is never asked for twice. */
    private const OWN_ARGUMENTS = ['header', 'bodytext'];

    /** Upper bound for the header. The core column is `varchar(255)`. */
    private const MAX_HEADER_LENGTH = 255;

    /** What the description lists when this process offers no choice. */
    private const NONE_OFFERED = 'none in this process';

    /** How many same-header elements the duplicate warning looks at. */
    private const TWIN_SCAN_LIMIT = 20;

    public function __construct(
        private ConnectionPool $connectionPool,
        private ApprovalPreviewTranslator $translator,
        // Page TSconfig as the ACTING user sees it, never the ambient one
        // (#1017). Defaulted: the reader is stateless.
        private PageTsConfigReaderInterface $pageTsConfig = new PageTsConfigReader(),
    ) {}

    public function getSpec(): ToolSpec
    {
        // Read at call time: the offered types are the installation's, and a
        // process without a TCA offers none rather than a list it cannot vouch
        // for — execute() refuses such a process outright.
        $available = $this->availableTypes();
        $listed    = $available === [] ? self::NONE_OFFERED : implode(', ', $available);
        $children  = $this->childrenLines($available);
        $flexForms = $this->flexLines($available);

        return ToolSpec::function(
            'create_content_element_draft',
            'Create ONE new content element (tt_content) on a page. The element is always created HIDDEN, so a '
            . 'human must review and unhide it in the page module before it is visible. Writes through the TYPO3 '
            . 'DataHandler as the acting backend user, in the workspace the request was started in: in live, or as a '
            . 'record new in a draft workspace, which goes live only when the workspace is published. The page '
            . 'and the element to place it after may be ones that exist in that draft workspace only. Only content '
            . 'types that pass the '
            . 'exclusion rule are available (' . $listed . "), and the page's TSconfig may narrow them and their "
            . 'options further; "fields" takes further scalar columns of the chosen type and the FlexForm fields of a type that has them, as {FlexForm column: {field: value}} (' . ($flexForms === [] ? self::NONE_OFFERED : implode('; ', $flexForms)) . '), "children" the records of a '
            . 'type with child records (' . ($children === [] ? self::NONE_OFFERED : implode('; ', $children)) . '). '
            . 'Files, folders and category or record references are left empty and attached separately. To translate an EXISTING '
            . 'element, use '
            . 'create_translation_draft instead — this tool creates a standalone element in the language given, '
            . 'and refuses a non-default language on a page that already holds connected translations in it.',
            [
                'type'       => 'object',
                'properties' => [
                    'page' => [
                        'type'        => 'integer',
                        'description' => 'The uid of the page to create the element on.',
                    ],
                    'type' => [
                        'type'        => 'string',
                        'description' => 'The content type (CType). One of: ' . $listed . '.',
                    ],
                    'header' => [
                        'type'        => 'string',
                        'description' => 'The element headline. Required — it is how a human recognises the draft.',
                    ],
                    'bodytext' => [
                        'type'        => 'string',
                        'description' => 'The body text. Omit for a type whose form shows none, such as "header"; it is '
                            . 'refused there.',
                    ],
                    'column' => [
                        'type'        => 'integer',
                        'description' => 'The backend layout column (colPos) to create in. Defaults to 0.',
                    ],
                    'language' => [
                        'type'        => 'integer',
                        'description' => 'The sys_language_uid to create the element in. Defaults to 0 (default language). '
                            . 'Refused on a page that already holds connected translations in that language: create '
                            . 'the element in 0 there and translate it with create_translation_draft.',
                    ],
                    'after_content_uid' => [
                        'type'        => 'integer',
                        'description' => 'Place the new element directly after this content element. It must be on '
                            . 'the same page. Omit to place it first in the column.',
                    ],
                    'fields' => [
                        'type'        => 'object',
                        'description' => 'Further columns of the chosen type, as {column: value}. A key must be a '
                            . "scalar column of that type's form in the TCA (input, text, select with static items, "
                            . 'check, number, datetime, radio, color, email); the values of a FlexForm column are an object of its '
                            . 'fields named in the tool description; relations and the identity, '
                            . 'position, visibility, publication, audience and translation columns are refused. A '
                            . "value is validated against the column's TCA type; a refusal names the columns the type "
                            . 'offers. Omit for header and body text only.',
                        // The boolean form ReadRecordsTool ships. A type ARRAY
                        // is a union type, which Gemini's schema dialect does
                        // not express and GeminiProvider hands over verbatim;
                        // the value is validated against the TCA anyway.
                        'additionalProperties' => true,
                    ],
                    'children' => [
                        'type'        => 'object',
                        'description' => 'The child records of a type that has them, as {column: [{column: value}]}: '
                            . 'the key is the child-record column of the type, the list holds one object per record in '
                            . 'the order shown, and each object takes the columns named for that type in the tool '
                            . 'description (* = required, ~ = one of a computed list, chosen by name: list_content_element_choices '
                            . 'lists and searches the names where it is offered, and a name that does not exist is answered with the nearest ones). Values are validated like "fields". Omit for a type without '
                            . 'child records.',
                        'additionalProperties' => true,
                    ],
                ],
                'required' => ['page', 'type', 'header'],
            ],
        );
    }

    public function execute(array $arguments, ToolExecutionContext $context): ToolResult
    {
        // The refusal before approval first and unchanged (ADR-262, ADR-328);
        // its plan is the one that is written.
        $refusal = $this->unversionedTableRefusal($arguments, $context);
        if ($refusal instanceof ToolResult) {
            return $refusal;
        }

        $plan = $this->planBeforeApproval($arguments, $context);
        if (is_string($plan)) {
            return ToolResult::error($plan);
        }

        $user = $this->writableActingUserInItsWorkspace($context, self::TABLE);
        if ($user instanceof ToolResult) {
            return $user;
        }

        // The guard above asks what a missing plan stands for, so this is
        // reached with one; it fails closed all the same.
        if ($plan === null) {
            return ToolResult::error(self::NOT_PERMITTED);
        }

        $record = [
            'pid'              => $plan['destination'],
            'CType'            => $plan['type'],
            'header'           => $plan['header'],
            'colPos'           => $plan['column'],
            'sys_language_uid' => $plan['language'],
            // Never negotiable; see the class docblock.
            $this->hiddenField() => 1,
        ];
        if ($plan['bodytext'] !== null) {
            $record['bodytext'] = $plan['bodytext'];
        }

        // Validated against the type's TCA in plan(); the system columns above
        // are refused there by name, so nothing here is overwritten.
        foreach ($plan['fields'] as $column => $value) {
            $record[$column] = $value;
        }

        // ADR-324: a FlexForm of the type's own form gets its data
        // structure's defaults, as the backend form writes them for a new
        // element; the children land at the page, never at an "after" pid.
        foreach ($this->flexValuesOfType($plan['type'], $user, $plan['flex']) as $column => $values) {
            $record[$column] = $values;
        }

        $childMap = $this->childDataMap($plan['children'], $plan['page'], $plan['language']);
        foreach ($childMap['inline'] as $column => $placeholders) {
            $record[$column] = $placeholders;
        }

        $created = $this->createRecordWithChildren(
            self::TABLE,
            $record,
            $childMap['rows'],
            $user,
            'The element was not created. The acting backend user is most likely missing the grant to '
            . 'create records in ' . self::TABLE . ' on that page.',
        );
        if ($created instanceof ToolResult) {
            return $created;
        }

        [$newUid, $childUids, $complaints] = $created;

        // Read back before reporting success. A uid is proof that a row exists,
        // not that it carries what was asked for: the DataHandler SKIPS a field
        // the acting user lacks the `non_exclude_fields` grant for, silently and
        // without logging. For `hidden` that is not a reporting problem but a
        // safety one — the element would be live on the page, which is the one
        // outcome this tool exists to prevent. In a draft workspace the row
        // new there (ADR-264).
        $stored = $this->fetchElement($newUid, $user->workspace);
        if ($stored === null) {
            $removed = $this->discard($newUid, $user);
            $removed = $this->discardChildren($childUids, $childMap['rows'], $user) && $removed;

            return ToolResult::error(sprintf(
                'Content element [%d] was created but could not be read back, so it %s.%s',
                $newUid,
                $removed ? 'was deleted again' : 'COULD NOT BE DELETED and may be visible — remove it by hand',
                $complaints,
            ));
        }

        // Every column the call set is compared: the tool's own five by
        // value, and the two text arguments by the rule the `fields` follow,
        // under the config the type gives them — an RTE body is read for
        // presence. The grants were asked before the write, so a column that
        // still did not take names a second silence, and the element goes
        // with it: an approver agreed to the whole draft.
        $texts = ['header' => $plan['header']];
        if ($plan['bodytext'] !== null) {
            $texts['bodytext'] = $plan['bodytext'];
        }

        $notTaken = [
            ...$this->ownColumnsThatDidNotTake($stored, $plan),
            ...$this->fieldsThatDidNotTake($stored, [...$texts, ...$plan['fields']], $plan['type']),
            ...$this->flexValuesThatDidNotTake($stored, $plan['flex']),
            ...$this->childrenThatDidNotTake($newUid, $childUids, $childMap['placeholders'], $plan['children'], $plan['language'], $user->workspace),
        ];
        if ($notTaken !== []) {
            // Take it back. A half-made element nobody approved is worse than
            // no element, and leaving it for a human to find is not a remedy
            // when the failure mode is "it is already visible". The children
            // go by their own uids: one a hook detached from the element
            // would not go with it.
            $removed = $this->discard($newUid, $user);
            $removed = $this->discardChildren($childUids, $childMap['rows'], $user) && $removed;

            return ToolResult::error(sprintf(
                'Content element [%d] was created but %s did not carry the value asked for, so it %s. The '
                . 'DataHandler dropped or changed the value without complaint: either it was rewritten by TYPO3 '
                . 'under a rule of the column this tool does not check, or the acting backend user is missing the '
                . 'field-level ("exclude field") grant for %s.%s',
                $newUid,
                implode(', ', $notTaken),
                $removed ? 'was deleted again' : $this->notDeletedNote($notTaken),
                implode(', ', array_map(static fn (string $column): string => str_contains($column, ':') || str_contains($column, ' ') ? $column : self::TABLE . ':' . $column, $notTaken)),
                $complaints,
            ));
        }

        // The new uid leads, as it does for create_page_draft: the page uid is
        // the other number in the answer, and a follow-up call that picks it up
        // instead edits the wrong record (NEXT-167).
        return ToolResult::text(sprintf(
            'New content element uid: %d. Created hidden %s element [%d] "%s" on page [%d], column %d, language '
            . '%d%s%s. It is not visible until a human unhides it.%s%s',
            $newUid,
            $plan['type'],
            $newUid,
            $this->excerpt($plan['header']),
            $plan['page'],
            $plan['column'],
            $plan['language'],
            [...$plan['fields'], ...$plan['flex']] === [] ? '' : ', with ' . implode(', ', [...array_keys($plan['fields']), ...array_keys($plan['flex'])]),
            $this->childrenSummary($plan['children']),
            $this->draftWorkspaceNote($user),
            $complaints,
        ))->withWriteTarget(new RecordReference(self::TABLE, $newUid), WriteKind::CREATED, WriteCompleteness::COMPLETE);
    }

    /**
     * What this call would create, as the approver reads it (ADR-136).
     *
     * There is no "before" — the record does not exist yet — so the card shows
     * the whole of what would come into being, which is exactly the set of
     * arguments the model chose. That is the point: an approver judging a
     * creation has nothing to compare against and must be able to read the
     * result in full.
     *
     * Authorised exactly like {@see self::execute()} and against the same
     * EXPLICIT acting user, down to the neutral refusal string.
     *
     * NOT checked here, deliberately: the backend-environment refusal, which
     * describes the process performing the write. A run that did not record
     * its workspace, in a draft one, gets the refusal instead of the card
     * (ADR-260): the card must not promise a draft that is never stored.
     *
     * @param array<string, mixed> $arguments
     *
     * @return list<string>
     */
    public function previewCall(array $arguments, ToolExecutionContext $context): array
    {
        $user = $context->actingBackendUser();
        if (!$user instanceof BackendUserAuthentication) {
            return [self::NOT_PERMITTED];
        }

        $refused = $this->draftCardRefusal($arguments, $context, $user);
        if ($refused !== null) {
            return [$refused];
        }

        $plan = $this->plan($arguments, $user);
        if (is_string($plan)) {
            return [$plan];
        }

        [$t, $q] = $this->translator->boundTo($user, $this->excerpt(...));
        $label   = fn (string $column): string => $this->translator->columnLabel($user, self::TABLE, $column, $plan['type']);

        // ADR-213, in the order of the editorial guidelines: what, where, the
        // whole of what comes into being — there is no "before" — and the
        // consequences.
        $lines = [
            $t(ApprovalPreviewLabel::CreateContentHeading),
            $t(ApprovalPreviewLabel::LocationOnPage, $q($plan['pageTitle'])),
            ...array_filter([$this->workspaceLine($t, $q, $context, $user)], is_string(...)),
            $t(ApprovalPreviewLabel::ContentType, $this->translator->itemLabel($user, self::TABLE, 'CType', $plan['type'])),
            $label('header') . ': ' . $q($plan['header']),
            $label('bodytext') . ': ' . ($plan['bodytext'] === null ? $t(ApprovalPreviewLabel::ValueEmpty) : $q($plan['bodytext'])),
        ];
        // One line per further column, so the card shows the whole of what
        // would come into being — the point made above.
        $columns = $this->columnsOfType($plan['type']);
        foreach ($plan['fields'] as $column => $value) {
            $lines[] = $label($column) . ': ' . $q($this->shownValue($value, $columns[$column] ?? []));
        }

        foreach ($plan['flex'] as $column => $flexFields) {
            foreach ($flexFields as $name => $field) {
                $lines[] = $label($column) . ' / ' . $name . ': ' . $q($this->shownValue($field['value'], $field['config']));
            }
        }

        // Every child record with every value it would carry (ADR-324): the
        // approver agrees to the element and its children as one draft.
        foreach ($plan['children'] as $column => $children) {
            foreach ($children['rows'] as $index => $row) {
                $values = [];
                foreach ($row as $name => $value) {
                    $values[] = $this->translator->columnLabel($user, $children['table'], $name, $children['typeValue'] !== '' ? $children['typeValue'] : null)
                        . ': ' . $q($this->shownValue($value, $children['fields'][$name] ?? []));
                }

                $lines[] = $label($column) . ' ' . ($index + 1) . ': ' . implode('; ', $values);
            }
        }

        $lines[] = $plan['afterUid'] > 0
            ? $t(ApprovalPreviewLabel::CreateContentPositionAfter, $this->translator->contentColumnLabel($user, $plan['column']), $q($plan['afterHeader']))
            : $t(ApprovalPreviewLabel::CreateContentPositionFirst, $this->translator->contentColumnLabel($user, $plan['column']));
        $lines[] = $t($plan['language'] === 0 ? ApprovalPreviewLabel::LanguageDefault : ApprovalPreviewLabel::LanguageTranslation);
        $lines[] = $t(ApprovalPreviewLabel::VisibilityHiddenAtFirst);
        $lines[] = $t(ApprovalPreviewLabel::CreateContentImpact);

        $details = [
            $t(ApprovalPreviewLabel::TechnicalPage, $plan['page']),
            $t(ApprovalPreviewLabel::TechnicalContentType, $plan['type']),
            $t(ApprovalPreviewLabel::TechnicalColumn, $plan['column']),
            $t(ApprovalPreviewLabel::TechnicalLanguage, $plan['language']),
        ];
        if ($plan['afterUid'] > 0) {
            $details[] = $t(ApprovalPreviewLabel::TechnicalAnchorElement, $plan['afterUid']);
        }

        $details[] = $t(ApprovalPreviewLabel::TechnicalFields, implode(', ', ['header', 'bodytext', ...array_keys($plan['fields']), ...array_keys($plan['flex'])]));

        $twin = $this->twinOf($plan['page'], $plan['type'], $plan['header'], $plan['language'], $user->workspace);
        if ($twin !== null) {
            $lines[]   = $t($twin['hidden'] ? ApprovalPreviewLabel::CreateContentDuplicateHidden : ApprovalPreviewLabel::CreateContentDuplicate);
            $details[] = $t(ApprovalPreviewLabel::TechnicalExistingContent, $twin['uid']);
        }

        $lines[] = $this->translator->technical($user, $details);

        return $lines;
    }

    public function isEnabledByDefault(): bool
    {
        // A writing tool is never on by default (ADR-134/135).
        return false;
    }

    public function requiresAdmin(): bool
    {
        // Usable by a non-admin: the page is authorised against the acting
        // user's own content-edit permission, and the DataHandler enforces the
        // same permission a second time inside the creation.
        return false;
    }

    public function getGroup(): string
    {
        // The writers' own group (ADR-135).
        return 'editing';
    }

    /**
     * None: the call creates its record, which has no uid before it runs
     * (ADR-214).
     */
    /**
     * What the call touches, for the scope of the run's assignment (ADR-295).
     *
     * @param array<string, mixed> $arguments
     */
    public function scopedWrite(array $arguments): ?ScopedWrite
    {
        $pid    = ScopedWrite::pid($arguments['page'] ?? null);
        $anchor = ScopedWrite::anchor('tt_content', $arguments['after_content_uid'] ?? null);
        $lang   = $arguments['language'] ?? null;
        if ($pid === null || $anchor === null || $lang !== null && !is_int($lang)) {
            return null;
        }

        // The child records land at the same page, in their own tables
        // (ADR-324), and a scope judges each table it admits.
        $destinations = [new ScopedDestination('tt_content', $pid)];
        foreach ($this->childTablesOf($arguments) as $table) {
            $destinations[] = new ScopedDestination($table, $pid);
        }

        // An omitted language is the default language, which a scope with a language list may not admit.
        return new ScopedWrite('create', $anchor, $destinations, false, $lang ?? 0);
    }

    public function pendingTarget(array $arguments): ?PendingWriteTarget
    {
        return null;
    }

    public function getEffect(): ToolEffect
    {
        // A creation with no caller-supplied key: running it twice leaves two
        // elements, not one. A reaped run that may already have created the
        // element must fail terminally rather than draft it again.
        return ToolEffect::NON_IDEMPOTENT_WRITE;
    }

    /**
     * The table the element lands in — not the page `getEditorAction()` names as its subject (ADR-152). The generic `create_record_draft` steps back from it (ADR-197).
     */
    public function getCreatedTables(): array
    {
        return [self::TABLE];
    }

    /**
     * The human-facing declaration (ADR-152).
     *
     * The subject is `pages`, not `tt_content`: `recordTypes` names the table
     * whose uid the arguments IDENTIFY, and the only record identifier this
     * tool requires is `page`. Declaring `tt_content` would offer the action on
     * an element while the run has no way to learn that element's pid — the
     * catalogue never reads a record and the run is restricted to this one tool
     * — so the model could only refuse or guess. The row it writes is a
     * `tt_content` row; the record an editor selects is the page.
     */
    public function getEditorAction(): EditorAction
    {
        return new EditorAction(
            'LLL:EXT:nr_llm/Resources/Private/Language/locallang.xlf:editorAction.create_content_element_draft.label',
            'LLL:EXT:nr_llm/Resources/Private/Language/locallang.xlf:editorAction.create_content_element_draft.description',
            'nrllm-editor-action-create-content',
            [self::PAGES_TABLE],
        );
    }

    /**
     * Everything the creation needs, resolved and authorised — or the refusal
     * message that stops it.
     *
     * One method for both {@see self::execute()} and {@see self::previewCall()}:
     * the approver must read the element the write will actually produce.
     *
     * @param array<string, mixed> $arguments
     *
     * @return array{page:int, pageTitle:string, type:string, header:string, bodytext:string|null, fields:array<non-empty-string, string|int>, flex:array<non-empty-string, array<string, array{sheet: string, label: string, config: array<array-key, mixed>, value: string|int}>>, children:array<non-empty-string, array{table: non-empty-string, foreignField: non-empty-string, typeField: string, typeValue: string, languageField: string, fields: array<non-empty-string, array<array-key, mixed>>, rows: list<array<non-empty-string, string|int>>}>, column:int, language:int, afterUid:int, afterHeader:string, destination:int}|string
     */
    private function plan(array $arguments, BackendUserAuthentication $user): array|string
    {
        return self::planOrRefusal(fn (): array => $this->resolvePlan($arguments, $user));
    }

    /**
     * The checks of {@see self::plan()}, in order; the first that fails throws
     * its refusal.
     *
     * @param array<string, mixed> $arguments
     *
     * @return array{page:int, pageTitle:string, type:string, header:string, bodytext:string|null, fields:array<non-empty-string, string|int>, flex:array<non-empty-string, array<string, array{sheet: string, label: string, config: array<array-key, mixed>, value: string|int}>>, children:array<non-empty-string, array{table: non-empty-string, foreignField: non-empty-string, typeField: string, typeValue: string, languageField: string, fields: array<non-empty-string, array<array-key, mixed>>, rows: list<array<non-empty-string, string|int>>}>, column:int, language:int, afterUid:int, afterHeader:string, destination:int}
     *
     * @throws PlanRefusedException
     */
    private function resolvePlan(array $arguments, BackendUserAuthentication $user): array
    {
        self::refuseIf($this->refuseUnknownArguments(
            $arguments,
            ['page', 'type', 'header', 'bodytext', 'column', 'language', 'after_content_uid', 'fields', 'children'],
            'creates one content element',
        ));

        $pageUid = self::toInt($arguments['page'] ?? 0);
        if ($pageUid < 1) {
            self::refuse('Refused: "page" must be the positive uid of exactly one page.');
        }

        $available = $this->availableTypes();
        $type      = trim(self::toStr($arguments['type'] ?? ''));
        if (!in_array($type, $available, true)) {
            self::refuse(sprintf(
                'Refused: "%s" is not a content type this tool creates. Allowed here: %s.',
                preg_replace('/[^A-Za-z0-9_-]/', '', $type) ?? '',
                $available === [] ? 'none' : implode(', ', $available),
            ));
        }

        // Core declares `CType` with `authMode`, and the DataHandler then drops
        // a value outside the acting user's `explicit_allowdeny` without an
        // error and creates the element as the DEFAULT type — which the
        // read-back would catch and delete again, blaming a grant. Asked here
        // under the same condition the DataHandler uses, so an installation
        // without `authMode` is not refused what the DataHandler would take.
        if ($this->cTypeHasAuthMode() && !$user->checkAuthMode(self::TABLE, 'CType', $type)) {
            self::refuse(sprintf(
                'Refused: the acting backend user is not allowed content type "%s" (no explicit allow for %s:CType:%s). '
                . 'Nothing was written.',
                $type,
                self::TABLE,
                $type,
            ));
        }

        $flex = [];
        if (array_key_exists('fields', $arguments)) {
            [$arguments['fields'], $flex] = $this->splitFlexFields($arguments['fields'], $type);
        }

        $fields = self::unlessRefused($this->collectFields($arguments, $type, $user, self::OWN_ARGUMENTS));
        $flex   = self::unlessRefused($this->flexPlan($type, $flex, $user));

        // Asked BEFORE the write, as UpdateFalAssetMetaTool asks it: the
        // DataHandler drops an `exclude` column the user holds no grant for in
        // silence and creates the element without it, which is half of an
        // approved draft. Refusing first leaves nothing behind.
        $ungranted = $this->columnsTheUserMayNotSet($user, self::TABLE, array_keys($fields));
        if ($ungranted !== []) {
            self::refuse(sprintf(
                'Refused: the acting backend user holds no field-level ("exclude field") grant for %s. Nothing was '
                . 'written.',
                implode(', ', array_map(static fn (string $column): string => self::TABLE . ':' . $column, $ungranted)),
            ));
        }

        $header = self::unlessRefused($this->text($arguments, 'header', self::MAX_HEADER_LENGTH));
        if ($header[0] === '') {
            self::refuse('Refused: "header" is required and must not be empty — it is how a human recognises the draft.');
        }

        $bodytext = null;
        if (array_key_exists('bodytext', $arguments)) {
            // Refused where the type's form does not show it, as a `fields`
            // key is: the DataHandler would still write it, under the
            // column's base config, and the read-back compares it under the
            // type's — an RTE base would take a correct element back again.
            if (!array_key_exists('bodytext', $this->columnsOfType($type))) {
                self::refuse(sprintf(
                    'Refused: content type "%s" shows no "bodytext" in its form; omit "bodytext" for it.',
                    $type,
                ));
            }

            $bodytext = self::unlessRefused($this->text($arguments, 'bodytext', self::MAX_BODY_LENGTH))[0];
        }

        // The two text arguments are refused where the type's TCA makes them
        // read-only, as a `fields` key is in keyRefusal().
        $typeColumns = $this->columnsOfType($type);
        foreach ($bodytext === null ? ['header'] : ['header', 'bodytext'] as $own) {
            if ((bool) ($typeColumns[$own]['readOnly'] ?? false)) {
                self::refuse(sprintf(
                    'Refused: "%s" is read-only in the form of content type "%s" (TCA readOnly).%s Nothing was written.',
                    $own,
                    $type,
                    $own === 'header' ? $this->headerRequiredNote($type) : '',
                ));
            }
        }

        $language = self::toInt($arguments['language'] ?? 0);
        if ($language < 0) {
            self::refuse('Refused: "language" must be zero or a positive sys_language_uid.');
        }

        if (!$user->checkLanguageAccess($language)) {
            self::refuse(sprintf('Refused: you may not edit content in language %d.', $language));
        }

        $column = self::toInt($arguments['column'] ?? 0);
        if ($column < 0) {
            self::refuse('Refused: "column" must be zero or a positive backend-layout column (colPos).');
        }

        // The columns the tool writes itself go through the same question,
        // where the DataHandler's silence would change the row: core marks
        // `sys_language_uid` and the hidden column `exclude`, so without the
        // grant the element lands in the default language while the answer
        // names another — or lands VISIBLE. Position and language are asked
        // only when they differ from the default `0` the silence would leave.
        // The read-back compares the hidden state again whatever the grants say.
        $own = ['header', $this->hiddenField()];
        if ($bodytext !== null) {
            $own[] = 'bodytext';
        }

        if ($column !== 0) {
            $own[] = 'colPos';
        }

        if ($language !== 0) {
            $own[] = 'sys_language_uid';
        }

        $ungranted = $this->columnsTheUserMayNotSet($user, self::TABLE, $own);
        if ($ungranted !== []) {
            self::refuse(sprintf(
                'Refused: the acting backend user holds no field-level ("exclude field") grant for %s. Nothing was '
                . 'written.',
                implode(', ', array_map(static fn (string $column): string => self::TABLE . ':' . $column, $ungranted)),
            ));
        }

        // As the user's workspace shows it, the permission asked of the row
        // the DataHandler asks (ADR-264): a page new in the draft workspace is
        // there, one of another workspace is not.
        $page = $this->pageForWriteIn($pageUid, $user, Permission::CONTENT_EDIT);
        if ($page === null) {
            self::refuse(self::NOT_PERMITTED);
        }

        // After the neutral refusal, because this one names the page.
        self::refuseIf($this->pageTsConfigRefusal($pageUid, $type, $fields, $bodytext !== null, $column, $language, $user));

        // ADR-324: the records of a type's inline columns, validated and
        // their grants asked before anything is written. After the page's
        // permission: a processor may read the page (ADR-326).
        $tsConfig = $this->pageTsConfig->forPage($pageUid, $user);
        $tceForm  = is_array($tsConfig['TCEFORM.'] ?? null) ? $tsConfig['TCEFORM.'] : [];
        $children = self::unlessRefused($this->childrenPlan($type, $arguments['children'] ?? null, $language, $user, $pageUid, $tceForm));
        self::refuseIf($this->flexTsConfigRefusal($tceForm, $flex, $type, $pageUid) ?? $this->childrenTsConfigRefusal($tceForm, $children, $pageUid, $type));

        // After the neutral refusal, because this one names the page.
        if ($language > 0
            && $this->holdsConnectedTranslations($pageUid, $language, $user->workspace)
            && !$this->allowsInconsistentLanguageHandling($pageUid, $user)
        ) {
            self::refuse(sprintf(
                'Refused: page [%d] already holds connected translations in language %d, and a standalone element '
                . 'beside them makes the page module report "Inconsistent content detected". Create the element in '
                . 'the default language (0) and translate it with create_translation_draft or the translation tools '
                . 'of the CMS; tell the editor that the translation is a separate step.',
                $pageUid,
                $language,
            ));
        }

        $afterUid    = self::toInt($arguments['after_content_uid'] ?? 0);
        $afterHeader = '';
        if ($afterUid > 0) {
            // Where the user's workspace shows it: an element moved away
            // there, or deleted there, does not anchor (ADR-264).
            $anchor = $this->fetchElement($afterUid, $user->workspace);
            if ($anchor === null || self::toInt($anchor['pid'] ?? 0) !== $pageUid) {
                self::refuse(sprintf(
                    'Refused: content element [%d] is not on page [%d], so it cannot anchor the new element.',
                    $afterUid,
                    $pageUid,
                ));
            }

            $afterHeader = self::toStr($anchor['header'] ?? '');
        }

        return [
            'page'        => $pageUid,
            'pageTitle'   => self::toStr($page['title'] ?? ''),
            'type'        => $type,
            'header'      => $header[0],
            'bodytext'    => $bodytext,
            'fields'      => $fields,
            'flex'        => $flex,
            'children'    => $children,
            'column'      => $column,
            'language'    => $language,
            'afterUid'    => $afterUid,
            'afterHeader' => $afterHeader,
            // The DataHandler's own convention: a positive pid is the page, a
            // negative one is "directly after the record with that uid".
            'destination' => $afterUid > 0 ? -$afterUid : $pageUid,
        ];
    }

    /**
     * The refusal the page's TSconfig gives this call, or null.
     *
     * `TCEFORM.tt_content` narrows the form per page, and only FormEngine
     * applies it — the DataHandler stores a type or an item the form would
     * not have offered. So the tool asks what FormEngine asks: the page
     * TSconfig as {@see \TYPO3\CMS\Backend\Form\FormDataProvider\PageTsConfig}
     * reads it, with `<column>.types.<CType>.` merged over `<column>.` as
     * {@see \TYPO3\CMS\Backend\Form\FormDataProvider\PageTsConfigMerged}
     * merges it (typo3/cms-backend 14.3.7):
     *
     * - `CType.keepItems` / `CType.removeItems` take the chosen type out of
     *   the selector;
     * - `<column>.disabled` hides a column, so it is not set through `fields`,
     *   the body is not set where `bodytext` is hidden, and the call is
     *   refused where `header` is hidden — the tool always writes it;
     * - `<column>.keepItems` / `<column>.removeItems` take an item out of a
     *   `select`, as `AbstractItemProvider` does — a `fields` value, and the
     *   `column` and `language` arguments against `colPos` and
     *   `sys_language_uid`; FormEngine does not apply them to `radio` or
     *   `check`, and neither does this.
     *
     * The type list in the spec is page-independent — the TCA-level set —
     * and this narrows it at call time. A refused type is answered with the
     * types of that set the page does offer, so the model can retry at once.
     *
     * @param array<non-empty-string, string|int> $fields
     */
    private function pageTsConfigRefusal(int $pageUid, string $type, array $fields, bool $withBody, int $position, int $language, BackendUserAuthentication $user): ?string
    {
        $tsConfig = $this->pageTsConfig->forPage($pageUid, $user);
        $tceForm  = is_array($tsConfig['TCEFORM.'] ?? null) ? $tsConfig['TCEFORM.'] : [];
        $rules    = is_array($tceForm[self::TABLE . '.'] ?? null) ? $tceForm[self::TABLE . '.'] : [];
        if ($rules === []) {
            return null;
        }

        $rule = $this->tceFormRuleRemoving($rules, 'CType', $type, $type);
        if ($rule !== null) {
            // The types the page does offer, so the model can retry at once
            // (NEXT-228): the spec's list stays page-independent (ADR-196).
            $offered = array_values(array_filter(
                $this->availableTypes(),
                fn (string $candidate): bool => $this->tceFormRuleRemoving($rules, 'CType', $candidate, $candidate) === null,
            ));
            sort($offered);

            return sprintf(
                'Refused: content type "%s" is not offered on page [%d] by its page TSconfig (%s). %s Nothing was written.',
                $type,
                $pageUid,
                $rule,
                $offered === []
                    ? 'No content type this tool creates is offered there.'
                    : 'Content types offered there: ' . implode(', ', $offered) . '.',
            );
        }

        // The header is written on every call, so it is asked on every call.
        $shown = ['header', ...array_keys($fields)];
        if ($withBody) {
            $shown[] = 'bodytext';
        }

        $columns = $this->columnsOfType($type);
        foreach ($shown as $column) {
            $rule = $this->tceFormDisabling($rules, $column, $type);
            if ($rule !== null) {
                return sprintf(
                    'Refused: "%s" is not shown on page [%d] by its page TSconfig (%s).%s Nothing was written.',
                    $column,
                    $pageUid,
                    $rule,
                    $column === 'header' ? $this->headerRequiredNote($type) : '',
                );
            }

            $rule = $this->tceFormReadOnly($rules, $column, $type, self::toStr($columns[$column]['type'] ?? ''));
            if ($rule !== null) {
                return sprintf(
                    'Refused: "%s" is read-only on page [%d] by its page TSconfig (%s).%s Nothing was written.',
                    $column,
                    $pageUid,
                    $rule,
                    $column === 'header' ? $this->headerRequiredNote($type) : '',
                );
            }
        }

        // The two positions the tool writes from its own arguments are static
        // selects to FormEngine — `colPos` filtered in TcaSelectItems, the
        // language in TcaLanguage — and both apply the item rules to them.
        foreach (['colPos' => ['column', $position], 'sys_language_uid' => ['language', $language]] as $name => [$label, $value]) {
            $rule = $this->tceFormRuleRemoving($rules, $name, $type, (string) $value);
            if ($rule !== null) {
                return sprintf(
                    'Refused: %s %d is not offered on page [%d] by its page TSconfig (%s). Nothing was written.',
                    $label,
                    $value,
                    $pageUid,
                    $rule,
                );
            }
        }

        foreach ($fields as $column => $value) {
            if (self::toStr($columns[$column]['type'] ?? '') !== 'select') {
                continue;
            }

            $rule = $this->tceFormRuleRemoving($rules, $column, $type, (string) $value);
            if ($rule !== null) {
                return sprintf(
                    'Refused: the value "%s" for "%s" is not offered on page [%d] by its page TSconfig (%s). Nothing '
                    . 'was written.',
                    (string) $value,
                    $column,
                    $pageUid,
                    $rule,
                );
            }
        }

        return null;
    }

    /**
     * What a refusal of the header adds: the header is a required argument, so
     * there is no call that avoids it.
     */
    private function headerRequiredNote(string $type): string
    {
        return sprintf(
            ' "header" is a required argument, so this tool cannot create a "%s" element here.',
            $type,
        );
    }

    /**
     * Whether the page holds at least one connected translation — a content
     * element with a translation parent — in the language (ADR-193).
     *
     * The half of core's mixed-mode condition this tool cannot produce itself:
     * {@see \TYPO3\CMS\Backend\View\BackendLayout\ContentFetcher::getTranslationData()}
     * reports a language as inconsistent when its rows on the page hold both a
     * translation parent and none, and this tool only ever adds the second
     * kind. Counted as core counts them: deleted rows are out, hidden rows are
     * in, and the two column names are the ones core's own loop reads.
     *
     * In live no workspace restriction, unlike core: a connected translation
     * that exists only as a workspace's draft mixes the page the moment it is
     * published. In a draft workspace the rows of live and of that workspace
     * (ADR-264): another workspace's drafts are not read, and a draft there is
     * published with the element this call creates.
     */
    private function holdsConnectedTranslations(int $pageUid, int $language, int $workspace): bool
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        $queryBuilder->getRestrictions()->removeAll()->add(GeneralUtility::makeInstance(DeletedRestriction::class));
        $inWorkspace = $workspace > 0
            ? [$queryBuilder->expr()->in('t3ver_wsid', $queryBuilder->createNamedParameter([0, $workspace], Connection::PARAM_INT_ARRAY))]
            : [];

        $count = $queryBuilder
            ->count('uid')
            ->from(self::TABLE)
            ->where(
                $queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter($pageUid, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq(
                    'sys_language_uid',
                    $queryBuilder->createNamedParameter($language, Connection::PARAM_INT),
                ),
                $queryBuilder->expr()->gt('l18n_parent', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
                ...$inWorkspace,
            )
            ->executeQuery()
            ->fetchOne();

        return self::toInt($count) > 0;
    }

    /**
     * The element, if any, the page already holds with the same type and
     * header in the same language, hidden ones included: the preview warns
     * about it.
     *
     * The guard {@see CreatePageDraftTool} puts in front of a second page with
     * one title, for the record that follows it: in the demo a follow-up
     * message made the model draft content again that an earlier, already
     * approved call had created (NEXT-167). The preview states it; it does not
     * refuse, because two elements with one header can be what the user wants.
     *
     * The language is the one the call creates in — an element with the same
     * header in another language is a different element, not a copy of this
     * one. The column is not compared: the same element in another column of
     * the same page is still a second copy.
     *
     * No per-row permission check, unlike the page guard: content elements
     * carry no permissions of their own, and {@see self::plan()} has already
     * required the content-edit permission on this page and access to the
     * language, which is everything that governs seeing an element there.
     *
     * "Same" is the database's comparison, as for the page guard. In a draft
     * workspace the elements new there count as well (ADR-264): a draft made
     * there by an earlier call is the copy this warning is for.
     *
     * @return array{uid:int, hidden:bool}|null
     */
    private function twinOf(int $page, string $type, string $header, int $language, int $workspace): ?array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        $queryBuilder->getRestrictions()->removeAll()->add(GeneralUtility::makeInstance(DeletedRestriction::class));

        $candidates = $queryBuilder
            ->select('*')
            ->from(self::TABLE)
            ->where(
                $queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter($page, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('header', $queryBuilder->createNamedParameter($header)),
                $queryBuilder->expr()->eq('CType', $queryBuilder->createNamedParameter($type)),
                $queryBuilder->expr()->eq('sys_language_uid', $queryBuilder->createNamedParameter($language, Connection::PARAM_INT)),
                ...$this->workspaceVersionConstraints($queryBuilder, self::TABLE, max(0, $workspace)),
            )
            ->orderBy('uid', 'ASC')
            ->setMaxResults(self::TWIN_SCAN_LIMIT)
            ->executeQuery()
            ->fetchAllAssociative();

        foreach ($candidates as $candidate) {
            // As the workspace shows it: deleted there is gone, changed there
            // is compared by what the workspace holds (ADR-264).
            $seen = $this->rowInWorkspace(self::TABLE, $candidate, max(0, $workspace));
            if ($seen === null || self::toStr($seen['header'] ?? '') !== self::toStr($candidate['header'] ?? '')
                || self::toInt($seen['pid'] ?? 0) !== $page
                || self::toStr($seen['CType'] ?? '') !== $type
                || self::toInt($seen['sys_language_uid'] ?? 0) !== $language
            ) {
                continue;
            }

            return ['uid' => self::toInt($seen['uid'] ?? 0), 'hidden' => self::toInt($seen[$this->hiddenField()] ?? 0) === 1];
        }

        return null;
    }

    /**
     * Whether the page's TSconfig opts in to mixed translation modes.
     *
     * Read the way {@see \TYPO3\CMS\Backend\View\Drawing\DrawingConfiguration::create()}
     * reads it for the page module — rootline-merged, cast to bool — so the
     * tool honours the same opt-out as core. The connected-row check above is
     * deliberately wider than core's: it counts every workspace and dispatches
     * no content-query listener (ADR-193).
     */
    private function allowsInconsistentLanguageHandling(int $pageUid, BackendUserAuthentication $user): bool
    {
        $tsConfig  = $this->pageTsConfig->forPage($pageUid, $user);
        $mod       = is_array($tsConfig['mod.'] ?? null) ? $tsConfig['mod.'] : [];
        $webLayout = is_array($mod['web_layout.'] ?? null) ? $mod['web_layout.'] : [];

        return (bool) ($webLayout['allowInconsistentLanguageHandling'] ?? false);
    }

    /**
     * Delete an element this tool created but could not vouch for, reporting
     * whether it is gone.
     *
     * Through the DataHandler under the same acting user, so the row goes to
     * `deleted = 1` and the removal is in `sys_log` next to the creation rather
     * than appearing out of nowhere. In a draft workspace core discards the
     * row new there outright (ADR-264).
     */
    private function discard(int $uid, BackendUserAuthentication $user): bool
    {
        $dataHandler = GeneralUtility::makeInstance(ToolDataHandler::class);
        $dataHandler->start([], [self::TABLE => [$uid => ['delete' => 1]]], $user);
        $dataHandler->process_cmdmap();

        return $this->fetchElement($uid, $user->workspace) === null;
    }

    /**
     * A validated text argument WRAPPED in a one-element list, or a refusal
     * message.
     *
     * Wrapped for the same reason {@see SetFileAlternativeTextTool::collectValue()}
     * wraps: both a valid value and a refusal are strings, and a headline that
     * happened to read like a refusal must not be treated as one.
     *
     * @param array<string, mixed> $arguments
     *
     * @return list{string}|string
     */
    private function text(array $arguments, string $field, int $max): array|string
    {
        $raw = $arguments[$field] ?? null;
        if ($raw === null) {
            return sprintf('Refused: "%s" is required.', $field);
        }

        if (!is_string($raw) && !is_numeric($raw)) {
            return sprintf('Refused: the value for "%s" must be a string.', $field);
        }

        $text = trim(self::toStr($raw));
        if (mb_strlen($text) > $max) {
            return sprintf('Refused: the value for "%s" exceeds %d characters.', $field, $max);
        }

        return [$text];
    }

    /**
     * The columns the tool wrote itself whose stored value is not the one
     * asked for: the page, the type, the hidden state, the column and the
     * language. The DataHandler drops any of them in silence where the acting
     * user lacks a grant or the column is hidden from non-admins, and the
     * element then carries the default instead.
     *
     * @param array<string, mixed>                                   $stored
     * @param array{page:int, type:string, column:int, language:int} $plan
     *
     * @return list<string>
     */
    private function ownColumnsThatDidNotTake(array $stored, array $plan): array
    {
        $asked = [
            'pid'                => $plan['page'],
            'CType'              => $plan['type'],
            $this->hiddenField() => 1,
            'colPos'             => $plan['column'],
            'sys_language_uid'   => $plan['language'],
        ];

        $notTaken = [];
        foreach ($asked as $column => $value) {
            if (self::toStr($stored[$column] ?? '') !== (string) $value) {
                $notTaken[] = $column;
            }
        }

        return $notTaken;
    }

    /**
     * One line per offered type with child records, for the description: the
     * child-record column and the columns of its records, `*` for required
     * (ADR-324).
     *
     * @param list<string> $types
     *
     * @return list<string>
     */
    private function childrenLines(array $types): array
    {
        $lines = [];
        foreach ($types as $type) {
            foreach ($this->childCollectionsOfType($type) as $column => $collection) {
                $fields = [];
                foreach ($collection['fields'] as $name => $config) {
                    $fields[] = $name . ($this->isProcessedSelect($config) ? '~' : '') . ($this->isRequiredColumn($config) ? '*' : '');
                }

                $lines[] = sprintf('%s: children.%s[] = {%s}', $type, $column, implode(', ', $fields));
            }
        }

        return $lines;
    }

    /**
     * One line per FlexForm column of an offered type with fields a model may
     * set, with the values of those that take one of a list (ADR-326).
     *
     * @param list<string> $types
     *
     * @return list<string>
     */
    private function flexLines(array $types): array
    {
        $lines = [];
        foreach ($types as $type) {
            foreach ($this->flexFieldsOfType($type) as $column => $fields) {
                $names = [];
                foreach ($fields as $name => $field) {
                    $items   = $this->staticItemValues($field['config']);
                    $names[] = $name . ($items === [] || ($field['config']['type'] ?? '') === 'check' ? '' : ': ' . implode('|', $items));
                }

                $lines[] = sprintf('%s: fields.%s = {%s}', $type, $column, implode(', ', $names));
            }
        }

        return $lines;
    }

    /**
     * The child records of the plan that did not come into being as asked:
     * a placeholder without a row, a row not attached to the new element, or
     * a column whose stored value is not the one asked for — named as
     * `<table>:<column>` or `<table> record <n>` (ADR-324).
     *
     * @param array<string, int>                                                                                                                                                                                                                                              $childUids    placeholder to uid
     * @param array<non-empty-string, list<non-empty-string>>                                                                                                                                                                                                                 $placeholders inline column to its placeholders, in order
     * @param array<non-empty-string, array{table: non-empty-string, foreignField: non-empty-string, typeField: string, typeValue: string, languageField: string, fields: array<non-empty-string, array<array-key, mixed>>, rows: list<array<non-empty-string, string|int>>}> $children
     *
     * @return list<string>
     */
    private function childrenThatDidNotTake(int $parentUid, array $childUids, array $placeholders, array $children, int $language, int $workspace): array
    {
        $notTaken = [];
        foreach ($children as $column => $collection) {
            foreach ($placeholders[$column] ?? [] as $index => $placeholder) {
                $uid    = $childUids[$placeholder] ?? 0;
                $stored = $uid > 0 ? $this->rowSeenIn($collection['table'], $uid, $workspace) : null;
                if ($stored === null || self::toInt($stored[$collection['foreignField']] ?? 0) !== $parentUid) {
                    $notTaken[] = sprintf('%s record %d', $collection['table'], $index + 1);

                    continue;
                }

                $type = $collection['typeValue'] !== '' ? $collection['typeValue'] : $this->recordTypeOf($collection['table'], $stored);
                foreach ($this->fieldsThatDidNotTake($stored, $collection['rows'][$index] ?? [], $type, $collection['table']) as $name) {
                    $notTaken[] = $collection['table'] . ':' . $name;
                }

                // A child carries the element's language; the DataHandler
                // does not copy it from the parent, the backend form does.
                if ($collection['languageField'] !== '' && self::toInt($stored[$collection['languageField']] ?? 0) !== $language) {
                    $notTaken[] = $collection['table'] . ':' . $collection['languageField'];
                }
            }
        }

        return $notTaken;
    }

    /**
     * What the answer adds for the children it wrote: ", with 3 records in
     * <column>" per inline column, or nothing.
     *
     * @param array<non-empty-string, array{rows: list<array<non-empty-string, string|int>>}> $children
     */
    private function childrenSummary(array $children): string
    {
        $parts = [];
        foreach ($children as $column => $collection) {
            $parts[] = sprintf('%d record(s) in %s', count($collection['rows']), $column);
        }

        return $parts === [] ? '' : ', with ' . implode(', ', $parts);
    }

    /**
     * The child tables a call would write, read from its arguments: the
     * tables of the child-record columns it names for its type.
     *
     * @param array<string, mixed> $arguments
     *
     * @return list<non-empty-string>
     */
    private function childTablesOf(array $arguments): array
    {
        $children = $arguments['children'] ?? null;
        if (!is_array($children) || $children === []) {
            return [];
        }

        $collections = $this->childCollectionsOfType(trim(self::toStr($arguments['type'] ?? '')));
        $tables      = [];
        foreach (array_keys($children) as $column) {
            $table = $collections[(string) $column]['table'] ?? null;
            if ($table !== null && !in_array($table, $tables, true)) {
                $tables[] = $table;
            }
        }

        return $tables;
    }

    /**
     * Where an installation keeps no draft of `tt_content` or of a child
     * table the call writes, and where the plan of the call refuses it, the
     * call is refused before the approval card (ADR-264, ADR-324, ADR-328).
     *
     * @param array<string, mixed> $arguments
     */
    public function refusalBeforeApproval(array $arguments, ToolExecutionContext $context): ?ToolResult
    {
        $refusal = $this->unversionedTableRefusal($arguments, $context);
        if ($refusal instanceof ToolResult) {
            return $refusal;
        }

        $plan = $this->planBeforeApproval($arguments, $context);

        return is_string($plan) ? ToolResult::error($plan) : null;
    }

    /**
     * The plan of the call or its refusal, or null where the answer is not
     * known: without an acting user, in a process without the environment a
     * write needs — one without a TCA has no content types — and for a run that does not record its
     * workspace, whose card carries that refusal (ADR-260). Such a call waits
     * for approval.
     *
     * @param array<string, mixed> $arguments
     *
     * @return array{page:int, pageTitle:string, type:string, header:string, bodytext:string|null, fields:array<non-empty-string, string|int>, flex:array<non-empty-string, array<string, array{sheet: string, label: string, config: array<array-key, mixed>, value: string|int}>>, children:array<non-empty-string, array{table: non-empty-string, foreignField: non-empty-string, typeField: string, typeValue: string, languageField: string, fields: array<non-empty-string, array<array-key, mixed>>, rows: list<array<non-empty-string, string|int>>}>, column:int, language:int, afterUid:int, afterHeader:string, destination:int}|string|null
     */
    private function planBeforeApproval(array $arguments, ToolExecutionContext $context): array|string|null
    {
        $user = $context->actingBackendUser();
        if (!$user instanceof BackendUserAuthentication
            || $this->refuseWithoutBackendEnvironment(self::TABLE) instanceof ToolResult
            || $this->refuseUnpinnedWorkspace($context, $user) instanceof ToolResult
        ) {
            return null;
        }

        return $this->plan($arguments, $user);
    }

    /**
     * The first of `tt_content` and the call's child tables that keeps no
     * draft in the user's workspace, so the approval card names that table;
     * `tt_content` where none does.
     *
     * @param array<string, mixed> $arguments
     *
     * @return non-empty-string
     */
    private function tableRefusedBeforeApproval(array $arguments, ToolExecutionContext $context): string
    {
        foreach ([self::TABLE, ...$this->childTablesOf($arguments)] as $table) {
            if ($this->refuseUnversionedTableInDraftWorkspace($context, $table) instanceof ToolResult) {
                return $table;
            }
        }

        return self::TABLE;
    }

    /**
     * Delete the child records this call created that are still there after
     * the element's take-back, and whether none is left (ADR-324, spec CC9).
     *
     * @param array<string, int>                                                          $childUids placeholder to uid
     * @param array<non-empty-string, array<non-empty-string, array<string, string|int>>> $rows      child rows per table, keyed by placeholder
     */
    private function discardChildren(array $childUids, array $rows, BackendUserAuthentication $user): bool
    {
        $commands = [];
        foreach ($rows as $table => $byPlaceholder) {
            foreach (array_keys($byPlaceholder) as $placeholder) {
                $uid = $childUids[$placeholder] ?? 0;
                if ($uid > 0 && $this->rowSeenIn($table, $uid, $user->workspace) !== null) {
                    $commands[$table][$uid] = ['delete' => 1];
                }
            }
        }

        if ($commands === []) {
            return true;
        }

        $dataHandler = GeneralUtility::makeInstance(ToolDataHandler::class);
        $dataHandler->start([], $commands, $user);
        $dataHandler->process_cmdmap();

        foreach ($commands as $table => $uids) {
            foreach (array_keys($uids) as $uid) {
                if ($this->rowSeenIn($table, $uid, $user->workspace) !== null) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * A content element row as a user in `$workspace` sees it, or null when
     * no undeleted element carries that uid there (ADR-264).
     *
     * @return array<string, mixed>|null
     */
    private function fetchElement(int $uid, int $workspace): ?array
    {
        return $this->rowSeenIn(self::TABLE, $uid, $workspace);
    }

    /**
     * What the rollback note says about a draft whose delete did not take.
     *
     * @param list<string> $notTaken
     */
    private function notDeletedNote(array $notTaken): string
    {
        return in_array($this->hiddenField(), $notTaken, true)
            ? 'COULD NOT BE DELETED and may be visible — remove it by hand'
            : 'COULD NOT BE DELETED — remove it by hand';
    }
}
