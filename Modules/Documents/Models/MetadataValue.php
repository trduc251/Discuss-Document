<?php

namespace Modules\Documents\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Documents\Enums\MetadataStatus;
use Modules\Documents\Enums\MetadataValueType;

class MetadataValue extends Model
{
    protected $table = 'doc_metadata_values';

    protected $fillable = [
        'document_id',
        'version_id',
        'schema_id',
        'field_key',
        'value_type',
        'value_json',
        'source_page',
        'source_line_start',
        'source_line_end',
        'status',
        'ai_suggestion_id',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'value_type' => MetadataValueType::class,
            'value_json' => 'array',
            'source_page' => 'integer',
            'source_line_start' => 'integer',
            'source_line_end' => 'integer',
            'status' => MetadataStatus::class,
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(DocumentVersion::class, 'version_id');
    }

    public function schema(): BelongsTo
    {
        return $this->belongsTo(MetadataSchema::class, 'schema_id');
    }
}
