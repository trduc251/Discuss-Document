<?php

namespace Modules\Documents\Http\Controllers;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\Documents\Jobs\RenderText;
use Modules\Documents\Models\Document;
use Modules\Documents\Models\DocumentVersion;
use Modules\Documents\Models\Folder;
use Modules\Documents\Models\MetadataSchema;
use Modules\Documents\Models\MetadataValue;
use Modules\Documents\Models\Permission;
use Modules\Documents\Models\ShareLink;
use Modules\Documents\Services\DocumentAccessService;
use Modules\Documents\Services\DocxTextExtractor;
use Modules\Documents\Services\SafeMarkdownRenderer;

final class DocumentsController
{
    public function __construct(
        private readonly DocumentAccessService $access,
        private readonly SafeMarkdownRenderer $markdown,
        private readonly DocxTextExtractor $docx,
    ) {}

    private function folders()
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
        if ($r->filled('row_version') && $r->integer('row_version') !== (int) $model->row_version) {
            abort(409, 'Dữ liệu đã thay đổi, vui lòng tải lại trang.');
        }
    }

    private function isUniqueVersionConflict(QueryException $e): bool
    {
        $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
        $message = $e->getMessage();

        return in_array($sqlState, ['23000', '23505', '23001'], true)
            && (str_contains($message, 'doc_versions') || str_contains($message, 'uq_doc_ver'));
    }

    private function audit($type, $id, $action, $details = [], $before = null, ?string $reason = null): void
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

    private function open($id)
    {
        return to_route('modules.documents.index', ['document' => $id]);
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }

    /**
     * Parse optional grant actions, defaulting to ['view', 'download'] for backwards compatibility.
     *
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
                    throw ValidationException::withMessages(['actions' => 'Quyền truy cập phải là view, download hoặc upload.']);
                }
                $trimmed = trim($item);
                if ($trimmed !== '') {
                    $parsed[] = $trimmed;
                }
            }
        } else {
            throw ValidationException::withMessages(['actions' => 'Quyền truy cập không hợp lệ.']);
        }

        $allowed = ['view', 'download', 'upload'];
        $actions = array_values(array_unique($parsed));
        if ($actions === [] || array_diff($actions, $allowed) !== []) {
            throw ValidationException::withMessages(['actions' => 'Quyền truy cập chỉ hỗ trợ view, download, upload.']);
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
                'subject_type' => $type,
                'subject_id' => $sid,
                'label' => $label,
                'actions' => is_array($g->actions_json) ? $g->actions_json : [],
            ];
        })->values();
    }

    private function preview($version): ?string
    {
        if (! $version || ! $version->markdown_path || $version->render_status->value !== 'ready') {
            return null;
        }

        return mb_substr(Storage::disk('local')->get($version->markdown_path) ?? '', 0, 16000);
    }

    public function index(Request $r)
    {
        $r->validate(['q' => 'nullable|string|max:150', 'scope' => 'nullable|in:archived,shared,trash', 'folder' => 'nullable|integer']);
        $userId = (int) auth()->id();
        $folders = $this->folders()->orderBy('name')->get()->keyBy('id');
        $sharedFolderIds = $this->access->visibleFolderIdsForUser($userId, 'view');
        $sharedFolders = $sharedFolderIds !== []
            ? Folder::whereIn('id', $sharedFolderIds)
                ->where('owner_id', '!=', $userId)
                ->where('status', 'active')
                ->orderBy('name')
                ->get()
                ->keyBy('id')
            : collect();
        $folder = $r->filled('folder') ? ($folders->get($r->integer('folder')) ?? $sharedFolders->get($r->integer('folder'))) : null;
        abort_if($r->filled('folder') && ! $folder, 404);
        $folderOwner = $folder && (int) $folder->owner_id === $userId;
        $folderGrantRows = $folderOwner
            ? $this->formatGrantRows($this->access->activeGrants('folder')->where('resource_id', $folder->id)->orderBy('subject_type')->orderBy('subject_id')->get())
            : collect();
        $folderShared = $folderOwner
            ? User::whereIn('id', $this->access->activeGrants('folder', 'user')->where('resource_id', $folder->id)->pluck('subject_id'))->pluck('email', 'id')
            : collect();
        $archived = $r->scope === 'archived';
        $trashed = $r->scope === 'trash';
        $query = $archived
            ? Document::where(['status' => 'archived', 'owner_id' => $userId])
            : ($trashed
                ? Document::where('owner_id', $userId)->whereIn('status', ['trashed', 'pending_purge'])
                : $this->visible());
        $documents = $query->with('currentVersion')->when($r->scope === 'shared', fn ($q) => $q->where('owner_id', '!=', $userId))
            ->when($folder, fn ($q) => $q->where('folder_id', $folder->id))
            ->when($r->filled('q'), fn ($q) => $q->whereRaw("title LIKE ? ESCAPE '!'", ['%'.$this->escapeLike((string) $r->q).'%']))
            ->latest('updated_at')->simplePaginate(30)->withQueryString();
        $document = $r->filled('document') ? $this->visible()->findOrFail($r->integer('document')) : null;
        $versions = $document ? $document->versions()->latest('version_no')->get()->keyBy('id') : collect();
        $selected = $document ? $versions->get($r->integer('version') ?: $document->current_version_id) : null;
        abort_if($document && ! $selected, 404);
        $preview = $this->preview($selected);
        $currentVersion = $document ? $versions->get($document->current_version_id) : null;
        $compare = $document && $selected->id != $document->current_version_id ? $this->preview($currentVersion) : null;
        $renderedPreview = $preview !== null && SafeMarkdownRenderer::isMarkdownVersion($selected)
            ? $this->markdown->render($preview)
            : null;
        $renderedCompare = $compare !== null && SafeMarkdownRenderer::isMarkdownVersion($currentVersion)
            ? $this->markdown->render($compare)
            : null;
        $owner = $document && (int) $document->owner_id === $userId;
        $canUpload = $document && $this->access->canUploadVersion($userId, (int) $document->id);
        $docGrantRows = $owner
            ? $this->formatGrantRows($this->grants()->where('resource_id', $document->id)->orderBy('subject_type')->orderBy('subject_id')->get())
            : collect();
        $shared = $owner ? User::whereIn('id', $this->access->activeGrants('document', 'user')->where('resource_id', $document->id)->pluck('subject_id'))->pluck('email', 'id') : collect();
        $availableRoles = ($owner || $folderOwner)
            ? DB::table('roles')->where('guard_name', 'web')->orderBy('name')->pluck('name')
            : collect();
        $shareLinks = $owner
            ? $document->shareLinks()
                ->select(['id', 'document_id', 'version_id', 'allowed_actions', 'expires_at', 'revoked_at', 'created_by', 'created_at'])
                ->orderByDesc('id')
                ->get()
            : collect();
        $metadataValues = ($document && $selected && $this->access->canViewVersion($userId, $document->code, (int) $selected->version_no))
            ? MetadataValue::with('schema')
                ->where('document_id', $document->id)
                ->where('version_id', $selected->id)
                ->where('status', 'confirmed')
                ->orderBy('schema_id')
                ->orderBy('field_key')
                ->get()
            : collect();
        $activeSchemas = $owner ? MetadataSchema::where('is_active', true)->orderBy('name')->get() : collect();
        $allSchemas = $owner ? MetadataSchema::orderByDesc('is_active')->orderBy('name')->get() : collect();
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

        return view('documents::workspace', compact('folders', 'sharedFolders', 'folder', 'folderOwner', 'folderShared', 'folderGrantRows', 'documents', 'document', 'versions', 'selected', 'preview', 'compare', 'renderedPreview', 'renderedCompare', 'owner', 'canUpload', 'shared', 'docGrantRows', 'availableRoles', 'shareLinks', 'metadataValues', 'activeSchemas', 'allSchemas', 'auditLogs', 'auditActors', 'archived', 'trashed'));
    }

    public function folder(Request $r)
    {
        $r->validate(['name' => 'required|string|max:180', 'parent' => 'nullable|integer']);

        return DB::transaction(function () use ($r) {
            $tree = $this->folders()->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $parent = $r->filled('parent') ? $tree->get($r->integer('parent')) : null;
            abort_if($r->filled('parent') && ! $parent, 404);
            if ($this->folders()->where(['parent_id' => $parent?->id, 'name' => $r->name])->exists()) {
                throw ValidationException::withMessages(['name' => 'Tên thư mục đã tồn tại ở đây.']);
            }
            $f = Folder::forceCreate([
                'name' => $r->name,
                'parent_id' => $parent?->id,
                'depth' => $parent ? $parent->depth + 1 : 0,
                'owner_id' => auth()->id(),
                'inherit_acl' => $parent !== null,
                'code' => bin2hex(random_bytes(12)),
            ]);
            $this->audit('folder', $f->id, 'create', ['parent_id' => $parent?->id, 'inherit_acl' => $parent !== null]);

            return to_route('modules.documents.index', ['folder' => $f->id]);
        });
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
        ]);

        return DB::transaction(function () use ($r) {
            $folder = $this->folders()->lockForUpdate()->findOrFail($r->integer('folder'));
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
                $this->audit('folder', $folder->id, 'revoke', [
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
                $this->audit('folder', $folder->id, 'share', [
                    'subject_type' => $subType,
                    'subject_id' => $subId,
                    'actions' => $actions,
                    'user' => $subType === 'user' ? (int) $subId : null,
                ]);
            }

            return to_route('modules.documents.index', ['folder' => $folder->id]);
        });
    }

    public function move(Request $r)
    {
        $r->validate([
            'folder' => 'nullable|integer',
            'document' => 'nullable|integer',
            'target' => 'nullable|integer',
            'confirm_acl' => 'nullable|boolean',
            'row_version' => 'nullable|integer',
        ]);

        return DB::transaction(function () use ($r) {
            $tree = $this->folders()->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $target = $tree->get($r->integer('target'));
            abort_if($r->filled('target') && ! $target, 404);
            if ($r->filled('document')) {
                $doc = $this->owned($r);
                $this->assertRowVersion($r, $doc);
                abort_unless($target && $tree->has($doc->folder_id), 404);
                $beforeFolderId = (int) $doc->folder_id;
                $beforeGrants = $this->access->effectiveGrantTuplesForDocument($doc, $beforeFolderId);
                $afterGrants = $this->access->effectiveGrantTuplesForDocument($doc, (int) $target->id);
                $added = array_diff($afterGrants, $beforeGrants);
                if ($added !== [] && ! $r->boolean('confirm_acl')) {
                    throw ValidationException::withMessages([
                        'confirm_acl' => 'Di chuyển tài liệu làm mở rộng quyền truy cập (người dùng/vai trò/quyền mới). Vui lòng xác nhận (confirm_acl=1).',
                    ]);
                }
                $doc->forceFill(['folder_id' => $target->id, 'row_version' => (int) $doc->row_version + 1])->save();
                $this->audit(
                    'document',
                    $doc->id,
                    'move',
                    ['folder_id' => (int) $target->id, 'effective_grants' => $afterGrants, 'confirm_acl' => $r->boolean('confirm_acl')],
                    ['folder_id' => $beforeFolderId, 'effective_grants' => $beforeGrants]
                );

                return $this->open($doc->id);
            }
            $folder = $tree->get($r->integer('folder'));
            abort_unless($folder, 404);
            $this->assertRowVersion($r, $folder);
            $seen = [$folder->id => true];
            for ($node = $target; $node; $node = $tree->get($node->parent_id)) {
                if (isset($seen[$node->id])) {
                    throw ValidationException::withMessages(['target' => 'Không thể chuyển vào chính thư mục này hoặc thư mục con.']);
                }
                $seen[$node->id] = true;
            }
            if ($this->folders()->where('id', '!=', $folder->id)->where(['parent_id' => $target?->id, 'name' => $folder->name])->exists()) {
                throw ValidationException::withMessages(['target' => 'Đích đã có thư mục cùng tên.']);
            }
            $beforeParentId = $folder->parent_id ? (int) $folder->parent_id : null;
            $beforeInherited = $folder->inherit_acl
                ? $this->access->inheritedGrantTuplesFromParent($beforeParentId, (int) auth()->id())
                : [];
            $afterInherited = $folder->inherit_acl
                ? $this->access->inheritedGrantTuplesFromParent($target?->id ? (int) $target->id : null, (int) auth()->id())
                : [];
            $added = array_diff($afterInherited, $beforeInherited);
            if ($added !== [] && ! $r->boolean('confirm_acl')) {
                throw ValidationException::withMessages([
                    'confirm_acl' => 'Di chuyển thư mục làm mở rộng quyền kế thừa (người dùng/vai trò/quyền mới). Vui lòng xác nhận (confirm_acl=1).',
                ]);
            }
            $folder->forceFill([
                'parent_id' => $target?->id,
                'depth' => $target ? $target->depth + 1 : 0,
                'row_version' => (int) $folder->row_version + 1,
            ])->save();
            $children = $tree->groupBy('parent_id');
            $queue = [$folder];
            while ($node = array_pop($queue)) {
                foreach ($children->get($node->id, []) as $child) {
                    $child->forceFill(['depth' => $node->depth + 1])->save();
                    $queue[] = $child;
                }
            }
            $this->audit(
                'folder',
                $folder->id,
                'move',
                ['parent_id' => $target?->id, 'inherited_grants' => $afterInherited, 'confirm_acl' => $r->boolean('confirm_acl')],
                ['parent_id' => $beforeParentId, 'inherited_grants' => $beforeInherited]
            );

            return to_route('modules.documents.index', ['folder' => $folder->id]);
        });
    }

    public function upload(Request $r)
    {
        $r->validate(['file' => 'required|file|max:10240|extensions:pdf,txt,md,docx,png,jpg,jpeg|mimetypes:application/pdf,text/plain,text/markdown,application/vnd.openxmlformats-officedocument.wordprocessingml.document,application/zip,image/png,image/jpeg',
            'title' => 'required_without:document|nullable|string|max:255', 'folder' => 'required_without:document|integer',
            'document' => 'nullable|integer', 'note' => 'required_with:document|nullable|string|max:500',
            'request_id' => 'required|uuid', 'row_version' => 'nullable|integer']);
        $file = $r->file('file');
        $ext = strtolower((string) pathinfo((string) $file->getClientOriginalName(), PATHINFO_EXTENSION));
        $mime = strtolower((string) $file->getMimeType());
        if ($ext === 'docx') {
            $docxError = $this->docx->validateFile($file->getRealPath(), $file->getClientOriginalName(), $mime);
            if ($docxError !== null) {
                throw ValidationException::withMessages(['file' => $docxError]);
            }
        } elseif (in_array($mime, DocxTextExtractor::ALLOWED_MIMES, true)) {
            throw ValidationException::withMessages(['file' => 'Định dạng MIME không khớp với phần mở rộng tệp.']);
        }
        $path = null;
        $hash = hash_file('sha256', $file->getRealPath());
        try {
            $v = DB::transaction(function () use ($r, $file, $hash, $ext, $mime, &$path) {
                $folder = ! $r->filled('document') ? $this->folders()->lockForUpdate()->findOrFail($r->integer('folder')) : null;
                $doc = null;
                if (! $folder) {
                    $doc = Document::where('status', 'active')->lockForUpdate()->findOrFail($r->integer('document'));
                    abort_unless($this->access->canUploadVersion((int) auth()->id(), (int) $doc->id), 404);
                }
                $old = DocumentVersion::where(['created_by' => auth()->id(), 'client_req_id' => $r->request_id])->first();
                if ($old) {
                    abort_if($old->sha256 !== $hash || ($doc && $old->document_id != $doc->id) ||
                        ($folder && ($old->version_no !== 1 || $old->document?->folder_id != $folder->id)), 409);

                    return $old;
                }
                if ($doc) {
                    $this->assertRowVersion($r, $doc);
                }
                $doc ??= Document::forceCreate(['code' => bin2hex(random_bytes(16)), 'owner_id' => auth()->id(),
                    'folder_id' => $folder->id, 'title' => $r->title, 'visibility' => 'inherit']);
                $path = $file->store('documents/files', 'local');
                abort_unless($path, 500);
                $extractable = in_array($mime, ['text/plain', 'text/markdown'], true) || $ext === 'docx';
                $isPdf = $ext === 'pdf' || $mime === 'application/pdf';
                $nonExtractableMessage = $isPdf
                    ? 'Chưa có bộ đọc PDF/OCR cục bộ; chỉ lưu bản gốc.'
                    : 'Chỉ có bản gốc. Xem trước hỗ trợ TXT, Markdown và DOCX.';
                $v = $doc->versions()->forceCreate(['version_no' => 1 + $doc->versions()->max('version_no'), 'storage_path' => $path,
                    'original_filename' => mb_substr($file->getClientOriginalName(), 0, 240), 'mime_type' => $file->getMimeType(),
                    'size_bytes' => $file->getSize(), 'sha256' => $hash, 'storage_status' => 'stored', 'render_status' => $extractable ? 'pending' : 'warning',
                    'render_error' => $extractable ? null : $nonExtractableMessage,
                    'change_note' => $r->note, 'created_at' => now(), 'created_by' => auth()->id(), 'client_req_id' => $r->request_id]);
                $doc->forceFill(['current_version_id' => $v->id, 'row_version' => ($doc->row_version ?? 1) + 1])->save();
                $this->audit('document', $doc->id, 'upload', [
                    'version' => $v->id,
                    'as_contributor' => (int) $doc->owner_id !== (int) auth()->id(),
                ]);

                return $v;
            });
        } catch (QueryException $e) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            if ($this->isUniqueVersionConflict($e)) {
                abort(409, 'Xung đột phiên bản khi tải lên đồng thời.');
            }
            throw $e;
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }
        if ($v->render_status->value === 'pending') {
            RenderText::dispatch($v->id)->onQueue('documents')->afterCommit();
        }

        return $this->open($v->document_id);
    }

    public function selectVersion(Request $r)
    {
        $r->validate(['row_version' => 'nullable|integer']);

        return DB::transaction(function () use ($r) {
            $doc = $this->owned($r);
            $this->assertRowVersion($r, $doc);
            $v = $doc->versions()->where('storage_status', 'stored')->findOrFail($r->integer('version'));
            $doc->forceFill(['current_version_id' => $v->id, 'row_version' => (int) $doc->row_version + 1])->save();
            $this->audit('document', $doc->id, 'select', ['version' => $v->id]);

            return $this->open($doc->id);
        });
    }

    public function share(Request $r)
    {
        $r->validate([
            'subject_type' => 'nullable|in:user,role',
            'email' => 'nullable|email',
            'role' => 'nullable|string|max:64',
            'actions' => 'nullable',
            'revoke' => 'nullable|integer',
            'revoke_subject_type' => 'nullable|in:user,role',
            'revoke_subject_id' => 'nullable|string|max:64',
            'row_version' => 'nullable|integer',
        ]);

        return DB::transaction(function () use ($r) {
            $doc = $this->owned($r);
            $this->assertRowVersion($r, $doc);
            if ($r->filled('revoke') || ($r->filled('revoke_subject_type') && $r->filled('revoke_subject_id'))) {
                $subType = $r->filled('revoke_subject_type') ? (string) $r->input('revoke_subject_type') : 'user';
                $subId = $r->filled('revoke_subject_id') ? (string) $r->input('revoke_subject_id') : (string) $r->integer('revoke');
                $this->access->activeGrants('document', $subType)
                    ->where(['resource_id' => $doc->id, 'subject_id' => $subId])
                    ->firstOrFail()
                    ->forceFill(['revoked_at' => now()])
                    ->save();
                $doc->forceFill(['row_version' => (int) $doc->row_version + 1])->save();
                $this->audit('document', $doc->id, 'revoke', [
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
                    if (! $user || $user->id == auth()->id() || ! $user->can('access Documents')) {
                        throw ValidationException::withMessages(['email' => 'Chọn tài khoản khác có quyền Documents.']);
                    }
                    $subId = (string) $user->id;
                }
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
                    'expires_at' => null,
                    'revoked_at' => null,
                ])->save();
                $doc->forceFill(['row_version' => (int) $doc->row_version + 1])->save();
                $this->audit('document', $doc->id, 'share', [
                    'subject_type' => $subType,
                    'subject_id' => $subId,
                    'actions' => $actions,
                    'user' => $subType === 'user' ? (int) $subId : null,
                ]);
            }

            return $this->open($doc->id);
        });
    }

    public function archive(Request $r)
    {
        $r->validate(['row_version' => 'nullable|integer']);

        return DB::transaction(function () use ($r) {
            $doc = $this->owned($r, true);
            $this->assertRowVersion($r, $doc);
            $archive = $r->boolean('archived');
            if ($archive) {
                $this->grants()->where('resource_id', $doc->id)->update(['revoked_at' => now()]);
                $doc->shareLinks()->whereNull('revoked_at')->update(['revoked_at' => now()]);
            }
            $doc->forceFill([
                'status' => $archive ? 'archived' : 'active',
                'archived_at' => $archive ? now() : null,
                'row_version' => (int) $doc->row_version + 1,
            ])->save();
            $this->audit('document', $doc->id, $archive ? 'archive' : 'restore');

            return $archive ? to_route('modules.documents.index', ['scope' => 'archived']) : $this->open($doc->id);
        });
    }

    public function trash(Request $r)
    {
        $r->validate(['document' => 'required|integer', 'reason' => 'nullable|string|max:255', 'row_version' => 'nullable|integer']);

        return DB::transaction(function () use ($r) {
            $doc = $this->owned($r, false, ['active', 'archived']);
            $this->assertRowVersion($r, $doc);
            $before = ['status' => $doc->status->value];
            $this->grants()->where('resource_id', $doc->id)->update(['revoked_at' => now()]);
            $doc->shareLinks()->whereNull('revoked_at')->update(['revoked_at' => now()]);
            $doc->forceFill(['status' => 'trashed', 'row_version' => (int) $doc->row_version + 1])->save();
            $this->audit('document', $doc->id, 'trash', ['status' => 'trashed'], $before, $r->input('reason'));

            return to_route('modules.documents.index', ['scope' => 'trash']);
        });
    }

    public function restore(Request $r)
    {
        $r->validate(['document' => 'required|integer', 'reason' => 'nullable|string|max:255', 'row_version' => 'nullable|integer']);

        return DB::transaction(function () use ($r) {
            $doc = $this->owned($r, false, ['trashed']);
            $this->assertRowVersion($r, $doc);
            $before = ['status' => $doc->status->value];
            $doc->forceFill(['status' => 'active', 'archived_at' => null, 'row_version' => (int) $doc->row_version + 1])->save();
            $this->audit('document', $doc->id, 'restore_from_trash', ['status' => 'active'], $before, $r->input('reason'));

            return $this->open($doc->id);
        });
    }

    public function purgeRequest(Request $r)
    {
        $r->validate(['document' => 'required|integer', 'reason' => 'nullable|string|max:255', 'row_version' => 'nullable|integer']);

        return DB::transaction(function () use ($r) {
            $doc = $this->owned($r, false, ['trashed']);
            $this->assertRowVersion($r, $doc);
            abort_if($doc->retention_hold, 409, 'Tài liệu đang bị giữ lưu trữ, không thể đề nghị xóa.');
            $before = ['status' => $doc->status->value, 'retention_hold' => (bool) $doc->retention_hold];
            $doc->forceFill(['status' => 'pending_purge', 'row_version' => (int) $doc->row_version + 1])->save();
            $this->audit('document', $doc->id, 'purge_request', ['status' => 'pending_purge'], $before, $r->input('reason'));

            return to_route('modules.documents.index', ['scope' => 'trash']);
        });
    }

    public function retention(Request $r)
    {
        $r->validate([
            'document' => 'required|integer',
            'retention_hold' => 'required|boolean',
            'reason' => 'required|string|max:255',
            'row_version' => 'nullable|integer',
        ]);

        return DB::transaction(function () use ($r) {
            $doc = $this->owned($r, false, ['active', 'archived', 'trashed', 'pending_purge']);
            $this->assertRowVersion($r, $doc);
            $hold = $r->boolean('retention_hold');
            $before = ['retention_hold' => (bool) $doc->retention_hold];
            $doc->forceFill(['retention_hold' => $hold, 'row_version' => (int) $doc->row_version + 1])->save();
            $this->audit(
                'document',
                $doc->id,
                $hold ? 'retention_on' : 'retention_off',
                ['retention_hold' => $hold],
                $before,
                $r->input('reason')
            );

            return in_array($doc->status->value, ['trashed', 'pending_purge'], true)
                ? to_route('modules.documents.index', ['scope' => 'trash'])
                : ($doc->status->value === 'archived'
                    ? to_route('modules.documents.index', ['scope' => 'archived'])
                    : $this->open($doc->id));
        });
    }

    public function createShareLink(Request $r)
    {
        $r->validate([
            'document' => 'required|integer',
            'version_id' => 'nullable|integer',
            'allowed_actions' => 'required',
            'expires_at' => 'required|date|after:now',
            'row_version' => 'nullable|integer',
        ]);

        $rawActions = $r->input('allowed_actions');
        if (is_string($rawActions)) {
            $parsed = array_values(array_filter(array_map('trim', explode(',', $rawActions)), fn ($v) => $v !== ''));
        } elseif (is_array($rawActions)) {
            $parsed = array_values(array_filter(array_map(fn ($v) => is_string($v) ? trim($v) : '', $rawActions), fn ($v) => $v !== ''));
        } else {
            $parsed = [];
        }
        $invalid = array_diff($parsed, ['view', 'download']);
        $actions = array_values(array_unique($parsed));
        if ($actions === [] || $invalid !== [] || ! in_array('view', $actions, true)) {
            throw ValidationException::withMessages(['allowed_actions' => 'Quyền liên kết chỉ hỗ trợ view hoặc view,download.']);
        }
        sort($actions);
        // Keep canonical order ['view'] or ['view', 'download']
        if ($actions === ['download', 'view']) {
            $actions = ['view', 'download'];
        }

        $plainToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $plainToken);
        $expiresAt = Carbon::parse((string) $r->input('expires_at'));

        $docId = DB::transaction(function () use ($r, $actions, $tokenHash, $expiresAt) {
            $doc = $this->owned($r);
            $this->assertRowVersion($r, $doc);
            $versionId = null;
            if ($r->filled('version_id')) {
                $version = $doc->versions()->where('storage_status', 'stored')->findOrFail($r->integer('version_id'));
                $versionId = (int) $version->id;
            }
            $link = ShareLink::forceCreate([
                'document_id' => $doc->id,
                'version_id' => $versionId,
                'token_hash' => $tokenHash,
                'allowed_actions' => $actions,
                'expires_at' => $expiresAt,
                'created_by' => auth()->id(),
            ]);
            $doc->forceFill(['row_version' => (int) $doc->row_version + 1])->save();
            $this->audit('document', $doc->id, 'share_link_create', [
                'share_link_id' => $link->id,
                'version_id' => $versionId,
                'allowed_actions' => $actions,
                'expires_at' => $expiresAt->toIso8601String(),
            ]);

            return (int) $doc->id;
        });

        return $this->open($docId)->with('share_link_url', route('modules.documents.shareLink.show', ['token' => $plainToken]));
    }

    public function revokeShareLink(Request $r)
    {
        $r->validate([
            'document' => 'required|integer',
            'share_link' => 'required|integer',
            'reason' => 'nullable|string|max:255',
            'row_version' => 'nullable|integer',
        ]);

        return DB::transaction(function () use ($r) {
            $doc = $this->owned($r, true);
            $this->assertRowVersion($r, $doc);
            $link = $doc->shareLinks()->findOrFail($r->integer('share_link'));
            if ($link->revoked_at === null) {
                $link->forceFill(['revoked_at' => now()])->save();
            }
            $doc->forceFill(['row_version' => (int) $doc->row_version + 1])->save();
            $this->audit('document', $doc->id, 'share_link_revoke', [
                'share_link_id' => $link->id,
                'revoked' => true,
            ], null, $r->input('reason'));

            return $doc->status->value === 'archived'
                ? to_route('modules.documents.index', ['scope' => 'archived'])
                : $this->open($doc->id);
        });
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

        if ($r->boolean('download')) {
            abort_unless($canDownload, 403, 'Liên kết này không cho phép tải xuống.');
            abort_unless(Storage::disk('local')->exists($version->storage_path), 404);
            $this->audit('document', $doc->id, 'share_link_download', [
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
        $this->audit('document', $doc->id, 'share_link_view', [
            'share_link_id' => $link->id,
            'version_id' => $version->id,
        ]);

        $preview = $this->preview($version);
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
            $this->audit('metadata_schema', $schema->id, 'metadata_schema_toggle', ['is_active' => $nextActive], $before);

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

        // approved_by intentionally remains null until G0 confirms schema approval role/policy.
        $schema = MetadataSchema::forceCreate([
            'code' => trim((string) $r->input('code')),
            'name' => trim((string) $r->input('name')),
            'schema_version' => trim((string) ($r->input('schema_version') ?: 'v1')),
            'fields_json' => $normalized,
            'is_active' => $r->has('is_active') ? $r->boolean('is_active') : true,
            'approved_by' => null,
        ]);

        $this->audit('metadata_schema', $schema->id, 'metadata_schema_create', [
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

            // Ensure all required fields of this schema exist as confirmed values on the version.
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
            $this->audit('document', $doc->id, 'metadata_save', [
                'version_id' => $version->id,
                'schema_id' => $schema->id,
                'fields' => $savedKeys,
            ]);

            return ['document' => $doc->id, 'version' => $version->id];
        });

        return to_route('modules.documents.index', $target);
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

    public function download(int $id)
    {
        $version = DocumentVersion::where('storage_status', 'stored')->findOrFail($id);
        $document = $this->visible('download')->findOrFail($version->document_id);
        abort_unless($this->access->canDownloadVersion((int) auth()->id(), $document->code, $version->version_no), 404);
        $this->audit('document', $version->document_id, 'download', ['version' => $id]);

        return Storage::disk('local')->download($version->storage_path, $version->original_filename,
            ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
