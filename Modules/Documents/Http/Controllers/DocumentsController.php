<?php

namespace Modules\Documents\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Documents\Enums\AiTaskCode;
use Modules\Documents\Models\AiJob;
use Modules\Documents\Models\AiSuggestion;
use Modules\Documents\Models\Document;
use Modules\Documents\Models\DocumentVersion;
use Modules\Documents\Models\Folder;
use Modules\Documents\Models\MetadataSchema;
use Modules\Documents\Models\MetadataValue;
use Modules\Documents\Models\Permission;
use Modules\Documents\Models\ShareLink;
use Modules\Documents\Services\BulkDocumentService;
use Modules\Documents\Services\DocumentAccessService;
use Modules\Documents\Services\DocumentAiService;
use Modules\Documents\Services\DocumentService;
use Modules\Documents\Services\DocxTextExtractor;
use Modules\Documents\Services\FolderService;
use Modules\Documents\Services\MarkdownSanitizerService;
use Modules\Documents\Services\MetadataService;
use Modules\Documents\Services\SafeMarkdownRenderer;
use Modules\Documents\Services\StorageQuotaService;
use Modules\Documents\Services\TagService;

final class DocumentsController
{
    public function __construct(
        private readonly FolderService $folderService,
        private readonly DocumentService $documentService,
        private readonly DocumentAccessService $access,
        private readonly SafeMarkdownRenderer $markdown,
        private readonly MarkdownSanitizerService $sanitizer,
        private readonly DocxTextExtractor $docx,
        private readonly MetadataService $metadata,
        private readonly DocumentAiService $ai,
        private readonly StorageQuotaService $quota,
        private readonly TagService $tags,
        private readonly BulkDocumentService $bulkService,
    ) {}

    private function ownedFoldersQuery()
    {
        return Folder::where('owner_id', auth()->id())->where('status', 'active');
    }

    private function grants()
    {
        return $this->access->activeGrants('document');
    }

    private function visible(string $action = 'view')
    {
        return $this->access->visibleDocumentsQuery((int) auth()->id(), $action);
    }

    private function owned(Request $r, bool $archived = false, ?array $allowedStatuses = null): Document
    {
        $doc = Document::where('owner_id', auth()->id())->lockForUpdate()->findOrFail($r->integer('document'));
        $allowed = $allowedStatuses ?? ($archived ? ['active', 'archived'] : ['active']);
        abort_unless(in_array($doc->status->value, $allowed, true), 409);

        return $doc;
    }

    private function assertRowVersion(Request $r, Document|Folder $model): void
    {
        $expected = $r->filled('expected_row_version')
            ? $r->integer('expected_row_version')
            : ($r->filled('row_version') ? $r->integer('row_version') : null);
        if ($expected !== null && $expected !== (int) $model->row_version) {
            abort(409, 'Dữ liệu đã thay đổi, vui lòng tải lại trang.');
        }
    }

    private function audit(string $type, int $id, string $action, array $details = [], ?array $before = null, ?string $reason = null): void
    {
        DB::table('doc_audit_logs')->insert([
            'entity_type' => $type,
            'entity_id' => $id,
            'actor_id' => auth()->id(),
            'action' => $action,
            'before_state' => $before !== null ? json_encode($before) : null,
            'after_state' => json_encode($details),
            'reason' => $reason,
            'created_at' => now(),
        ]);
    }

    private function isUniqueVersionConflict(\Illuminate\Database\QueryException $e): bool
    {
        $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
        $message = $e->getMessage();

        return in_array($sqlState, ['23000', '23505', '23001'], true)
            && (str_contains($message, 'doc_versions') || str_contains($message, 'uq_doc_ver'));
    }

    private function open(int $id)
    {
        return to_route('modules.documents.index', ['document' => $id]);
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }

    /**
     * @return list<string>
     */
    private function parseGrantActions(mixed $raw): array
    {
        if ($raw === null || $raw === '' || $raw === []) {
            return ['view', 'download'];
        }

        if (is_string($raw)) {
            $parsed = array_values(array_filter(array_map('trim', explode(',', $raw)), fn ($v) => $v !== ''));
        } elseif (is_array($raw)) {
            $parsed = [];
            foreach ($raw as $item) {
                if (! is_string($item)) {
                    throw ValidationException::withMessages(['actions' => 'Quyền truy cập không hợp lệ.']);
                }
                $trimmed = trim($item);
                if ($trimmed !== '') {
                    $parsed[] = $trimmed;
                }
            }
        } else {
            throw ValidationException::withMessages(['actions' => 'Quyền truy cập không hợp lệ.']);
        }

        $allowed = ['view', 'download', 'upload', 'share', 'manage'];
        $actions = array_values(array_unique($parsed));
        if ($actions === [] || array_diff($actions, $allowed) !== []) {
            throw ValidationException::withMessages(['actions' => 'Quyền truy cập chỉ hỗ trợ view, download, upload, share, manage.']);
        }

        $ordered = [];
        foreach ($allowed as $a) {
            if (in_array($a, $actions, true)) {
                $ordered[] = $a;
            }
        }

        return $ordered;
    }

    private function formatGrantRows(iterable $grants): \Illuminate\Support\Collection
    {
        $grantList = collect($grants);
        $userIds = $grantList
            ->filter(fn ($g) => $g->subject_type->value === 'user')
            ->pluck('subject_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();
        $emails = $userIds->isNotEmpty()
            ? User::whereIn('id', $userIds)->pluck('email', 'id')
            : collect();

        return $grantList->map(function ($g) use ($emails) {
            $type = $g->subject_type->value;
            $sid = (string) $g->subject_id;
            $label = $type === 'user' ? ($emails->get((int) $sid) ?? ('User #'.$sid)) : ('Vai trò: '.$sid);

            return [
                'id' => (int) $g->id,
                'subject_type' => $type,
                'subject_id' => $sid,
                'label' => $label,
                'actions' => is_array($g->actions_json) ? $g->actions_json : [],
                'expires_at' => $g->expires_at,
            ];
        })->values();
    }

    public function index(Request $r)
    {
        $r->validate([
            'q' => 'nullable|string|max:150',
            'scope' => 'nullable|in:archived,shared,trash,trashed,starred,recent',
            'layout' => 'nullable|in:list,grid',
            'folder' => 'nullable|integer',
            'doc_type' => 'nullable|string|max:64',
            'ext' => 'nullable|in:pdf,docx,md,txt,csv,json,img',
            'tag' => 'nullable|string|max:80',
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date',
            'creator' => 'nullable|string|max:120',
            'sort' => 'nullable|in:updated_desc,updated_asc,title_asc,title_desc',
            'in_content' => 'nullable|boolean',
            'view' => 'nullable|in:preview,source,diff',
        ]);

        $userId = (int) auth()->id();
        $scope = (string) ($r->input('scope') ?? '');
        $layout = in_array($r->input('layout'), ['grid', 'list'], true) ? (string) $r->input('layout') : 'list';
        $archived = $scope === 'archived';
        $trashed = in_array($scope, ['trash', 'trashed'], true);

        $favoriteIds = DB::table('doc_favorites')
            ->where('user_id', $userId)
            ->pluck('document_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $allFolders = Folder::where('status', 'active')->orderBy('name')->get();
        $ownedFolders = $allFolders->filter(fn ($f) => (int) $f->owner_id === $userId)->keyBy('id');
        $sharedFolderIds = $this->access->visibleFolderIdsForUser($userId, 'view');
        $sharedFolderMap = array_flip($sharedFolderIds);
        $sharedFolders = $sharedFolderIds !== []
            ? $allFolders->filter(fn ($f) => isset($sharedFolderMap[(int) $f->id]) && (int) $f->owner_id !== $userId)->keyBy('id')
            : collect();
        $folders = $ownedFolders->union($sharedFolders)->sortBy('name');

        $folder = $r->filled('folder') ? ($ownedFolders->get($r->integer('folder')) ?? $sharedFolders->get($r->integer('folder'))) : null;
        abort_if($r->filled('folder') && ! $folder, 404);
        $folderOwner = $folder && (int) $folder->owner_id === $userId;

        $folderGrantRows = $folderOwner
            ? $this->formatGrantRows($this->access->activeGrants('folder')->where('resource_id', $folder->id)->orderBy('subject_type')->orderBy('subject_id')->get())
            : collect();
        $folderShared = $folderOwner
            ? User::whereIn('id', $this->access->activeGrants('folder', 'user')->where('resource_id', $folder->id)->pluck('subject_id'))->pluck('email', 'id')
            : collect();
        $folderPermissions = $folderOwner
            ? $this->access->activeGrants('folder')->where('resource_id', $folder->id)->get()
            : collect();

        $query = $archived
            ? Document::where(['status' => 'archived', 'owner_id' => $userId])
            : ($trashed
                ? Document::where('owner_id', $userId)->whereIn('status', ['trashed', 'pending_purge'])
                : $this->visible());

        $tagsAvailable = $this->tags->isAvailable();
        $quotaSummary = $this->quota->summaryForUser($userId);
        $availableTags = $tagsAvailable
            ? DB::table('doc_tags')->where('owner_id', $userId)->orderBy('name')->get(['id', 'name', 'slug', 'color'])
            : collect();
        $withRelations = ['currentVersion', 'folder'];
        if ($tagsAvailable) {
            $withRelations[] = 'tags';
        }
        $sortKey = (string) ($r->input('sort') ?? 'updated_desc');
        $extFilter = (string) ($r->input('ext') ?? '');
        $tagFilter = trim((string) ($r->input('tag') ?? ''));
        $creatorFilter = trim((string) ($r->input('creator') ?? ''));
        $dateFrom = $r->filled('date_from') ? Carbon::parse((string) $r->input('date_from'))->startOfDay() : null;
        $dateTo = $r->filled('date_to') ? Carbon::parse((string) $r->input('date_to'))->endOfDay() : null;
        $inContent = $r->boolean('in_content');

        $documents = $query
            ->with($withRelations)
            ->when($scope === 'shared', fn ($q) => $q->where('owner_id', '!=', $userId))
            ->when($scope === 'starred', fn ($q) => $favoriteIds !== [] ? $q->whereIn('id', $favoriteIds) : $q->whereRaw('1 = 0'))
            ->when($folder, fn ($q) => $q->where('folder_id', $folder->id))
            ->when($r->filled('doc_type'), fn ($q) => $q->where('doc_type_code', $r->string('doc_type')->toString()))
            ->when($extFilter !== '', function ($q) use ($extFilter) {
                $exts = $extFilter === 'img' ? ['png', 'jpg', 'jpeg'] : [$extFilter];
                $q->whereHas('currentVersion', function ($vq) use ($exts) {
                    $vq->where(function ($sub) use ($exts) {
                        foreach ($exts as $ex) {
                            $sub->orWhereRaw("LOWER(original_filename) LIKE ? ESCAPE '!'", ['%.'.$ex]);
                        }
                    });
                });
            })
            ->when($tagsAvailable && $tagFilter !== '', fn ($q) => $q->whereHas('tags', fn ($tq) => $tq->where('slug', $tagFilter)))
            ->when($dateFrom, fn ($q) => $q->where('updated_at', '>=', $dateFrom))
            ->when($dateTo, fn ($q) => $q->where('updated_at', '<=', $dateTo))
            ->when($creatorFilter !== '', function ($q) use ($creatorFilter) {
                $like = '%'.$this->escapeLike(mb_strtolower($creatorFilter)).'%';
                $ownerIds = User::query()
                    ->whereRaw("LOWER(email) LIKE ? ESCAPE '!'", [$like])
                    ->orWhereRaw("LOWER(name) LIKE ? ESCAPE '!'", [$like])
                    ->pluck('id');
                $q->whereIn('owner_id', $ownerIds->isNotEmpty() ? $ownerIds : [-1]);
            })
            ->when($r->filled('q'), function ($q) use ($r, $inContent) {
                $rawTerm = (string) $r->q;
                $like = '%'.$this->escapeLike($rawTerm).'%';
                $q->where(function ($sub) use ($like, $rawTerm, $inContent) {
                    $sub->whereRaw("title LIKE ? ESCAPE '!'", [$like])
                        ->orWhereRaw("code LIKE ? ESCAPE '!'", [$like])
                        ->orWhereRaw("doc_type_code LIKE ? ESCAPE '!'", [$like])
                        ->orWhereHas('currentVersion', fn ($vq) => $vq->whereRaw("original_filename LIKE ? ESCAPE '!'", [$like]));
                    if ($inContent) {
                        $sub->orWhereHas('metadataValues', fn ($mq) => $mq->whereRaw("value_json LIKE ? ESCAPE '!'", [$like]));
                        // Match bounded streamed text previews for currently visible documents only (never loads whole huge files into RAM)
                        $candIds = $this->visible()->with('currentVersion')->limit(120)->get()
                            ->filter(function ($cand) use ($rawTerm) {
                                $txt = $this->documentService->readPreviewBounded($cand->currentVersion, 8000);

                                return $txt !== null && mb_stripos($txt, $rawTerm) !== false;
                            })
                            ->pluck('id')
                            ->all();
                        if ($candIds !== []) {
                            $sub->orWhereIn('id', $candIds);
                        }
                    }
                });
            })
            ->when($sortKey === 'updated_asc', fn ($q) => $q->orderBy('updated_at', 'asc'))
            ->when($sortKey === 'title_asc', fn ($q) => $q->orderBy('title', 'asc'))
            ->when($sortKey === 'title_desc', fn ($q) => $q->orderBy('title', 'desc'))
            ->when($sortKey === 'updated_desc', fn ($q) => $q->latest('updated_at'))
            ->simplePaginate(30)
            ->withQueryString();

        $visibleCounts = $this->visible()
            ->selectRaw('COUNT(*) as total, SUM(CASE WHEN owner_id != ? THEN 1 ELSE 0 END) as shared', [$userId])
            ->first();
        $ownedStatusCounts = Document::where('owner_id', $userId)
            ->whereIn('status', ['archived', 'trashed', 'pending_purge'])
            ->selectRaw('status, COUNT(*) as cnt')
            ->groupBy('status')
            ->pluck('cnt', 'status');
        $starredCount = $favoriteIds !== [] ? (int) $this->visible()->whereIn('id', $favoriteIds)->count() : 0;
        $counts = [
            'all' => (int) ($visibleCounts->total ?? 0),
            'shared' => (int) ($visibleCounts->shared ?? 0),
            'starred' => $starredCount,
            'recent' => min(30, (int) ($visibleCounts->total ?? 0)),
            'archived' => (int) ($ownedStatusCounts['archived'] ?? 0),
            'trashed' => (int) (($ownedStatusCounts['trashed'] ?? 0) + ($ownedStatusCounts['pending_purge'] ?? 0)),
        ];

        $document = $r->filled('document') ? $this->visible()->findOrFail($r->integer('document')) : null;
        if ($document && $folders->has($document->folder_id)) {
            $document->setRelation('folder', $folders->get($document->folder_id));
        }
        $versions = $document ? $document->versions()->latest('version_no')->get()->keyBy('id') : collect();
        $selected = $document ? $versions->get($r->integer('version') ?: $document->current_version_id) : null;
        abort_if($document && ! $selected, 404);

        $previewLimit = (int) config('documents.documents.preview_char_limit', 16000);
        $preview = $this->documentService->readPreviewBounded($selected, $previewLimit);
        $currentVersion = $document ? $versions->get($document->current_version_id) : null;
        $compare = $document && $selected && $currentVersion && $selected->id != $currentVersion->id
            ? $this->documentService->readPreviewBounded($currentVersion, $previewLimit)
            : null;

        // Always render Markdown through SafeMarkdownRenderer (blocks <img> trackers & XSS)
        $renderedPreview = $preview !== null && SafeMarkdownRenderer::isMarkdownVersion($selected)
            ? $this->markdown->render($preview)
            : null;
        $renderedCompare = $compare !== null && SafeMarkdownRenderer::isMarkdownVersion($currentVersion)
            ? $this->markdown->render($compare)
            : null;

        $numberedLines = $preview !== null ? $this->sanitizer->renderNumberedLines($preview) : [];
        $diffRows = ($preview !== null && $compare !== null) ? $this->sanitizer->diffLines($preview, $compare) : [];

        $owner = $document && (int) $document->owner_id === $userId;
        $canManage = $document && ($owner || $this->access->canOnDocument($userId, $document, 'manage'));
        $canShare = $document && ($owner || $this->access->canOnDocument($userId, $document, 'share'));
        $canUpload = $document && $this->access->canUploadVersion($userId, (int) $document->id);

        $docPermissions = $owner
            ? $this->grants()->where('resource_id', $document->id)->orderBy('subject_type')->orderBy('subject_id')->get()
            : collect();
        $docGrantRows = $owner ? $this->formatGrantRows($docPermissions) : collect();
        $userIds = $docPermissions
            ->filter(fn ($p) => $p->subject_type->value === 'user')
            ->pluck('subject_id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $sharedUsers = $userIds !== [] ? User::whereIn('id', $userIds)->pluck('email', 'id') : collect();
        $shared = $owner ? $sharedUsers : collect();

        $availableRoles = ($owner || $folderOwner)
            ? DB::table('roles')->where('guard_name', 'web')->orderBy('name')->pluck('name')
            : collect();

        $shareLinks = $owner
            ? $document->shareLinks()
                ->select(Schema::hasColumn('doc_share_links', 'access_count')
                    ? ['id', 'document_id', 'version_id', 'allowed_actions', 'password_hash', 'access_count', 'last_accessed_at', 'expires_at', 'revoked_at', 'created_by', 'created_at']
                    : ['id', 'document_id', 'version_id', 'allowed_actions', 'expires_at', 'revoked_at', 'created_by', 'created_at'])
                ->orderByDesc('id')
                ->limit(25)
                ->get()
            : collect();

        $schemas = $document ? $this->metadata->ensureDefaultSchemas() : collect();
        $activeSchemas = $owner ? $schemas : collect();
        $allSchemas = $owner ? MetadataSchema::orderByDesc('is_active')->orderBy('name')->get() : collect();

        $metadataValues = ($document && $selected && $this->access->canViewVersion($userId, $document->code, (int) $selected->version_no))
            ? MetadataValue::with('schema')
                ->where('document_id', $document->id)
                ->where('version_id', $selected->id)
                ->when(! $owner && ! $canManage, fn ($q) => $q->where('status', 'confirmed'))
                ->orderBy('schema_id')
                ->orderBy('field_key')
                ->get()
            : collect();
        $metadataByKey = $metadataValues->keyBy('field_key');

        $aiJobs = $document
            ? AiJob::where('document_id', $document->id)->latest('id')->limit(12)->get()
            : collect();
        $aiSuggestions = $document
            ? AiSuggestion::with('suggestedFolder')->where('document_id', $document->id)->latest('id')->limit(12)->get()
            : collect();

        $auditLogs = $owner
            ? DB::table('doc_audit_logs')
                ->where('entity_type', 'document')
                ->where('entity_id', $document->id)
                ->orderByDesc('id')
                ->limit(30)
                ->get()
            : collect();
        $auditActors = $auditLogs->isNotEmpty()
            ? User::whereIn('id', $auditLogs->pluck('actor_id')->filter()->unique())->pluck('email', 'id')
            : collect();

        $trashedFolders = $trashed
            ? Folder::where('status', 'trashed')->where('owner_id', $userId)->latest('trashed_at')->get()
            : collect();

        $breadcrumb = [];
        $activeFolder = $document ? $folders->get($document->folder_id) : $folder;
        $cursor = $activeFolder;
        $seen = [];
        while ($cursor && ! isset($seen[$cursor->id])) {
            $seen[$cursor->id] = true;
            array_unshift($breadcrumb, $cursor);
            $cursor = $cursor->parent_id ? $folders->get($cursor->parent_id) : null;
        }

        $viewMode = (string) ($r->input('view') ?? 'preview');

        return view('documents::workspace', compact(
            'folders', 'ownedFolders', 'sharedFolders', 'folder', 'folderOwner', 'folderShared', 'folderGrantRows', 'folderPermissions',
            'documents', 'document', 'versions', 'selected', 'preview', 'compare', 'renderedPreview', 'renderedCompare',
            'numberedLines', 'diffRows', 'owner', 'canManage', 'canShare', 'canUpload',
            'shared', 'sharedUsers', 'docPermissions', 'docGrantRows', 'availableRoles', 'shareLinks',
            'schemas', 'activeSchemas', 'allSchemas', 'metadataValues', 'metadataByKey',
            'aiJobs', 'aiSuggestions', 'auditLogs', 'auditActors', 'trashedFolders',
            'archived', 'trashed', 'scope', 'counts', 'breadcrumb', 'viewMode', 'layout', 'favoriteIds',
            'quotaSummary', 'availableTags', 'tagsAvailable'
        ));
    }

    public function folder(Request $r)
    {
        $r->validate([
            'name' => 'required|string|max:180',
            'parent' => 'nullable|integer',
            'visibility' => 'nullable|in:public,restricted',
            'inherit_acl' => 'nullable|boolean',
        ]);

        $folder = $this->folderService->createFolder((int) auth()->id(), $r->only(['name', 'parent', 'visibility', 'inherit_acl']));

        return to_route('modules.documents.index', ['folder' => $folder->id]);
    }

    public function updateFolder(Request $r, int $id)
    {
        $r->validate([
            'name' => 'required|string|max:180',
            'visibility' => 'nullable|in:public,restricted',
            'inherit_acl' => 'nullable|boolean',
        ]);

        $folder = $this->folderService->updateFolder((int) auth()->id(), $id, [
            'name' => $r->input('name'),
            'visibility' => $r->input('visibility', 'restricted'),
            'inherit_acl' => $r->boolean('inherit_acl'),
        ]);

        return to_route('modules.documents.index', ['folder' => $folder->id])->with('status', 'Đã cập nhật thư mục.');
    }

    public function trashFolder(Request $r, int $id)
    {
        $r->validate(['reason' => 'nullable|string|max:255']);
        $this->folderService->trashFolder((int) auth()->id(), $id, $r->input('reason'));

        return to_route('modules.documents.index', ['scope' => 'trash'])->with('status', 'Đã chuyển thư mục vào thùng rác.');
    }

    public function restoreFolder(int $id)
    {
        $folder = $this->folderService->restoreFolder((int) auth()->id(), $id);

        return to_route('modules.documents.index', ['folder' => $folder->id])->with('status', 'Đã khôi phục thư mục.');
    }

    public function folderAccess(Request $r)
    {
        $r->validate([
            'folder' => 'required|integer',
            'subject_type' => 'nullable|in:user,role',
            'email' => 'nullable|email',
            'role' => 'nullable|string|max:64',
            'actions' => 'nullable',
            'revoke' => 'nullable|integer',
            'revoke_subject_type' => 'nullable|in:user,role',
            'revoke_subject_id' => 'nullable|string|max:64',
            'row_version' => 'nullable|integer',
            'expected_row_version' => 'nullable|integer',
        ]);

        return DB::transaction(function () use ($r) {
            $folder = $this->ownedFoldersQuery()->lockForUpdate()->findOrFail($r->integer('folder'));
            $this->assertRowVersion($r, $folder);
            if ($r->filled('revoke') || ($r->filled('revoke_subject_type') && $r->filled('revoke_subject_id'))) {
                $subType = $r->filled('revoke_subject_type') ? (string) $r->input('revoke_subject_type') : 'user';
                $subId = $r->filled('revoke_subject_id') ? (string) $r->input('revoke_subject_id') : (string) $r->integer('revoke');
                $this->access->activeGrants('folder', $subType)
                    ->where(['resource_id' => $folder->id, 'subject_id' => $subId])
                    ->firstOrFail()
                    ->forceFill(['revoked_at' => now()])
                    ->save();
                $folder->forceFill(['row_version' => (int) $folder->row_version + 1])->save();
                $this->access->forgetRequestCache();
                $this->audit('folder', (int) $folder->id, 'revoke', [
                    'subject_type' => $subType,
                    'subject_id' => $subId,
                    'user' => $subType === 'user' ? (int) $subId : null,
                ]);
            } else {
                $subType = (string) ($r->input('subject_type') ?: 'user');
                $actions = $this->parseGrantActions($r->input('actions'));
                if ($subType === 'role') {
                    $roleName = trim((string) $r->input('role'));
                    if ($roleName === '' || ! DB::table('roles')->where('name', $roleName)->where('guard_name', 'web')->exists()) {
                        throw ValidationException::withMessages(['role' => 'Vai trò không tồn tại.']);
                    }
                    $subId = $roleName;
                } else {
                    if (! $r->filled('email')) {
                        throw ValidationException::withMessages(['email' => 'Vui lòng nhập email tài khoản Documents.']);
                    }
                    $user = User::where('email', $r->email)->first();
                    if (! $user || (int) $user->id === (int) auth()->id() || ! $user->can('access Documents')) {
                        throw ValidationException::withMessages(['email' => 'Chọn tài khoản khác có quyền Documents.']);
                    }
                    $subId = (string) $user->id;
                }
                $perm = Permission::where([
                    'resource_type' => 'folder',
                    'resource_id' => $folder->id,
                    'subject_type' => $subType,
                    'subject_id' => $subId,
                ])->first() ?? new Permission;
                $perm->forceFill([
                    'resource_type' => 'folder',
                    'resource_id' => $folder->id,
                    'subject_type' => $subType,
                    'subject_id' => $subId,
                    'actions_json' => $actions,
                    'granted_by' => auth()->id(),
                    'expires_at' => null,
                    'revoked_at' => null,
                ])->save();
                $folder->forceFill(['row_version' => (int) $folder->row_version + 1])->save();
                $this->access->forgetRequestCache();
                $this->audit('folder', (int) $folder->id, 'share', [
                    'subject_type' => $subType,
                    'subject_id' => $subId,
                    'actions' => $actions,
                    'user' => $subType === 'user' ? (int) $subId : null,
                ]);
            }

            return to_route('modules.documents.index', ['folder' => $folder->id]);
        });
    }

    public function shareFolder(Request $r, int $id)
    {
        $r->validate([
            'email' => 'required_without:revoke|nullable|email',
            'actions' => 'nullable|array',
            'actions.*' => 'in:view,download,upload,share,manage',
            'expires_at' => 'nullable|date',
            'revoke' => 'nullable|integer',
        ]);

        $actorId = (int) auth()->id();
        if ($r->filled('revoke')) {
            $this->folderService->revokeFolderPermission($actorId, $id, $r->integer('revoke'));

            return to_route('modules.documents.index', ['folder' => $id])->with('status', 'Đã thu hồi quyền thư mục.');
        }

        $user = User::where('email', $r->email)->first();
        if (! $user || (int) $user->id === $actorId || ! $user->can('access Documents')) {
            throw ValidationException::withMessages(['email' => 'Chọn tài khoản khác có quyền Documents.']);
        }
        $expiresAt = $r->filled('expires_at') ? Carbon::parse($r->input('expires_at')) : null;
        $this->folderService->grantFolderPermission($actorId, $id, 'user', (string) $user->id, $r->input('actions', ['view', 'download']), $expiresAt);

        return to_route('modules.documents.index', ['folder' => $id])->with('status', 'Đã cấp quyền thư mục.');
    }

    public function move(Request $r)
    {
        $r->validate([
            'folder' => 'nullable|integer',
            'document' => 'nullable|integer',
            'target' => 'nullable|integer',
            'confirm_acl' => 'nullable|boolean',
            'row_version' => 'nullable|integer',
            'expected_row_version' => 'nullable|integer',
        ]);

        $actorId = (int) auth()->id();

        if ($r->filled('document')) {
            $doc = Document::where('owner_id', $actorId)->where('status', 'active')->findOrFail($r->integer('document'));
            $this->assertRowVersion($r, $doc);
            $targetId = $r->integer('target');
            abort_unless($targetId > 0, 404);
            $this->documentService->moveDocument($actorId, (int) $doc->id, $targetId, $r->boolean('confirm_acl'));

            return $this->open((int) $doc->id);
        }

        $folderId = $r->integer('folder');
        abort_unless($folderId > 0, 404);
        $folder = Folder::where('owner_id', $actorId)->where('status', 'active')->findOrFail($folderId);
        $this->assertRowVersion($r, $folder);
        $targetParentId = $r->filled('target') ? $r->integer('target') : null;
        $moved = $this->folderService->moveFolder($actorId, $folderId, $targetParentId, $r->boolean('confirm_acl'));

        return to_route('modules.documents.index', ['folder' => $moved->id]);
    }

    public function upload(Request $r)
    {
        $maxKb = (int) config('documents.documents.max_upload_kb', 10240);
        $allowedRule = "file|max:{$maxKb}|extensions:pdf,txt,md,csv,json,docx,png,jpg,jpeg|mimetypes:application/pdf,text/plain,text/markdown,text/csv,application/json,application/vnd.openxmlformats-officedocument.wordprocessingml.document,image/png,image/jpeg,application/zip";
        $isBatch = $r->hasFile('files') && is_array($r->file('files'));

        if ($isBatch) {
            $r->validate([
                'files' => 'required|array|min:1|max:10',
                'files.*' => $allowedRule,
                'title' => 'nullable|string|max:255',
                'folder' => 'required|integer',
                'doc_type_code' => 'nullable|string|max:64',
                'visibility' => 'nullable|in:inherit,public,restricted',
                'request_id' => 'required|uuid',
            ]);
            $uploaded = [];
            $baseReq = (string) $r->input('request_id');
            $baseTitle = trim((string) $r->input('title', ''));
            foreach (array_values($r->file('files')) as $idx => $f) {
                $stem = trim((string) pathinfo((string) $f->getClientOriginalName(), PATHINFO_FILENAME));
                $title = $baseTitle !== '' ? ($idx === 0 && count($r->file('files')) === 1 ? $baseTitle : "{$baseTitle} (".($idx + 1).")") : ($stem !== '' ? mb_substr($stem, 0, 255) : 'Tài liệu '.($idx + 1));
                $payload = $r->only(['folder', 'doc_type_code', 'visibility']);
                $payload['title'] = $title;
                $payload['request_id'] = count($r->file('files')) === 1 ? $baseReq : \Illuminate\Support\Str::uuid()->toString();
                $uploaded[] = $this->documentService->upload((int) auth()->id(), $f, $payload);
            }
            if (count($uploaded) === 1) {
                return $this->open((int) $uploaded[0]->document_id)->with('status', 'Đã tải lên 1 tập tin.');
            }

            return to_route('modules.documents.index', ['folder' => $r->integer('folder')])
                ->with('status', 'Đã tải lên '.count($uploaded).' tập tin.');
        }

        $r->validate([
            'file' => "required|{$allowedRule}",
            'title' => 'required_without:document|nullable|string|max:255',
            'folder' => 'required_without:document|integer',
            'document' => 'nullable|integer',
            'doc_type_code' => 'nullable|string|max:64',
            'visibility' => 'nullable|in:inherit,public,restricted',
            'note' => 'required_with:document|nullable|string|max:500',
            'row_version' => 'nullable|integer',
            'expected_row_version' => 'nullable|integer',
            'request_id' => 'required|uuid',
        ]);

        $version = $this->documentService->upload((int) auth()->id(), $r->file('file'), $r->only([
            'title', 'folder', 'document', 'doc_type_code', 'visibility', 'note', 'row_version', 'expected_row_version', 'request_id',
        ]));

        return $this->open((int) $version->document_id);
    }

    public function copy(Request $r)
    {
        $r->validate([
            'document' => 'required|integer',
            'folder' => 'nullable|integer',
            'title' => 'nullable|string|max:255',
        ]);

        $copy = $this->documentService->copyDocument(
            (int) auth()->id(),
            $r->integer('document'),
            $r->filled('folder') ? $r->integer('folder') : null,
            $r->input('title')
        );

        return $this->open((int) $copy->id)->with('status', 'Đã tạo bản sao tài liệu riêng tư.');
    }

    public function favorite(Request $r)
    {
        $r->validate([
            'document' => 'required|integer',
        ]);
        $starred = $this->documentService->toggleFavorite((int) auth()->id(), $r->integer('document'));

        return back()->with('status', $starred ? 'Đã thêm vào Yêu thích.' : 'Đã bỏ khỏi Yêu thích.');
    }

    public function updateDocument(Request $r)
    {
        $r->validate([
            'document' => 'required|integer',
            'title' => 'required|string|max:255',
            'doc_type_code' => 'nullable|string|max:64',
            'visibility' => 'nullable|in:inherit,public,restricted',
            'row_version' => 'nullable|integer',
            'expected_row_version' => 'nullable|integer',
        ]);

        $doc = $this->documentService->updateDocument((int) auth()->id(), $r->integer('document'), $r->only([
            'title', 'doc_type_code', 'visibility', 'row_version', 'expected_row_version',
        ]));

        return $this->open((int) $doc->id)->with('status', 'Đã cập nhật thông tin tài liệu.');
    }

    public function selectVersion(Request $r)
    {
        $r->validate([
            'document' => 'required|integer',
            'version' => 'required|integer',
            'row_version' => 'nullable|integer',
            'expected_row_version' => 'nullable|integer',
        ]);

        $doc = Document::where('owner_id', auth()->id())->where('status', 'active')->findOrFail($r->integer('document'));
        $this->assertRowVersion($r, $doc);
        $this->documentService->selectCurrentVersion((int) auth()->id(), (int) $doc->id, $r->integer('version'));

        return $this->open((int) $doc->id);
    }

    public function share(Request $r)
    {
        $r->validate([
            'document' => 'required|integer',
            'subject_type' => 'nullable|in:user,role',
            'email' => 'nullable|email',
            'role' => 'nullable|string|max:64',
            'role_name' => 'nullable|string|max:64',
            'actions' => 'nullable',
            'preset' => 'nullable|in:viewer,editor',
            'expires_at' => 'nullable|date',
            'revoke' => 'nullable|integer',
            'revoke_permission_id' => 'nullable|integer',
            'revoke_subject_type' => 'nullable|in:user,role',
            'revoke_subject_id' => 'nullable|string|max:64',
            'row_version' => 'nullable|integer',
            'expected_row_version' => 'nullable|integer',
        ]);

        return DB::transaction(function () use ($r) {
            $doc = $this->owned($r);
            $this->assertRowVersion($r, $doc);

            if ($r->filled('revoke_permission_id')) {
                $perm = $this->access->activeGrants('document')
                    ->where('resource_id', $doc->id)
                    ->where('id', $r->integer('revoke_permission_id'))
                    ->firstOrFail();
                $perm->forceFill(['revoked_at' => now()])->save();
                $doc->forceFill(['row_version' => (int) $doc->row_version + 1])->save();
                $this->audit('document', (int) $doc->id, 'revoke', [
                    'permission_id' => $perm->id,
                    'subject_type' => $perm->subject_type->value,
                    'subject_id' => $perm->subject_id,
                ]);
            } elseif ($r->filled('revoke') || ($r->filled('revoke_subject_type') && $r->filled('revoke_subject_id'))) {
                $subType = $r->filled('revoke_subject_type') ? (string) $r->input('revoke_subject_type') : 'user';
                $subId = $r->filled('revoke_subject_id') ? (string) $r->input('revoke_subject_id') : (string) $r->integer('revoke');
                $this->access->activeGrants('document', $subType)
                    ->where(['resource_id' => $doc->id, 'subject_id' => $subId])
                    ->firstOrFail()
                    ->forceFill(['revoked_at' => now()])
                    ->save();
                $doc->forceFill(['row_version' => (int) $doc->row_version + 1])->save();
                $this->audit('document', (int) $doc->id, 'revoke', [
                    'subject_type' => $subType,
                    'subject_id' => $subId,
                    'user' => $subType === 'user' ? (int) $subId : null,
                ]);
            } else {
                $subType = (string) ($r->input('subject_type') ?: 'user');
                $preset = $r->input('preset');
                $actions = (! $r->filled('actions') && $preset !== null)
                    ? ($preset === 'editor' ? ['view', 'download', 'upload', 'manage'] : ['view', 'download'])
                    : $this->parseGrantActions($r->input('actions'));
                if ($subType === 'role') {
                    $roleName = trim((string) ($r->input('role') ?? $r->input('role_name') ?? ''));
                    if ($roleName === '') {
                        throw ValidationException::withMessages(['role' => 'Vai trò không được để trống.']);
                    }
                    // For ERP-Local compatibility when 'role' field is submitted explicitly, validate role exists
                    if ($r->filled('role') && ! DB::table('roles')->where('name', $roleName)->where('guard_name', 'web')->exists()) {
                        throw ValidationException::withMessages(['role' => 'Vai trò không tồn tại.']);
                    }
                    $subId = $roleName;
                } else {
                    if (! $r->filled('email')) {
                        throw ValidationException::withMessages(['email' => 'Vui lòng nhập email tài khoản Documents.']);
                    }
                    $user = User::where('email', $r->email)->first();
                    if (! $user || (int) $user->id === (int) auth()->id() || ! $user->can('access Documents')) {
                        throw ValidationException::withMessages(['email' => 'Chọn tài khoản khác có quyền Documents.']);
                    }
                    $subId = (string) $user->id;
                }
                $expiresAt = $r->filled('expires_at') ? Carbon::parse($r->input('expires_at')) : null;
                $perm = Permission::where([
                    'resource_type' => 'document',
                    'resource_id' => $doc->id,
                    'subject_type' => $subType,
                    'subject_id' => $subId,
                ])->first() ?? new Permission;
                $perm->forceFill([
                    'resource_type' => 'document',
                    'resource_id' => $doc->id,
                    'subject_type' => $subType,
                    'subject_id' => $subId,
                    'actions_json' => $actions,
                    'granted_by' => auth()->id(),
                    'expires_at' => $expiresAt,
                    'revoked_at' => null,
                ])->save();
                $doc->forceFill(['row_version' => (int) $doc->row_version + 1])->save();
                $this->audit('document', (int) $doc->id, $subType === 'role' ? 'share_role' : 'share', [
                    'subject_type' => $subType,
                    'subject_id' => $subId,
                    'actions' => $actions,
                    'expires_at' => $expiresAt?->toIso8601String(),
                    'user' => $subType === 'user' ? (int) $subId : null,
                ]);
            }

            return $this->open((int) $doc->id);
        });
    }

    public function archive(Request $r)
    {
        $r->validate([
            'document' => 'required|integer',
            'archived' => 'required',
            'reason' => 'nullable|string|max:255',
            'row_version' => 'nullable|integer',
            'expected_row_version' => 'nullable|integer',
        ]);

        $doc = Document::where('owner_id', auth()->id())->findOrFail($r->integer('document'));
        $this->assertRowVersion($r, $doc);
        $archive = $r->boolean('archived');
        $this->documentService->archive((int) auth()->id(), (int) $doc->id, $archive, $r->input('reason'));

        return $archive
            ? to_route('modules.documents.index', ['scope' => 'archived'])
            : $this->open((int) $doc->id);
    }

    public function trash(Request $r)
    {
        $r->validate([
            'document' => 'required|integer',
            'reason' => 'nullable|string|max:255',
            'row_version' => 'nullable|integer',
            'expected_row_version' => 'nullable|integer',
        ]);

        $doc = Document::where('owner_id', auth()->id())->findOrFail($r->integer('document'));
        $this->assertRowVersion($r, $doc);
        $this->documentService->moveToTrash((int) auth()->id(), (int) $doc->id, $r->input('reason'));

        return to_route('modules.documents.index', ['scope' => 'trash'])->with('status', 'Đã chuyển tài liệu vào thùng rác.');
    }

    public function restore(Request $r)
    {
        $r->validate([
            'document' => 'required|integer',
            'reason' => 'nullable|string|max:255',
            'row_version' => 'nullable|integer',
            'expected_row_version' => 'nullable|integer',
        ]);

        $doc = Document::where('owner_id', auth()->id())->findOrFail($r->integer('document'));
        $this->assertRowVersion($r, $doc);
        $restored = $this->documentService->restoreFromTrash((int) auth()->id(), (int) $doc->id, $r->input('reason'));

        return $this->open((int) $restored->id)->with('status', 'Đã khôi phục tài liệu (quyền chia sẻ cũ không tự khôi phục).');
    }

    public function restoreTrash(Request $r)
    {
        return $this->restore($r);
    }

    public function purgeRequest(Request $r)
    {
        $r->validate([
            'document' => 'required|integer',
            'reason' => 'nullable|string|max:255',
            'row_version' => 'nullable|integer',
            'expected_row_version' => 'nullable|integer',
        ]);

        return DB::transaction(function () use ($r) {
            $doc = $this->owned($r, false, ['trashed']);
            $this->assertRowVersion($r, $doc);
            abort_if($doc->retention_hold, 409, 'Tài liệu đang bị giữ lưu trữ, không thể đề nghị xóa.');
            $before = ['status' => $doc->status->value, 'retention_hold' => (bool) $doc->retention_hold];
            $doc->forceFill(['status' => 'pending_purge', 'row_version' => (int) $doc->row_version + 1])->save();
            $this->audit('document', (int) $doc->id, 'purge_request', ['status' => 'pending_purge'], $before, $r->input('reason'));

            return to_route('modules.documents.index', ['scope' => 'trash']);
        });
    }

    public function retention(Request $r)
    {
        $r->validate([
            'document' => 'required|integer',
            'retention_hold' => 'required_without:hold|nullable|boolean',
            'hold' => 'required_without:retention_hold|nullable|boolean',
            'reason' => 'required|string|max:255',
            'row_version' => 'nullable|integer',
            'expected_row_version' => 'nullable|integer',
        ]);

        $doc = Document::where('owner_id', auth()->id())->findOrFail($r->integer('document'));
        $this->assertRowVersion($r, $doc);
        $hold = $r->has('retention_hold') ? $r->boolean('retention_hold') : $r->boolean('hold');
        $updated = $this->documentService->toggleRetentionHold((int) auth()->id(), (int) $doc->id, $hold, $r->input('reason'));

        $redirect = in_array($updated->status->value, ['trashed', 'pending_purge'], true)
            ? to_route('modules.documents.index', ['scope' => 'trash'])
            : ($updated->status->value === 'archived'
                ? to_route('modules.documents.index', ['scope' => 'archived'])
                : $this->open((int) $updated->id));

        return $redirect->with('status', $hold ? 'Đã bật khóa lưu giữ.' : 'Đã gỡ khóa lưu giữ.');
    }

    public function purge(Request $r)
    {
        $r->validate(['document' => 'required|integer', 'reason' => 'required|string|max:255']);
        $this->documentService->purgeDocument((int) auth()->id(), $r->integer('document'), $r->input('reason'));

        return to_route('modules.documents.index', ['scope' => 'trash'])->with('status', 'Đã xóa vĩnh viễn tài liệu và lưu bằng chứng đối soát.');
    }

    public function createShareLink(Request $r)
    {
        $r->validate([
            'document' => 'required|integer',
            'version_id' => 'nullable|integer',
            'allowed_actions' => 'nullable',
            'expires_at' => 'nullable|date|after:now',
            'password' => 'nullable|string|min:4|max:64',
            'row_version' => 'nullable|integer',
            'expected_row_version' => 'nullable|integer',
        ]);

        $rawActions = $r->input('allowed_actions', ['view']);
        if (is_string($rawActions)) {
            $parsed = array_values(array_filter(array_map('trim', explode(',', $rawActions)), fn ($v) => $v !== ''));
        } elseif (is_array($rawActions)) {
            $parsed = array_values(array_filter(array_map(fn ($v) => is_string($v) ? trim($v) : '', $rawActions), fn ($v) => $v !== ''));
        } else {
            $parsed = ['view'];
        }
        $invalid = array_diff($parsed, ['view', 'download']);
        $actions = array_values(array_unique($parsed));
        if ($actions === [] || $invalid !== [] || ! in_array('view', $actions, true)) {
            throw ValidationException::withMessages(['allowed_actions' => 'Quyền liên kết chỉ hỗ trợ view hoặc view,download.']);
        }
        if (in_array('download', $actions, true)) {
            $actions = ['view', 'download'];
        }

        $plainToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $plainToken);
        $expiresAt = $r->filled('expires_at') ? Carbon::parse((string) $r->input('expires_at')) : null;
        $passwordHash = ($r->filled('password') && Schema::hasColumn('doc_share_links', 'password_hash'))
            ? Hash::make((string) $r->input('password'))
            : null;

        $docId = DB::transaction(function () use ($r, $actions, $tokenHash, $expiresAt, $passwordHash) {
            $doc = $this->owned($r);
            $this->assertRowVersion($r, $doc);
            $versionId = null;
            if ($r->filled('version_id')) {
                $version = $doc->versions()->where('storage_status', 'stored')->findOrFail($r->integer('version_id'));
                $versionId = (int) $version->id;
            }
            $linkAttrs = [
                'document_id' => $doc->id,
                'version_id' => $versionId,
                'token_hash' => $tokenHash,
                'allowed_actions' => $actions,
                'expires_at' => $expiresAt,
                'created_by' => auth()->id(),
            ];
            if ($passwordHash !== null) {
                $linkAttrs['password_hash'] = $passwordHash;
            }
            $link = ShareLink::forceCreate($linkAttrs);
            $doc->forceFill(['row_version' => (int) $doc->row_version + 1])->save();
            $this->audit('document', (int) $doc->id, 'share_link_create', [
                'share_link_id' => $link->id,
                'version_id' => $versionId,
                'allowed_actions' => $actions,
                'expires_at' => $expiresAt?->toIso8601String(),
                'has_password' => $passwordHash !== null,
            ]);

            return (int) $doc->id;
        });

        $url = route('modules.documents.shareLink.show', ['token' => $plainToken]);

        return $this->open($docId)
            ->with('share_link_url', $url)
            ->with('new_share_link', $url);
    }

    public function revokeShareLink(Request $r)
    {
        $r->validate([
            'document' => 'required|integer',
            'share_link' => 'required|integer',
            'reason' => 'nullable|string|max:255',
            'row_version' => 'nullable|integer',
            'expected_row_version' => 'nullable|integer',
        ]);

        return DB::transaction(function () use ($r) {
            $doc = $this->owned($r, true);
            $this->assertRowVersion($r, $doc);
            $link = $doc->shareLinks()->findOrFail($r->integer('share_link'));
            if ($link->revoked_at === null) {
                $link->forceFill(['revoked_at' => now()])->save();
            }
            $doc->forceFill(['row_version' => (int) $doc->row_version + 1])->save();
            $this->audit('document', (int) $doc->id, 'share_link_revoke', [
                'share_link_id' => $link->id,
                'revoked' => true,
            ], null, $r->input('reason'));

            return $doc->status->value === 'archived'
                ? to_route('modules.documents.index', ['scope' => 'archived'])
                : $this->open((int) $doc->id);
        });
    }

    public function revokeShareLinkById(int $id)
    {
        $actorId = (int) auth()->id();
        $link = ShareLink::findOrFail($id);
        $doc = Document::where('owner_id', $actorId)->findOrFail($link->document_id);
        $this->access->revokeShareLink($actorId, $link);

        return $this->open((int) $doc->id)->with('status', 'Đã thu hồi liên kết chia sẻ.');
    }

    public function showShareLink(Request $r, string $token)
    {
        abort_unless($this->access->isModuleActive(), 404);
        abort_unless(preg_match('/^[a-f0-9]{64}$/', $token) === 1, 404);

        $link = ShareLink::where('token_hash', hash('sha256', $token))->first();
        abort_if(! $link, 404);

        if ($link->revoked_at !== null) {
            abort(410, 'Liên kết chia sẻ đã bị thu hồi.');
        }
        if ($link->expires_at !== null && $link->expires_at->lte(now())) {
            abort(410, 'Liên kết chia sẻ đã hết hạn.');
        }

        $doc = Document::find($link->document_id);
        if (! $doc || $doc->status->value !== 'active') {
            abort(410, 'Tài liệu không còn khả dụng.');
        }

        $versionId = $link->version_id ?? $doc->current_version_id;
        $version = $versionId ? DocumentVersion::where('document_id', $doc->id)->find($versionId) : null;
        if (! $version || $version->storage_status->value !== 'stored') {
            abort(410, 'Phiên bản tài liệu không còn khả dụng.');
        }

        $allowed = is_array($link->allowed_actions) ? $link->allowed_actions : [];
        $canDownload = in_array('download', $allowed, true);
        $canView = in_array('view', $allowed, true);

        if (! empty($link->password_hash) && ! session("doc_share_unlocked.{$link->id}")) {
            $preview = null;
            $renderedPreview = null;
            $needsPassword = true;

            return view('documents::share_link', compact('doc', 'version', 'link', 'preview', 'renderedPreview', 'canDownload', 'needsPassword', 'token'));
        }

        if (Schema::hasColumn('doc_share_links', 'access_count')) {
            DB::table('doc_share_links')->where('id', $link->id)->update([
                'access_count' => DB::raw('access_count + 1'),
                'last_accessed_at' => now(),
            ]);
        }

        if ($r->boolean('download')) {
            abort_unless($canDownload, 403, 'Liên kết này không cho phép tải xuống.');
            abort_unless(Storage::disk('local')->exists($version->storage_path), 404);
            $this->audit('document', (int) $doc->id, 'share_link_download', [
                'share_link_id' => $link->id,
                'version_id' => $version->id,
            ]);

            return Storage::disk('local')->download(
                $version->storage_path,
                $version->original_filename,
                ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']
            );
        }

        abort_unless($canView, 403, 'Liên kết này không cho phép xem.');
        $this->audit('document', (int) $doc->id, 'share_link_view', [
            'share_link_id' => $link->id,
            'version_id' => $version->id,
        ]);

        $preview = $this->documentService->readPreviewBounded($version, (int) config('documents.documents.preview_char_limit', 16000));
        $renderedPreview = $preview !== null && SafeMarkdownRenderer::isMarkdownVersion($version)
            ? $this->markdown->render($preview)
            : null;

        return view('documents::share_link', compact('doc', 'version', 'link', 'preview', 'renderedPreview', 'canDownload'));
    }

    public function unlockShareLink(Request $r, string $token)
    {
        abort_unless($this->access->isModuleActive(), 404);
        abort_unless(preg_match('/^[a-f0-9]{64}$/', $token) === 1, 404);
        $r->validate(['password' => 'required|string|max:64']);
        $link = ShareLink::where('token_hash', hash('sha256', $token))->first();
        abort_if(! $link || $link->revoked_at !== null || ($link->expires_at && $link->expires_at->lte(now())), 410);

        if (empty($link->password_hash) || ! Hash::check((string) $r->input('password'), (string) $link->password_hash)) {
            $this->audit('document', (int) $link->document_id, 'share_link_unlock_failed', ['share_link_id' => $link->id]);

            return back()->withErrors(['password' => 'Mật khẩu liên kết chia sẻ không chính xác.']);
        }
        session()->put("doc_share_unlocked.{$link->id}", true);
        $this->audit('document', (int) $link->document_id, 'share_link_unlocked', ['share_link_id' => $link->id]);

        return to_route('modules.documents.shareLink.show', ['token' => $token]);
    }

    public function attachTags(Request $r)
    {
        $r->validate([
            'document' => 'required|integer',
            'tags' => 'required|string|max:300',
        ]);
        $doc = $this->visible('manage')->findOrFail($r->integer('document'));
        $this->tags->attachFromString((int) auth()->id(), $doc, (string) $r->input('tags'));

        return $this->open((int) $doc->id)->with('status', 'Đã cập nhật thẻ (tag) cho tài liệu.');
    }

    public function detachTag(Request $r)
    {
        $r->validate([
            'document' => 'required|integer',
            'tag_id' => 'required|integer',
        ]);
        $doc = $this->visible('manage')->findOrFail($r->integer('document'));
        $this->tags->detach((int) auth()->id(), $doc, $r->integer('tag_id'));

        return $this->open((int) $doc->id)->with('status', 'Đã gỡ thẻ khỏi tài liệu.');
    }

    public function bulk(Request $r)
    {
        $r->validate([
            'action' => 'required|in:favorite,move,trash,restore',
            'document_ids' => 'required|array|min:1|max:50',
            'document_ids.*' => 'integer|min:1',
            'target_folder' => 'nullable|integer|min:1',
            'confirm_acl' => 'nullable|boolean',
            'reason' => 'nullable|string|max:255',
        ]);
        $res = $this->bulkService->execute(
            (int) auth()->id(),
            (string) $r->input('action'),
            $r->input('document_ids'),
            $r->filled('target_folder') ? $r->integer('target_folder') : null,
            $r->boolean('confirm_acl'),
            $r->input('reason')
        );

        return back()->with('status', "Đã xử lý {$res['ok']} tài liệu (bỏ qua {$res['skipped']}).");
    }

    public function openShareLink(Request $r, string $token)
    {
        $resolved = $this->access->resolveShareLink($token);
        if ($resolved['state'] !== 'ok') {
            abort($resolved['http_code'], $resolved['message']);
        }
        $link = $resolved['link'];
        $doc = $resolved['document'];
        $version = $link->version_id
            ? $doc->versions()->find($link->version_id)
            : $doc->currentVersion;
        abort_unless($version && $version->storage_status->value === 'stored', 410, 'Phiên bản không còn khả dụng.');
        $canDownload = in_array('download', $link->allowed_actions ?? [], true);
        if (! empty($link->password_hash) && ! session("doc_share_unlocked.{$link->id}")) {
            $preview = null;
            $renderedPreview = null;
            $needsPassword = true;

            return view('documents::share_link', compact('doc', 'version', 'link', 'preview', 'renderedPreview', 'canDownload', 'needsPassword', 'token'));
        }
        if (Schema::hasColumn('doc_share_links', 'access_count')) {
            DB::table('doc_share_links')->where('id', $link->id)->update([
                'access_count' => DB::raw('access_count + 1'),
                'last_accessed_at' => now(),
            ]);
        }
        if ($r->boolean('download') && $canDownload) {
            return Storage::disk('local')->download($version->storage_path, $version->original_filename, [
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        $preview = $this->documentService->readPreviewBounded($version, (int) config('documents.documents.preview_char_limit', 16000));
        $renderedPreview = $preview !== null && SafeMarkdownRenderer::isMarkdownVersion($version)
            ? $this->markdown->render($preview)
            : null;

        return view('documents::share_link', compact('doc', 'version', 'link', 'preview', 'renderedPreview', 'canDownload'));
    }

    public function saveMetadataSchema(Request $r)
    {
        if ($r->filled('schema_id')) {
            $r->validate([
                'schema_id' => 'required|integer',
                'is_active' => 'required|boolean',
                'document' => 'nullable|integer',
            ]);

            $schema = MetadataSchema::findOrFail($r->integer('schema_id'));
            $before = ['is_active' => (bool) $schema->is_active];
            $nextActive = $r->boolean('is_active');
            $schema->forceFill(['is_active' => $nextActive])->save();
            $this->audit('metadata_schema', (int) $schema->id, 'metadata_schema_toggle', ['is_active' => $nextActive], $before);

            return $r->filled('document') ? $this->open($r->integer('document')) : to_route('modules.documents.index');
        }

        $r->validate([
            'code' => 'required|string|max:64|regex:/^[a-zA-Z0-9._-]+$/|unique:doc_metadata_schemas,code',
            'name' => 'required|string|max:160',
            'schema_version' => 'nullable|string|max:24',
            'is_active' => 'nullable|boolean',
            'fields_json' => 'required',
            'document' => 'nullable|integer',
        ]);

        $rawFields = $r->input('fields_json');
        if (is_string($rawFields)) {
            $fields = json_decode($rawFields, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                throw ValidationException::withMessages(['fields_json' => 'fields_json phải là chuỗi JSON hợp lệ.']);
            }
        } elseif (is_array($rawFields)) {
            $fields = $rawFields;
        } else {
            $fields = null;
        }

        if (! is_array($fields) || $fields === [] || count($fields) > 50) {
            throw ValidationException::withMessages(['fields_json' => 'fields_json phải chứa từ 1 đến 50 trường dữ liệu.']);
        }

        $allowedTypes = ['string', 'number', 'date', 'boolean', 'list'];
        $seenKeys = [];
        $normalized = [];

        foreach ($fields as $idx => $field) {
            if (! is_array($field)) {
                throw ValidationException::withMessages(['fields_json' => "Định nghĩa trường #$idx không hợp lệ."]);
            }
            $key = isset($field['key']) && is_string($field['key']) ? trim($field['key']) : '';
            $label = isset($field['label']) && is_string($field['label']) ? trim($field['label']) : '';
            $type = isset($field['type']) && is_string($field['type']) ? trim($field['type']) : '';
            $requiredRaw = $field['required'] ?? false;

            if ($key === '' || mb_strlen($key) > 80 || preg_match('/^[a-zA-Z][a-zA-Z0-9_]*$/', $key) !== 1) {
                throw ValidationException::withMessages(['fields_json' => "Khóa trường '$key' không hợp lệ."]);
            }
            if (isset($seenKeys[$key])) {
                throw ValidationException::withMessages(['fields_json' => "Trùng khóa trường '$key'."]);
            }
            if ($label === '' || mb_strlen($label) > 120) {
                throw ValidationException::withMessages(['fields_json' => "Nhãn của trường '$key' không hợp lệ."]);
            }
            if (! in_array($type, $allowedTypes, true)) {
                throw ValidationException::withMessages(['fields_json' => "Kiểu '$type' không được hỗ trợ (chỉ string|number|date|boolean|list)."]);
            }
            if (! is_bool($requiredRaw) && $requiredRaw !== 0 && $requiredRaw !== 1) {
                throw ValidationException::withMessages(['fields_json' => "Thuộc tính required của '$key' phải là boolean."]);
            }

            $seenKeys[$key] = true;
            $normalized[] = [
                'key' => $key,
                'label' => $label,
                'type' => $type,
                'required' => (bool) $requiredRaw,
            ];
        }

        $schema = MetadataSchema::forceCreate([
            'code' => trim((string) $r->input('code')),
            'name' => trim((string) $r->input('name')),
            'schema_version' => trim((string) ($r->input('schema_version') ?: 'v1')),
            'fields_json' => $normalized,
            'is_active' => $r->has('is_active') ? $r->boolean('is_active') : true,
            'approved_by' => null,
        ]);

        $this->audit('metadata_schema', (int) $schema->id, 'metadata_schema_create', [
            'code' => $schema->code,
            'schema_version' => $schema->schema_version,
            'fields_count' => count($normalized),
            'is_active' => (bool) $schema->is_active,
        ]);

        return $r->filled('document') ? $this->open($r->integer('document')) : to_route('modules.documents.index');
    }

    public function saveMetadataValues(Request $r)
    {
        $r->validate([
            'document' => 'required|integer',
            'version_id' => 'required|integer',
            'schema_id' => 'required|integer',
            'values' => 'required|array',
            'row_version' => 'nullable|integer',
            'expected_row_version' => 'nullable|integer',
        ]);

        $target = DB::transaction(function () use ($r) {
            $doc = $this->owned($r);
            $this->assertRowVersion($r, $doc);
            $version = $doc->versions()->findOrFail($r->integer('version_id'));
            $schema = MetadataSchema::findOrFail($r->integer('schema_id'));
            if (! $schema->is_active) {
                throw ValidationException::withMessages(['schema_id' => 'Schema metadata đang tạm tắt.']);
            }

            $defs = [];
            foreach (($schema->fields_json ?? []) as $field) {
                if (is_array($field) && isset($field['key'], $field['type'])) {
                    $defs[(string) $field['key']] = $field;
                }
            }

            $submitted = $r->input('values', []);
            $unknown = array_diff(array_keys($submitted), array_keys($defs));
            if ($unknown !== []) {
                throw ValidationException::withMessages(['values' => 'Trường metadata không có trong schema: '.implode(', ', $unknown)]);
            }

            $savedKeys = [];
            foreach ($submitted as $key => $raw) {
                $def = $defs[(string) $key];
                $type = (string) $def['type'];
                $required = (bool) ($def['required'] ?? false);
                $parsed = $this->parseMetadataFieldValue((string) $key, $type, $raw, $required);

                $existing = MetadataValue::where([
                    'version_id' => $version->id,
                    'schema_id' => $schema->id,
                    'field_key' => (string) $key,
                ])->first();

                if ($parsed['empty']) {
                    if ($existing) {
                        $existing->delete();
                    }

                    continue;
                }

                $row = $existing ?? new MetadataValue;
                $row->forceFill([
                    'document_id' => $doc->id,
                    'version_id' => $version->id,
                    'schema_id' => $schema->id,
                    'field_key' => (string) $key,
                    'value_type' => $type,
                    'value_json' => ['value' => $parsed['value']],
                    'status' => 'confirmed',
                    'updated_by' => auth()->id(),
                ])->save();
                $savedKeys[] = (string) $key;
            }

            $confirmedKeys = MetadataValue::where([
                'version_id' => $version->id,
                'schema_id' => $schema->id,
                'status' => 'confirmed',
            ])->pluck('field_key')->all();

            foreach ($defs as $key => $def) {
                if (($def['required'] ?? false) && ! in_array($key, $confirmedKeys, true)) {
                    throw ValidationException::withMessages(["values.$key" => "Trường bắt buộc '$key' chưa có giá trị."]);
                }
            }

            $doc->forceFill(['row_version' => (int) $doc->row_version + 1])->save();
            $this->audit('document', (int) $doc->id, 'metadata_save', [
                'version_id' => $version->id,
                'schema_id' => $schema->id,
                'fields' => $savedKeys,
            ]);

            return ['document' => $doc->id, 'version' => $version->id];
        });

        return to_route('modules.documents.index', $target);
    }

    public function saveMetadata(Request $r)
    {
        $r->validate([
            'document' => 'required|integer',
            'version' => 'required|integer',
            'schema_id' => 'required|integer',
            'status' => 'nullable|in:draft,confirmed,rejected',
            'fields' => 'required|array',
            'fields.*.field_key' => 'required|string|max:80',
            'fields.*.value_type' => 'required|in:string,date,money,number,boolean,list,absent',
            'fields.*.value' => 'nullable',
            'fields.*.source_line_start' => 'nullable|integer|min:1',
            'fields.*.source_line_end' => 'nullable|integer|min:1',
        ]);

        $actorId = (int) auth()->id();
        $doc = $this->visible('manage')->findOrFail($r->integer('document'));
        $version = $doc->versions()->findOrFail($r->integer('version'));

        $this->metadata->saveVersionMetadata(
            $actorId,
            $doc,
            $version,
            $r->integer('schema_id'),
            $r->input('fields'),
            $r->input('status', 'confirmed')
        );

        return to_route('modules.documents.index', ['document' => $doc->id, 'version' => $version->id])
            ->with('status', 'Đã lưu metadata theo phiên bản.');
    }

    public function runAi(Request $r)
    {
        $r->validate([
            'document' => 'required|integer',
            'version' => 'required|integer',
            'task_code' => 'required|in:DOC-AI-01,DOC-AI-02',
            'schema_code' => 'nullable|string|max:64',
            'idempotency_key' => 'nullable|string|max:100',
        ]);

        $actorId = (int) auth()->id();
        $doc = $this->visible('view')->findOrFail($r->integer('document'));
        $version = $doc->versions()->findOrFail($r->integer('version'));
        $taskCode = AiTaskCode::from($r->input('task_code'));
        $idemKey = $r->filled('idempotency_key') ? (string) $r->input('idempotency_key') : (string) Str::uuid();

        $job = $this->ai->requestAiJob($actorId, $doc, $version, $taskCode, $r->input('schema_code'), $idemKey);

        return to_route('modules.documents.index', ['document' => $doc->id, 'version' => $version->id])
            ->with('status', "Đã đưa tác vụ {$taskCode->value} (#{$job->id}) vào hàng đợi xử lý nội bộ.");
    }

    public function decideAiSuggestion(Request $r, int $id)
    {
        $r->validate([
            'decision' => 'required|in:accept,reject',
            'reason' => 'nullable|string|max:255',
            'override_doc_type' => 'nullable|in:invoice,purchase_order,contract,meeting_minutes,hr_policy,technical_spec',
            'override_folder_id' => 'nullable|integer|min:1',
        ]);

        $overrides = [];
        if ($r->filled('override_doc_type')) {
            $overrides['doc_type'] = (string) $r->input('override_doc_type');
        }
        if ($r->filled('override_folder_id')) {
            $overrides['folder_id'] = $r->integer('override_folder_id');
        }

        $suggestion = $this->ai->decideSuggestion((int) auth()->id(), $id, $r->input('decision'), $r->input('reason'), $overrides);

        return to_route('modules.documents.index', ['document' => $suggestion->document_id])
            ->with('status', $suggestion->decision_status->value === 'accepted' ? 'Đã áp dụng đề xuất AI.' : 'Đã từ chối đề xuất AI.');
    }

    public function download(int $id)
    {
        $version = DocumentVersion::where('storage_status', 'stored')->findOrFail($id);
        $document = $this->visible('download')->findOrFail($version->document_id);
        abort_unless($this->access->canDownloadVersion((int) auth()->id(), $document->code, $version->version_no), 404);
        $this->audit('document', (int) $version->document_id, 'download', ['version' => $id]);

        return Storage::disk('local')->download($version->storage_path, $version->original_filename, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @return array{empty: bool, value: mixed}
     */
    private function parseMetadataFieldValue(string $key, string $type, mixed $raw, bool $required): array
    {
        $isEmpty = $raw === null
            || (is_string($raw) && trim($raw) === '')
            || (is_array($raw) && $raw === []);

        if ($isEmpty) {
            if ($required) {
                throw ValidationException::withMessages(["values.$key" => "Trường bắt buộc '$key' không được để trống."]);
            }

            return ['empty' => true, 'value' => null];
        }

        if ($type === 'string') {
            if (! is_string($raw) && ! is_int($raw) && ! is_float($raw)) {
                throw ValidationException::withMessages(["values.$key" => "Trường '$key' phải là chuỗi văn bản."]);
            }
            $value = trim((string) $raw);
            if (mb_strlen($value) > 1000) {
                throw ValidationException::withMessages(["values.$key" => "Trường '$key' tối đa 1.000 ký tự."]);
            }

            return ['empty' => false, 'value' => $value];
        }

        if ($type === 'number') {
            if (is_bool($raw) || is_array($raw) || is_object($raw)) {
                throw ValidationException::withMessages(["values.$key" => "Trường '$key' phải là số."]);
            }
            $rawStr = trim((string) $raw);
            if (preg_match('/^-?\d+(\.\d+)?$/', $rawStr) !== 1) {
                throw ValidationException::withMessages(["values.$key" => "Trường '$key' phải là số hợp lệ."]);
            }
            $value = str_contains($rawStr, '.') ? (float) $rawStr : (int) $rawStr;

            return ['empty' => false, 'value' => $value];
        }

        if ($type === 'date') {
            if (! is_string($raw)) {
                throw ValidationException::withMessages(["values.$key" => "Trường '$key' phải là ngày định dạng YYYY-MM-DD."]);
            }
            $value = trim($raw);
            $dt = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1 || ! $dt || $dt->format('Y-m-d') !== $value) {
                throw ValidationException::withMessages(["values.$key" => "Trường '$key' phải là ngày hợp lệ (YYYY-MM-DD)."]);
            }

            return ['empty' => false, 'value' => $value];
        }

        if ($type === 'boolean') {
            if (is_bool($raw)) {
                return ['empty' => false, 'value' => $raw];
            }
            if ($raw === 1 || $raw === 0) {
                return ['empty' => false, 'value' => $raw === 1];
            }
            if (is_string($raw)) {
                $lower = strtolower(trim($raw));
                if (in_array($lower, ['1', 'true'], true)) {
                    return ['empty' => false, 'value' => true];
                }
                if (in_array($lower, ['0', 'false'], true)) {
                    return ['empty' => false, 'value' => false];
                }
            }
            throw ValidationException::withMessages(["values.$key" => "Trường '$key' phải là boolean (true/false/1/0)."]);
        }

        if ($type === 'list') {
            if (is_string($raw)) {
                $items = array_values(array_filter(array_map('trim', explode(',', $raw)), fn ($s) => $s !== ''));
            } elseif (is_array($raw)) {
                $items = [];
                foreach ($raw as $item) {
                    if (! is_string($item) && ! is_int($item) && ! is_float($item)) {
                        throw ValidationException::withMessages(["values.$key" => "Phần tử danh sách '$key' phải là chuỗi."]);
                    }
                    $trimmed = trim((string) $item);
                    if ($trimmed !== '') {
                        $items[] = $trimmed;
                    }
                }
            } else {
                throw ValidationException::withMessages(["values.$key" => "Trường '$key' phải là danh sách."]);
            }

            if ($items === []) {
                if ($required) {
                    throw ValidationException::withMessages(["values.$key" => "Trường bắt buộc '$key' không được để trống."]);
                }

                return ['empty' => true, 'value' => null];
            }
            if (count($items) > 100) {
                throw ValidationException::withMessages(["values.$key" => "Trường '$key' tối đa 100 phần tử."]);
            }
            foreach ($items as $item) {
                if (mb_strlen($item) > 200) {
                    throw ValidationException::withMessages(["values.$key" => "Mỗi phần tử trong '$key' tối đa 200 ký tự."]);
                }
            }

            return ['empty' => false, 'value' => $items];
        }

        throw ValidationException::withMessages(["values.$key" => "Kiểu dữ liệu '$type' không được hỗ trợ."]);
    }
}
