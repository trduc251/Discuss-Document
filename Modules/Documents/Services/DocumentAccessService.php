<?php

namespace Modules\Documents\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Documents\Contracts\DocumentAccessContract;
use Modules\Documents\Enums\DocumentStatus;
use Modules\Documents\Enums\DocumentVisibility;
use Modules\Documents\Enums\FolderStatus;
use Modules\Documents\Enums\FolderVisibility;
use Modules\Documents\Enums\PermissionResourceType;
use Modules\Documents\Enums\PermissionSubjectType;
use Modules\Documents\Enums\VersionStorageStatus;
use Modules\Documents\Models\Document;
use Modules\Documents\Models\DocumentVersion;
use Modules\Documents\Models\Folder;
use Modules\Documents\Models\Permission;
use Modules\Documents\Models\ShareLink;

final class DocumentAccessService implements DocumentAccessContract
{
    public const ACTIONS = ['view', 'download', 'upload', 'share', 'delete', 'manage'];

    /**
     * Request-scoped memoization helper: safe inside long-lived CLI test runners because
     * attributes live on the current HTTP Request instance, never on the singleton.
     */
    private function requestCacheGet(string $key, callable $compute): mixed
    {
        $req = app()->bound('request') ? request() : null;
        if (! $req || ! $req->attributes) {
            return $compute();
        }
        $attrKey = '_doc_acl_'.$key;
        if ($req->attributes->has($attrKey)) {
            return $req->attributes->get($attrKey);
        }
        $val = $compute();
        $req->attributes->set($attrKey, $val);

        return $val;
    }

    public function forgetRequestCache(): void
    {
        $req = app()->bound('request') ? request() : null;
        if (! $req || ! $req->attributes) {
            return;
        }
        foreach (array_keys($req->attributes->all()) as $k) {
            if (str_starts_with($k, '_doc_acl_')) {
                $req->attributes->remove($k);
            }
        }
    }

    public function isModuleActive(): bool
    {
        $metadata = base_path('Modules/Documents/Config/config.php');
        if (! is_file($metadata)) {
            return false;
        }
        $config = require $metadata;
        $enabled = Schema::hasTable('system_modules')
            ? DB::table('system_modules')->where('code', 'Documents')->value('enabled')
            : null;

        return (bool) ($enabled ?? $config['enabled'] ?? true);
    }

    /**
     * @return Builder<Permission>
     */
    public function activeGrants(
        PermissionResourceType|string $resourceType = PermissionResourceType::Document,
        PermissionSubjectType|string|null $subjectType = null
    ): Builder {
        $type = $resourceType instanceof PermissionResourceType ? $resourceType->value : $resourceType;

        $query = Permission::query()
            ->where('resource_type', $type)
            ->whereNull('revoked_at')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));

        if ($subjectType !== null) {
            $sub = $subjectType instanceof PermissionSubjectType ? $subjectType->value : $subjectType;
            $query->where('subject_type', $sub);
        }

        return $query;
    }

    public function activePermissionsQuery(string $resourceType): Builder
    {
        return $this->activeGrants($resourceType);
    }

    /**
     * Load fresh Spatie role names for the user without trusting stale relations across requests.
     *
     * @return list<string>
     */
    public function roleNamesForUser(int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }

        try {
            $user = User::query()->find($userId);
            if (! $user || ! method_exists($user, 'getRoleNames')) {
                return [];
            }

            return $user->unsetRelation('roles')
                ->getRoleNames()
                ->map(fn ($name) => (string) $name)
                ->filter(fn (string $name) => $name !== '')
                ->values()
                ->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Alias compatible with Agent 02 callers (returns role names).
     *
     * @return list<string>
     */
    public function resolveUserRoleIds(int $userId): array
    {
        return $this->roleNamesForUser($userId);
    }

    /**
     * Load all active folders once per HTTP request for fast tree traversal.
     *
     * @return \Illuminate\Support\Collection<int, Folder>
     */
    private function activeFolderMap()
    {
        return $this->requestCacheGet('active_folders', function () {
            return Folder::query()
                ->where('status', FolderStatus::Active->value)
                ->get(['id', 'parent_id', 'inherit_acl', 'visibility', 'owner_id', 'status'])
                ->keyBy('id');
        });
    }

    /**
     * @param  Builder<Permission>  $query
     * @param  list<string>  $roleNames
     * @return Builder<Permission>
     */
    private function applySubjectFilter(Builder $query, int $userId, array $roleNames): Builder
    {
        return $query->where(function ($sub) use ($userId, $roleNames) {
            $sub->where(function ($u) use ($userId) {
                $u->where('subject_type', PermissionSubjectType::User->value)
                    ->where('subject_id', (string) $userId);
            });

            if ($roleNames !== []) {
                $sub->orWhere(function ($r) use ($roleNames) {
                    $r->where('subject_type', PermissionSubjectType::Role->value)
                        ->whereIn('subject_id', $roleNames);
                });
            }
        });
    }

    public function hasDirectGrant(string $resourceType, int $resourceId, int $userId, array $roleNames, string $action): bool
    {
        return $this->applySubjectFilter($this->activeGrants($resourceType), $userId, $roleNames)
            ->where('resource_id', $resourceId)
            ->whereJsonContains('actions_json', $action)
            ->exists();
    }

    /**
     * Walk upward from $folderId through active folders, stopping AFTER the first
     * folder with inherit_acl = false. Guards against cycles.
     *
     * @return list<int>
     */
    public function ancestorAclChain(int $folderId): array
    {
        $folders = $this->activeFolderMap();

        $chain = [];
        $visited = [];
        $currentId = $folderId;

        while ($currentId && ! isset($visited[$currentId])) {
            $folder = $folders->get($currentId);
            if (! $folder) {
                break;
            }
            $visited[$currentId] = true;
            $chain[] = (int) $folder->id;

            if (! $folder->inherit_acl) {
                break;
            }

            $currentId = $folder->parent_id ? (int) $folder->parent_id : 0;
        }

        return $chain;
    }

    /**
     * Folder IDs from which a document inherits permissions (empty when restricted).
     *
     * @return list<int>
     */
    public function effectiveFolderIdsForDocument(Document $document, ?int $folderIdOverride = null): array
    {
        if ($document->visibility === DocumentVisibility::Restricted) {
            return [];
        }

        $folderId = $folderIdOverride ?? (int) $document->folder_id;
        if ($folderId <= 0) {
            return [];
        }

        return $this->ancestorAclChain($folderId);
    }

    /**
     * Active folder IDs visible to $userId via direct folder grants plus active
     * descendant folders whose inherit_acl chain remains unbroken.
     *
     * Note: Does NOT include owned folders — matches ERP-Local tests/documents_core.php
     * where shared folders are listed separately from owned folders.
     *
     * @return list<int>
     */
    public function visibleFolderIdsForUser(int $userId, string $action = 'view'): array
    {
        if (! $this->isModuleActive()) {
            return [];
        }

        $roleNames = $this->roleNamesForUser($userId);

        $directlyGranted = $this->applySubjectFilter($this->activeGrants(PermissionResourceType::Folder), $userId, $roleNames)
            ->whereJsonContains('actions_json', $action)
            ->pluck('resource_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $folders = $this->activeFolderMap();
        $childrenByParent = $folders->groupBy(fn (Folder $f) => (int) ($f->parent_id ?? 0));

        $result = [];
        $queue = [];

        foreach ($directlyGranted as $folderId) {
            if ($folders->has($folderId) && ! isset($result[$folderId])) {
                $result[$folderId] = true;
                $queue[] = $folderId;
            }
        }

        if (in_array($action, ['view', 'download'], true)) {
            foreach ($folders as $folder) {
                $fid = (int) $folder->id;
                if ($folder->visibility === FolderVisibility::Public && ! isset($result[$fid])) {
                    $result[$fid] = true;
                    $queue[] = $fid;
                }
            }
        }

        if ($queue === []) {
            return [];
        }

        while ($currentId = array_shift($queue)) {
            foreach ($childrenByParent->get($currentId, []) as $child) {
                $childId = (int) $child->id;
                if (! $child->inherit_acl || isset($result[$childId])) {
                    continue;
                }
                $result[$childId] = true;
                $queue[] = $childId;
            }
        }

        return array_keys($result);
    }

    /**
     * All active folder IDs accessible to $userId (owned + directly granted + public + inherited).
     *
     * @return list<int>
     */
    public function visibleFolderIds(int $userId, string $action = 'view', ?array $roleNames = null): array
    {
        if (! $this->isModuleActive()) {
            return [];
        }

        $folders = $this->activeFolderMap();
        $owned = [];
        foreach ($folders as $folder) {
            if ((int) $folder->owner_id === $userId) {
                $owned[] = (int) $folder->id;
            }
        }
        $shared = $this->visibleFolderIdsForUser($userId, $action);

        return array_values(array_unique(array_merge($owned, $shared)));
    }

    public function visibleFoldersQuery(int $userId, string $action = 'view', ?array $roleNames = null): Builder
    {
        $ids = $this->visibleFolderIds($userId, $action, $roleNames);
        if ($ids === []) {
            return Folder::query()->whereRaw('1 = 0');
        }

        return Folder::query()->where('status', FolderStatus::Active->value)->whereIn('id', $ids);
    }

    public function canOnFolder(int $userId, Folder $folder, string $action = 'view', ?array $roleNames = null): bool
    {
        if (! $this->isModuleActive()) {
            return false;
        }
        if ($folder->status !== FolderStatus::Active) {
            return (int) $folder->owner_id === $userId && in_array($action, ['view', 'manage', 'delete'], true);
        }
        if ((int) $folder->owner_id === $userId) {
            return true;
        }
        $roleNames ??= $this->roleNamesForUser($userId);

        if ($folder->visibility === FolderVisibility::Public && in_array($action, ['view', 'download'], true)) {
            return true;
        }

        $chain = $this->ancestorAclChain((int) $folder->id);
        if ($chain === []) {
            return false;
        }

        $folders = $this->activeFolderMap();
        if (in_array($action, ['view', 'download'], true)) {
            foreach ($chain as $fid) {
                $f = $folders->get($fid);
                if ($f && ($f->visibility === FolderVisibility::Public || (int) $f->owner_id === $userId)) {
                    return true;
                }
            }
        } else {
            foreach ($chain as $fid) {
                $f = $folders->get($fid);
                if ($f && (int) $f->owner_id === $userId) {
                    return true;
                }
            }
        }

        return $this->applySubjectFilter($this->activeGrants(PermissionResourceType::Folder), $userId, $roleNames)
            ->whereIn('resource_id', $chain)
            ->whereJsonContains('actions_json', $action)
            ->exists();
    }

    public function canOnDocument(int $userId, Document $document, string $action = 'view', ?array $roleNames = null): bool
    {
        if (! $this->isModuleActive()) {
            return false;
        }
        if ($document->trashed() || $document->status !== DocumentStatus::Active) {
            return (int) $document->owner_id === $userId && in_array($action, ['view', 'manage', 'delete'], true);
        }
        if ((int) $document->owner_id === $userId) {
            return true;
        }

        $roleNames ??= $this->roleNamesForUser($userId);

        if ($this->applySubjectFilter($this->activeGrants(PermissionResourceType::Document), $userId, $roleNames)
            ->where('resource_id', $document->id)
            ->whereJsonContains('actions_json', $action)
            ->exists()) {
            return true;
        }

        if ($document->visibility === DocumentVisibility::Public && in_array($action, ['view', 'download'], true)) {
            return true;
        }

        $folderIds = $this->effectiveFolderIdsForDocument($document);
        if ($folderIds === []) {
            return false;
        }

        if (in_array($action, ['view', 'download'], true)) {
            $folders = $this->activeFolderMap();
            foreach ($folderIds as $fid) {
                $f = $folders->get($fid);
                if ($f && $f->visibility === FolderVisibility::Public) {
                    return true;
                }
            }
        }

        return $this->applySubjectFilter($this->activeGrants(PermissionResourceType::Folder), $userId, $roleNames)
            ->whereIn('resource_id', $folderIds)
            ->whereJsonContains('actions_json', $action)
            ->exists();
    }

    /**
     * Effective non-owner user IDs who have any active grant on a document
     * (direct document grant + inherited folder grants when not restricted).
     *
     * @return list<int>
     */
    public function effectiveUserIdsForDocument(Document $document, ?int $folderIdOverride = null): array
    {
        $ownerId = (int) $document->owner_id;

        $userIds = $this->activeGrants(PermissionResourceType::Document, PermissionSubjectType::User)
            ->where('resource_id', $document->id)
            ->pluck('subject_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $folderIds = $this->effectiveFolderIdsForDocument($document, $folderIdOverride);
        if ($folderIds !== []) {
            $inherited = $this->activeGrants(PermissionResourceType::Folder, PermissionSubjectType::User)
                ->whereIn('resource_id', $folderIds)
                ->pluck('subject_id')
                ->map(fn ($id) => (int) $id)
                ->all();
            $userIds = array_merge($userIds, $inherited);
        }

        $unique = array_values(array_unique(array_filter($userIds, fn (int $id) => $id > 0 && $id !== $ownerId)));
        sort($unique);

        return $unique;
    }

    /**
     * Effective non-owner grant tuples ("subject_type:subject_id:action") on a document.
     *
     * @return list<string>
     */
    public function effectiveGrantTuplesForDocument(Document $document, ?int $folderIdOverride = null): array
    {
        $ownerId = (int) $document->owner_id;
        $tuples = [];

        $directGrants = $this->activeGrants(PermissionResourceType::Document)
            ->where('resource_id', $document->id)
            ->get(['subject_type', 'subject_id', 'actions_json']);
        $this->collectGrantTuples($directGrants, $ownerId, $tuples);

        $folderIds = $this->effectiveFolderIdsForDocument($document, $folderIdOverride);
        if ($folderIds !== []) {
            $folderGrants = $this->activeGrants(PermissionResourceType::Folder)
                ->whereIn('resource_id', $folderIds)
                ->get(['subject_type', 'subject_id', 'actions_json']);
            $this->collectGrantTuples($folderGrants, $ownerId, $tuples);
        }

        $unique = array_values(array_unique($tuples));
        sort($unique);

        return $unique;
    }

    /**
     * Inherited grant tuples ("subject_type:subject_id:action") from a folder's ancestor chain.
     *
     * @return list<string>
     */
    public function inheritedGrantTuplesFromParent(?int $parentId, int $excludeOwnerId): array
    {
        if (! $parentId || $parentId <= 0) {
            return [];
        }

        $chain = $this->ancestorAclChain($parentId);
        if ($chain === []) {
            return [];
        }

        $tuples = [];
        $grants = $this->activeGrants(PermissionResourceType::Folder)
            ->whereIn('resource_id', $chain)
            ->get(['subject_type', 'subject_id', 'actions_json']);
        $this->collectGrantTuples($grants, $excludeOwnerId, $tuples);

        $unique = array_values(array_unique($tuples));
        sort($unique);

        return $unique;
    }

    /**
     * @param  iterable<Permission>  $grants
     * @param  list<string>  $tuples
     */
    private function collectGrantTuples(iterable $grants, int $excludeOwnerId, array &$tuples): void
    {
        foreach ($grants as $grant) {
            $subjectType = $grant->subject_type instanceof PermissionSubjectType
                ? $grant->subject_type->value
                : (string) $grant->subject_type;
            $subjectId = (string) $grant->subject_id;
            if ($subjectType === PermissionSubjectType::User->value && (int) $subjectId === $excludeOwnerId) {
                continue;
            }
            $actions = is_array($grant->actions_json) ? $grant->actions_json : [];
            foreach ($actions as $action) {
                if (is_string($action) && $action !== '') {
                    $tuples[] = $subjectType.':'.$subjectId.':'.$action;
                }
            }
        }
    }

    /**
     * Non-owner user IDs with access via ancestor chain.
     *
     * @return list<int>
     */
    public function inheritedUserIdsFromParent(?int $parentId, int $excludeOwnerId): array
    {
        if (! $parentId || $parentId <= 0) {
            return [];
        }

        $chain = $this->ancestorAclChain($parentId);
        if ($chain === []) {
            return [];
        }

        $userIds = $this->activeGrants(PermissionResourceType::Folder, PermissionSubjectType::User)
            ->whereIn('resource_id', $chain)
            ->pluck('subject_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $unique = array_values(array_unique(array_filter($userIds, fn (int $id) => $id > 0 && $id !== $excludeOwnerId)));
        sort($unique);

        return $unique;
    }

    /**
     * @return Builder<Document>
     */
    public function visibleDocumentsQuery(int $userId, string $action = 'view'): Builder
    {
        if (! $this->isModuleActive()) {
            return Document::query()->whereRaw('1 = 0');
        }

        $roleNames = $this->roleNamesForUser($userId);

        $directIds = $this->applySubjectFilter($this->activeGrants(PermissionResourceType::Document), $userId, $roleNames)
            ->whereJsonContains('actions_json', $action)
            ->select('resource_id');

        $inheritedFolderIds = $this->visibleFolderIdsForUser($userId, $action);
        $allowPublic = in_array($action, ['view', 'download'], true);

        return Document::query()
            ->where('status', DocumentStatus::Active->value)
            ->where(function ($q) use ($userId, $directIds, $inheritedFolderIds, $allowPublic) {
                $q->where('owner_id', $userId)
                    ->orWhereIn('id', $directIds);

                if ($allowPublic) {
                    $q->orWhere('visibility', DocumentVisibility::Public->value);
                }

                if ($inheritedFolderIds !== []) {
                    $q->orWhere(function ($sub) use ($inheritedFolderIds) {
                        $sub->where('visibility', '!=', DocumentVisibility::Restricted->value)
                            ->whereIn('folder_id', $inheritedFolderIds);
                    });
                }
            });
    }

    public function canAccessDocument(int $userId, Document $document, string $action = 'view'): bool
    {
        if (! $this->isModuleActive()) {
            return false;
        }
        if ($document->trashed() || $document->status !== DocumentStatus::Active) {
            return false;
        }

        return $this->canOnDocument($userId, $document, $action);
    }

    /**
     * Check whether a user (owner or contributor with 'upload' grant via user/role ACL)
     * may upload a new version to an active document.
     */
    public function canUploadVersion(int $userId, int $documentId): bool
    {
        if (! $this->isModuleActive() || $documentId <= 0) {
            return false;
        }

        $document = Document::query()->find($documentId);
        if (! $document || $document->trashed() || $document->status !== DocumentStatus::Active) {
            return false;
        }

        return $this->canAccessDocument($userId, $document, 'upload');
    }

    public function canViewVersion(int $userId, string $documentCode, ?int $versionNo = null): bool
    {
        return $this->resolveAuthorizedVersion($userId, $documentCode, $versionNo, 'view') !== null;
    }

    public function canDownloadVersion(int $userId, string $documentCode, ?int $versionNo = null): bool
    {
        $resolved = $this->resolveAuthorizedVersion($userId, $documentCode, $versionNo, 'download');
        if (! $resolved) {
            return false;
        }

        return $resolved['version']->storage_status === VersionStorageStatus::Stored;
    }

    public function describe(int $userId, string $documentCode, ?int $versionNo = null): ?array
    {
        $resolved = $this->resolveAuthorizedVersion($userId, $documentCode, $versionNo, 'view');
        if (! $resolved) {
            return null;
        }

        $doc = $resolved['document'];
        $version = $resolved['version'];

        return [
            'code' => (string) $doc->code,
            'title' => (string) $doc->title,
            'version_no' => (int) $version->version_no,
            'filename' => (string) $version->original_filename,
        ];
    }

    public function locateFile(int $userId, string $documentCode, ?int $versionNo = null): ?array
    {
        $resolved = $this->resolveAuthorizedVersion($userId, $documentCode, $versionNo, 'download');
        if (! $resolved) {
            return null;
        }

        $version = $resolved['version'];
        if ($version->storage_status !== VersionStorageStatus::Stored) {
            return null;
        }

        return [
            'path' => (string) $version->storage_path,
            'filename' => (string) $version->original_filename,
            'mime' => (string) $version->mime_type,
        ];
    }

    /**
     * Create a tokenized share link storing only SHA-256(token).
     *
     * @param  array<int, string>  $allowedActions
     * @return array{link: ShareLink, token: string}
     */
    public function createShareLink(
        int $actorId,
        Document $doc,
        ?int $versionId = null,
        array $allowedActions = ['view'],
        ?Carbon $expiresAt = null
    ): array {
        $filtered = array_values(array_intersect($allowedActions, ['view', 'download']));
        if ($filtered === []) {
            $filtered = ['view'];
        }
        $rawToken = bin2hex(random_bytes(32));
        $link = ShareLink::forceCreate([
            'document_id' => $doc->id,
            'version_id' => $versionId,
            'token_hash' => hash('sha256', $rawToken),
            'allowed_actions' => $filtered,
            'expires_at' => $expiresAt,
            'revoked_at' => null,
            'created_by' => $actorId,
            'created_at' => now(),
        ]);

        DB::table('doc_audit_logs')->insert([
            'entity_type' => 'document',
            'entity_id' => $doc->id,
            'actor_id' => $actorId,
            'action' => 'share_link_create',
            'after_state' => json_encode([
                'share_link_id' => $link->id,
                'version_id' => $versionId,
                'allowed_actions' => $filtered,
                'expires_at' => $expiresAt?->toIso8601String(),
            ]),
            'created_at' => now(),
        ]);

        return ['link' => $link, 'token' => $rawToken];
    }

    public function revokeShareLink(int $actorId, ShareLink $link): void
    {
        $link->forceFill(['revoked_at' => now()])->save();
        DB::table('doc_audit_logs')->insert([
            'entity_type' => 'document',
            'entity_id' => $link->document_id,
            'actor_id' => $actorId,
            'action' => 'share_link_revoke',
            'after_state' => json_encode(['share_link_id' => $link->id]),
            'created_at' => now(),
        ]);
    }

    /**
     * Resolve a raw share link token and classify HTTP error semantics accurately.
     *
     * @return array{state: string, http_code: int, message: string, link: ShareLink|null, document: Document|null}
     */
    public function resolveShareLink(string $rawToken): array
    {
        $hash = hash('sha256', $rawToken);
        $link = ShareLink::where('token_hash', $hash)->first();
        if (! $link) {
            return ['state' => 'not_found', 'http_code' => 404, 'message' => 'Liên kết chia sẻ không tồn tại.', 'link' => null, 'document' => null];
        }
        $doc = Document::withTrashed()->find($link->document_id);
        if (! $doc || $doc->trashed() || in_array($doc->status->value, ['trashed', 'pending_purge'], true)) {
            return ['state' => 'gone', 'http_code' => 410, 'message' => 'Tài liệu đã bị xóa hoặc thu hồi vĩnh viễn.', 'link' => $link, 'document' => $doc];
        }
        if ($doc->status->value === 'archived') {
            return ['state' => 'gone', 'http_code' => 410, 'message' => 'Tài liệu đã được lưu trữ và không còn hiệu lực chia sẻ.', 'link' => $link, 'document' => $doc];
        }
        if ($link->revoked_at !== null) {
            return ['state' => 'revoked', 'http_code' => 403, 'message' => 'Liên kết chia sẻ đã bị thu hồi quyền truy cập.', 'link' => $link, 'document' => $doc];
        }
        if ($link->expires_at !== null && $link->expires_at->isPast()) {
            return ['state' => 'expired', 'http_code' => 403, 'message' => 'Liên kết chia sẻ đã hết hạn.', 'link' => $link, 'document' => $doc];
        }

        return ['state' => 'ok', 'http_code' => 200, 'message' => 'Hợp lệ', 'link' => $link, 'document' => $doc];
    }

    public function revokeAllDocumentAccess(Document $doc): void
    {
        Permission::where('resource_type', 'document')
            ->where('resource_id', $doc->id)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);

        $doc->shareLinks()->whereNull('revoked_at')->update(['revoked_at' => now()]);
    }

    /**
     * @return array{document: Document, version: DocumentVersion}|null
     */
    private function resolveAuthorizedVersion(int $userId, string $documentCode, ?int $versionNo, string $action): ?array
    {
        if (! $this->isModuleActive() || $documentCode === '') {
            return null;
        }

        $document = Document::query()
            ->where('code', $documentCode)
            ->where('status', DocumentStatus::Active->value)
            ->first();

        if (! $document || ! $this->canAccessDocument($userId, $document, $action)) {
            return null;
        }

        $version = $this->resolveVersion($document, $versionNo);
        if (! $version) {
            return null;
        }

        return ['document' => $document, 'version' => $version];
    }

    private function resolveVersion(Document $document, ?int $versionNo): ?DocumentVersion
    {
        if ($versionNo === null) {
            if (! $document->current_version_id) {
                return null;
            }

            return DocumentVersion::query()
                ->where('document_id', $document->id)
                ->whereKey($document->current_version_id)
                ->first();
        }

        return DocumentVersion::query()
            ->where('document_id', $document->id)
            ->where('version_no', $versionNo)
            ->first();
    }
}
