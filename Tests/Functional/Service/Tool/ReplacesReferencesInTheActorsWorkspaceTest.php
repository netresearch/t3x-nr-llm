<?php

/*
 * Copyright (c) 2025-2026 Netresearch DTT GmbH
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Netresearch\NrLlm\Tests\Functional\Service\Tool;

use Closure;
use Netresearch\NrLlm\Domain\ValueObject\AiActorContext;
use Netresearch\NrLlm\Domain\ValueObject\ToolResult;
use Netresearch\NrLlm\Service\Tool\Builtin\ReplaceFileReferenceTool;
use Netresearch\NrLlm\Service\Tool\Builtin\SetPageSocialImageTool;
use Netresearch\NrLlm\Service\Tool\RefusesBeforeApprovalInterface;
use Netresearch\NrLlm\Service\Tool\ToolExecutionContext;
use Netresearch\NrLlm\Service\Tool\ToolInterface;
use Netresearch\NrLlm\Service\Tool\ToolPreviewInterface;
use Netresearch\NrLlm\Service\Tool\ToolRegistry;
use Netresearch\NrLlm\Service\Tool\ToolStateRepository;
use Netresearch\NrLlm\Tests\Fixtures\DataHandler\ChangesAKeptReferenceDraftHook;
use Netresearch\NrLlm\Tests\Fixtures\DataHandler\DropsTheElementFileFieldHook;
use Netresearch\NrLlm\Tests\Fixtures\DataHandler\DropsThePageImageFieldsHook;
use Netresearch\NrLlm\Tests\Fixtures\DataHandler\DropsTheReferenceDeleteCommandHook;
use Netresearch\NrLlm\Tests\Fixtures\DataHandler\InterferesWithAnUpdateHook;
use Netresearch\NrLlm\Tests\Fixtures\DataHandler\ThrowsAfterANewFileReferenceHook;
use Netresearch\NrLlm\Tests\Fixtures\DataHandler\ThrowsAfterAVersionIsMadeHook;
use Netresearch\NrLlm\Tests\Functional\AbstractFunctionalTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Throwable;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Configuration\SiteConfiguration;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Type\Bitmask\Permission;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * A chat run started in a draft workspace replaces and removes file
 * references as drafts in that workspace: `set_page_social_image` and
 * `replace_file_reference` give the parent its version, add the new
 * reference new in the workspace and mark the replaced one for deletion
 * there; live stays as it is (ADR-274).
 */
#[CoversClass(SetPageSocialImageTool::class)]
#[CoversClass(ReplaceFileReferenceTool::class)]
final class ReplacesReferencesInTheActorsWorkspaceTest extends AbstractFunctionalTestCase
{
    /** @var non-empty-string[] */
    protected array $coreExtensionsToLoad = ['extbase', 'fluid', 'frontend', 'seo', 'workspaces'];

    /**
     * The writer fixture for `tt_content.tx_writerfixture_parent`, the inline
     * pointer a record that holds content elements uses (ADR-230).
     *
     * @var non-empty-string[]
     */
    protected array $testExtensionsToLoad = [
        'netresearch/nr-vault',
        'netresearch/nr-llm',
        'typo3conf/ext/nr_llm/Tests/Functional/Fixtures/Extensions/nrllm_writer_fixture',
    ];

    private const STORAGE_CONFIGURATION = '<?xml version="1.0" encoding="utf-8" standalone="yes" ?>
<T3FlexForms><data><sheet index="sDEF"><language index="lDEF">
<field index="basePath"><value index="vDEF">fileadmin/</value></field>
<field index="pathType"><value index="vDEF">relative</value></field>
<field index="caseSensitive"><value index="vDEF">1</value></field>
</language></sheet></data></T3FlexForms>';

    private const DRAFT = 1;

    private const NOT_PERMITTED = 'File reference, content element or file not found, or not permitted.';

    private const OTHER_DRAFT = 2;

    private const PAGE = 1;

    /** A page the editors may edit the properties of, not the content. */
    private const PAGE_PROPERTIES_ONLY = 3;

    private const ELEMENT = 10;

    private const FILE = 1;

    private const OTHER_FILE = 2;

    /** The live og_image of page 1. */
    private const PAGE_IMAGE = 60;

    /** The live og_image of page 3. */
    private const EDITOR_PAGE_IMAGE = 61;

    /** The translation of page 1. */
    private const TRANSLATED_PAGE = 4;

    /** The translation of element 10. */
    private const TRANSLATED_ELEMENT = 20;

    private ConnectionPool $connectionPool;

    protected function setUp(): void
    {
        parent::setUp();
        $pool = $this->get(ConnectionPool::class);
        self::assertInstanceOf(ConnectionPool::class, $pool);
        $this->connectionPool = $pool;

        $this->importFixture('BeUsers.csv');
        $workspaces = $this->connectionPool->getConnectionForTable('sys_workspace');
        $workspaces->insert('sys_workspace', ['uid' => self::DRAFT, 'pid' => 0, 'title' => 'Entwurf', 'members' => 'be_users_2']);
        $workspaces->insert('sys_workspace', ['uid' => self::OTHER_DRAFT, 'pid' => 0, 'title' => 'Other']);

        GeneralUtility::mkdir_deep($this->instancePath . '/fileadmin');
        file_put_contents($this->instancePath . '/fileadmin/one.jpg', 'first');
        file_put_contents($this->instancePath . '/fileadmin/two.jpg', 'second');
        $this->connectionPool->getConnectionForTable('sys_file_storage')->insert('sys_file_storage', [
            'uid'       => 1, 'pid' => 0, 'name' => 'Main storage', 'driver' => 'Local', 'configuration' => self::STORAGE_CONFIGURATION,
            'is_online' => 1, 'is_browsable' => 1, 'is_public' => 1, 'is_writable' => 1,
        ]);
        foreach ([[self::FILE, 'one.jpg'], [self::OTHER_FILE, 'two.jpg']] as [$uid, $name]) {
            $this->connectionPool->getConnectionForTable('sys_file')->insert('sys_file', [
                'uid'       => $uid, 'storage' => 1, 'identifier' => '/' . $name, 'name' => $name, 'extension' => 'jpg',
                'mime_type' => 'image/jpeg', 'size' => 5, 'sha1' => str_repeat((string) $uid, 40),
            ]);
        }

        $pages = $this->connectionPool->getConnectionForTable('pages');
        $pages->insert('pages', [
            'uid'           => self::PAGE, 'pid' => 0, 'title' => 'Root', 'slug' => '/', 'doktype' => 1, 'og_image' => 1,
            'perms_userid'  => 1, 'perms_user' => Permission::ALL,
            'perms_groupid' => 0, 'perms_group' => 0, 'perms_everybody' => Permission::PAGE_SHOW,
        ]);
        // The editors hold PAGE_EDIT here and not CONTENT_EDIT: what the live
        // tool needs for a page's reference, as long as the page row travels
        // in the same DataHandler run.
        $pages->insert('pages', [
            'uid'           => self::PAGE_PROPERTIES_ONLY, 'pid' => self::PAGE, 'title' => 'Properties page', 'slug' => '/properties',
            'doktype'       => 1, 'og_image' => 1,
            'perms_userid'  => 1, 'perms_user' => Permission::ALL,
            'perms_groupid' => 9, 'perms_group' => Permission::PAGE_SHOW | Permission::PAGE_EDIT, 'perms_everybody' => 0,
        ]);

        $this->connectionPool->getConnectionForTable('sys_filemounts')->insert('sys_filemounts', [
            'uid' => 1, 'pid' => 0, 'title' => 'Root mount', 'identifier' => '1:/', 'read_only' => 0,
        ]);
        $this->connectionPool->getConnectionForTable('be_groups')->insert('be_groups', [
            'uid'                => 9, 'pid' => 0, 'title' => 'Editors', 'file_mountpoints' => '1',
            'file_permissions'   => 'readFolder,readFile', 'tables_modify' => 'pages,tt_content,sys_file_reference',
            'non_exclude_fields' => 'pages:og_image,pages:twitter_image',
            'db_mountpoints'     => '1', 'workspace_perms' => 1,
        ]);
        $this->connectionPool->getConnectionForTable('be_users')->update('be_users', ['usergroup' => '9', 'options' => 3], ['uid' => 2]);

        $this->connectionPool->getConnectionForTable('tt_content')->insert('tt_content', [
            'uid' => self::ELEMENT, 'pid' => self::PAGE, 'CType' => 'textmedia', 'header' => 'Live element', 'assets' => 2, 'sorting' => 1,
        ]);

        $references = $this->connectionPool->getConnectionForTable('sys_file_reference');
        foreach ([
            [40, 'tt_content', self::ELEMENT, 'assets', 1],
            [41, 'tt_content', self::ELEMENT, 'assets', 2],
            [self::PAGE_IMAGE, 'pages', self::PAGE, 'og_image', 1],
            [self::EDITOR_PAGE_IMAGE, 'pages', self::PAGE_PROPERTIES_ONLY, 'og_image', 1],
        ] as [$uid, $table, $parent, $field, $sorting]) {
            $references->insert('sys_file_reference', [
                'uid'         => $uid, 'pid' => $table === 'pages' ? $parent : self::PAGE, 'uid_local' => self::FILE, 'tablenames' => $table,
                'uid_foreign' => $parent, 'fieldname' => $field, 'sorting_foreign' => $sorting,
            ]);
        }

        // A reference another workspace added to the element.
        $references->insert('sys_file_reference', [
            'uid'         => 48, 'pid' => self::PAGE, 'uid_local' => self::FILE, 'tablenames' => 'tt_content',
            'uid_foreign' => self::ELEMENT, 'fieldname' => 'assets', 'sorting_foreign' => 9,
            't3ver_wsid'  => self::OTHER_DRAFT, 't3ver_state' => 1,
        ]);

        $GLOBALS['LANG'] = $this->getService(LanguageServiceFactory::class)->create('default');
        // The core StoragePermissionsAspect attaches mounts only inside a
        // backend request.
        $GLOBALS['TYPO3_REQUEST'] = (new ServerRequest('https://typo3-testing.local/typo3/'))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['LANG'], $GLOBALS['BE_USER'], $GLOBALS['TYPO3_REQUEST']);
        parent::tearDown();
    }

    // ------------------------------------------------------------------ set_page_social_image

    /**
     * The page gets its version, the new reference is new in the workspace,
     * and the live reference it replaces gets a delete placeholder there —
     * addressed by its LIVE uid: named by the uid of its version, core would
     * discard that version instead and the live image would show again in the
     * workspace. A second replace discards the draft reference the first one
     * made, which never was live.
     */
    #[Test]
    public function aSocialImageReplacedInADraftWorkspaceIsADraftAndLiveKeepsItsImage(): void
    {
        $tool    = $this->tool('set_page_social_image');
        $context = $this->contextIn(self::DRAFT);
        $call    = ['page' => self::PAGE, 'field' => 'og_image', 'file' => self::OTHER_FILE, 'replace' => true];
        $live    = $this->liveRows();

        self::assertInstanceOf(RefusesBeforeApprovalInterface::class, $tool);
        self::assertNull($tool->refusalBeforeApproval($call, $context));
        $card = $this->card($tool, $call, $context);
        self::assertStringContainsString('Workspace: “Entwurf”', $card);
        self::assertStringContainsString('one.jpg', $card, 'the card names the image the workspace shows now');

        $result = $tool->execute($call, $context);

        self::assertFalse($result->isError, $result->content);
        self::assertStringContainsString('Stored as a draft in the workspace "Entwurf"', $result->content);
        $first = $this->writtenUid($result);
        $row   = $this->row('sys_file_reference', $first);
        self::assertSame([self::DRAFT, 1, self::PAGE, self::OTHER_FILE], [(int) $row['t3ver_wsid'], (int) $row['t3ver_state'], (int) $row['uid_foreign'], (int) $row['uid_local']]);
        $pageVersion = $this->versionOf('pages', self::PAGE);
        self::assertNotNull($pageVersion);
        self::assertSame(1, (int) $pageVersion['og_image']);
        $placeholder = $this->versionOf('sys_file_reference', self::PAGE_IMAGE);
        self::assertNotNull($placeholder, 'the live image is marked for deletion in the workspace');
        self::assertSame(2, (int) $placeholder['t3ver_state']);
        self::assertSame([self::OTHER_FILE], $this->filesShownIn('pages', self::PAGE, 'og_image'));
        self::assertSame($live, $this->liveRows(), 'a live row changed');

        // Again, back to the first file: the draft reference is discarded.
        $again = $tool->execute(['file' => self::FILE] + $call, $context);
        self::assertFalse($again->isError, $again->content);
        self::assertFalse($this->rowExists('sys_file_reference', $first), 'the draft reference of the first call is discarded');
        self::assertSame([self::FILE], $this->filesShownIn('pages', self::PAGE, 'og_image'));
        self::assertSame(1, $this->versionCount('pages', self::PAGE));
        self::assertSame(2, (int) ($this->versionOf('sys_file_reference', self::PAGE_IMAGE)['t3ver_state'] ?? 0), 'the live image stays marked');
        self::assertSame($live, $this->liveRows(), 'a live row changed');
    }

    #[Test]
    public function aSocialImageSetOnAnEmptyFieldInADraftWorkspaceLeavesTheOtherFieldAlone(): void
    {
        $tool    = $this->tool('set_page_social_image');
        $context = $this->contextIn(self::DRAFT);
        $live    = $this->liveRows();

        $result = $tool->execute(['page' => self::PAGE, 'field' => 'twitter_image', 'file' => self::OTHER_FILE], $context);

        self::assertFalse($result->isError, $result->content);
        self::assertSame([self::OTHER_FILE], $this->filesShownIn('pages', self::PAGE, 'twitter_image'));
        self::assertSame([self::FILE], $this->filesShownIn('pages', self::PAGE, 'og_image'));
        self::assertSame(1, (int) ($this->versionOf('pages', self::PAGE)['twitter_image'] ?? 0));
        self::assertSame($live, $this->liveRows());

        // Without "replace" the draft image is the one that is there now.
        $refused = $tool->execute(['page' => self::PAGE, 'field' => 'twitter_image', 'file' => self::FILE], $context);
        self::assertTrue($refused->isError);
        self::assertStringContainsString('already has twitter_image', $refused->content);
    }

    /**
     * An editor of page properties who may not edit the page's content
     * replaces its image in the workspace: in live the page row in the same
     * run is what lets core accept the reference under PAGE_EDIT.
     */
    #[Test]
    public function anEditorWithPageEditAloneReplacesTheSocialImageInADraftWorkspace(): void
    {
        $tool    = $this->tool('set_page_social_image');
        $editor  = $this->editorInTheDraft();
        $context = ToolExecutionContext::fromBackendUser($editor);
        $call    = ['page' => self::PAGE_PROPERTIES_ONLY, 'field' => 'og_image', 'file' => self::OTHER_FILE, 'replace' => true];
        $live    = $this->liveRows();

        self::assertStringContainsString('Workspace: “Entwurf”', $this->card($tool, $call, $context));
        $result = $tool->execute($call, $context);

        self::assertFalse($result->isError, $result->content);
        self::assertSame([self::OTHER_FILE], $this->filesShownIn('pages', self::PAGE_PROPERTIES_ONLY, 'og_image'));
        self::assertSame(2, (int) ($this->versionOf('sys_file_reference', self::EDITOR_PAGE_IMAGE)['t3ver_state'] ?? 0));
        self::assertSame($live, $this->liveRows());
    }

    // ------------------------------------------------------------------ replace_file_reference

    /**
     * The element gets its version, the new reference takes the old one's
     * place in the workspace and the old one is marked for deletion there.
     * A reference another workspace added is not touched.
     */
    #[Test]
    public function aReferenceReplacedInADraftWorkspaceIsADraftAtTheSamePosition(): void
    {
        $tool    = $this->tool('replace_file_reference');
        $context = $this->contextIn(self::DRAFT);
        $call    = ['reference' => 40, 'action' => 'replace', 'file' => self::OTHER_FILE, 'alternative' => 'Second'];
        $live    = $this->liveRows();
        $foreign = $this->row('sys_file_reference', 48);

        self::assertInstanceOf(RefusesBeforeApprovalInterface::class, $tool);
        self::assertNull($tool->refusalBeforeApproval($call, $context));
        $card = $this->card($tool, $call, $context);
        self::assertStringContainsString('Workspace: “Entwurf”', $card);
        self::assertStringContainsString('Position: file 1 of 2', $card, "another workspace's reference is not counted");

        $result = $tool->execute($call, $context);

        self::assertFalse($result->isError, $result->content);
        self::assertStringContainsString('Stored as a draft in the workspace "Entwurf"', $result->content);
        $row = $this->row('sys_file_reference', $this->writtenUid($result));
        self::assertSame([self::DRAFT, 1, self::ELEMENT, self::OTHER_FILE, 'Second'], [(int) $row['t3ver_wsid'], (int) $row['t3ver_state'], (int) $row['uid_foreign'], (int) $row['uid_local'], $row['alternative']]);
        self::assertSame([self::OTHER_FILE, self::FILE], $this->filesShownIn('tt_content', self::ELEMENT, 'assets'));
        self::assertSame(2, (int) ($this->versionOf('tt_content', self::ELEMENT)['assets'] ?? 0));
        self::assertSame(2, (int) ($this->versionOf('sys_file_reference', 40)['t3ver_state'] ?? 0));
        self::assertSame($live, $this->liveRows(), 'a live row changed');
        self::assertSame($foreign, $this->row('sys_file_reference', 48), "another workspace's reference changed");
    }

    #[Test]
    public function aReferenceRemovedInADraftWorkspaceIsMarkedForDeletionThere(): void
    {
        $tool    = $this->tool('replace_file_reference');
        $context = $this->contextIn(self::DRAFT);
        $call    = ['reference' => 41, 'action' => 'remove'];
        $live    = $this->liveRows();

        self::assertStringContainsString('Workspace: “Entwurf”', $this->card($tool, $call, $context));
        $result = $tool->execute($call, $context);

        self::assertFalse($result->isError, $result->content);
        self::assertStringContainsString('Stored as a draft in the workspace "Entwurf"', $result->content);
        self::assertSame([self::FILE], $this->filesShownIn('tt_content', self::ELEMENT, 'assets'));
        self::assertSame(1, (int) ($this->versionOf('tt_content', self::ELEMENT)['assets'] ?? 0));
        self::assertSame(2, (int) ($this->versionOf('sys_file_reference', 41)['t3ver_state'] ?? 0));
        self::assertSame($live, $this->liveRows(), 'a live row changed');

        // The reference is gone from the workspace: a second call finds nothing.
        $again = $tool->execute($call, $context);
        self::assertTrue($again->isError);
        self::assertSame($live, $this->liveRows());
    }

    /**
     * The write runs in the run's workspace while the global backend user —
     * the approving editor in a backend request — works in live.
     */
    #[Test]
    public function theWriteRunsInTheRunsWorkspaceWhileTheGlobalUserWorksInLive(): void
    {
        $context = $this->contextIn(self::DRAFT);
        $global  = $this->adminIn(0);
        self::assertSame($global, $GLOBALS['BE_USER']);
        $live = $this->liveRows();

        $replaced = $this->tool('replace_file_reference')->execute(['reference' => 40, 'action' => 'replace', 'file' => self::OTHER_FILE], $context);
        $social   = $this->tool('set_page_social_image')->execute(['page' => self::PAGE, 'field' => 'og_image', 'file' => self::OTHER_FILE, 'replace' => true], $context);

        self::assertFalse($replaced->isError, $replaced->content);
        self::assertFalse($social->isError, $social->content);
        self::assertSame([self::OTHER_FILE, self::FILE], $this->filesShownIn('tt_content', self::ELEMENT, 'assets'));
        self::assertSame([self::OTHER_FILE], $this->filesShownIn('pages', self::PAGE, 'og_image'));
        self::assertSame($live, $this->liveRows());
        self::assertSame(0, $global->workspace, 'the global user is put back');
    }

    /**
     * A run that did not record the workspace it was started in writes in
     * live only: refused before the card, nothing written.
     */
    #[Test]
    public function aRunThatDidNotRecordItsWorkspaceIsRefusedBeforeTheCard(): void
    {
        $unpinned = ToolExecutionContext::forBackendUser(
            AiActorContext::backendUser(1, true),
            $this->adminIn(self::DRAFT),
        );
        $live = $this->liveRows();

        foreach ([
            'set_page_social_image'  => ['page' => self::PAGE, 'field' => 'og_image', 'file' => self::OTHER_FILE, 'replace' => true],
            'replace_file_reference' => ['reference' => 40, 'action' => 'remove'],
        ] as $name => $call) {
            $tool = $this->tool($name);
            self::assertInstanceOf(RefusesBeforeApprovalInterface::class, $tool);
            self::assertStringContainsString('does not record which workspace', $this->refusal($tool, $call, $unpinned), $name);
            self::assertStringContainsString('does not record which workspace', $this->card($tool, $call, $unpinned), $name);
            self::assertStringContainsString('does not record which workspace', $tool->execute($call, $unpinned)->content, $name);
        }

        self::assertSame(0, $this->workspaceRowCount('sys_file_reference', self::DRAFT));
        self::assertSame($live, $this->liveRows());
    }

    /**
     * The page and the element already have their draft, so the references
     * below them have versions before the call. The delete addresses each
     * replaced reference by its LIVE uid, and core turns its version into a
     * delete placeholder; named by the version's uid, core would discard the
     * version and the old file would show again in the workspace beside the
     * new one. Neither tool discards the draft it did not make.
     */
    #[Test]
    public function aReferenceThatAlreadyHasADraftIsMarkedForDeletionThroughItsLiveUid(): void
    {
        $context = $this->contextIn(self::DRAFT);
        $this->versionInTheDraft('pages', self::PAGE, $context);
        $this->versionInTheDraft('tt_content', self::ELEMENT, $context);
        self::assertNotNull($this->versionOf('sys_file_reference', self::PAGE_IMAGE), 'positive control: the reference has a version');
        self::assertNotNull($this->versionOf('sys_file_reference', 40), 'positive control: the reference has a version');
        $live = $this->liveRows();

        $social   = $this->tool('set_page_social_image')->execute(['page' => self::PAGE, 'field' => 'og_image', 'file' => self::OTHER_FILE, 'replace' => true], $context);
        $replaced = $this->tool('replace_file_reference')->execute(['reference' => 40, 'action' => 'replace', 'file' => self::OTHER_FILE], $context);

        self::assertFalse($social->isError, $social->content);
        self::assertFalse($replaced->isError, $replaced->content);
        self::assertSame([self::OTHER_FILE], $this->filesShownIn('pages', self::PAGE, 'og_image'), $this->dump());
        self::assertSame([self::OTHER_FILE, self::FILE], $this->filesShownIn('tt_content', self::ELEMENT, 'assets'), $this->dump());
        self::assertSame(2, (int) ($this->versionOf('sys_file_reference', self::PAGE_IMAGE)['t3ver_state'] ?? 0));
        self::assertSame(2, (int) ($this->versionOf('sys_file_reference', 40)['t3ver_state'] ?? 0));
        self::assertSame(1, $this->versionCount('pages', self::PAGE));
        self::assertSame(1, $this->versionCount('tt_content', self::ELEMENT));
        self::assertSame($live, $this->liveRows());
    }

    /**
     * A write whose read-back fails — here an installation's hook drops the
     * page's side of the relation — takes back the page version the call
     * made, and with it the reference it added: the workspace is as it was.
     */
    #[Test]
    public function aFailedWriteDiscardsThePageVersionItMadeAndTheReferenceWithIt(): void
    {
        $context = $this->contextIn(self::DRAFT);
        $live    = $this->liveRows();

        $result = $this->withHook(
            'processDatamapClass',
            DropsThePageImageFieldsHook::class,
            fn (): ToolResult => $this->tool('set_page_social_image')->execute(['page' => self::PAGE, 'field' => 'twitter_image', 'file' => self::OTHER_FILE], $context),
        );

        self::assertTrue($result->isError, $result->content);
        self::assertStringContainsString('The draft of the page this call made was discarded', $result->content);
        self::assertNull($this->versionOf('pages', self::PAGE), $this->dump());
        self::assertSame(0, $this->workspaceRowCount('sys_file_reference', self::DRAFT), $this->dump());
        self::assertSame($live, $this->liveRows());
    }

    /**
     * The same failure for an editor who may edit the page's properties and
     * not its content. Core discards a reference's version under CONTENT_EDIT
     * unless a `pages` row is in the run (`DataHandler::hasPermissionToUpdate()`),
     * so the take-back has to carry the page, or the new reference and the
     * version of the page's live image stay in the workspace. Whether the
     * workspace is as it was is read from its rows, not from the page's
     * version alone.
     */
    #[Test]
    public function anEditorsFailedWriteLeavesNoReferenceInTheWorkspace(): void
    {
        $context = ToolExecutionContext::fromBackendUser($this->editorInTheDraft());
        $live    = $this->liveRows();

        $result = $this->withHook(
            'processDatamapClass',
            DropsThePageImageFieldsHook::class,
            fn (): ToolResult => $this->tool('set_page_social_image')->execute(['page' => self::PAGE_PROPERTIES_ONLY, 'field' => 'twitter_image', 'file' => self::OTHER_FILE], $context),
        );

        self::assertTrue($result->isError, $result->content);
        self::assertStringContainsString('The draft of the page this call made was discarded', $result->content);
        self::assertNull($this->versionOf('pages', self::PAGE_PROPERTIES_ONLY), $this->dump());
        self::assertSame(0, $this->workspaceRowCount('sys_file_reference', self::DRAFT), $this->dump());
        self::assertSame($live, $this->liveRows());
    }

    /**
     * A failed replace on a page whose translation follows its image: core's
     * synchronisation versioned the translation and marked its copy of the
     * image for deletion. The take-back discards those drafts of this run too.
     */
    #[Test]
    public function aFailedReplaceOnATranslatedPageDiscardsTheTranslationsDraftsToo(): void
    {
        $this->declareSiteLanguages();
        $this->connectionPool->getConnectionForTable('pages')->insert('pages', [
            'uid'              => self::TRANSLATED_PAGE, 'pid' => 0, 'title' => 'Wurzel', 'slug' => '/', 'doktype' => 1,
            'sys_language_uid' => 1, 'l10n_parent' => self::PAGE,
            'perms_userid'     => 1, 'perms_user' => Permission::ALL, 'perms_everybody' => Permission::PAGE_SHOW,
        ]);
        $set = $this->tool('set_page_social_image')->execute(['page' => self::PAGE, 'field' => 'og_image', 'file' => self::FILE, 'replace' => true], $this->contextIn(0));
        self::assertFalse($set->isError, $set->content);
        $live = $this->liveRows();

        $result = $this->withHook(
            'processDatamapClass',
            DropsThePageImageFieldsHook::class,
            fn (): ToolResult => $this->tool('set_page_social_image')->execute(['page' => self::PAGE, 'field' => 'og_image', 'file' => self::OTHER_FILE, 'replace' => true], $this->contextIn(self::DRAFT)),
        );

        self::assertTrue($result->isError, $result->content);
        self::assertStringContainsString('The draft of the page this call made was discarded', $result->content);
        self::assertSame(0, $this->workspaceRowCount('pages', self::DRAFT), $this->dump());
        self::assertSame(0, $this->workspaceRowCount('sys_file_reference', self::DRAFT), $this->dump());
        self::assertSame($this->liveRowsAfterTranslationVersioning($live), $this->liveRows());
    }

    /**
     * A hook that throws half-way through the write: the exception leaves
     * the tool, and the page version the call made is gone with everything
     * below it.
     */
    #[Test]
    public function aSocialImageWriteThatThrowsDiscardsThePageVersionItMade(): void
    {
        $context = $this->contextIn(self::DRAFT);
        $live    = $this->liveRows();

        $thrown = $this->thrownBy(fn (): ToolResult => $this->tool('set_page_social_image')->execute(['page' => self::PAGE, 'field' => 'twitter_image', 'file' => self::OTHER_FILE], $context));

        self::assertSame(ThrowsAfterANewFileReferenceHook::MESSAGE, $thrown);
        self::assertNull($this->versionOf('pages', self::PAGE), $this->dump());
        self::assertSame(0, $this->workspaceRowCount('sys_file_reference', self::DRAFT), $this->dump());
        self::assertSame($live, $this->liveRows());
    }

    /**
     * A replacement whose read-back fails — the element's side of the
     * relation is dropped — takes back the element version the call made,
     * with the new reference and the versions of the element's references.
     */
    #[Test]
    public function aFailedReplacementDiscardsTheElementVersionItMade(): void
    {
        $context = $this->contextIn(self::DRAFT);
        $live    = $this->liveRows();

        $result = $this->withHook(
            'processDatamapClass',
            DropsTheElementFileFieldHook::class,
            fn (): ToolResult => $this->tool('replace_file_reference')->execute(['reference' => 41, 'action' => 'replace', 'file' => self::OTHER_FILE], $context),
        );

        self::assertTrue($result->isError, $result->content);
        self::assertStringContainsString('The draft of the element this call made was discarded', $result->content);
        self::assertNull($this->versionOf('tt_content', self::ELEMENT), $this->dump());
        self::assertSame(0, $this->workspaceRowCount('sys_file_reference', self::DRAFT), $this->dump());
        self::assertSame($live, $this->liveRows());
    }

    /**
     * The same for a removal whose read-back fails.
     */
    #[Test]
    public function aFailedRemovalDiscardsTheElementVersionItMade(): void
    {
        $context = $this->contextIn(self::DRAFT);
        $live    = $this->liveRows();

        $result = $this->withHook(
            'processDatamapClass',
            DropsTheElementFileFieldHook::class,
            fn (): ToolResult => $this->tool('replace_file_reference')->execute(['reference' => 41, 'action' => 'remove'], $context),
        );

        self::assertTrue($result->isError, $result->content);
        self::assertStringContainsString('The draft of the element this call made was discarded', $result->content);
        self::assertNull($this->versionOf('tt_content', self::ELEMENT), $this->dump());
        self::assertSame(0, $this->workspaceRowCount('sys_file_reference', self::DRAFT), $this->dump());
        self::assertSame($live, $this->liveRows());
    }

    /**
     * A replacement whose delete of the old reference does not happen: the
     * element would show both images in the workspace. The element version
     * the call made is discarded, as `set_page_social_image` does in the same
     * case.
     */
    #[Test]
    public function aReplacementWhoseOldReferenceStaysDiscardsTheElementVersionItMade(): void
    {
        $context = $this->contextIn(self::DRAFT);
        $live    = $this->liveRows();

        $result = $this->withHook(
            'processCmdmapClass',
            DropsTheReferenceDeleteCommandHook::class,
            fn (): ToolResult => $this->tool('replace_file_reference')->execute(['reference' => 41, 'action' => 'replace', 'file' => self::OTHER_FILE], $context),
        );

        self::assertTrue($result->isError, $result->content);
        self::assertStringContainsString('was not removed', $result->content);
        self::assertStringContainsString('The draft of the element this call made was discarded', $result->content);
        self::assertNull($this->versionOf('tt_content', self::ELEMENT), $this->dump());
        self::assertSame(0, $this->workspaceRowCount('sys_file_reference', self::DRAFT), $this->dump());
        self::assertSame($live, $this->liveRows());
    }

    /**
     * A replacement that throws half-way discards the element version it made.
     */
    #[Test]
    public function aReplacementThatThrowsDiscardsTheElementVersionItMade(): void
    {
        $context = $this->contextIn(self::DRAFT);
        $live    = $this->liveRows();

        $thrown = $this->thrownBy(fn (): ToolResult => $this->tool('replace_file_reference')->execute(['reference' => 41, 'action' => 'replace', 'file' => self::OTHER_FILE], $context));

        self::assertSame(ThrowsAfterANewFileReferenceHook::MESSAGE, $thrown);
        self::assertNull($this->versionOf('tt_content', self::ELEMENT), $this->dump());
        self::assertSame(0, $this->workspaceRowCount('sys_file_reference', self::DRAFT), $this->dump());
        self::assertSame($live, $this->liveRows());
    }

    /**
     * A draft the element's references held before the call stays when the
     * call's write fails. Here an editor's alternative text on reference 41
     * is a draft without a draft of the element; the failed removal of 40
     * versions the element, and core's discard of that version takes the
     * versions of the element's references with it
     * (`DataHandler::discardRecordRelations()`) — the editor's draft too,
     * unless the take-back keeps what was there before.
     */
    #[Test]
    public function aFailedRemovalKeepsAReferenceDraftThatWasThereBefore(): void
    {
        $this->alternativeTextDraftOn(41);
        $draft = $this->draftRows();
        $live  = $this->liveRows();

        $result = $this->withHook(
            'processDatamapClass',
            DropsTheElementFileFieldHook::class,
            fn (): ToolResult => $this->tool('replace_file_reference')->execute(['reference' => 40, 'action' => 'remove'], $this->contextIn(self::DRAFT)),
        );

        self::assertTrue($result->isError, $result->content);
        self::assertStringContainsString('the workspace left as it was', $result->content);
        self::assertSame($draft, $this->draftRows(), $this->dump());
        self::assertSame($live, $this->liveRows());
    }

    /**
     * A reference new in the workspace, saved there on its own before the
     * call, stays as well: core's discard of the element version reaches it
     * by its own uid, where it reaches a version of a live reference by the
     * live uid.
     */
    #[Test]
    public function aFailedRemovalKeepsAReferenceNewInTheWorkspaceBeforeTheCall(): void
    {
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start(['sys_file_reference' => ['NEW1' => [
            'pid'         => self::PAGE, 'uid_local' => self::OTHER_FILE, 'tablenames' => 'tt_content',
            'uid_foreign' => self::ELEMENT, 'fieldname' => 'assets',
        ]]], [], $this->adminIn(self::DRAFT));
        $dataHandler->process_datamap();
        self::assertSame([], $dataHandler->errorLog);
        self::assertNull($this->versionOf('tt_content', self::ELEMENT), 'positive control: the element has no draft');
        $draft = $this->draftRows();
        self::assertCount(1, $draft, 'positive control: one reference new in the workspace' . "\n" . $this->dump());
        $live = $this->liveRows();

        $result = $this->withHook(
            'processDatamapClass',
            DropsTheElementFileFieldHook::class,
            fn (): ToolResult => $this->tool('replace_file_reference')->execute(['reference' => 40, 'action' => 'remove'], $this->contextIn(self::DRAFT)),
        );

        self::assertTrue($result->isError, $result->content);
        self::assertSame($draft, $this->draftRows(), $result->content . "\n" . $this->dump());
        self::assertSame($live, $this->liveRows());
    }

    /**
     * The same draft stays when the old reference of a replacement is not
     * removed and the call takes its write back.
     */
    #[Test]
    public function aReplacementWhoseOldReferenceStaysKeepsAReferenceDraftThatWasThereBefore(): void
    {
        $this->alternativeTextDraftOn(41);
        $draft = $this->draftRows();
        $live  = $this->liveRows();

        $result = $this->withHook(
            'processCmdmapClass',
            DropsTheReferenceDeleteCommandHook::class,
            fn (): ToolResult => $this->tool('replace_file_reference')->execute(['reference' => 40, 'action' => 'replace', 'file' => self::OTHER_FILE], $this->contextIn(self::DRAFT)),
        );

        self::assertTrue($result->isError, $result->content);
        self::assertStringContainsString('was not removed', $result->content);
        self::assertStringContainsString('the workspace left as it was', $result->content);
        self::assertSame($draft, $this->draftRows(), $this->dump());
        self::assertSame($live, $this->liveRows());
    }

    /**
     * `attach_file_to_content_element` takes its write back through the same
     * code, and keeps the same draft when a hook throws half-way.
     */
    #[Test]
    public function anAttachmentThatThrowsKeepsAReferenceDraftThatWasThereBefore(): void
    {
        $this->alternativeTextDraftOn(41);
        $draft = $this->draftRows();
        $live  = $this->liveRows();

        $thrown = $this->thrownBy(fn (): ToolResult => $this->tool('attach_file_to_content_element')->execute(['content_element' => self::ELEMENT, 'file' => self::OTHER_FILE], $this->contextIn(self::DRAFT)));

        self::assertSame(ThrowsAfterANewFileReferenceHook::MESSAGE, $thrown);
        self::assertSame($draft, $this->draftRows(), $this->dump());
        self::assertSame($live, $this->liveRows());
    }

    /**
     * A hook that throws once core has made the versions, before the tool
     * learns the version's uid: the drafts core made are taken back before
     * the exception leaves the tool, for both tools.
     */
    #[Test]
    public function aThrowWhileTheDraftIsMadeLeavesTheWorkspaceAsItWas(): void
    {
        $live  = $this->liveRows();
        $calls = [
            'set_page_social_image'  => ['page' => self::PAGE, 'field' => 'og_image', 'file' => self::OTHER_FILE, 'replace' => true],
            'replace_file_reference' => ['reference' => 41, 'action' => 'remove'],
        ];

        foreach ($calls as $name => $call) {
            $thrown = '';
            try {
                $this->withHook('processCmdmapClass', ThrowsAfterAVersionIsMadeHook::class, fn (): ToolResult => $this->tool($name)->execute($call, $this->contextIn(self::DRAFT)));
            } catch (Throwable $throwable) {
                $thrown = $throwable->getMessage();
            }

            self::assertSame(ThrowsAfterAVersionIsMadeHook::MESSAGE, $thrown, $name);
            self::assertSame([], $this->draftRows(), $name . "\n" . $this->dump());
            self::assertSame($live, $this->liveRows(), $name);
        }
    }

    /**
     * A hook that throws after the new reference was inserted, on a page and
     * an element that had their draft before the call: the call made no
     * version, and takes back the rows it added by the reading of before;
     * the drafts that were there stay.
     */
    #[Test]
    public function aThrowOnARecordWithItsDraftAlreadyTakesBackWhatTheCallAdded(): void
    {
        $this->versionInTheDraft('pages', self::PAGE, $this->contextIn(self::DRAFT));
        $this->versionInTheDraft('tt_content', self::ELEMENT, $this->contextIn(self::DRAFT));
        $live  = $this->liveRows();
        $calls = [
            'set_page_social_image'  => ['page' => self::PAGE, 'field' => 'og_image', 'file' => self::OTHER_FILE, 'replace' => true],
            'replace_file_reference' => ['reference' => 41, 'action' => 'replace', 'file' => self::OTHER_FILE],
        ];

        foreach ($calls as $name => $call) {
            $draft = $this->draftRows();

            $thrown = $this->thrownBy(fn (): ToolResult => $this->tool($name)->execute($call, $this->contextIn(self::DRAFT)));

            self::assertSame(ThrowsAfterANewFileReferenceHook::MESSAGE, $thrown, $name);
            self::assertSame($draft, $this->draftRows(), $name . "\n" . $this->dump());
            self::assertSame($live, $this->liveRows(), $name);
        }
    }

    /**
     * Core asks PAGE_EDIT of each translation's STORED row when it saves the
     * page with its translations; a translation's draft keeps the
     * permissions it was made with. A draft that no longer grants the editor
     * what the live translation grants does not refuse the call before the
     * card; the live translation's own bits do.
     */
    #[Test]
    public function aTranslationsDraftIsNotAskedForPermissionsCoreDoesNotAsk(): void
    {
        $this->declareSiteLanguages();
        $pages = $this->connectionPool->getConnectionForTable('pages');
        $pages->insert('pages', [
            'uid'              => 7, 'pid' => self::PAGE, 'title' => 'Eigenschaften', 'slug' => '/properties', 'doktype' => 1,
            'sys_language_uid' => 1, 'l10n_parent' => self::PAGE_PROPERTIES_ONLY,
            'perms_userid'     => 1, 'perms_user' => Permission::ALL,
            'perms_groupid'    => 9, 'perms_group' => Permission::PAGE_SHOW | Permission::PAGE_EDIT, 'perms_everybody' => 0,
        ]);
        $pages->insert('pages', [
            'uid'              => 8, 'pid' => self::PAGE, 'title' => 'Eigenschaften', 'slug' => '/properties', 'doktype' => 1,
            'sys_language_uid' => 1, 'l10n_parent' => self::PAGE_PROPERTIES_ONLY,
            'perms_userid'     => 1, 'perms_user' => Permission::ALL,
            'perms_groupid'    => 9, 'perms_group' => 0, 'perms_everybody' => 0,
            't3ver_wsid'       => self::DRAFT, 't3ver_oid' => 7, 't3ver_state' => 0,
        ]);
        $context = ToolExecutionContext::fromBackendUser($this->editorInTheDraft());
        $tool    = $this->tool('set_page_social_image');
        $call    = ['page' => self::PAGE_PROPERTIES_ONLY, 'field' => 'twitter_image', 'file' => self::OTHER_FILE];

        $card = $this->card($tool, $call, $context);

        self::assertStringNotContainsString('page [7]', $card);
        self::assertStringContainsString('twitter_image', $card, 'positive control: the card is the card, not a refusal');

        $this->connectionPool->getConnectionForTable('pages')->update('pages', ['perms_group' => 0], ['uid' => 7]);
        self::assertStringContainsString('page [7]', $this->card($tool, $call, $context), 'positive control: the live translation is asked');
    }

    /**
     * An element moved to another page in the draft workspace: core asks the
     * page its STORED row sits on before it updates the element, so an editor
     * who may edit content only on the page it moved to is refused before
     * the card, and nothing is written.
     */
    #[Test]
    public function anElementMovedInTheDraftNeedsTheEditorOnThePageItLeft(): void
    {
        $this->letTheEditorsEditContentOn(self::PAGE_PROPERTIES_ONLY);
        $this->connectionPool->getConnectionForTable('tt_content')->insert('tt_content', [
            'uid'        => 11, 'pid' => self::PAGE_PROPERTIES_ONLY, 'CType' => 'textmedia', 'header' => 'Live element', 'assets' => 2, 'sorting' => 1,
            't3ver_wsid' => self::DRAFT, 't3ver_oid' => self::ELEMENT, 't3ver_state' => 4,
        ]);
        $context = ToolExecutionContext::fromBackendUser($this->editorInTheDraft());
        $tool    = $this->tool('replace_file_reference');
        $call    = ['reference' => 41, 'action' => 'remove'];
        $draft   = $this->draftRows();

        self::assertSame(self::NOT_PERMITTED, $this->card($tool, $call, $context));
        self::assertSame(self::NOT_PERMITTED, $tool->execute($call, $context)->content);
        self::assertSame($draft, $this->draftRows(), $this->dump());

        $this->letTheEditorsEditContentOn(self::PAGE);
        self::assertStringNotContainsString(self::NOT_PERMITTED, $this->card($tool, $call, $context), 'positive control: with both pages the editor may');
    }

    /**
     * An element moved to another page in the draft workspace with core's own
     * `move` command: core gives the element and each of its references a
     * move version there. A delete of such a reference by its live uid makes
     * core discard the reference's move (`DataHandler::deleteAction()`,
     * TYPO3 14.3.10 and 13.4.37), so neither a replacement nor a removal can
     * be written as asked. Both are refused before the card, for an
     * administrator and for an editor who may edit content on both pages, and
     * nothing is written.
     */
    #[Test]
    public function aReferenceOfAnElementMovedInTheDraftIsRefusedBeforeTheCard(): void
    {
        $move = GeneralUtility::makeInstance(DataHandler::class);
        $move->start([], ['tt_content' => [self::ELEMENT => ['move' => self::PAGE_PROPERTIES_ONLY]]], $this->adminIn(self::DRAFT));
        $move->process_cmdmap();
        self::assertSame([], $move->errorLog);
        self::assertSame(4, (int) ($this->versionOf('tt_content', self::ELEMENT)['t3ver_state'] ?? 0), 'positive control: the element is moved in the draft');
        self::assertSame(4, (int) ($this->versionOf('sys_file_reference', 41)['t3ver_state'] ?? 0), 'positive control: its reference moved with it');
        $this->letTheEditorsEditContentOn(self::PAGE);
        $this->letTheEditorsEditContentOn(self::PAGE_PROPERTIES_ONLY);
        $draft   = $this->draftRows();
        $live    = $this->liveRows();
        $tool    = $this->tool('replace_file_reference');
        $refusal = 'Refused: content element [10] was moved in this workspace.';

        foreach ([$this->contextIn(self::DRAFT), ToolExecutionContext::fromBackendUser($this->editorInTheDraft())] as $context) {
            foreach ([['reference' => 41, 'action' => 'remove'], ['reference' => 41, 'action' => 'replace', 'file' => self::OTHER_FILE]] as $call) {
                self::assertStringStartsWith($refusal, $this->refusal($tool, $call, $context), $call['action'] . ': refused before an approval is asked');
                self::assertStringStartsWith($refusal, $this->card($tool, $call, $context), $call['action']);
                $result = $tool->execute($call, $context);
                self::assertTrue($result->isError, $result->content);
                self::assertStringStartsWith($refusal, $result->content, $call['action']);
                self::assertSame($draft, $this->draftRows(), $call['action'] . "\n" . $this->dump());
            }
        }

        self::assertSame($live, $this->liveRows());
    }

    /**
     * A page moved in the draft workspace with core's `move` command keeps its
     * references where they are — their `pid` is the page itself — so only
     * the page gets a move version. Its social image is replaced in the
     * workspace as on a page that did not move.
     */
    #[Test]
    public function aPageMovedInTheDraftTakesItsNewSocialImageThere(): void
    {
        $move = GeneralUtility::makeInstance(DataHandler::class);
        $move->start([], ['pages' => [self::PAGE_PROPERTIES_ONLY => ['move' => -self::PAGE]]], $this->adminIn(self::DRAFT));
        $move->process_cmdmap();
        self::assertSame([], $move->errorLog);
        self::assertSame(4, (int) ($this->versionOf('pages', self::PAGE_PROPERTIES_ONLY)['t3ver_state'] ?? 0), 'positive control: the page is moved in the draft');
        $live = $this->liveRows();

        $result = $this->tool('set_page_social_image')->execute(['page' => self::PAGE_PROPERTIES_ONLY, 'field' => 'og_image', 'file' => self::OTHER_FILE, 'replace' => true], $this->contextIn(self::DRAFT));

        self::assertFalse($result->isError, $result->content . "\n" . $this->dump());
        self::assertSame([self::OTHER_FILE], $this->filesShownIn('pages', self::PAGE_PROPERTIES_ONLY, 'og_image'), $this->dump());
        self::assertSame(2, (int) ($this->versionOf('sys_file_reference', self::EDITOR_PAGE_IMAGE)['t3ver_state'] ?? 0), $this->dump());
        self::assertSame(4, (int) ($this->versionOf('pages', self::PAGE_PROPERTIES_ONLY)['t3ver_state'] ?? 0), 'the page is still moved');
        self::assertSame($live, $this->liveRows());
    }

    /**
     * An edit lock set on the element's draft only: core asks the element's
     * STORED row — the live one, without the lock — before it updates it, and
     * so does the tool; the editor's removal goes through.
     */
    #[Test]
    public function anEditLockOnTheDraftAloneDoesNotRefuseWhatCoreAllows(): void
    {
        $this->letTheEditorsEditContentOn(self::PAGE);
        $lock = GeneralUtility::makeInstance(DataHandler::class);
        $lock->start(['tt_content' => [self::ELEMENT => ['editlock' => 1]]], [], $this->adminIn(self::DRAFT));
        $lock->process_datamap();
        self::assertSame([], $lock->errorLog);
        self::assertSame(1, (int) ($this->versionOf('tt_content', self::ELEMENT)['editlock'] ?? 0), 'positive control: the draft is locked');
        $context = ToolExecutionContext::fromBackendUser($this->editorInTheDraft());

        $result = $this->tool('replace_file_reference')->execute(['reference' => 41, 'action' => 'remove'], $context);

        self::assertFalse($result->isError, $result->content . "\n" . $this->dump());
        self::assertSame([self::FILE], $this->filesShownIn('tt_content', self::ELEMENT, 'assets'), $this->dump());
    }

    /**
     * A reference that exists only as a draft in the workspace is discarded
     * when it is replaced or removed, with its texts and crop, beyond the
     * recycler; the card says so. A live reference's card does not.
     */
    #[Test]
    public function theCardSaysADraftOnlyReferenceIsDiscarded(): void
    {
        $context = $this->contextIn(self::DRAFT);
        $tool    = $this->tool('replace_file_reference');
        $first   = $tool->execute(['reference' => 41, 'action' => 'replace', 'file' => self::OTHER_FILE], $context);
        self::assertFalse($first->isError, $first->content);
        $draftOnly = $this->writtenUid($first);
        self::assertSame(1, (int) $this->row('sys_file_reference', $draftOnly)['t3ver_state'], 'positive control: the reference is new in the workspace');

        foreach ([['reference' => $draftOnly, 'action' => 'remove'], ['reference' => $draftOnly, 'action' => 'replace', 'file' => self::FILE]] as $call) {
            self::assertStringContainsString('exists only as a draft in this workspace', $this->card($tool, $call, $context), $call['action']);
        }

        self::assertStringNotContainsString('exists only as a draft', $this->card($tool, ['reference' => 40, 'action' => 'remove'], $context));
    }

    /**
     * Where an installation lets a table be edited live in a workspace, TYPO3
     * keeps no draft of it; both tools are refused before the card for each
     * table they write, and nothing is written (ADR-262).
     */
    #[Test]
    public function aTableTypo3KeepsNoDraftOfIsRefusedBeforeTheCard(): void
    {
        $context = $this->contextIn(self::DRAFT);
        $calls   = [
            'set_page_social_image'  => [['pages', 'sys_file_reference'], ['page' => self::PAGE, 'field' => 'og_image', 'file' => self::OTHER_FILE, 'replace' => true]],
            'replace_file_reference' => [['tt_content', 'sys_file_reference'], ['reference' => 40, 'action' => 'remove']],
        ];
        $live = $this->liveRows();
        $tca  = $GLOBALS['TCA'];
        self::assertIsArray($tca);

        foreach ($calls as $name => [$tables, $call]) {
            $tool = $this->tool($name);
            self::assertInstanceOf(RefusesBeforeApprovalInterface::class, $tool);
            self::assertNull($tool->refusalBeforeApproval($call, $context), 'positive control: ' . $name);

            foreach ($tables as $table) {
                $definition = $tca[$table] ?? null;
                self::assertIsArray($definition);
                $ctrl = $definition['ctrl'] ?? null;
                self::assertIsArray($ctrl);
                $ctrl['versioningWS_alwaysAllowLiveEdit'] = true;
                $definition['ctrl']                       = $ctrl;
                $GLOBALS['TCA']                           = [$table => $definition] + $tca;
                try {
                    self::assertStringContainsString('the TCA of ' . $table . ' has no versioning', $this->refusal($tool, $call, $context), $name . ' on ' . $table);
                    self::assertStringContainsString('the TCA of ' . $table . ' has no versioning', $this->card($tool, $call, $context), $name . ' on ' . $table);
                    self::assertStringContainsString('the TCA of ' . $table . ' has no versioning', $tool->execute($call, $context)->content, $name . ' on ' . $table);
                } finally {
                    $GLOBALS['TCA'] = $tca;
                }
            }
        }

        self::assertSame(0, $this->workspaceRowCount('sys_file_reference', self::DRAFT));
        self::assertSame(0, $this->workspaceRowCount('pages', self::DRAFT));
        self::assertSame(0, $this->workspaceRowCount('tt_content', self::DRAFT));
        self::assertSame($live, $this->liveRows());
    }

    // ------------------------------------------------------------------ translations

    /**
     * The page's translation follows its parent's image
     * (`allowLanguageSynchronization`): in the workspace it gets a copy of the
     * new image and its copy of the old one is marked for deletion, as core's
     * synchronisation of the translation makes them; live keeps both pages'
     * images. TYPO3 13.4 moves the translation's live copy to the
     * translation's own pid when that synchronisation versions the
     * translation — the tool's datamap names no pid of it; 14.3 leaves it
     * (measured in CI on 13.4 and locally on 14.3.10).
     */
    #[Test]
    public function theTranslationOfThePageFollowsTheNewImageInTheWorkspace(): void
    {
        $this->declareSiteLanguages();
        $this->connectionPool->getConnectionForTable('pages')->insert('pages', [
            'uid'              => self::TRANSLATED_PAGE, 'pid' => 0, 'title' => 'Wurzel', 'slug' => '/', 'doktype' => 1,
            'sys_language_uid' => 1, 'l10n_parent' => self::PAGE,
            'perms_userid'     => 1, 'perms_user' => Permission::ALL, 'perms_everybody' => Permission::PAGE_SHOW,
        ]);
        // The translation's copy of the live image is made by core, in live:
        // where the copy row sits (`pid`) differs between TYPO3 13.4 and 14.3,
        // and each moves a hand-made copy to its own place when it versions the
        // translation.
        $set = $this->tool('set_page_social_image')->execute(
            ['page' => self::PAGE, 'field' => 'og_image', 'file' => self::FILE, 'replace' => true],
            $this->contextIn(0),
        );
        self::assertFalse($set->isError, $set->content);
        self::assertSame([self::FILE], $this->filesShownIn('pages', self::TRANSLATED_PAGE, 'og_image'), 'positive control: the translation has its copy in live');
        $live = $this->liveRows();

        $result = $this->tool('set_page_social_image')->execute(
            ['page' => self::PAGE, 'field' => 'og_image', 'file' => self::OTHER_FILE, 'replace' => true],
            $this->contextIn(self::DRAFT),
        );

        self::assertFalse($result->isError, $result->content . "\n" . $this->dump());
        self::assertSame([self::OTHER_FILE], $this->filesShownIn('pages', self::PAGE, 'og_image'), $this->dump());
        self::assertSame([self::OTHER_FILE], $this->filesShownIn('pages', self::TRANSLATED_PAGE, 'og_image'), $this->dump());
        self::assertSame(1, (int) ($this->versionOf('pages', self::TRANSLATED_PAGE)['og_image'] ?? 0), $this->dump());
        self::assertSame($this->liveRowsAfterTranslationVersioning($live), $this->liveRows(), 'a live row changed');
    }

    /**
     * The approver approves what the write changes: where the page's
     * translation follows its image, the card says that the translation gets
     * the new image too, and names it in the technical details; one that
     * keeps its own image (`l10n_state` custom) does not get it. In the draft
     * workspace core saves every translation with the page, each in a
     * version of its own — the one that keeps its image too — and the card
     * counts those drafts.
     */
    #[Test]
    public function theCardSaysWhichTranslationsFollowTheNewImage(): void
    {
        $this->declareSiteLanguages();
        $pages = $this->connectionPool->getConnectionForTable('pages');
        foreach ([[self::TRANSLATED_PAGE, 1, null], [5, 2, '{"og_image":"custom"}']] as [$uid, $language, $state]) {
            $pages->insert('pages', [
                'uid'              => $uid, 'pid' => 0, 'title' => 'Translation ' . $uid, 'slug' => '/', 'doktype' => 1,
                'sys_language_uid' => $language, 'l10n_parent' => self::PAGE, 'l10n_state' => $state,
                'perms_userid'     => 1, 'perms_user' => Permission::ALL, 'perms_everybody' => Permission::PAGE_SHOW,
            ]);
        }

        $tool = $this->tool('set_page_social_image');
        $call = ['page' => self::PAGE, 'field' => 'og_image', 'file' => self::OTHER_FILE, 'replace' => true];

        $live = $this->card($tool, $call, $this->contextIn(0));
        self::assertStringContainsString("Important: translations that follow this page's image get the new file too: 1", $live);
        self::assertStringEndsWith('translations UID 4', $live);
        self::assertStringNotContainsString('draft of its own', $live);

        $context = $this->contextIn(self::DRAFT);
        $card    = $this->card($tool, $call, $context);
        self::assertStringContainsString("Important: translations that follow this page's image get the new file too: 1", $card);
        self::assertStringContainsString("Important: TYPO3 saves the page's translations along with it, so each gets a draft of its own in the workspace: 2", $card);
        self::assertStringEndsWith('translations UID 4, 5', $card);

        $result = $tool->execute($call, $context);

        self::assertFalse($result->isError, $result->content . "\n" . $this->dump());
        self::assertNotNull($this->versionOf('pages', self::TRANSLATED_PAGE), 'the following translation has its draft');
        self::assertSame([self::OTHER_FILE], $this->filesShownIn('pages', self::TRANSLATED_PAGE, 'og_image'), 'the following translation has the new image');
        self::assertNotNull($this->versionOf('pages', 5), 'the translation with its own image has its draft too');
        self::assertSame([], $this->filesShownIn('pages', 5, 'og_image'), 'the translation with its own image got the new image');
    }

    /**
     * A translation in `source` state follows its source translation, not
     * the page (`DataMapProcessor::fetchDependencies()`, 14.3.10 and 13.4.37):
     * translation 5 (`l10n_source` 4) gets the new image only where
     * translation 4 does, and translation 4 in `source` state with the page
     * as its source gets none. The card counts exactly the translations core
     * gives the new image, in live and in the draft workspace.
     *
     * @param list<int> $expectedFiles the files translations 4 and 5 show afterwards, each
     */
    #[Test]
    #[DataProvider('sourceChains')]
    public function theCardCountsATranslationInSourceStateAsCoreSynchronisesIt(string $state4, int $workspace, int $followers, array $expectedFiles): void
    {
        $this->declareSiteLanguages();
        $pages = $this->connectionPool->getConnectionForTable('pages');
        foreach ([[self::TRANSLATED_PAGE, 1, self::PAGE, '{"og_image":"' . $state4 . '"}'], [5, 2, self::TRANSLATED_PAGE, '{"og_image":"source"}']] as [$uid, $language, $source, $state]) {
            $pages->insert('pages', [
                'uid'              => $uid, 'pid' => 0, 'title' => 'Translation ' . $uid, 'slug' => '/', 'doktype' => 1,
                'sys_language_uid' => $language, 'l10n_parent' => self::PAGE, 'l10n_source' => $source, 'l10n_state' => $state,
                'perms_userid'     => 1, 'perms_user' => Permission::ALL, 'perms_everybody' => Permission::PAGE_SHOW,
            ]);
        }

        $tool    = $this->tool('set_page_social_image');
        $call    = ['page' => self::PAGE, 'field' => 'og_image', 'file' => self::OTHER_FILE, 'replace' => true];
        $context = $this->contextIn($workspace);
        $card    = $this->card($tool, $call, $context);

        if ($followers > 0) {
            self::assertStringContainsString("Important: translations that follow this page's image get the new file too: " . $followers, $card);
        } else {
            self::assertStringNotContainsString("translations that follow this page's image", $card);
        }

        $result = $tool->execute($call, $context);

        self::assertFalse($result->isError, $result->content . "\n" . $this->dump());
        self::assertSame($expectedFiles, $this->filesShownIn('pages', self::TRANSLATED_PAGE, 'og_image'), 'translation 4' . "\n" . $this->dump());
        self::assertSame($expectedFiles, $this->filesShownIn('pages', 5, 'og_image'), 'translation 5' . "\n" . $this->dump());
    }

    /**
     * In a draft workspace core reads the `l10n_state` of a translation from
     * its LIVE row, not from its draft (measured on 14.3.10): a translation
     * that keeps a custom image live and follows the page only in its draft
     * keeps its image, and the reverse gets the new one. The card counts what
     * core does.
     *
     * @param list<int> $expectedFiles
     */
    #[Test]
    #[DataProvider('draftStates')]
    public function theCardReadsTheStateCoreReadsInTheWorkspace(string $live, string $draft, bool $follows, array $expectedFiles): void
    {
        $this->declareSiteLanguages();
        $pages = $this->connectionPool->getConnectionForTable('pages');
        foreach ([[self::TRANSLATED_PAGE, $live, []], [9, $draft, ['t3ver_wsid' => self::DRAFT, 't3ver_oid' => self::TRANSLATED_PAGE, 't3ver_state' => 0]]] as [$uid, $state, $version]) {
            $pages->insert('pages', $version + [
                'uid'              => $uid, 'pid' => 0, 'title' => 'Translation', 'slug' => '/', 'doktype' => 1,
                'sys_language_uid' => 1, 'l10n_parent' => self::PAGE, 'l10n_source' => self::PAGE, 'l10n_state' => '{"og_image":"' . $state . '"}',
                'perms_userid'     => 1, 'perms_user' => Permission::ALL, 'perms_everybody' => Permission::PAGE_SHOW,
            ]);
        }

        $tool    = $this->tool('set_page_social_image');
        $call    = ['page' => self::PAGE, 'field' => 'og_image', 'file' => self::OTHER_FILE, 'replace' => true];
        $context = $this->contextIn(self::DRAFT);

        self::assertSame($follows, str_contains($this->card($tool, $call, $context), "translations that follow this page's image get the new file too: 1"));
        $result = $tool->execute($call, $context);
        self::assertFalse($result->isError, $result->content . "\n" . $this->dump());
        self::assertSame($expectedFiles, $this->filesShownIn('pages', self::TRANSLATED_PAGE, 'og_image'), $this->dump());
    }

    /**
     * Where an installation sets `l10n_mode` exclude on the field, core
     * copies the page's image to every translation, whatever its
     * `l10n_state` says (`DataMapProcessor::getLocalizationModeExcludeFieldNames()`):
     * a translation that keeps a custom image under language synchronisation
     * gets the new one here, in live and in the draft workspace. The card
     * counts it.
     */
    #[Test]
    #[DataProvider('liveAndDraft')]
    public function theCardCountsEveryTranslationWhereTheFieldIsExcludedFromTranslation(int $workspace): void
    {
        $tca = $GLOBALS['TCA'];
        self::assertIsArray($tca);
        $tca = array_replace_recursive($tca, ['pages' => ['columns' => ['og_image' => [
            'l10n_mode' => 'exclude',
            'config'    => ['behaviour' => ['allowLanguageSynchronization' => false]],
        ]]]]);
        $GLOBALS['TCA'] = $tca;
        // The DataHandler and State read the compiled schema, so it is rebuilt.
        $this->getService(TcaSchemaFactory::class)->rebuild($tca);

        $this->declareSiteLanguages();
        $this->connectionPool->getConnectionForTable('pages')->insert('pages', [
            'uid'              => self::TRANSLATED_PAGE, 'pid' => 0, 'title' => 'Translation', 'slug' => '/', 'doktype' => 1,
            'sys_language_uid' => 1, 'l10n_parent' => self::PAGE, 'l10n_state' => '{"og_image":"custom"}',
            'perms_userid'     => 1, 'perms_user' => Permission::ALL, 'perms_everybody' => Permission::PAGE_SHOW,
        ]);

        $tool    = $this->tool('set_page_social_image');
        $call    = ['page' => self::PAGE, 'field' => 'og_image', 'file' => self::OTHER_FILE, 'replace' => true];
        $context = $this->contextIn($workspace);

        self::assertStringContainsString("Important: translations that follow this page's image get the new file too: 1", $this->card($tool, $call, $context));
        $result = $tool->execute($call, $context);
        self::assertFalse($result->isError, $result->content . "\n" . $this->dump());
        self::assertSame([self::OTHER_FILE], $this->filesShownIn('pages', self::TRANSLATED_PAGE, 'og_image'), 'core gave the translation the new image' . "\n" . $this->dump());
    }

    /**
     * @return array<string, array{int}>
     */
    public static function liveAndDraft(): array
    {
        return [
            'live'  => [0],
            'draft' => [self::DRAFT],
        ];
    }

    /**
     * @return array<string, array{string, string, bool, list<int>}>
     */
    public static function draftStates(): array
    {
        return [
            'live custom, draft parent' => ['custom', 'parent', false, []],
            'live parent, draft custom' => ['parent', 'custom', true, [self::OTHER_FILE]],
        ];
    }

    /**
     * @return array<string, array{string, int, int, list<int>}>
     */
    public static function sourceChains(): array
    {
        return [
            'source of a custom translation, live'     => ['custom', 0, 0, []],
            'source of a custom translation, draft'    => ['custom', self::DRAFT, 0, []],
            'source of a following translation, live'  => ['parent', 0, 2, [self::OTHER_FILE]],
            'source of a following translation, draft' => ['parent', self::DRAFT, 2, [self::OTHER_FILE]],
            'source state with the page as source'     => ['source', 0, 0, []],
        ];
    }

    /**
     * Core marks the translated overlay of a removed reference for deletion
     * along with it, in the workspace as in live (`deleteL10nOverlayRecords()`);
     * the translated element's version then counts what it still shows.
     */
    #[Test]
    public function aRemovedReferenceTakesItsTranslatedOverlayAlongInTheWorkspace(): void
    {
        $this->declareSiteLanguages();
        $this->connectionPool->getConnectionForTable('tt_content')->insert('tt_content', [
            'uid'              => self::TRANSLATED_ELEMENT, 'pid' => self::PAGE, 'CType' => 'textmedia', 'header' => 'Übersetzt', 'assets' => 1,
            'sys_language_uid' => 1, 'l18n_parent' => self::ELEMENT, 'sorting' => 2,
        ]);
        $this->connectionPool->getConnectionForTable('sys_file_reference')->insert('sys_file_reference', [
            'uid'              => 42, 'pid' => self::PAGE, 'uid_local' => self::FILE, 'tablenames' => 'tt_content',
            'uid_foreign'      => self::TRANSLATED_ELEMENT, 'fieldname' => 'assets', 'sorting_foreign' => 1,
            'sys_language_uid' => 1, 'l10n_parent' => 40,
        ]);
        $live = $this->liveRows();
        $tool = $this->tool('replace_file_reference');
        $call = ['reference' => 40, 'action' => 'remove'];

        self::assertStringContainsString('references in translations, removed with it: 1', $this->card($tool, $call, $this->contextIn(self::DRAFT)));
        $result = $tool->execute($call, $this->contextIn(self::DRAFT));

        self::assertFalse($result->isError, $result->content . "\n" . $this->dump());
        self::assertStringContainsString('translated reference(s) were deleted with it', $result->content);
        self::assertSame([self::FILE], $this->filesShownIn('tt_content', self::ELEMENT, 'assets'));
        self::assertSame([], $this->filesShownIn('tt_content', self::TRANSLATED_ELEMENT, 'assets'), $this->dump());
        self::assertSame(2, (int) ($this->versionOf('sys_file_reference', 42)['t3ver_state'] ?? 0), $this->dump());
        self::assertSame(0, (int) ($this->versionOf('tt_content', self::TRANSLATED_ELEMENT)['assets'] ?? -1), $this->dump());
        self::assertSame($live, $this->liveRows(), 'a live row changed');
    }

    /**
     * A failed removal on an element whose translation carries an overlay of
     * the removed reference: core marked the overlay for deletion and
     * versioned the translated element in the same run
     * (`deleteL10nOverlayRecords()`). The take-back discards those drafts
     * too, and the translated element shows its image in the workspace again.
     */
    #[Test]
    public function aFailedRemovalTakesBackTheDraftsOfTheTranslatedElementToo(): void
    {
        $this->declareSiteLanguages();
        $this->connectionPool->getConnectionForTable('tt_content')->insert('tt_content', [
            'uid'              => self::TRANSLATED_ELEMENT, 'pid' => self::PAGE, 'CType' => 'textmedia', 'header' => 'Übersetzt', 'assets' => 1,
            'sys_language_uid' => 1, 'l18n_parent' => self::ELEMENT, 'sorting' => 2,
        ]);
        $this->connectionPool->getConnectionForTable('sys_file_reference')->insert('sys_file_reference', [
            'uid'              => 42, 'pid' => self::PAGE, 'uid_local' => self::FILE, 'tablenames' => 'tt_content',
            'uid_foreign'      => self::TRANSLATED_ELEMENT, 'fieldname' => 'assets', 'sorting_foreign' => 1,
            'sys_language_uid' => 1, 'l10n_parent' => 40,
        ]);
        $live = $this->liveRows();

        $result = $this->withHook(
            'processDatamapClass',
            DropsTheElementFileFieldHook::class,
            fn (): ToolResult => $this->tool('replace_file_reference')->execute(['reference' => 40, 'action' => 'remove'], $this->contextIn(self::DRAFT)),
        );

        self::assertTrue($result->isError, $result->content);
        self::assertStringContainsString('the workspace left as it was', $result->content);
        self::assertSame([], $this->draftRows(), $this->dump());
        self::assertSame([self::FILE], $this->filesShownIn('tt_content', self::TRANSLATED_ELEMENT, 'assets'), $this->dump());
        self::assertSame($live, $this->liveRows());
    }

    /**
     * A failed replace on a page whose translation already had a draft of its
     * image copy, made by an editor's save of the translation's title. Core's
     * synchronisation turned that draft into a delete placeholder in the
     * failed run; the row keeps its uid. The take-back cannot turn it back
     * without discarding the editor's draft, so it leaves it and says so —
     * never that the workspace is as it was.
     */
    #[Test]
    public function aFailedReplaceNamesTheTranslationsDraftItCouldNotPutBack(): void
    {
        $this->declareSiteLanguages();
        $this->connectionPool->getConnectionForTable('pages')->insert('pages', [
            'uid'              => self::TRANSLATED_PAGE, 'pid' => 0, 'title' => 'Wurzel', 'slug' => '/', 'doktype' => 1,
            'sys_language_uid' => 1, 'l10n_parent' => self::PAGE,
            'perms_userid'     => 1, 'perms_user' => Permission::ALL, 'perms_everybody' => Permission::PAGE_SHOW,
        ]);
        $set = $this->tool('set_page_social_image')->execute(['page' => self::PAGE, 'field' => 'og_image', 'file' => self::FILE, 'replace' => true], $this->contextIn(0));
        self::assertFalse($set->isError, $set->content);
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start(['pages' => [self::TRANSLATED_PAGE => ['title' => 'Wurzel Entwurf']]], [], $this->adminIn(self::DRAFT));
        $dataHandler->process_datamap();

        $draft = $this->draftRows();
        $copy  = array_values(array_filter($draft, static fn (array $row): bool => $row['table'] === 'sys_file_reference'));
        self::assertCount(1, $copy, 'positive control: the translation holds a draft of its image copy' . "\n" . $this->dump());
        self::assertSame(0, $copy[0]['t3ver_state']);
        self::assertSame([self::FILE], $this->filesShownIn('pages', self::TRANSLATED_PAGE, 'og_image'));

        $result = $this->withHook(
            'processDatamapClass',
            DropsThePageImageFieldsHook::class,
            fn (): ToolResult => $this->tool('set_page_social_image')->execute(['page' => self::PAGE, 'field' => 'og_image', 'file' => self::OTHER_FILE, 'replace' => true], $this->contextIn(self::DRAFT)),
        );

        self::assertTrue($result->isError, $result->content);
        self::assertStringNotContainsString('left as it was', $result->content);
        self::assertStringContainsString(sprintf('sys_file_reference [%d]', $copy[0]['uid']), $result->content);
        self::assertStringContainsString('Workspaces module', $result->content);
        self::assertNull($this->versionOf('pages', self::PAGE), $this->dump());
        self::assertSame(array_keys($draft), array_keys($this->draftRows()), 'a row the call made stayed, or one of before is gone' . "\n" . $this->dump());
    }

    /**
     * A failed replace in live whose take-back leaves a previous reference
     * deleted: the page held two, a hook kept the delete of one, the other
     * went. The answer names the one that is gone instead of saying the page
     * was left as it was.
     */
    #[Test]
    public function aFailedReplaceNamesAPreviousReferenceItsTakeBackCouldNotKeep(): void
    {
        $this->connectionPool->getConnectionForTable('sys_file_reference')->insert('sys_file_reference', [
            'uid'         => 62, 'pid' => self::PAGE, 'uid_local' => self::OTHER_FILE, 'tablenames' => 'pages',
            'uid_foreign' => self::PAGE, 'fieldname' => 'og_image', 'sorting_foreign' => 2,
        ]);
        $this->connectionPool->getConnectionForTable('pages')->update('pages', ['og_image' => 2], ['uid' => self::PAGE]);
        InterferesWithAnUpdateHook::$keepRecord = 'sys_file_reference:' . self::PAGE_IMAGE;

        try {
            $result = $this->withHook(
                'processCmdmapClass',
                InterferesWithAnUpdateHook::class,
                fn (): ToolResult => $this->tool('set_page_social_image')->execute(['page' => self::PAGE, 'field' => 'og_image', 'file' => self::FILE, 'replace' => true], $this->contextIn(0)),
            );
        } finally {
            InterferesWithAnUpdateHook::reset();
        }

        self::assertTrue($result->isError, $result->content);
        self::assertSame(1, (int) $this->row('sys_file_reference', 62)['deleted'], 'positive control: the other previous reference is gone' . "\n" . $this->dump());
        self::assertStringNotContainsString('left as it was', $result->content);
        self::assertStringContainsString('reference [62]', $result->content);
    }

    /**
     * A copy of the page's image that core minted for a translation and left
     * on the page itself, with a draft of its own from an editor's save. The replace
     * deletes it by its LIVE uid, so core marks it for deletion in the
     * workspace and its draft becomes the delete placeholder; by the uid of
     * its draft, core discards the draft first.
     */
    #[Test]
    public function aCopyLeftOnThePageIsDeletedThroughItsLiveUidInTheWorkspace(): void
    {
        $this->declareSiteLanguages();
        $this->connectionPool->getConnectionForTable('sys_file_reference')->insert('sys_file_reference', [
            'uid'              => 63, 'pid' => self::PAGE, 'uid_local' => self::FILE, 'tablenames' => 'pages',
            'uid_foreign'      => self::PAGE, 'fieldname' => 'og_image', 'sorting_foreign' => 2,
            'sys_language_uid' => 1, 'l10n_parent' => self::PAGE_IMAGE,
        ]);
        $draft = GeneralUtility::makeInstance(DataHandler::class);
        $draft->start(['sys_file_reference' => [63 => ['alternative' => 'Kopie']]], [], $this->adminIn(self::DRAFT));
        $draft->process_datamap();
        self::assertSame([], $draft->errorLog);
        self::assertSame(0, (int) ($this->versionOf('sys_file_reference', 63)['t3ver_state'] ?? -1), 'positive control: the copy has a draft' . "\n" . $this->dump());
        $copyDraft = (int) ($this->versionOf('sys_file_reference', 63)['uid'] ?? 0);
        $live      = $this->liveRows();

        $result = $this->tool('set_page_social_image')->execute(['page' => self::PAGE, 'field' => 'og_image', 'file' => self::OTHER_FILE, 'replace' => true], $this->contextIn(self::DRAFT));

        self::assertFalse($result->isError, $result->content . "\n" . $this->dump());
        self::assertSame(2, (int) ($this->versionOf('sys_file_reference', 63)['t3ver_state'] ?? 0), $this->dump());
        self::assertSame($copyDraft, (int) ($this->versionOf('sys_file_reference', 63)['uid'] ?? 0), "the copy's draft was discarded instead of marked for deletion\n" . $this->dump());
        self::assertSame([self::OTHER_FILE], $this->filesShownIn('pages', self::PAGE, 'og_image'), $this->dump());
        self::assertSame($live, $this->liveRows(), 'a live row changed');
    }

    /**
     * The translated element that carries an overlay of the removed
     * reference has an edit lock on its draft alone. Core deletes the overlay
     * with the reference and the tool settles the translated element through
     * its stored row, which has no lock; the editor's removal goes through.
     */
    #[Test]
    public function anEditLockOnATranslatedElementsDraftAloneDoesNotRefuseTheRemoval(): void
    {
        $this->translatedElementWithItsOverlay();
        $this->letTheEditorsEditContentOn(self::PAGE);
        $lock = GeneralUtility::makeInstance(DataHandler::class);
        $lock->start(['tt_content' => [self::TRANSLATED_ELEMENT => ['editlock' => 1]]], [], $this->adminIn(self::DRAFT));
        $lock->process_datamap();
        self::assertSame([], $lock->errorLog);
        self::assertSame(1, (int) ($this->versionOf('tt_content', self::TRANSLATED_ELEMENT)['editlock'] ?? 0), "positive control: the translation's draft is locked");

        $result = $this->tool('replace_file_reference')->execute(['reference' => 40, 'action' => 'remove'], ToolExecutionContext::fromBackendUser($this->editorInTheDraft()));

        self::assertFalse($result->isError, $result->content . "\n" . $this->dump());
        self::assertSame([], $this->filesShownIn('tt_content', self::TRANSLATED_ELEMENT, 'assets'), $this->dump());
    }

    /**
     * A translated element moved on its own in the draft workspace: its
     * overlay of the reference has a move version, and core's delete of the
     * overlay along with the reference would discard that move. Refused
     * before the card, and nothing is written.
     */
    #[Test]
    public function aReferenceWhoseTranslatedElementMovedInTheDraftIsRefused(): void
    {
        $this->translatedElementWithItsOverlay();
        $move = GeneralUtility::makeInstance(DataHandler::class);
        $move->start([], ['tt_content' => [self::TRANSLATED_ELEMENT => ['move' => self::PAGE_PROPERTIES_ONLY]]], $this->adminIn(self::DRAFT));
        $move->process_cmdmap();
        self::assertSame([], $move->errorLog);
        self::assertSame(4, (int) ($this->versionOf('tt_content', self::TRANSLATED_ELEMENT)['t3ver_state'] ?? 0), 'positive control: the translation is moved in the draft' . "\n" . $this->dump());
        $draft   = $this->draftRows();
        $live    = $this->liveRows();
        $tool    = $this->tool('replace_file_reference');
        $call    = ['reference' => 40, 'action' => 'remove'];
        $context = $this->contextIn(self::DRAFT);

        self::assertStringContainsString('[20] was moved in this workspace', $this->refusal($tool, $call, $context));
        self::assertStringContainsString('[20] was moved in this workspace', $this->card($tool, $call, $context));
        $result = $tool->execute($call, $context);
        self::assertTrue($result->isError, $result->content);
        self::assertStringContainsString('[20] was moved in this workspace', $result->content);
        self::assertSame($draft, $this->draftRows(), $this->dump());
        self::assertSame($live, $this->liveRows());
    }

    /**
     * A page that has its draft already, and a reference set on it in live
     * afterwards, which therefore has no version in the workspace. A write
     * whose delete of that reference is vetoed does not version it either
     * (measured on 14.3.10 and 13.4.37), so the put-back finds it under the
     * row it had and does not call it deleted.
     */
    #[Test]
    public function aFailedWriteOnAPagesDraftDoesNotCallAnUnversionedReferenceDeleted(): void
    {
        $this->versionInTheDraft('pages', self::PAGE, $this->contextIn(self::DRAFT));
        $this->connectionPool->getConnectionForTable('sys_file_reference')->insert('sys_file_reference', [
            'uid'         => 66, 'pid' => self::PAGE, 'uid_local' => self::FILE, 'tablenames' => 'pages',
            'uid_foreign' => self::PAGE, 'fieldname' => 'twitter_image', 'sorting_foreign' => 1,
        ]);
        $this->connectionPool->getConnectionForTable('pages')->update('pages', ['twitter_image' => 1], ['uid' => (int) ($this->versionOf('pages', self::PAGE)['uid'] ?? 0)]);
        self::assertNull($this->versionOf('sys_file_reference', 66), 'positive control: the live reference has no draft');

        $result = $this->withHook(
            'processCmdmapClass',
            DropsTheReferenceDeleteCommandHook::class,
            fn (): ToolResult => $this->tool('set_page_social_image')->execute(['page' => self::PAGE, 'field' => 'twitter_image', 'file' => self::OTHER_FILE, 'replace' => true], $this->contextIn(self::DRAFT)),
        );

        self::assertTrue($result->isError, $result->content);
        self::assertNull($this->versionOf('sys_file_reference', 66), $this->dump());
        self::assertStringNotContainsString('reference [66]', $result->content);
        self::assertStringContainsString('left as it was', $result->content);
    }

    /**
     * A row that was there before the call and that an installation's hook
     * changed during the failed write: the answer names the row and the
     * changed column, never the stored values, which would otherwise reach
     * the model and the run's trace.
     */
    #[Test]
    public function aChangedRowOfBeforeIsNamedWithoutItsValues(): void
    {
        $this->alternativeTextDraftOn(41);
        $kept                                           = (int) ($this->versionOf('sys_file_reference', 41)['uid'] ?? 0);
        ChangesAKeptReferenceDraftHook::$row            = $kept;
        ChangesAKeptReferenceDraftHook::$connectionPool = $this->connectionPool;

        try {
            $result = $this->withHook(
                'processDatamapClass',
                DropsTheElementFileFieldHook::class,
                fn (): ToolResult => $this->withHook(
                    'processCmdmapClass',
                    ChangesAKeptReferenceDraftHook::class,
                    fn (): ToolResult => $this->tool('replace_file_reference')->execute(['reference' => 40, 'action' => 'remove'], $this->contextIn(self::DRAFT)),
                ),
            );
        } finally {
            ChangesAKeptReferenceDraftHook::$row            = 0;
            ChangesAKeptReferenceDraftHook::$connectionPool = null;
        }

        self::assertTrue($result->isError, $result->content);
        self::assertSame(ChangesAKeptReferenceDraftHook::VALUE, $this->row('sys_file_reference', $kept)['alternative'] ?? null, 'positive control: the hook changed the kept draft');
        self::assertStringContainsString(sprintf('sys_file_reference [%d]', $kept), $result->content);
        self::assertStringContainsString('alternative', $result->content);
        self::assertStringNotContainsString('Draft alt', $result->content);
        self::assertStringNotContainsString(ChangesAKeptReferenceDraftHook::VALUE, $result->content);
    }

    /**
     * A file reference moved on its own in the workspace with core's `move`
     * command — the element did not move — has a move version too, and a
     * delete by its live uid would discard that move. Refused before the
     * approval is asked, and nothing is written.
     */
    #[Test]
    public function aReferenceMovedOnItsOwnInTheDraftIsRefused(): void
    {
        $move = GeneralUtility::makeInstance(DataHandler::class);
        $move->start([], ['sys_file_reference' => [41 => ['move' => self::PAGE_PROPERTIES_ONLY]]], $this->adminIn(self::DRAFT));
        $move->process_cmdmap();
        self::assertSame([], $move->errorLog);
        self::assertSame(4, (int) ($this->versionOf('sys_file_reference', 41)['t3ver_state'] ?? 0), 'positive control: the reference is moved');
        self::assertNull($this->versionOf('tt_content', self::ELEMENT), 'positive control: the element is not');
        $draft   = $this->draftRows();
        $tool    = $this->tool('replace_file_reference');
        $context = $this->contextIn(self::DRAFT);

        foreach ([['reference' => 41, 'action' => 'remove'], ['reference' => 41, 'action' => 'replace', 'file' => self::OTHER_FILE]] as $call) {
            self::assertStringStartsWith('Refused: file reference [41] was moved in this workspace.', $this->refusal($tool, $call, $context), $call['action']);
            $result = $tool->execute($call, $context);
            self::assertTrue($result->isError, $result->content);
            self::assertSame($draft, $this->draftRows(), $call['action'] . "\n" . $this->dump());
        }
    }

    /**
     * The translated element that carries an overlay of the removed reference
     * is held as an inline child by a record of a table the editor may not
     * change, the way a translated EXT:news record holds its content
     * elements. Core deletes the overlay with the reference, so the call
     * changes what that record holds: refused, as for the element itself
     * (ADR-230), and nothing is written.
     */
    #[Test]
    public function aTranslatedElementHeldByARecordTheEditorMayNotChangeIsRefused(): void
    {
        $this->translatedElementWithItsOverlay();
        $this->letTheEditorsEditContentOn(self::PAGE);
        // Gallery 50 on page 1.
        $this->importFixture('WriterFixtureGallery.csv');
        $this->connectionPool->getConnectionForTable('tt_content')->update('tt_content', ['tx_writerfixture_parent' => 50], ['uid' => self::TRANSLATED_ELEMENT]);
        $context = ToolExecutionContext::fromBackendUser($this->editorInTheDraft());
        $tool    = $this->tool('replace_file_reference');
        $call    = ['reference' => 40, 'action' => 'remove'];
        self::assertStringNotContainsString(self::NOT_PERMITTED, $this->card($tool, $call, $context), 'positive control: without the holding record the editor may');

        $tca = $GLOBALS['TCA'];
        self::assertIsArray($tca);
        $GLOBALS['TCA'] = array_replace_recursive($tca, ['tx_writerfixture_gallery' => ['columns' => ['contents' => [
            'label'  => 'Content elements',
            'config' => ['type' => 'inline', 'foreign_table' => 'tt_content', 'foreign_field' => 'tx_writerfixture_parent'],
        ]]]]);

        try {
            $draft = $this->draftRows();

            self::assertSame(self::NOT_PERMITTED, $this->card($tool, $call, $context));
            self::assertSame(self::NOT_PERMITTED, $tool->execute($call, $context)->content);
            self::assertSame($draft, $this->draftRows(), $this->dump());

            // The gallery is asked, not missed: with its table granted the
            // editor may, so the refusal above is the gallery's.
            $this->connectionPool->getConnectionForTable('be_groups')->update('be_groups', ['tables_modify' => 'pages,tt_content,sys_file_reference,tx_writerfixture_gallery'], ['uid' => 9]);
            self::assertStringNotContainsString(self::NOT_PERMITTED, $this->card($tool, $call, ToolExecutionContext::fromBackendUser($this->editorInTheDraft())), 'positive control: the gallery holds the element');
        } finally {
            $GLOBALS['TCA'] = $tca;
        }
    }

    // ------------------------------------------------------------------ helpers

    /**
     * A site with the three languages of the fixture: core's synchronisation of
     * a translation localises a reference only into a language the page's
     * site declares.
     */
    private function declareSiteLanguages(): void
    {
        $siteDir = $this->instancePath . '/typo3conf/sites/workspace';
        GeneralUtility::mkdir_deep($siteDir);
        file_put_contents($siteDir . '/config.yaml', <<<YAML
            rootPageId: 1
            base: 'http://localhost:59999/'
            languages:
              - languageId: 0
                title: English
                locale: en_US.UTF-8
                base: /
              - languageId: 1
                title: Deutsch
                locale: de_DE.UTF-8
                base: /de/
              - languageId: 2
                title: Français
                locale: fr_FR.UTF-8
                base: /fr/
            YAML);
        $this->getService(SiteConfiguration::class)->resolveAllExistingSites(false);
        $this->getService(CacheManager::class)->getCache('runtime')->remove('sites-root-id-to-identifier');
    }

    /**
     * The live rows as TYPO3 leaves them once its synchronisation has versioned
     * the page's translation in the workspace: 13.4 moves the translation's
     * live image copy to the translation's pid, 14.3 leaves it (ADR-274).
     *
     * @param array<string, list<array<string, mixed>>> $live
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private function liveRowsAfterTranslationVersioning(array $live): array
    {
        if ((new Typo3Version())->getMajorVersion() >= 14) {
            return $live;
        }

        foreach ($live['sys_file_reference'] as $index => $row) {
            if ((int) $row['uid_foreign'] === self::TRANSLATED_PAGE && (int) $row['sys_language_uid'] === 1 && (int) $row['deleted'] === 0) {
                $live['sys_file_reference'][$index]['pid'] = self::TRANSLATED_PAGE;
            }
        }

        return $live;
    }

    /**
     * Runs `$work` with `$hook` registered in the DataHandler hook list
     * `$list`, and puts the configuration back afterwards.
     *
     * @template T
     *
     * @param 'processDatamapClass'|'processCmdmapClass' $list
     * @param Closure(): T                               $work
     *
     * @return T
     */
    private function withHook(string $list, string $hook, Closure $work): mixed
    {
        $before    = is_array($GLOBALS['TYPO3_CONF_VARS'] ?? null) ? $GLOBALS['TYPO3_CONF_VARS'] : [];
        $scOptions = is_array($before['SC_OPTIONS'] ?? null) ? $before['SC_OPTIONS'] : [];
        $tcemain   = is_array($scOptions['t3lib/class.t3lib_tcemain.php'] ?? null) ? $scOptions['t3lib/class.t3lib_tcemain.php'] : [];
        $hooks     = is_array($tcemain[$list] ?? null) ? $tcemain[$list] : [];

        $hooks['nrLlmReplacesReferencesTest']       = $hook;
        $tcemain[$list]                             = $hooks;
        $scOptions['t3lib/class.t3lib_tcemain.php'] = $tcemain;
        $GLOBALS['TYPO3_CONF_VARS']                 = ['SC_OPTIONS' => $scOptions] + $before;

        try {
            return $work();
        } finally {
            $GLOBALS['TYPO3_CONF_VARS'] = $before;
        }
    }

    /**
     * The message of what `$work` throws while a hook fails after the new
     * reference is inserted, or '' where nothing is thrown.
     *
     * @param Closure(): ToolResult $work
     */
    private function thrownBy(Closure $work): string
    {
        try {
            $this->withHook('processDatamapClass', ThrowsAfterANewFileReferenceHook::class, $work);
        } catch (Throwable $throwable) {
            return $throwable->getMessage();
        }

        return '';
    }

    /**
     * A draft of the record in the draft workspace, made as an editor's own
     * save there would make it, before the tool runs.
     */
    private function versionInTheDraft(string $table, int $uid, ToolExecutionContext $context): void
    {
        $user = $context->actingBackendUser();
        self::assertInstanceOf(BackendUserAuthentication::class, $user);
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start([], [$table => [$uid => ['version' => ['action' => 'new', 'label' => 'editor']]]], $user);
        $dataHandler->process_cmdmap();
        self::assertSame([], $dataHandler->errorLog);
        self::assertNotNull($this->versionOf($table, $uid), 'positive control: the draft exists');
    }

    /**
     * Element 20, the translation of element 10, with its overlay 42 of
     * reference 40, in live.
     */
    private function translatedElementWithItsOverlay(): void
    {
        $this->declareSiteLanguages();
        $this->connectionPool->getConnectionForTable('tt_content')->insert('tt_content', [
            'uid'              => self::TRANSLATED_ELEMENT, 'pid' => self::PAGE, 'CType' => 'textmedia', 'header' => 'Übersetzt', 'assets' => 1,
            'sys_language_uid' => 1, 'l18n_parent' => self::ELEMENT, 'sorting' => 2,
        ]);
        $this->connectionPool->getConnectionForTable('sys_file_reference')->insert('sys_file_reference', [
            'uid'              => 42, 'pid' => self::PAGE, 'uid_local' => self::FILE, 'tablenames' => 'tt_content',
            'uid_foreign'      => self::TRANSLATED_ELEMENT, 'fieldname' => 'assets', 'sorting_foreign' => 1,
            'sys_language_uid' => 1, 'l10n_parent' => 40,
        ]);
    }

    /**
     * The editors' group gets CONTENT_EDIT on a page, and the content type
     * of the fixture's element, which `tt_content.CType` asks explicitly
     * (`authMode` explicitAllow).
     */
    private function letTheEditorsEditContentOn(int $page): void
    {
        $this->connectionPool->getConnectionForTable('pages')->update('pages', [
            'perms_groupid' => 9, 'perms_group' => Permission::PAGE_SHOW | Permission::PAGE_EDIT | Permission::CONTENT_EDIT,
        ], ['uid' => $page]);
        $this->connectionPool->getConnectionForTable('be_groups')->update('be_groups', ['explicit_allowdeny' => 'tt_content:CType:textmedia'], ['uid' => 9]);
    }

    /**
     * An alternative text on a reference of the element, saved as a draft in
     * the draft workspace by the tool an editor's chat uses: a draft of the
     * reference without a draft of the element.
     */
    private function alternativeTextDraftOn(int $reference): void
    {
        $alt = $this->tool('set_file_reference_alternative_text')->execute(['reference' => $reference, 'alternative' => 'Draft alt'], $this->contextIn(self::DRAFT));
        self::assertFalse($alt->isError, $alt->content);
        self::assertSame('Draft alt', $this->versionOf('sys_file_reference', $reference)['alternative'] ?? null, 'positive control: the reference has its draft');
        self::assertNull($this->versionOf('tt_content', self::ELEMENT), 'positive control: the element has none');
    }

    /**
     * Every row of the draft workspace in the tables the tools write, by
     * table and uid, with what a take-back has to leave as it found it.
     *
     * @return array<string, array<string, int|string|null>>
     */
    private function draftRows(): array
    {
        $rows = [];
        foreach (['sys_file_reference' => 'uid,uid_local,uid_foreign,tablenames,fieldname,sys_language_uid,l10n_parent,alternative,deleted,t3ver_oid,t3ver_state', 'pages' => 'uid,sys_language_uid,l10n_parent,title,og_image,twitter_image,deleted,t3ver_oid,t3ver_state', 'tt_content' => 'uid,sys_language_uid,l18n_parent,header,assets,deleted,t3ver_oid,t3ver_state'] as $table => $columns) {
            $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
            $queryBuilder->getRestrictions()->removeAll();
            foreach ($queryBuilder->select(...explode(',', $columns))->from($table)->where($queryBuilder->expr()->eq('t3ver_wsid', self::DRAFT))->orderBy('uid')->executeQuery()->fetchAllAssociative() as $row) {
                $typed = ['table' => $table] + array_map($this->typedValue(...), $row);

                $rows[$table . ':' . $typed['uid']] = $typed;
            }
        }

        return $rows;
    }

    /**
     * A stored value as {@see self::draftRows()} compares it: an int where
     * the database gives a number, the text otherwise.
     */
    private function typedValue(mixed $value): int|string|null
    {
        if (is_int($value) || (is_string($value) && ctype_digit($value))) {
            return (int) $value;
        }

        return is_scalar($value) ? (string) $value : null;
    }

    /**
     * Every reference, page and element row, for the message of a failed
     * assertion.
     */
    private function dump(): string
    {
        $out = '';
        foreach (['sys_file_reference' => 'uid,pid,uid_local,uid_foreign,fieldname,sys_language_uid,l10n_parent,sorting_foreign,deleted,t3ver_wsid,t3ver_oid,t3ver_state', 'pages' => 'uid,pid,sys_language_uid,l10n_parent,og_image,deleted,t3ver_wsid,t3ver_oid,t3ver_state', 'tt_content' => 'uid,sys_language_uid,l18n_parent,assets,deleted,t3ver_wsid,t3ver_oid,t3ver_state'] as $table => $columns) {
            $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
            $queryBuilder->getRestrictions()->removeAll();
            foreach ($queryBuilder->select(...explode(',', $columns))->from($table)->orderBy('uid')->executeQuery()->fetchAllAssociative() as $row) {
                $out .= $table . ' ' . json_encode($row) . "\n";
            }
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $call
     */
    private function card(ToolInterface $tool, array $call, ToolExecutionContext $context): string
    {
        self::assertInstanceOf(ToolPreviewInterface::class, $tool);

        return implode("\n", $tool->previewCall($call, $context));
    }

    /**
     * The tool's refusal before approval, or '' where it has none.
     *
     * @param array<string, mixed> $call
     */
    private function refusal(ToolInterface $tool, array $call, ToolExecutionContext $context): string
    {
        self::assertInstanceOf(RefusesBeforeApprovalInterface::class, $tool);

        return $tool->refusalBeforeApproval($call, $context)->content ?? '';
    }

    private function contextIn(int $workspace): ToolExecutionContext
    {
        return ToolExecutionContext::fromBackendUser($this->adminIn($workspace));
    }

    private function adminIn(int $workspace): BackendUserAuthentication
    {
        $admin = $this->setUpBackendUser(1);
        self::assertTrue($admin->setTemporaryWorkspace($workspace));
        self::assertSame($workspace, $admin->workspace, 'positive control: the user is in the workspace');

        return $admin;
    }

    private function editorInTheDraft(): BackendUserAuthentication
    {
        $editor = $this->setUpBackendUser(2);
        self::assertFalse($editor->isAdmin());
        self::assertTrue($editor->setTemporaryWorkspace(self::DRAFT));
        self::assertSame(self::DRAFT, $editor->workspace, 'positive control: the editor works in the draft workspace');

        return $editor;
    }

    private function tool(string $name): ToolInterface
    {
        $registry = $this->get(ToolRegistry::class);
        self::assertInstanceOf(ToolRegistry::class, $registry);
        $tool = $registry->get($name);
        self::assertInstanceOf(ToolInterface::class, $tool);
        (new ToolStateRepository($this->connectionPool))->setEnabled($name, true);

        return $tool;
    }

    private function writtenUid(ToolResult $result): int
    {
        self::assertNotNull($result->writeTarget);

        return $result->writeTarget->uid;
    }

    /**
     * @return array<string, mixed>
     */
    private function row(string $table, int $uid): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll();
        $row = $queryBuilder->select('*')->from($table)->where($queryBuilder->expr()->eq('uid', $uid))->executeQuery()->fetchAssociative();
        self::assertIsArray($row);

        return $row;
    }

    private function rowExists(string $table, int $uid): bool
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll();

        return (int) $queryBuilder->count('uid')->from($table)->where($queryBuilder->expr()->eq('uid', $uid))->executeQuery()->fetchOne() > 0;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function versionOf(string $table, int $uid): ?array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll();
        $row = $queryBuilder->select('*')->from($table)->where(
            $queryBuilder->expr()->eq('t3ver_oid', $uid),
            $queryBuilder->expr()->eq('t3ver_wsid', self::DRAFT),
        )->executeQuery()->fetchAssociative();

        return is_array($row) ? $row : null;
    }

    private function versionCount(string $table, int $uid): int
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll();

        return (int) $queryBuilder->count('uid')->from($table)->where($queryBuilder->expr()->eq('t3ver_oid', $uid))->executeQuery()->fetchOne();
    }

    private function workspaceRowCount(string $table, int $workspace): int
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll();

        return (int) $queryBuilder->count('uid')->from($table)->where($queryBuilder->expr()->eq('t3ver_wsid', $workspace))->executeQuery()->fetchOne();
    }

    /**
     * The files a parent's field shows in the draft workspace, in their order
     * there, built from the stored rows independently of the tools: the live
     * references overlaid with their version in the draft (a delete
     * placeholder hides one) and the references new in the draft.
     *
     * @return list<int>
     */
    private function filesShownIn(string $table, int $parent, string $field): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('sys_file_reference');
        $queryBuilder->getRestrictions()->removeAll();

        /** @var list<array<string, mixed>> $rows */
        $rows = $queryBuilder->select('*')->from('sys_file_reference')->where(
            $queryBuilder->expr()->eq('tablenames', $queryBuilder->createNamedParameter($table)),
            $queryBuilder->expr()->eq('fieldname', $queryBuilder->createNamedParameter($field)),
            $queryBuilder->expr()->eq('deleted', 0),
        )->executeQuery()->fetchAllAssociative();

        $shown = [];
        foreach ($rows as $row) {
            $workspace = (int) $row['t3ver_wsid'];
            if ($workspace === 0) {
                $version = $this->draftVersionOf($rows, (int) $row['uid']);
                if ($version !== null && (int) $version['t3ver_state'] === 2) {
                    continue;
                }

                $seen = $version ?? $row;
            } elseif ($workspace === self::DRAFT && (int) $row['t3ver_state'] === 1) {
                $seen = $row;
            } else {
                continue;
            }

            if ((int) $seen['uid_foreign'] !== $parent) {
                continue;
            }

            $shown[] = [(int) $seen['sorting_foreign'], (int) $row['uid'], (int) $seen['uid_local']];
        }

        sort($shown);

        return array_map(static fn (array $entry): int => $entry[2], $shown);
    }

    /**
     * The draft version of the live reference `$liveUid` among `$rows` (the
     * last one, should there be several), or null.
     *
     * @param list<array<string, mixed>> $rows
     *
     * @return array<string, mixed>|null
     */
    private function draftVersionOf(array $rows, int $liveUid): ?array
    {
        $version = null;
        foreach ($rows as $candidate) {
            if ((int) $candidate['t3ver_oid'] === $liveUid && (int) $candidate['t3ver_wsid'] === self::DRAFT) {
                $version = $candidate;
            }
        }

        return $version;
    }

    /**
     * Every live row of the tables the tools write, whole — but the two
     * columns of a live file reference core rewrites when it versions the
     * reference's parent, `tstamp` and `sorting_foreign` (ADR-264).
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private function liveRows(): array
    {
        $rows = [];
        foreach (['pages', 'tt_content', 'sys_file_reference'] as $table) {
            $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
            $queryBuilder->getRestrictions()->removeAll();

            /** @var list<array<string, mixed>> $all */
            $all = $queryBuilder->select('*')->from($table)->where($queryBuilder->expr()->eq('t3ver_wsid', 0))->orderBy('uid')->executeQuery()->fetchAllAssociative();
            if ($table === 'sys_file_reference') {
                $all = array_map(static fn (array $row): array => array_diff_key($row, ['tstamp' => true, 'sorting_foreign' => true]), $all);
            }

            $rows[$table] = $all;
        }

        return $rows;
    }
}
