<?php

namespace Modules\Documents\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Documents\Enums\VersionRenderStatus;
use Modules\Documents\Enums\VersionStorageStatus;

class DocumentVersion extends Model
{
    protected $table = 'doc_versions';

    public $timestamps = false;

    protected $fillable = [
        'document_id',
        'version_no',
        'original_filename',
        'storage_path',
        'mime_type',
        'size_bytes',
        'sha256',
        'storage_status',
        'render_status',
        'parser_version',
        'markdown_path',
        'render_error',
        'change_note',
        'client_req_id',
        'created_by',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'version_no' => 'integer',
            'size_bytes' => 'integer',
            'storage_status' => VersionStorageStatus::class,
            'render_status' => VersionRenderStatus::class,
            'created_at' => 'datetime',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }

    public function metadataValues(): HasMany
    {
        return $this->hasMany(MetadataValue::class, 'version_id');
    }
}
