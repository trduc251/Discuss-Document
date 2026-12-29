<?php

namespace Modules\Documents\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Documents\Contracts\DocumentAccessContract;
use Modules\Documents\Enums\DocumentStatus;
use Modules\Documents\Enums\PermissionResourceType;
use Modules\Documents\Enums\PermissionSubjectType;
use Modules\Documents\Enums\VersionStorageStatus;
use Modules\Documents\Models\Document;
use Modules\Documents\Models\DocumentVersion;
use Modules\Documents\Models\Permission;

final class DocumentAccessService implements DocumentAccessContract
{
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
    public function activeGrants(PermissionResourceType|string $resourceType = PermissionResourceType::Document): Builder
    {
        $type = $resourceType instanceof PermissionResourceType ? $resourceType->value : $resourceType;

        return Permission::query()
            ->where('resource_type', $type)
            ->where('subject_type', PermissionSubjectType::User->value)
            ->whereNull('revoked_at')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    /**
     * @return Builder<Document>
     */
    public function visibleDocumentsQuery(int $userId, string $action = 'view'): Builder
    {
        if (! $this->isModuleActive()) {
            return Document::query()->whereRaw('1 = 0');
        }

        $directIds = $this->activeGrants(PermissionResourceType::Document)
            ->where('subject_id', (string) $userId)
            ->whereJsonContains('actions_json', $action)
            ->select('resource_id');

        return Document::query()
            ->where('status', DocumentStatus::Active->value)
            ->where(fn ($q) => $q->where('owner_id', $userId)->orWhereIn('id', $directIds));
    }

    public function canAccessDocument(int $userId, Document $document, string $action = 'view'): bool
    {
        if (! $this->isModuleActive()) {
            return false;
        }
        if ($document->trashed() || $document->status !== DocumentStatus::Active) {
            return false;
        }
        if ((int) $document->owner_id === $userId) {
            return true;
        }

        return $this->activeGrants(PermissionResourceType::Document)
            ->where('resource_id', $document->id)
            ->where('subject_id', (string) $userId)
            ->whereJsonContains('actions_json', $action)
            ->exists();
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
