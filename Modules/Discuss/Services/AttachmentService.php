<?php

namespace Modules\Discuss\Services;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Discuss\Enums\AttachmentSourceType;
use Modules\Discuss\Models\AttachmentRevocation;
use Modules\Discuss\Models\Channel;
use Modules\Discuss\Models\Message;
use Modules\Discuss\Models\MessageAttachment;
use Modules\Documents\Contracts\DocumentAccessContract;

final class AttachmentService
{
    public function __construct(
        private readonly ChannelAccessService $access,
        private readonly AuditLogger $audit,
    ) {}

    public function documentAccess(): ?DocumentAccessContract
    {
        return app()->bound(DocumentAccessContract::class)
            ? app(DocumentAccessContract::class)
            : null;
    }

    /**
     * Validates an array of UploadedFile instances against config limits and real MIME.
     *
     * @param  array<int, UploadedFile>  $files
     */
    public function validateUploadedFiles(array $files): void
    {
        $maxFiles = (int) config('discuss.upload.max_files', 5);
        $maxKb = (int) config('discuss.upload.max_kb', 10240);
        $allowedExt = array_map('strtolower', config('discuss.upload.extensions', []));
        $allowedMimes = config('discuss.upload.mimes', []);

        if (count($files) > $maxFiles) {
            throw ValidationException::withMessages([
                'attachments' => "Mỗi tin nhắn chỉ được đính kèm tối đa {$maxFiles} tệp.",
            ]);
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        foreach ($files as $file) {
            if (! $file instanceof UploadedFile || ! $file->isValid()) {
                throw ValidationException::withMessages(['attachments' => 'Tệp tải lên không hợp lệ.']);
            }
            $ext = strtolower($file->getClientOriginalExtension());
            if (! in_array($ext, $allowedExt, true)) {
                throw ValidationException::withMessages([
                    'attachments' => "Định dạng tệp .{$ext} không được hỗ trợ.",
                ]);
            }
            if ($file->getSize() > $maxKb * 1024) {
                throw ValidationException::withMessages([
                    'attachments' => 'Tệp vượt quá giới hạn '.($maxKb / 1024).' MB.',
                ]);
            }
            $realMime = $finfo->file($file->getRealPath());
            $matchesExtension = match ($ext) {
                'txt' => $realMime === 'text/plain',
                'csv' => in_array($realMime, ['text/plain', 'text/csv', 'application/csv'], true),
                'jpg', 'jpeg' => $realMime === 'image/jpeg',
                'png', 'gif', 'webp' => $realMime === 'image/'.$ext,
                'pdf' => $realMime === 'application/pdf',
                'zip' => in_array($realMime, ['application/zip', 'application/x-zip-compressed'], true),
                'docx', 'xlsx' => $this->matchesOfficeFormat($file, $ext),
                default => false,
            };
            if (! $matchesExtension || ! in_array($realMime, $allowedMimes, true)) {
                throw ValidationException::withMessages([
                    'attachments' => 'Nội dung tệp không khớp với định dạng được phép.',
                ]);
            }
        }
    }

    private function matchesOfficeFormat(UploadedFile $file, string $extension): bool
    {
        if (! class_exists(\ZipArchive::class)) {
            return false;
        }
        $archive = new \ZipArchive;
        if ($archive->open($file->getRealPath(), \ZipArchive::RDONLY) !== true) {
            return false;
        }
        try {
            $main = $extension === 'docx' ? 'word/document.xml' : 'xl/workbook.xml';

            return $archive->locateName('[Content_Types].xml') !== false && $archive->locateName($main) !== false;
        } finally {
            $archive->close();
        }
    }

    /**
     * @param  array<int, UploadedFile>  $files
     * @return array<int, string> Stored disk paths (for cleanup on rollback)
     */
    public function storeUploads(Channel $channel, Message $message, array $files, int $uploaderId): array
    {
        $storedPaths = [];
        $finfo = new \finfo(FILEINFO_MIME_TYPE);

        try {
            foreach ($files as $file) {
                $ext = strtolower($file->getClientOriginalExtension());
                $safeFilename = Str::uuid()->toString().($ext !== '' ? '.'.$ext : '');
                $path = $file->storeAs('discuss/'.$channel->id, $safeFilename, 'local');
                abort_unless($path !== false, 500, 'Không thể lưu tệp đính kèm.');
                $storedPaths[] = $path;

                $realMime = $finfo->file($file->getRealPath()) ?: $file->getMimeType();
                $message->attachments()->forceCreate([
                    'source_type' => AttachmentSourceType::LocalUpload->value,
                    'channel_id' => (int) $channel->id,
                    'storage_path' => $path,
                    'original_name' => Str::limit($this->sanitizeDisplayName($file->getClientOriginalName()), 230, ''),
                    'mime_type' => is_string($realMime) ? Str::limit($realMime, 120, '') : null,
                    'size_bytes' => (int) $file->getSize(),
                    'sha256' => hash_file('sha256', $file->getRealPath()),
                    'uploaded_by' => $uploaderId,
                    'created_at' => now(),
                ]);
            }
        } catch (\Throwable $error) {
            $this->cleanupPaths($storedPaths);
            throw $error;
        }

        return $storedPaths;
    }

    public function validateDocumentReference(int $actorId, ?string $docCode, ?int $docVersion): ?array
    {
        if ($docVersion !== null && ($docCode === null || trim($docCode) === '')) {
            throw ValidationException::withMessages(['document_code' => 'Cần nhập mã tài liệu khi chọn phiên bản.']);
        }
        if ($docCode === null || trim($docCode) === '') {
            return null;
        }
        $code = trim($docCode);
        $contract = $this->documentAccess();
        if (! $contract || ! $contract->canDownloadVersion($actorId, $code, $docVersion)) {
            throw ValidationException::withMessages([
                'document_code' => 'Bạn không có quyền tải tài liệu này hoặc phân hệ Documents đang tắt.',
            ]);
        }
        $meta = $contract->describe($actorId, $code, $docVersion);
        if (! $meta || ! isset($meta['version_no'], $meta['filename'])) {
            throw ValidationException::withMessages([
                'document_code' => 'Không thể xác định phiên bản tài liệu hợp lệ.',
            ]);
        }

        return $meta + ['resolved_code' => (string) ($meta['code'] ?? $code)];
    }

    public function attachDocumentReference(Channel $channel, Message $message, array $docMeta, int $uploaderId): void
    {
        $message->attachments()->forceCreate([
            'source_type' => AttachmentSourceType::DocumentsRef->value,
            'channel_id' => (int) $channel->id,
            'ext_module' => 'documents',
            'ext_record_id' => (string) $docMeta['resolved_code'],
            'ext_version_id' => (string) $docMeta['version_no'],
            'original_name' => Str::limit((string) $docMeta['filename'], 230, ''),
            'uploaded_by' => $uploaderId,
            'created_at' => now(),
        ]);
    }

    public function cleanupPaths(array $paths): void
    {
        foreach ($paths as $path) {
            if (is_string($path) && $path !== '') {
                Storage::disk('local')->delete($path);
            }
        }
    }

    /**
     * Builds ACL-checked response for downloading or inline-previewing an attachment.
     */
    public function serve(int $attachmentId, User $viewer, bool $inline = false)
    {
        $viewerId = (int) $viewer->id;
        $a = DB::table('dsc_message_attachments')->where('id', $attachmentId)->firstOrFail();
        $channel = $this->access->joinedChannelsQuery($viewerId)->findOrFail((int) $a->channel_id);
        $channel->messages()->where('status', '!=', 'retracted')->findOrFail((int) $a->message_id);

        $isRevoked = DB::table('dsc_attachment_revocations')
            ->where(['attachment_id' => $attachmentId, 'user_id' => $viewerId])
            ->whereNull('reinstated_at')
            ->exists();

        if ($a->source_type === AttachmentSourceType::LocalUpload->value) {
            abort_if($isRevoked, 404);
            abort_unless($a->storage_path && Storage::disk('local')->exists($a->storage_path), 404, 'Tệp không tồn tại.');

            $fullPath = Storage::disk('local')->path($a->storage_path);
            $actualHash = is_file($fullPath) ? hash_file('sha256', $fullPath) : false;
            if ($actualHash === false || ! $a->sha256 || ! hash_equals(strtolower((string) $a->sha256), strtolower($actualHash))) {
                Log::warning('Discuss local attachment SHA-256 mismatch', [
                    'attachment_id' => $a->id,
                    'channel_id' => $a->channel_id,
                    'user_id' => $viewerId,
                ]);
                $this->audit->log((int) $a->id, 'attachment_integrity_failed', [
                    'channel' => (int) $a->channel_id,
                    'attachment' => (int) $a->id,
                    'expected_sha256' => $a->sha256,
                    'actual_sha256' => $actualHash ?: null,
                ], 'SHA-256 mismatch on download', null, 'attachment', $viewerId);
                abort(409, 'Tệp đính kèm không còn nguyên vẹn.');
            }

            $mime = (string) ($a->mime_type ?? '');
            $inlineAllowed = $inline && in_array($mime, config('discuss.upload.inline_mimes', []), true);
            $headers = [
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ];
            if ($inlineAllowed) {
                if ($mime !== '') {
                    $headers['Content-Type'] = $mime;
                }
                if ($mime === 'application/pdf') {
                    $headers['Content-Security-Policy'] = 'sandbox';
                }

                return Storage::disk('local')->response($a->storage_path, $a->original_name, $headers, 'inline');
            }

            return Storage::disk('local')->download($a->storage_path, $a->original_name, $headers);
        }

        if ($a->source_type === AttachmentSourceType::DocumentsRef->value) {
            abort_if($isRevoked, 403, 'Tài liệu bị giới hạn');
            abort_unless($a->ext_module === 'documents' && $a->ext_record_id, 403, 'Tài liệu bị giới hạn');
            $contract = $this->documentAccess();
            $ver = $a->ext_version_id !== null && $a->ext_version_id !== '' ? (int) $a->ext_version_id : null;
            $file = $contract ? $contract->locateFile($viewerId, (string) $a->ext_record_id, $ver) : null;
            abort_unless($file && ! empty($file['path']) && Storage::disk('local')->exists($file['path']), 403, 'Tài liệu bị giới hạn');

            $headers = [
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ];
            if (! empty($file['mime'])) {
                $headers['Content-Type'] = (string) $file['mime'];
            }

            return Storage::disk('local')->download($file['path'], (string) ($file['filename'] ?? $a->original_name), $headers);
        }

        abort(404);
    }

    public function revokeOrReinstate(
        MessageAttachment $attachment,
        User $actor,
        int $targetUserId,
        bool $reinstate,
        ?string $reason = null,
        ?int $expectedChannelId = null
    ): Channel {
        $actorId = (int) $actor->id;

        return DB::transaction(function () use ($attachment, $actorId, $targetUserId, $reinstate, $reason, $expectedChannelId): Channel {
            $lockedAtt = MessageAttachment::query()->lockForUpdate()->findOrFail($attachment->id);
            if ($expectedChannelId !== null && $expectedChannelId !== (int) $lockedAtt->channel_id) {
                abort(404);
            }
            $channel = $this->access->requireActiveChannel((int) $lockedAtt->channel_id, $actorId, true, true);
            abort_unless($this->access->canManageAttachment($channel, $lockedAtt, $actorId), 403);
            abort_if($channel->archived_at !== null, 409, 'Kênh đã lưu trữ');

            $isMember = $channel->members()->where('user_id', $targetUserId)->exists();
            if (! $isMember) {
                throw ValidationException::withMessages(['user' => 'Thành viên không thuộc kênh này.']);
            }

            $cleanReason = $reason !== null && trim($reason) !== '' ? trim($reason) : null;
            $rev = AttachmentRevocation::query()
                ->where('attachment_id', $lockedAtt->id)
                ->where('user_id', $targetUserId)
                ->lockForUpdate()
                ->first();
            $before = $rev ? [
                'revoked_at' => $rev->revoked_at?->toIso8601String(),
                'reinstated_at' => $rev->reinstated_at?->toIso8601String(),
                'reason' => $rev->reason,
            ] : null;

            if ($reinstate) {
                if ($rev && $rev->reinstated_at === null) {
                    $rev->forceFill([
                        'reinstated_at' => now(),
                        'reason' => $cleanReason ?? $rev->reason,
                    ])->save();
                    $this->audit->log((int) $lockedAtt->id, 'attachment_reinstate', [
                        'channel' => (int) $channel->id,
                        'attachment' => (int) $lockedAtt->id,
                        'user' => $targetUserId,
                        'reinstated_at' => $rev->reinstated_at->toIso8601String(),
                    ], $cleanReason, $before, 'attachment', $actorId);
                }
            } else {
                $rev ??= new AttachmentRevocation;
                $rev->forceFill([
                    'attachment_id' => (int) $lockedAtt->id,
                    'user_id' => $targetUserId,
                    'reason' => $cleanReason,
                    'revoked_by' => $actorId,
                    'revoked_at' => now(),
                    'reinstated_at' => null,
                ])->save();
                $this->audit->log((int) $lockedAtt->id, 'attachment_revoke', [
                    'channel' => (int) $channel->id,
                    'attachment' => (int) $lockedAtt->id,
                    'user' => $targetUserId,
                    'revoked_at' => $rev->revoked_at->toIso8601String(),
                ], $cleanReason, $before, 'attachment', $actorId);
            }

            return $channel;
        });
    }

    /**
     * Formats an attachment row for API responses, checking ACL per viewer.
     *
     * @param  array<int, int>  $revokedIdsForViewer
     */
    public function formatForViewer(object $att, int $viewerId, array $revokedIdsForViewer, ?DocumentAccessContract $contract = null): array
    {
        $attId = (int) $att->id;
        $sourceType = is_object($att->source_type) ? $att->source_type->value : (string) $att->source_type;
        $revoked = in_array($attId, $revokedIdsForViewer, true);

        if ($sourceType === AttachmentSourceType::DocumentsRef->value) {
            if ($revoked || ! $contract || $att->ext_module !== 'documents' || ! $att->ext_record_id) {
                return [
                    'id' => $attId,
                    'source_type' => AttachmentSourceType::DocumentsRef->value,
                    'label' => 'Tài liệu bị giới hạn',
                    'mime_type' => null,
                    'size_bytes' => null,
                    'previewable' => false,
                    'allowed' => false,
                    'can_download' => false,
                    'revoked' => $revoked,
                    'download_url' => null,
                    'preview_url' => null,
                ];
            }
            $ver = $att->ext_version_id !== null && $att->ext_version_id !== '' ? (int) $att->ext_version_id : null;
            $desc = $contract->describe($viewerId, (string) $att->ext_record_id, $ver);
            if ($desc === null) {
                return [
                    'id' => $attId,
                    'source_type' => AttachmentSourceType::DocumentsRef->value,
                    'label' => 'Tài liệu bị giới hạn',
                    'mime_type' => null,
                    'size_bytes' => null,
                    'previewable' => false,
                    'allowed' => false,
                    'can_download' => false,
                    'revoked' => false,
                    'download_url' => null,
                    'preview_url' => null,
                ];
            }
            $canDl = $contract->canDownloadVersion($viewerId, (string) $att->ext_record_id, $ver);

            return [
                'id' => $attId,
                'source_type' => AttachmentSourceType::DocumentsRef->value,
                'label' => $desc['title'].' (v'.$desc['version_no'].') · '.$desc['filename'],
                'mime_type' => null,
                'size_bytes' => null,
                'previewable' => false,
                'allowed' => true,
                'can_download' => $canDl,
                'revoked' => false,
                'download_url' => $canDl ? "/modules/discuss/attachments/{$attId}" : null,
                'preview_url' => null,
            ];
        }

        $mime = $att->mime_type ? (string) $att->mime_type : null;
        $previewable = ! $revoked && $mime !== null && in_array($mime, config('discuss.upload.inline_mimes', []), true);

        return [
            'id' => $attId,
            'source_type' => AttachmentSourceType::LocalUpload->value,
            'label' => $revoked ? 'Tệp đã bị thu hồi quyền truy cập' : (string) $att->original_name,
            'mime_type' => $revoked ? null : $mime,
            'size_bytes' => $revoked ? null : ($att->size_bytes !== null ? (int) $att->size_bytes : null),
            'previewable' => $previewable,
            'allowed' => ! $revoked,
            'can_download' => ! $revoked,
            'revoked' => $revoked,
            'download_url' => ! $revoked ? "/modules/discuss/attachments/{$attId}" : null,
            'preview_url' => $previewable ? "/modules/discuss/attachments/{$attId}?inline=1" : null,
        ];
    }

    /**
     * Lists shared attachments in a channel for the right-hand "Files" panel.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listChannelFiles(Channel $channel, User $viewer): array
    {
        $viewerId = (int) $viewer->id;
        $role = $this->access->roleOf($channel, $viewerId);
        abort_unless($role, 404);

        $rows = MessageAttachment::query()
            ->where('channel_id', $channel->id)
            ->whereHas('message', fn ($q) => $q->where('status', '!=', 'retracted'))
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        if ($rows->isEmpty()) {
            return [];
        }

        $attIds = $rows->pluck('id')->all();
        $revokedIds = DB::table('dsc_attachment_revocations')
            ->whereIn('attachment_id', $attIds)
            ->where('user_id', $viewerId)
            ->whereNull('reinstated_at')
            ->pluck('attachment_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $allRevs = DB::table('dsc_attachment_revocations')
            ->whereIn('attachment_id', $attIds)
            ->whereNull('reinstated_at')
            ->get()
            ->groupBy('attachment_id');

        $uploaderNames = User::query()
            ->whereIn('id', $rows->pluck('uploaded_by')->unique()->values())
            ->pluck('name', 'id');

        $contract = $this->documentAccess();

        return $rows->map(function (MessageAttachment $att) use ($channel, $viewerId, $role, $revokedIds, $allRevs, $uploaderNames, $contract) {
            $base = $this->formatForViewer($att, $viewerId, $revokedIds, $contract);
            $canManage = $channel->archived_at === null && $this->access->canManageAttachmentWithRole($channel, $att, $viewerId, $role);
            $revokedUsers = $canManage
                ? ($allRevs->get($att->id) ?? collect())->map(fn ($r) => [
                    'user_id' => (int) $r->user_id,
                    'reason' => $r->reason,
                ])->values()->all()
                : [];

            return $base + [
                'message_id' => (int) $att->message_id,
                'uploaded_by' => (int) $att->uploaded_by,
                'uploaded_by_name' => (string) ($uploaderNames[$att->uploaded_by] ?? '#'.$att->uploaded_by),
                'created_at' => $att->created_at?->toIso8601String(),
                'can_manage' => $canManage,
                'revoked_users' => $revokedUsers,
            ];
        })->values()->all();
    }

    private function sanitizeDisplayName(string $name): string
    {
        $clean = basename(str_replace('\\', '/', $name));
        $clean = preg_replace('/[\x00-\x1F\x7F]+/', '', $clean) ?? 'file';

        return $clean !== '' ? $clean : 'file';
    }
}
