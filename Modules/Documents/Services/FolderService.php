<?php

namespace Modules\Documents\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Documents\Models\Document;
use Modules\Documents\Models\Folder;
use Modules\Documents\Models\Permission;

final class FolderService
{
    public function __construct(private readonly DocumentAccessService $access) {}

    public function createFolder(int $actorId, array $data): Folder
    {
        return DB::transaction(function () use ($actorId, $data) {
            $tree = Folder::where('status', 'active')
                ->where('owner_id', $actorId)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $parentId = isset($data['parent']) && $data['parent'] !== '' ? (int) $data['parent'] : null;
            $parent = $parentId ? $tree->get($parentId) : null;
            abort_if($parentId && ! $parent, 404);

            $name = trim((string) $data['name']);
            if ($tree->first(fn (Folder $f) => (int) ($f->parent_id ?? 0) === (int) ($parent?->id ?? 0) && $f->name === $name)) {
                throw ValidationException::withMessages(['name' => 'Tên thư mục đã tồn tại ở đây.']);
            }

            $visibility = in_array($data['visibility'] ?? 'restricted', ['public', 'restricted'], true)
                ? ($data['visibility'] ?? 'restricted')
                : 'restricted';
            // Default to inheriting ACL when creating a subfolder (matches ERP-Local documents_core.php).
            $inheritAcl = array_key_exists('inherit_acl', $data) && $data['inherit_acl'] !== null
                ? (bool) $data['inherit_acl']
                : ($parent !== null);

            $folder = Folder::forceCreate([
                'name' => $name,
                'parent_id' => $parent?->id,
                'parent_scope_id' => $parent?->id ?? 0,
                'depth' => $parent ? $parent->depth + 1 : 0,
                'visibility' => $visibility,
                'inherit_acl' => $inheritAcl,
                'owner_id' => $actorId,
                'status' => 'active',
                'code' => bin2hex(random_bytes(12)),
                'row_version' => 1,
            ]);

            $this->access->forgetRequestCache();
            $this->audit($actorId, 'folder', $folder->id, 'create', null, [
                'name' => $folder->name,
                'parent_id' => $folder->parent_id,
                'visibility' => $folder->visibility->value,
                'inherit_acl' => $folder->inherit_acl,
            ]);

            return $folder;
        });
    }

    public function updateFolder(int $actorId, int $folderId, array $data): Folder
    {
        return DB::transaction(function () use ($actorId, $folderId, $data) {
            $folder = Folder::where('status', 'active')
                ->where('owner_id', $actorId)
                ->lockForUpdate()
                ->findOrFail($folderId);

            $before = [
                'name' => $folder->name,
                'visibility' => $folder->visibility->value,
                'inherit_acl' => $folder->inherit_acl,
                'row_version' => $folder->row_version,
            ];

            $name = isset($data['name']) ? trim((string) $data['name']) : $folder->name;
            if ($name !== $folder->name) {
                $exists = Folder::where('owner_id', $actorId)
                    ->where('status', 'active')
                    ->where('id', '!=', $folder->id)
                    ->where('parent_scope_id', (int) ($folder->parent_id ?? 0))
                    ->where('name', $name)
                    ->exists();
                if ($exists) {
                    throw ValidationException::withMessages(['name' => 'Tên thư mục đã tồn tại ở đây.']);
                }
            }

            $visibility = isset($data['visibility']) && in_array($data['visibility'], ['public', 'restricted'], true)
                ? $data['visibility']
                : $folder->visibility->value;
            $inheritAcl = array_key_exists('inherit_acl', $data) ? (bool) $data['inherit_acl'] : $folder->inherit_acl;

            $folder->forceFill([
                'name' => $name,
                'visibility' => $visibility,
                'inherit_acl' => $inheritAcl,
                'row_version' => (int) $folder->row_version + 1,
            ])->save();

            $this->access->forgetRequestCache();
            $this->audit($actorId, 'folder', $folder->id, 'update', $before, [
                'name' => $folder->name,
                'visibility' => $folder->visibility->value,
                'inherit_acl' => $folder->inherit_acl,
                'row_version' => $folder->row_version,
            ]);

            return $folder;
        });
    }

    public function moveFolder(int $actorId, int $folderId, ?int $targetParentId, bool $confirmAcl = false): Folder
    {
        return DB::transaction(function () use ($actorId, $folderId, $targetParentId, $confirmAcl) {
            $tree = Folder::where('status', 'active')
                ->where('owner_id', $actorId)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $folder = $tree->get($folderId);
            abort_unless($folder, 404);

            $target = $targetParentId ? $tree->get($targetParentId) : null;
            abort_if($targetParentId && ! $target, 404);

            $seen = [$folder->id => true];
            for ($node = $target; $node; $node = $tree->get($node->parent_id)) {
                if (isset($seen[$node->id])) {
                    throw ValidationException::withMessages([
                        'target' => 'Không thể chuyển vào chính thư mục này hoặc thư mục con.',
                    ]);
                }
                $seen[$node->id] = true;
            }

            if ($tree->first(fn (Folder $f) => (int) $f->id !== (int) $folder->id && (int) ($f->parent_id ?? 0) === (int) ($target?->id ?? 0) && $f->name === $folder->name)) {
                throw ValidationException::withMessages(['target' => 'Đích đã có thư mục cùng tên.']);
            }

            $beforeParentId = $folder->parent_id ? (int) $folder->parent_id : null;
            $beforeInherited = $folder->inherit_acl
                ? $this->access->inheritedGrantTuplesFromParent($beforeParentId, $actorId)
                : [];
            $afterInherited = $folder->inherit_acl
                ? $this->access->inheritedGrantTuplesFromParent($target?->id ? (int) $target->id : null, $actorId)
                : [];
            if (array_diff($afterInherited, $beforeInherited) !== [] && ! $confirmAcl) {
                throw ValidationException::withMessages([
                    'confirm_acl' => 'Di chuyển thư mục làm mở rộng quyền kế thừa (người dùng/vai trò/quyền mới). Vui lòng xác nhận (confirm_acl=1).',
                ]);
            }

            $before = ['parent_id' => $beforeParentId, 'depth' => $folder->depth, 'inherited_grants' => $beforeInherited];
            $folder->forceFill([
                'parent_id' => $target?->id,
                'parent_scope_id' => $target?->id ?? 0,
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

            $this->access->forgetRequestCache();
            $this->audit($actorId, 'folder', $folder->id, 'move', $before, [
                'parent_id' => $folder->parent_id,
                'depth' => $folder->depth,
                'inherited_grants' => $afterInherited,
                'confirm_acl' => $confirmAcl,
            ]);

            return $folder;
        });
    }

    public function trashFolder(int $actorId, int $folderId, ?string $reason = null): Folder
    {
        return DB::transaction(function () use ($actorId, $folderId, $reason) {
            $tree = Folder::where('status', 'active')
                ->where('owner_id', $actorId)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $folder = $tree->get($folderId);
            abort_unless($folder, 404);

            $subtreeIds = $this->collectSubtreeIds($tree, (int) $folder->id);
            $hasRetentionHold = Document::whereIn('folder_id', $subtreeIds)
                ->where('status', 'active')
                ->where('retention_hold', true)
                ->exists();
            if ($hasRetentionHold) {
                abort(409, 'Thư mục chứa tài liệu đang bị khóa lưu giữ (Retention Hold).');
            }

            Folder::whereIn('id', $subtreeIds)->update([
                'status' => 'trashed',
                'trashed_at' => now(),
            ]);

            $this->access->forgetRequestCache();
            $this->audit($actorId, 'folder', $folder->id, 'trash', ['status' => 'active'], [
                'status' => 'trashed',
                'subtree_count' => count($subtreeIds),
            ], $reason);

            return $folder->fresh();
        });
    }

    public function restoreFolder(int $actorId, int $folderId): Folder
    {
        return DB::transaction(function () use ($actorId, $folderId) {
            $folder = Folder::where('status', 'trashed')
                ->where('owner_id', $actorId)
                ->lockForUpdate()
                ->findOrFail($folderId);

            $parentActive = $folder->parent_id
                ? Folder::where('id', $folder->parent_id)->where('status', 'active')->exists()
                : false;

            $newParentId = $parentActive ? $folder->parent_id : null;
            $folder->forceFill([
                'status' => 'active',
                'trashed_at' => null,
                'parent_id' => $newParentId,
                'parent_scope_id' => $newParentId ?? 0,
                'depth' => $parentActive ? $folder->depth : 0,
            ])->save();

            $this->access->forgetRequestCache();
            $this->audit($actorId, 'folder', $folder->id, 'restore', ['status' => 'trashed'], ['status' => 'active']);

            return $folder;
        });
    }

    /**
     * @param  array<int, string>  $actions
     */
    public function grantFolderPermission(int $actorId, int $folderId, string $subjectType, string $subjectId, array $actions, ?Carbon $expiresAt = null): Permission
    {
        return DB::transaction(function () use ($actorId, $folderId, $subjectType, $subjectId, $actions, $expiresAt) {
            $folder = Folder::where('status', 'active')
                ->where('owner_id', $actorId)
                ->lockForUpdate()
                ->findOrFail($folderId);

            $validActions = array_values(array_intersect($actions, DocumentAccessService::ACTIONS));
            if ($validActions === []) {
                $validActions = ['view'];
            }

            $perm = Permission::where([
                'resource_type' => 'folder',
                'resource_id' => $folder->id,
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
            ])->first() ?? new Permission;

            $perm->forceFill([
                'resource_type' => 'folder',
                'resource_id' => $folder->id,
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
                'actions_json' => $validActions,
                'granted_by' => $actorId,
                'expires_at' => $expiresAt,
                'revoked_at' => null,
            ])->save();

            $this->access->forgetRequestCache();
            $this->audit($actorId, 'folder', $folder->id, 'share', null, [
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
                'actions' => $validActions,
                'expires_at' => $expiresAt?->toIso8601String(),
            ]);

            return $perm;
        });
    }

    public function revokeFolderPermission(int $actorId, int $folderId, int $permissionId): void
    {
        DB::transaction(function () use ($actorId, $folderId, $permissionId) {
            $folder = Folder::where('status', 'active')
                ->where('owner_id', $actorId)
                ->lockForUpdate()
                ->findOrFail($folderId);

            $perm = $this->access->activeGrants('folder')
                ->where('resource_id', $folder->id)
                ->where('id', $permissionId)
                ->firstOrFail();

            $perm->forceFill(['revoked_at' => now()])->save();
            $this->access->forgetRequestCache();
            $this->audit($actorId, 'folder', $folder->id, 'revoke', null, [
                'permission_id' => $perm->id,
                'subject_id' => $perm->subject_id,
            ]);
        });
    }

    /**
     * @return array<int, int>
     */
    private function collectSubtreeIds($tree, int $rootId): array
    {
        $children = $tree->groupBy('parent_id');
        $ids = [];
        $queue = [$rootId];
        while ($current = array_pop($queue)) {
            $ids[] = (int) $current;
            foreach ($children->get($current, []) as $child) {
                $queue[] = (int) $child->id;
            }
        }

        return $ids;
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
