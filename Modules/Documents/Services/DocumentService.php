<?php

namespace Modules\Documents\Services;

use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\Documents\Jobs\RenderText;
use Modules\Documents\Models\AiSuggestion;
use Modules\Documents\Models\Document;
use Modules\Documents\Models\DocumentVersion;
use Modules\Documents\Models\Folder;

final class DocumentService
{
    private const TEXT_MIMES = ['text/plain', 'text/markdown', 'text/csv', 'application/json'];

    public function __construct(
        private readonly DocumentAccessService $access,
        private readonly DocxTextExtractor $docx,
        private readonly ?StorageQuotaService $quota = null,
    ) {}

    public function upload(int $actorId, UploadedFile $file, array $data): DocumentVersion
    {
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
            $version = DB::transaction(function () use ($actorId, $file, $data, $hash, $ext, $mime, &$path) {
                $isNewVersion = ! empty($data['document']);
                $folder = null;
                $doc = null;

                if ($isNewVersion) {
                    $doc = Document::where('status', 'active')
                        ->lockForUpdate()
                        ->findOrFail((int) $data['document']);
                    if (! $this->access->canUploadVersion($actorId, (int) $doc->id)) {
                        abort(404);
                    }
                    $expectedRowVer = $data['expected_row_version'] ?? $data['row_version'] ?? null;
                    if ($expectedRowVer !== null && $expectedRowVer !== '' && (int) $expectedRowVer !== (int) $doc->row_version) {
                        abort(409, 'Tài liệu đã được cập nhật bởi phiên làm việc khác. Vui lòng tải lại trước khi gửi phiên bản mới.');
                    }
                } else {
                    $folder = Folder::where('status', 'active')
                        ->lockForUpdate()
                        ->findOrFail((int) $data['folder']);
                    if (! $this->access->canOnFolder($actorId, $folder, 'upload')) {
                        abort(404);
                    }
                }

                // Idempotency check by (created_by, client_req_id)
                $existing = DocumentVersion::where('created_by', $actorId)
                    ->where('client_req_id', (string) $data['request_id'])
                    ->first();
                if ($existing) {
                    abort_if(
                        $existing->sha256 !== $hash ||
                        ($doc && $existing->document_id != $doc->id) ||
                        ($folder && ($existing->version_no !== 1 || $existing->document?->folder_id != $folder->id)),
                        409
                    );

                    return $existing;
                }

                if (! $doc) {
                    $visibility = in_array($data['visibility'] ?? 'inherit', ['inherit', 'public', 'restricted'], true)
                        ? ($data['visibility'] ?? 'inherit')
                        : 'inherit';

                    $doc = Document::forceCreate([
                        'code' => bin2hex(random_bytes(16)),
                        'owner_id' => $actorId,
                        'folder_id' => $folder->id,
                        'title' => (string) $data['title'],
                        'doc_type_code' => ! empty($data['doc_type_code']) ? (string) $data['doc_type_code'] : null,
                        'visibility' => $visibility,
                        'status' => 'active',
                        'row_version' => 1,
                    ]);
                }

                $path = $file->store('documents/files', 'local');
                abort_unless($path, 500);

                // Reserve quota atomically against document owner inside transaction
                ($this->quota ?? new StorageQuotaService)->assertAndReserve((int) $doc->owner_id, (int) $file->getSize());

                $isExtractable = in_array($mime, self::TEXT_MIMES, true)
                    || $ext === 'docx'
                    || in_array($ext, ['txt', 'md', 'markdown', 'csv', 'json'], true);
                $isPdf = $ext === 'pdf' || $mime === 'application/pdf';
                $parseable = $isExtractable || $isPdf;

                $nonExtractableMessage = $isPdf
                    ? 'PDF đang chờ kiểm tra văn bản nội bộ.'
                    : 'Chỉ có bản gốc. Xem trước hỗ trợ TXT, Markdown, CSV, JSON, DOCX và kiểm tra PDF.';

                $nextNo = 1 + (int) ($doc->versions()->max('version_no') ?? 0);
                $version = $doc->versions()->forceCreate([
                    'version_no' => $nextNo,
                    'storage_path' => $path,
                    'original_filename' => mb_substr($file->getClientOriginalName(), 0, 240),
                    'mime_type' => (string) $file->getMimeType(),
                    'size_bytes' => $file->getSize(),
                    'sha256' => $hash,
                    'storage_status' => 'stored',
                    'render_status' => $parseable ? 'pending' : 'warning',
                    'render_error' => $parseable ? null : $nonExtractableMessage,
                    'change_note' => $data['note'] ?? null,
                    'created_at' => now(),
                    'created_by' => $actorId,
                    'client_req_id' => (string) $data['request_id'],
                ]);

                $doc->forceFill([
                    'current_version_id' => $version->id,
                    'row_version' => ((int) ($doc->row_version ?? 1)) + 1,
                ])->save();

                if ($nextNo > 1) {
                    $this->expirePendingSuggestions((int) $doc->id, 'Tài liệu đã có phiên bản mới V'.$nextNo.'.');
                }

                $this->audit($actorId, 'document', (int) $doc->id, 'upload', null, [
                    'version_id' => $version->id,
                    'version' => $version->id,
                    'version_no' => $version->version_no,
                    'sha256' => $hash,
                    'as_contributor' => (int) $doc->owner_id !== $actorId,
                ]);

                return $version;
            });
        } catch (QueryException $e) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
            if (in_array($sqlState, ['23000', '23505', '23001'], true)
                && (str_contains($e->getMessage(), 'doc_versions') || str_contains($e->getMessage(), 'uq_doc_ver'))) {
                abort(409, 'Xung đột phiên bản khi tải lên đồng thời.');
            }
            throw $e;
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }

        if ($version->render_status->value === 'pending') {
            RenderText::dispatch($version->id)->onQueue('documents')->afterCommit();
        }

        return $version;
    }

    public function updateDocument(int $actorId, int $documentId, array $data): Document
    {
        return DB::transaction(function () use ($actorId, $documentId, $data) {
            $doc = Document::where('owner_id', $actorId)
                ->where('status', 'active')
                ->lockForUpdate()
                ->findOrFail($documentId);

            $expectedRowVer = $data['expected_row_version'] ?? $data['row_version'] ?? null;
            if ($expectedRowVer !== null && $expectedRowVer !== '' && (int) $expectedRowVer !== (int) $doc->row_version) {
                abort(409, 'Tài liệu đã được cập nhật bởi phiên làm việc khác. Vui lòng tải lại trang.');
            }

            $before = [
                'title' => $doc->title,
                'doc_type_code' => $doc->doc_type_code,
                'visibility' => $doc->visibility->value,
                'row_version' => $doc->row_version,
            ];

            $title = isset($data['title']) && trim((string) $data['title']) !== ''
                ? mb_substr(trim((string) $data['title']), 0, 255)
                : $doc->title;
            $docType = array_key_exists('doc_type_code', $data)
                ? (trim((string) $data['doc_type_code']) !== '' ? mb_substr(trim((string) $data['doc_type_code']), 0, 64) : null)
                : $doc->doc_type_code;
            $visibility = isset($data['visibility']) && in_array($data['visibility'], ['inherit', 'public', 'restricted'], true)
                ? $data['visibility']
                : $doc->visibility->value;

            $doc->forceFill([
                'title' => $title,
                'doc_type_code' => $docType,
                'visibility' => $visibility,
                'row_version' => (int) $doc->row_version + 1,
            ])->save();

            $this->audit($actorId, 'document', (int) $doc->id, 'update', $before, [
                'title' => $doc->title,
                'doc_type_code' => $doc->doc_type_code,
                'visibility' => $doc->visibility->value,
                'row_version' => $doc->row_version,
            ]);

            return $doc;
        });
    }

    public function moveDocument(
        int $actorId,
        int $documentId,
        int $targetFolderId,
        bool $confirmAcl = true,
        bool $expirePendingSuggestions = true
    ): Document {
        return DB::transaction(function () use ($actorId, $documentId, $targetFolderId, $confirmAcl, $expirePendingSuggestions) {
            $doc = Document::where('owner_id', $actorId)
                ->where('status', 'active')
                ->lockForUpdate()
                ->findOrFail($documentId);

            $source = Folder::where('status', 'active')->find($doc->folder_id);
            $target = Folder::where('status', 'active')->find($targetFolderId);
            abort_unless($source && $target && $this->access->canOnFolder($actorId, $target, 'upload'), 404);

            $beforeFolderId = (int) $doc->folder_id;
            $beforeGrants = $this->access->effectiveGrantTuplesForDocument($doc, $beforeFolderId);
            $afterGrants = $this->access->effectiveGrantTuplesForDocument($doc, (int) $target->id);
            $added = array_diff($afterGrants, $beforeGrants);
            if ($added !== [] && ! $confirmAcl) {
                throw ValidationException::withMessages([
                    'confirm_acl' => 'Di chuyển tài liệu làm mở rộng quyền truy cập (người dùng/vai trò/quyền mới). Vui lòng xác nhận (confirm_acl=1).',
                ]);
            }

            $before = ['folder_id' => $beforeFolderId, 'visibility' => $doc->visibility->value, 'effective_grants' => $beforeGrants];
            $doc->forceFill([
                'folder_id' => $target->id,
                'row_version' => (int) $doc->row_version + 1,
            ])->save();

            // Fix D-07: When called from accepting DOC-AI-01 suggestion, do NOT wipe sibling DOC-AI-02 suggestions.
            if ($expirePendingSuggestions) {
                $this->expirePendingSuggestions((int) $doc->id, 'Tài liệu đã được di chuyển thủ công.');
            }

            $this->audit($actorId, 'document', (int) $doc->id, 'move', $before, [
                'folder_id' => (int) $target->id,
                'target' => $target->id,
                'effective_grants' => $afterGrants,
                'confirm_acl' => $confirmAcl,
                'target_visibility' => $target->visibility->value,
                'acl_changed' => $added !== [],
            ]);

            return $doc;
        });
    }

    public function selectCurrentVersion(int $actorId, int $documentId, int $versionId): Document
    {
        return DB::transaction(function () use ($actorId, $documentId, $versionId) {
            $doc = Document::where('owner_id', $actorId)
                ->where('status', 'active')
                ->lockForUpdate()
                ->findOrFail($documentId);

            $version = $doc->versions()->where('storage_status', 'stored')->findOrFail($versionId);
            $before = ['current_version_id' => $doc->current_version_id];
            $doc->forceFill([
                'current_version_id' => $version->id,
                'row_version' => (int) $doc->row_version + 1,
            ])->save();

            $this->audit($actorId, 'document', (int) $doc->id, 'select', $before, [
                'version' => $version->id,
                'version_no' => $version->version_no,
            ]);

            return $doc;
        });
    }

    public function archive(int $actorId, int $documentId, bool $archived, ?string $reason = null): Document
    {
        return DB::transaction(function () use ($actorId, $documentId, $archived, $reason) {
            $doc = Document::where('owner_id', $actorId)
                ->lockForUpdate()
                ->findOrFail($documentId);
            abort_unless(in_array($doc->status->value, ['active', 'archived'], true), 409);

            $before = ['status' => $doc->status->value];
            if ($archived) {
                $this->access->revokeAllDocumentAccess($doc);
                $this->expirePendingSuggestions((int) $doc->id, 'Tài liệu đã được lưu trữ.');
            }

            $doc->forceFill([
                'status' => $archived ? 'archived' : 'active',
                'archived_at' => $archived ? now() : null,
                'row_version' => (int) $doc->row_version + 1,
            ])->save();

            $this->audit($actorId, 'document', (int) $doc->id, $archived ? 'archive' : 'restore', $before, [
                'status' => $doc->status->value,
                'shares_auto_restored' => false,
            ], $reason);

            return $doc;
        });
    }

    public function moveToTrash(int $actorId, int $documentId, ?string $reason = null): Document
    {
        return DB::transaction(function () use ($actorId, $documentId, $reason) {
            $doc = Document::where('owner_id', $actorId)
                ->lockForUpdate()
                ->findOrFail($documentId);
            abort_unless(in_array($doc->status->value, ['active', 'archived'], true), 409);

            $before = ['status' => $doc->status->value];
            $this->access->revokeAllDocumentAccess($doc);
            $this->expirePendingSuggestions((int) $doc->id, 'Tài liệu đã được chuyển vào thùng rác.');

            $doc->forceFill([
                'status' => 'trashed',
                'trashed_at' => now(),
                'trash_reason' => $reason !== null ? mb_substr($reason, 0, 255) : null,
                'row_version' => (int) $doc->row_version + 1,
            ])->save();

            $this->audit($actorId, 'document', (int) $doc->id, 'trash', $before, [
                'status' => 'trashed',
                'retention_hold' => (bool) $doc->retention_hold,
            ], $reason);

            return $doc;
        });
    }

    public function restoreFromTrash(int $actorId, int $documentId, ?string $reason = null): Document
    {
        return DB::transaction(function () use ($actorId, $documentId, $reason) {
            $doc = Document::where('owner_id', $actorId)
                ->lockForUpdate()
                ->findOrFail($documentId);
            abort_unless($doc->status->value === 'trashed', 409, 'Chỉ có thể khôi phục tài liệu đang ở thùng rác.');

            $folderActive = Folder::where('id', $doc->folder_id)->where('status', 'active')->exists();
            $targetFolderId = $doc->folder_id;
            if (! $folderActive) {
                $fallback = Folder::where('owner_id', $actorId)->where('status', 'active')->orderBy('id')->first();
                if (! $fallback) {
                    abort(409, 'Thư mục gốc đã bị xóa. Vui lòng khôi phục thư mục trước.');
                }
                $targetFolderId = $fallback->id;
            }

            $doc->forceFill([
                'status' => 'active',
                'folder_id' => $targetFolderId,
                'archived_at' => null,
                'trashed_at' => null,
                'trash_reason' => null,
                'row_version' => (int) $doc->row_version + 1,
            ])->save();

            $this->audit($actorId, 'document', (int) $doc->id, 'restore_from_trash', ['status' => 'trashed'], [
                'status' => 'active',
                'shares_auto_restored' => false,
            ], $reason);

            return $doc;
        });
    }

    public function toggleRetentionHold(int $actorId, int $documentId, bool $hold, ?string $reason = null): Document
    {
        return DB::transaction(function () use ($actorId, $documentId, $hold, $reason) {
            $doc = Document::where('owner_id', $actorId)
                ->whereIn('status', ['active', 'archived', 'trashed', 'pending_purge'])
                ->lockForUpdate()
                ->findOrFail($documentId);

            $before = ['retention_hold' => (bool) $doc->retention_hold, 'retention_reason' => $doc->retention_reason];
            $doc->forceFill([
                'retention_hold' => $hold,
                'retention_reason' => $hold ? mb_substr((string) $reason, 0, 255) : null,
                'row_version' => (int) $doc->row_version + 1,
            ])->save();

            $this->audit($actorId, 'document', (int) $doc->id, $hold ? 'retention_on' : 'retention_off', $before, [
                'retention_hold' => (bool) $doc->retention_hold,
                'retention_reason' => $doc->retention_reason,
            ], $reason);

            return $doc;
        });
    }

    public function purgeDocument(int $actorId, int $documentId, string $reason): void
    {
        DB::transaction(function () use ($actorId, $documentId, $reason) {
            $doc = Document::where('owner_id', $actorId)
                ->where('status', 'trashed')
                ->lockForUpdate()
                ->findOrFail($documentId);

            if ($doc->retention_hold) {
                abort(409, 'Không thể xóa vĩnh viễn: tài liệu đang có khóa lưu giữ (Retention Hold).');
            }

            $versions = $doc->versions()->get();
            $disk = Storage::disk('local');
            $deletedPaths = [];
            $deletedBytes = 0;
            foreach ($versions as $v) {
                $deletedBytes += (int) $v->size_bytes;
                if ($v->storage_path && $disk->exists($v->storage_path)) {
                    $disk->delete($v->storage_path);
                    $deletedPaths[] = $v->storage_path;
                }
                if ($v->markdown_path && $disk->exists($v->markdown_path)) {
                    $sharedPreview = DocumentVersion::where('markdown_path', $v->markdown_path)
                        ->where('document_id', '!=', $doc->id)
                        ->exists();
                    if (! $sharedPreview) {
                        $disk->delete($v->markdown_path);
                    }
                }
            }

            $this->access->revokeAllDocumentAccess($doc);
            $this->expirePendingSuggestions((int) $doc->id, 'Tài liệu đã bị xóa vĩnh viễn.');

            $doc->forceFill([
                'status' => 'pending_purge',
                'purged_at' => now(),
                'row_version' => (int) $doc->row_version + 1,
            ])->save();
            $doc->delete();
            ($this->quota ?? new StorageQuotaService)->release((int) $doc->owner_id, $deletedBytes);

            $this->audit($actorId, 'document', (int) $doc->id, 'purge', ['status' => 'trashed'], [
                'status' => 'pending_purge',
                'deleted_files_count' => count($deletedPaths),
            ], $reason);
        });
    }

    public function copyDocument(int $actorId, int $sourceDocumentId, ?int $targetFolderId = null, ?string $newTitle = null): Document
    {
        return DB::transaction(function () use ($actorId, $sourceDocumentId, $targetFolderId, $newTitle) {
            $source = Document::with('currentVersion')->where('status', 'active')->findOrFail($sourceDocumentId);
            $version = $source->currentVersion;
            abort_unless($version && $this->access->canDownloadVersion($actorId, $source->code, (int) $version->version_no), 403, 'Bạn không có quyền sao chép tài liệu này.');

            $destFolderId = null;
            if ($targetFolderId !== null && $targetFolderId > 0) {
                $folder = Folder::where('status', 'active')->findOrFail($targetFolderId);
                abort_unless($this->access->canOnFolder($actorId, $folder, 'upload'), 403, 'Bạn không có quyền tạo tài liệu trong thư mục đích.');
                $destFolderId = (int) $folder->id;
            } else {
                $srcFolder = $source->folder_id ? Folder::where('status', 'active')->find($source->folder_id) : null;
                if ($srcFolder && $this->access->canOnFolder($actorId, $srcFolder, 'upload')) {
                    $destFolderId = (int) $srcFolder->id;
                } else {
                    $ownFirst = Folder::where('status', 'active')->where('owner_id', $actorId)->orderBy('id')->first();
                    abort_unless($ownFirst, 422, 'Vui lòng tạo hoặc chọn thư mục đích của bạn để sao chép.');
                    $destFolderId = (int) $ownFirst->id;
                }
            }

            $disk = Storage::disk('local');
            abort_unless($version->storage_path && $disk->exists($version->storage_path), 404, 'Không tìm thấy tệp gốc để sao chép.');

            $ext = strtolower((string) pathinfo((string) $version->original_filename, PATHINFO_EXTENSION));
            $newStoragePath = 'documents/files/'.\Illuminate\Support\Str::uuid()->toString().($ext ? '.'.$ext : '');
            ($this->quota ?? new StorageQuotaService)->assertAndReserve($actorId, (int) $version->size_bytes);
            abort_unless($disk->copy($version->storage_path, $newStoragePath), 500, 'Không thể sao chép tệp.');

            $title = trim((string) ($newTitle ?? ''));
            if ($title === '') {
                $title = mb_substr($source->title.' (Bản sao)', 0, 255);
            }

            $copy = Document::forceCreate([
                'code' => bin2hex(random_bytes(16)),
                'owner_id' => $actorId,
                'folder_id' => $destFolderId,
                'title' => $title,
                'doc_type_code' => $source->doc_type_code,
                'visibility' => 'restricted',
                'status' => 'active',
                'row_version' => 1,
            ]);

            $newVer = $copy->versions()->forceCreate([
                'version_no' => 1,
                'storage_path' => $newStoragePath,
                'original_filename' => $version->original_filename,
                'mime_type' => $version->mime_type,
                'size_bytes' => $version->size_bytes,
                'sha256' => $version->sha256,
                'storage_status' => 'stored',
                'render_status' => $version->render_status->value ?? 'pending',
                'render_error' => $version->render_error,
                'markdown_path' => null,
                'change_note' => 'Bản sao từ '.$source->title,
                'client_req_id' => (string) \Illuminate\Support\Str::uuid(),
                'created_by' => $actorId,
            ]);

            if ($version->markdown_path && $disk->exists($version->markdown_path)) {
                $newMdPath = 'documents/rendered/'.\Illuminate\Support\Str::uuid()->toString().'.md';
                if ($disk->copy($version->markdown_path, $newMdPath)) {
                    $newVer->forceFill(['markdown_path' => $newMdPath])->save();
                }
            }

            $copy->forceFill(['current_version_id' => $newVer->id])->save();
            $this->audit($actorId, 'document', (int) $copy->id, 'copy', null, [
                'source_document_id' => (int) $source->id,
                'source_version_no' => (int) $version->version_no,
                'folder_id' => $destFolderId,
            ]);

            return $copy;
        });
    }

    public function toggleFavorite(int $actorId, int $documentId): bool
    {
        $doc = Document::whereIn('status', ['active', 'archived'])->findOrFail($documentId);
        abort_unless($this->access->canOnDocument($actorId, $doc, 'view'), 404);

        $exists = DB::table('doc_favorites')
            ->where('user_id', $actorId)
            ->where('document_id', $doc->id)
            ->exists();

        if ($exists) {
            DB::table('doc_favorites')
                ->where('user_id', $actorId)
                ->where('document_id', $doc->id)
                ->delete();
            $this->audit($actorId, 'document', (int) $doc->id, 'unfavorite', null, ['user_id' => $actorId]);

            return false;
        }

        DB::table('doc_favorites')->insert([
            'user_id' => $actorId,
            'document_id' => $doc->id,
            'created_at' => now(),
        ]);
        $this->audit($actorId, 'document', (int) $doc->id, 'favorite', null, ['user_id' => $actorId]);

        return true;
    }

    public function readPreviewBounded(?DocumentVersion $version, int $limit = 16000): ?string
    {
        if (! $version || ! $version->markdown_path || $version->render_status->value !== 'ready') {
            return null;
        }
        $disk = Storage::disk('local');
        if (! $disk->exists($version->markdown_path)) {
            return null;
        }
        $stream = $disk->readStream($version->markdown_path);
        if (! is_resource($stream)) {
            return mb_substr((string) ($disk->get($version->markdown_path) ?? ''), 0, $limit);
        }
        $chunk = fread($stream, $limit * 4);
        fclose($stream);

        return mb_substr((string) ($chunk === false ? '' : $chunk), 0, $limit, 'UTF-8');
    }

    private function expirePendingSuggestions(int $documentId, string $reason): void
    {
        AiSuggestion::where('document_id', $documentId)
            ->where('decision_status', 'pending')
            ->update([
                'decision_status' => 'expired',
                'decision_reason' => mb_substr($reason, 0, 255),
                'decided_at' => now(),
            ]);
    }

    private function audit(int $actorId, string $type, int $id, string $action, ?array $before = null, array $after = [], ?string $reason = null): void
    {
        DB::table('doc_audit_logs')->insert([
            'entity_type' => $type,
            'entity_id' => $id,
            'actor_id' => $actorId,
            'action' => $action,
            'before_state' => $before ? json_encode($before) : null,
            'after_state' => json_encode($after),
            'reason' => $reason,
            'created_at' => now(),
        ]);
    }
}
