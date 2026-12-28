<?php

namespace Modules\Documents\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Documents\Enums\DocumentStatus;
use Modules\Documents\Enums\DocumentVisibility;

class Document extends Model
{
    use SoftDeletes;

    protected $table = 'doc_documents';

    protected $fillable = [
        'code',
        'folder_id',
        'title',
        'doc_type_code',
        'visibility',
        'status',
        'current_version_id',
        'retention_hold',
        'owner_id',
        'row_version',
        'archived_at',
    ];

    protected function casts(): array
    {
        return [
            'visibility' => DocumentVisibility::class,
            'status' => DocumentStatus::class,
            'retention_hold' => 'boolean',
            'row_version' => 'integer',
            'archived_at' => 'datetime',
        ];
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
}
