<?php

namespace Modules\Documents\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Documents\Models\Document;

/**
 * Pure-HTML5 bulk actions handler with strict per-document server-side ACL checks.
 */
final class BulkDocumentService
{
    public function __construct(
        private readonly DocumentService $documents,
        private readonly DocumentAccessService $access,
    ) {}

    /**
     * @param  array<int, int>  $documentIds
     * @return array{ok: int, skipped: int, action: string}
     */
    public function execute(
        int $actorId,
        string $action,
        array $documentIds,
        ?int $targetFolderId = null,
        bool $confirmAcl = false,
        ?string $reason = null
    ): array {
        if (! in_array($action, ['favorite', 'move', 'trash', 'restore'], true)) {
            throw ValidationException::withMessages(['action' => 'Thao tác hàng loạt không hợp lệ.']);
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $documentIds), static fn (int $i) => $i > 0)));
        if ($ids === []) {
            throw ValidationException::withMessages(['document_ids' => 'Vui lòng chọn ít nhất một tài liệu.']);
        }
        $ids = array_slice($ids, 0, 50);

        $ok = 0;
        $skipped = 0;
        DB::transaction(function () use ($actorId, $action, $ids, $targetFolderId, $confirmAcl, $reason, &$ok, &$skipped): void {
            foreach ($ids as $id) {
                $doc = Document::find($id);
                if (! $doc) {
                    $skipped++;
                    continue;
                }
                if ($action === 'favorite') {
                    if ($this->access->canOnDocument($actorId, $doc, 'view')) {
                        $this->documents->toggleFavorite($actorId, $id);
                        $ok++;
                    } else {
                        $skipped++;
                    }
                    continue;
                }
                if ((int) $doc->owner_id !== $actorId) {
                    $skipped++;
                    continue;
                }
                if ($action === 'move' && $targetFolderId && $doc->status->value === 'active') {
                    $this->documents->moveDocument($actorId, $id, $targetFolderId, $confirmAcl, true);
                    $ok++;
                } elseif ($action === 'trash' && in_array($doc->status->value, ['active', 'archived'], true)) {
                    $this->documents->moveToTrash($actorId, $id, $reason ?? 'Chuyển thùng rác hàng loạt');
                    $ok++;
                } elseif ($action === 'restore' && $doc->status->value === 'trashed') {
                    $this->documents->restoreFromTrash($actorId, $id, $reason ?? 'Khôi phục hàng loạt');
                    $ok++;
                } else {
                    $skipped++;
                }
            }
        });

        return ['ok' => $ok, 'skipped' => $skipped, 'action' => $action];
    }
}
