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
        'change_note',
        'client_req_id',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $version): void {
            $version->created_at ??= now();
        });
    }

    protected function casts(): array
    {
        return [
            'version_no' => 'integer',
            'size_bytes' => 'integer',
            'line_count' => 'integer',
            'warning_flags_json' => 'array',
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
