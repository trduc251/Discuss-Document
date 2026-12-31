<?php

namespace Modules\Documents\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Documents\Enums\DocumentStatus;
use Modules\Documents\Enums\DocumentVisibility;

class Document extends Model
{
    use SoftDeletes;

    protected $table = 'doc_documents';

    /**
     * Hardened allowlist — privileged columns (owner_id, status, retention_hold,
     * current_version_id, row_version, code, purged_at, trashed_at) must use forceFill().
     */
    protected $fillable = [
        'folder_id',
        'title',
        'doc_type_code',
        'visibility',
    ];

    protected function casts(): array
    {
        return [
            'visibility' => DocumentVisibility::class,
            'status' => DocumentStatus::class,
            'retention_hold' => 'boolean',
            'row_version' => 'integer',
            'archived_at' => 'datetime',
            'trashed_at' => 'datetime',
            'purged_at' => 'datetime',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', DocumentStatus::Active->value);
    }

    public function scopeArchived(Builder $query): Builder
    {
        return $query->where('status', DocumentStatus::Archived->value);
    }

    public function scopeTrashed(Builder $query): Builder
    {
        return $query->where('status', DocumentStatus::Trashed->value);
    }

    public function folder(): BelongsTo
    {
        return $this->belongsTo(Folder::class, 'folder_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(DocumentVersion::class, 'document_id');
    }

    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(DocumentVersion::class, 'current_version_id');
    }

    public function shareLinks(): HasMany
    {
        return $this->hasMany(ShareLink::class, 'document_id');
    }

    public function metadataValues(): HasMany
    {
        return $this->hasMany(MetadataValue::class, 'document_id');
    }

    public function aiJobs(): HasMany
    {
        return $this->hasMany(AiJob::class, 'document_id');
    }

    public function aiSuggestions(): HasMany
    {
        return $this->hasMany(AiSuggestion::class, 'document_id');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'doc_document_tag', 'document_id', 'tag_id');
    }
}
