<?php

namespace Modules\Documents\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MetadataSchema extends Model
{
    protected $table = 'doc_metadata_schemas';

    protected $fillable = [
        'code',
        'name',
        'schema_version',
        'fields_json',
        'is_active',
        'approved_by',
    ];

    protected function casts(): array
    {
        return [
            'fields_json' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function values(): HasMany
    {
        return $this->hasMany(MetadataValue::class, 'schema_id');
    }
}
