<?php

// php tests/hardening.php <ERP root>
// Regression tests for P1.1 Database Schema & Model Hardening on SQLite in-memory.
if (PHP_SAPI !== 'cli') {
    exit;
}

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Discuss\Models\AiActionDraft as DiscussAiActionDraft;
use Modules\Discuss\Models\AiJob as DiscussAiJob;
use Modules\Discuss\Models\AttachmentRevocation;
use Modules\Discuss\Models\AuditLog as DiscussAuditLog;
use Modules\Discuss\Models\Channel;
use Modules\Discuss\Models\ChannelMember;
use Modules\Discuss\Models\Message;
use Modules\Discuss\Models\MessageAttachment;
use Modules\Discuss\Models\MessageRevision;
use Modules\Discuss\Models\Notification;
use Modules\Documents\Models\AiJob as DocumentAiJob;
use Modules\Documents\Models\AiSuggestion;
use Modules\Documents\Models\AuditLog as DocumentAuditLog;
use Modules\Documents\Models\Document;
use Modules\Documents\Models\DocumentVersion;
use Modules\Documents\Models\Folder;
use Modules\Documents\Models\MetadataSchema;
use Modules\Documents\Models\MetadataValue;
use Modules\Documents\Models\Permission;
use Modules\Documents\Models\ShareLink;

$root = realpath($argv[1] ?? __DIR__.'/../../PrivateCore/Runtime');
if (! $root || ! is_file($root.'/vendor/autoload.php')) {
    throw new LogicException('Thiếu ERP.Core');
}
chdir($root);
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
if ($app->configurationIsCached()) {
    throw new LogicException('Không dùng cache cấu hình khi test.');
}

$_ENV['CACHE_STORE'] = $_SERVER['CACHE_STORE'] = 'array';
$_ENV['CACHE_PREFIX'] = $_SERVER['CACHE_PREFIX'] = 'dd_harden_';
$_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'testing';

$kernel = $app->make(Kernel::class);
$app->instance('request', Request::create('http://127.0.0.1:8080/'));
$kernel->bootstrap();

config([
    'database.default' => 'dd_harden',
    'database.connections.dd_harden' => [
        'driver' => 'sqlite',
        'database' => ':memory:',
        'foreign_key_constraints' => true,
    ],
    'queue.default' => 'sync',
    'cache.default' => 'array',
    'session.driver' => 'array',
    'app.debug' => false,
]);

if (DB::connection()->getDatabaseName() !== ':memory:' || ! $app->environment('testing')) {
    throw new LogicException('Unsafe test DB');
}

$passed = 0;

function assertTrue(bool $ok, string $label): void
{
    global $passed;
    if (! $ok) {
        throw new RuntimeException("FAIL $label");
    }
    echo ++$passed." OK $label\n";
}

function assertThrows(string $exceptionClass, callable $fn, string $label, ?string $messageFragment = null): void
{
    try {
        $fn();
    } catch (\Throwable $e) {
        if (! $e instanceof $exceptionClass) {
            throw new RuntimeException("FAIL $label: expected $exceptionClass, got ".get_class($e).' ('.$e->getMessage().')');
        }
        if ($messageFragment !== null && ! str_contains($e->getMessage(), $messageFragment)) {
            throw new RuntimeException("FAIL $label: message '{$e->getMessage()}' missing '$messageFragment'");
        }
        assertTrue(true, $label);

        return;
    }
    throw new RuntimeException("FAIL $label: expected $exceptionClass, nothing thrown");
}

function runFreshSchema(): void
{
    DB::purge('dd_harden');
    DB::reconnect('dd_harden');
    if (Artisan::call('migrate', ['--force' => true]) !== 0) {
        throw new RuntimeException(Artisan::output());
    }
}

// =========================================================================
// 1. Pre-flight data validation on hardening migrations
// =========================================================================
runFreshSchema();

// Roll back only the two hardening migrations to simulate pre-P1.1 database state
$hardenDiscuss = require $root.'/Modules/Discuss/Database/Migrations/2026_12_29_000001_harden_discuss_schema.php';
$hardenDocuments = require $root.'/Modules/Documents/Database/Migrations/2026_12_29_000002_harden_documents_schema.php';

$hardenDocuments->down();
$hardenDiscuss->down();

assertTrue(! Schema::hasColumn('doc_folders', 'parent_scope_id'), 'rollback removed parent_scope_id');

// 1a. Pre-flight rejects duplicate root folders for same owner
DB::table('doc_folders')->insert([
    ['code' => 'f1', 'parent_id' => null, 'name' => 'RootDup', 'owner_id' => 10, 'created_at' => now(), 'updated_at' => now()],
    ['code' => 'f2', 'parent_id' => null, 'name' => 'RootDup', 'owner_id' => 10, 'created_at' => now(), 'updated_at' => now()],
]);
assertThrows(\RuntimeException::class, fn () => $hardenDocuments->up(), 'preflight rejects duplicate root folders for same owner', 'duplicate folder names');
DB::table('doc_folders')->where('code', 'f2')->delete();

// 1b. Pre-flight rejects dangling current_version_id on doc_documents
$validFolderId = DB::table('doc_folders')->where('code', 'f1')->value('id');
$badDocId = DB::table('doc_documents')->insertGetId([
    'code' => 'doc-bad', 'folder_id' => $validFolderId, 'title' => 'Bad Current',
    'current_version_id' => 999999, 'owner_id' => 10, 'created_at' => now(), 'updated_at' => now(),
]);
assertThrows(\RuntimeException::class, fn () => $hardenDocuments->up(), 'preflight rejects invalid current_version_id', 'invalid current_version_id');
DB::table('doc_documents')->where('id', $badDocId)->update(['current_version_id' => null]);

// 1c. Pre-flight rejects cross-channel reply_to_id on dsc_messages
$ch1 = DB::table('dsc_channels')->insertGetId(['slug' => 'ch-1', 'name' => 'C1', 'owner_id' => 1, 'created_at' => now(), 'updated_at' => now()]);
$ch2 = DB::table('dsc_channels')->insertGetId(['slug' => 'ch-2', 'name' => 'C2', 'owner_id' => 1, 'created_at' => now(), 'updated_at' => now()]);
$msg1 = DB::table('dsc_messages')->insertGetId([
    'code' => 'm1', 'channel_id' => $ch1, 'author_id' => 1, 'client_req_id' => (string) Str::uuid(),
    'body' => 'hello', 'sent_at' => now(), 'created_at' => now(), 'updated_at' => now(),
]);
$msgCross = DB::table('dsc_messages')->insertGetId([
    'code' => 'm2', 'channel_id' => $ch2, 'author_id' => 1, 'reply_to_id' => $msg1,
    'client_req_id' => (string) Str::uuid(), 'body' => 'cross', 'sent_at' => now(), 'created_at' => now(), 'updated_at' => now(),
]);
assertThrows(\RuntimeException::class, fn () => $hardenDiscuss->up(), 'preflight rejects cross-channel reply_to_id', 'cross-channel reply_to_id');
DB::table('dsc_messages')->where('id', $msgCross)->delete();

// 1d. Valid existing data migrates cleanly and preserves rows across up -> down -> up
$hardenDiscuss->up();
$hardenDocuments->up();
assertTrue(DB::table('doc_folders')->where('id', $validFolderId)->value('parent_scope_id') == 0, 'backfill sets parent_scope_id=0 for root folder');
assertTrue(DB::table('doc_documents')->where('id', $badDocId)->exists(), 'existing document preserved after hardening up');

$hardenDocuments->down();
$hardenDiscuss->down();
assertTrue(DB::table('doc_folders')->where('id', $validFolderId)->exists(), 'existing folder preserved after rollback down');
assertTrue(DB::table('doc_documents')->where('id', $badDocId)->exists(), 'existing document preserved after rollback down');

$hardenDiscuss->up();
$hardenDocuments->up();
assertTrue(Schema::hasColumn('doc_folders', 'parent_scope_id'), 're-applying hardening migrations succeeds');

// =========================================================================
// 2. Schema Constraints (Fresh SQLite :memory: DB)
// =========================================================================
runFreshSchema();

// 2a. Root folder uniqueness scoped by owner_id
$rootA = Folder::forceCreate(['code' => 'r-a', 'parent_id' => null, 'name' => 'SharedRootName', 'owner_id' => 1, 'depth' => 0]);
assertTrue($rootA->parent_scope_id === 0, 'Folder::saving syncs parent_scope_id=0 for root');

$rootB = Folder::forceCreate(['code' => 'r-b', 'parent_id' => null, 'name' => 'SharedRootName', 'owner_id' => 2, 'depth' => 0]);
assertTrue($rootB->id !== $rootA->id && $rootB->parent_scope_id === 0, 'different owners can share same root folder name');

assertThrows(QueryException::class, function () {
    Folder::forceCreate(['code' => 'r-a-dup', 'parent_id' => null, 'name' => 'SharedRootName', 'owner_id' => 1, 'depth' => 0]);
}, 'same owner duplicate root folder blocked at DB level');

// Raw DB insert without parent_scope_id also blocked for same owner root
assertThrows(QueryException::class, function () {
    DB::table('doc_folders')->insert([
        'code' => 'r-a-raw', 'parent_id' => null, 'name' => 'SharedRootName',
        'owner_id' => 1, 'created_at' => now(), 'updated_at' => now(),
    ]);
}, 'raw DB duplicate root folder for same owner blocked via default(0)');

// 2b. Child folder parent_scope_id sync + parent_id RESTRICT on delete
$childA = Folder::forceCreate(['code' => 'c-a', 'parent_id' => $rootA->id, 'name' => 'Child', 'owner_id' => 1, 'depth' => 1]);
assertTrue($childA->parent_scope_id === $rootA->id, 'Folder::saving syncs parent_scope_id=parent_id for child');

assertThrows(QueryException::class, function () use ($rootA) {
    Folder::forceCreate(['code' => 'c-a-dup', 'parent_id' => $rootA->id, 'name' => 'Child', 'owner_id' => 1, 'depth' => 1]);
}, 'duplicate child folder under same parent blocked at DB level');

assertThrows(QueryException::class, function () use ($rootA) {
    DB::table('doc_folders')->where('id', $rootA->id)->delete();
}, 'doc_folders.parent_id RESTRICT blocks deleting parent with children');
assertTrue(DB::table('doc_folders')->where('id', $childA->id)->value('parent_id') == $rootA->id, 'child parent_id untouched after failed parent delete');

// 2c. doc_documents.current_version_id FK & nullOnDelete
$doc = Document::forceCreate(['code' => 'd-1', 'folder_id' => $childA->id, 'title' => 'Doc 1', 'owner_id' => 1]);
assertThrows(QueryException::class, function () use ($doc) {
    DB::table('doc_documents')->where('id', $doc->id)->update(['current_version_id' => 999999]);
}, 'doc_documents.current_version_id FK rejects non-existent version');

$ver = DocumentVersion::forceCreate([
    'document_id' => $doc->id, 'version_no' => 1, 'original_filename' => 'a.txt',
    'storage_path' => 'documents/a.txt', 'mime_type' => 'text/plain', 'size_bytes' => 5,
    'sha256' => str_repeat('a', 64), 'client_req_id' => (string) Str::uuid(), 'created_by' => 1,
]);
assertTrue($ver->created_at !== null, 'DocumentVersion auto-populates created_at');
$doc->forceFill(['current_version_id' => $ver->id])->save();
DB::table('doc_versions')->where('id', $ver->id)->delete();
assertTrue(DB::table('doc_documents')->where('id', $doc->id)->value('current_version_id') === null, 'deleting version sets current_version_id to null');

// 2d. doc_metadata_values FK + unique (version_id, schema_id, field_key)
$ver2 = DocumentVersion::forceCreate([
    'document_id' => $doc->id, 'version_no' => 2, 'original_filename' => 'b.txt',
    'storage_path' => 'documents/b.txt', 'mime_type' => 'text/plain', 'size_bytes' => 5,
    'sha256' => str_repeat('b', 64), 'client_req_id' => (string) Str::uuid(), 'created_by' => 1,
]);
$schema = MetadataSchema::forceCreate(['code' => 'inv-v1', 'name' => 'Invoice', 'fields_json' => ['total' => 'number']]);

assertThrows(QueryException::class, function () use ($doc, $ver2, $schema) {
    MetadataValue::forceCreate([
        'document_id' => $doc->id, 'version_id' => $ver2->id, 'schema_id' => $schema->id,
        'field_key' => 'total', 'value_type' => 'number', 'ai_suggestion_id' => 999999,
    ]);
}, 'doc_metadata_values.ai_suggestion_id FK rejects non-existent suggestion');

MetadataValue::forceCreate([
    'document_id' => $doc->id, 'version_id' => $ver2->id, 'schema_id' => $schema->id,
    'field_key' => 'total', 'value_type' => 'number', 'value_json' => ['v' => 100],
]);
assertThrows(QueryException::class, function () use ($doc, $ver2, $schema) {
    MetadataValue::forceCreate([
        'document_id' => $doc->id, 'version_id' => $ver2->id, 'schema_id' => $schema->id,
        'field_key' => 'total', 'value_type' => 'number', 'value_json' => ['v' => 200],
    ]);
}, 'uq_doc_meta_ver_sch_fld rejects duplicate metadata value');

// =========================================================================
// 3. Auto-Timestamps on $timestamps=false Models & Message::sent_at
// =========================================================================
$channel = Channel::forceCreate(['slug' => 'ts-ch', 'name' => 'TS', 'owner_id' => 1]);
$member = ChannelMember::forceCreate(['channel_id' => $channel->id, 'user_id' => 1, 'role' => 'owner']);
assertTrue($member->joined_at !== null, 'ChannelMember auto-populates joined_at');

$msg = Message::forceCreate([
    'code' => 'ts-msg', 'channel_id' => $channel->id, 'author_id' => 1,
    'client_req_id' => (string) Str::uuid(), 'body' => 'hello',
]);
assertTrue($msg->sent_at !== null, 'Message auto-populates sent_at');

$att = MessageAttachment::forceCreate([
    'message_id' => $msg->id, 'channel_id' => $channel->id, 'original_name' => 'x.txt', 'uploaded_by' => 1,
]);
assertTrue($att->created_at !== null, 'MessageAttachment auto-populates created_at');

$rev = AttachmentRevocation::forceCreate([
    'attachment_id' => $att->id, 'user_id' => 2, 'revoked_by' => 1,
]);
assertTrue($rev->revoked_at !== null, 'AttachmentRevocation auto-populates revoked_at');

$ntf = Notification::forceCreate([
    'event_key' => 'evt-1', 'user_id' => 2, 'channel_id' => $channel->id, 'kind' => 'mention',
]);
assertTrue($ntf->created_at !== null, 'Notification auto-populates created_at');

$shareLink = ShareLink::forceCreate([
    'document_id' => $doc->id, 'token_hash' => str_repeat('c', 64), 'allowed_actions' => ['view'], 'created_by' => 1,
]);
assertTrue($shareLink->created_at !== null, 'ShareLink auto-populates created_at');

// =========================================================================
// 4. Immutability of AuditLog (Discuss & Documents) and MessageRevision
// =========================================================================
$mrev = MessageRevision::forceCreate([
    'message_id' => $msg->id, 'edit_version' => 1, 'body_snapshot' => 'orig', 'action' => 'edit', 'acted_by' => 1,
]);
assertTrue($mrev->created_at !== null, 'MessageRevision auto-populates created_at');
assertThrows(\LogicException::class, fn () => $mrev->forceFill(['body_snapshot' => 'tampered'])->save(), 'MessageRevision blocks update');
assertThrows(\LogicException::class, fn () => $mrev->delete(), 'MessageRevision blocks delete');
assertTrue(DB::table('dsc_message_revisions')->where('id', $mrev->id)->value('body_snapshot') === 'orig', 'MessageRevision unchanged in DB');

$dAudit = DiscussAuditLog::forceCreate([
    'actor_id' => 1, 'entity_type' => 'channel', 'entity_id' => $channel->id, 'action' => 'create',
]);
assertTrue($dAudit->created_at !== null, 'Discuss AuditLog auto-populates created_at');
assertThrows(\LogicException::class, fn () => $dAudit->forceFill(['action' => 'tampered'])->save(), 'Discuss AuditLog blocks update');
assertThrows(\LogicException::class, fn () => $dAudit->delete(), 'Discuss AuditLog blocks delete');
assertTrue(DB::table('dsc_audit_logs')->where('id', $dAudit->id)->value('action') === 'create', 'Discuss AuditLog unchanged in DB');

$docAudit = DocumentAuditLog::forceCreate([
    'actor_id' => 1, 'entity_type' => 'document', 'entity_id' => $doc->id, 'action' => 'upload',
]);
assertTrue($docAudit->created_at !== null, 'Documents AuditLog auto-populates created_at');
assertThrows(\LogicException::class, fn () => $docAudit->forceFill(['action' => 'tampered'])->save(), 'Documents AuditLog blocks update');
assertThrows(\LogicException::class, fn () => $docAudit->delete(), 'Documents AuditLog blocks delete');
assertTrue(DB::table('doc_audit_logs')->where('id', $docAudit->id)->value('action') === 'upload', 'Documents AuditLog unchanged in DB');

// =========================================================================
// 5. Mass Assignment Hardening
// =========================================================================
$channelMass = (new Channel)->fill([
    'name' => 'Safe', 'owner_id' => 999, 'status' => 'archived', 'row_version' => 99, 'archived_by' => 999,
]);
assertTrue(
    $channelMass->name === 'Safe'
    && $channelMass->owner_id === null
    && $channelMass->status === null
    && $channelMass->row_version === null
    && $channelMass->archived_by === null,
    'Channel blocks mass assignment of owner_id/status/row_version/archived_by'
);

$docMass = (new Document)->fill([
    'title' => 'Safe Doc', 'owner_id' => 999, 'retention_hold' => true, 'current_version_id' => 123, 'status' => 'trashed', 'row_version' => 77,
]);
assertTrue(
    $docMass->title === 'Safe Doc'
    && $docMass->owner_id === null
    && $docMass->retention_hold === null
    && $docMass->current_version_id === null
    && $docMass->status === null
    && $docMass->row_version === null,
    'Document blocks mass assignment of owner_id/retention_hold/current_version_id/status/row_version'
);

$folderMass = (new Folder)->fill([
    'name' => 'Safe Folder', 'owner_id' => 999, 'depth' => 99, 'status' => 'trashed', 'parent_scope_id' => 999, 'code' => 'hacked',
]);
assertTrue(
    $folderMass->name === 'Safe Folder'
    && $folderMass->owner_id === null
    && $folderMass->depth === null
    && $folderMass->status === null
    && $folderMass->parent_scope_id === null
    && $folderMass->code === null,
    'Folder blocks mass assignment of owner_id/depth/status/parent_scope_id/code'
);

$permMass = (new Permission)->fill([
    'resource_id' => 1, 'subject_id' => '999', 'actions_json' => ['delete'], 'granted_by' => 999, 'revoked_at' => now(),
]);
assertTrue(
    $permMass->resource_id === null
    && $permMass->subject_id === null
    && $permMass->actions_json === null
    && $permMass->granted_by === null
    && $permMass->revoked_at === null,
    'Permission blocks mass assignment of resource/subject/actions_json/granted_by/revoked_at'
);

assertThrows(MassAssignmentException::class, function () {
    (new DocumentAiJob)->fill(['status' => 'succeeded', 'requested_by' => 999, 'output_payload' => ['x' => 1]]);
}, 'Documents AiJob rejects mass assignment with MassAssignmentException');

assertThrows(MassAssignmentException::class, function () {
    (new DiscussAuditLog)->fill(['action' => 'tamper']);
}, 'Discuss AuditLog rejects mass assignment with MassAssignmentException');

assertThrows(MassAssignmentException::class, function () {
    (new DocumentAuditLog)->fill(['action' => 'tamper']);
}, 'Documents AuditLog rejects mass assignment with MassAssignmentException');

assertThrows(MassAssignmentException::class, function () {
    (new MessageRevision)->fill(['body_snapshot' => 'tamper']);
}, 'MessageRevision rejects mass assignment with MassAssignmentException');

$discussAiDraftMass = (new DiscussAiActionDraft)->fill([
    'title' => 'Draft', 'decision_status' => 'accepted', 'decided_by' => 999, 'owner_id' => 999,
]);
assertTrue(
    $discussAiDraftMass->title === 'Draft'
    && $discussAiDraftMass->decision_status === null
    && $discussAiDraftMass->decided_by === null
    && $discussAiDraftMass->owner_id === null,
    'Discuss AiActionDraft blocks mass assignment of decision_status/decided_by/owner_id'
);

$docAiSugMass = (new AiSuggestion)->fill([
    'decision_reason' => 'ok', 'decision_status' => 'accepted', 'decided_by' => 999,
]);
assertTrue(
    $docAiSugMass->decision_reason === 'ok'
    && $docAiSugMass->decision_status === null
    && $docAiSugMass->decided_by === null,
    'Documents AiSuggestion blocks mass assignment of decision_status/decided_by'
);

$discussAiJobMass = (new DiscussAiJob)->fill(['status' => 'succeeded', 'requested_by' => 999]);
assertTrue($discussAiJobMass->status === null && $discussAiJobMass->requested_by === null, 'Discuss AiJob blocks mass assignment of status/requested_by');

echo "PASS hardening ($passed)\n";
