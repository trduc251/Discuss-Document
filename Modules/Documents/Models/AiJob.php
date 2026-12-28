<?php

namespace Modules\Documents\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Documents\Enums\AiJobStatus;
use Modules\Documents\Enums\AiTaskCode;

class AiJob extends Model
{
    protected $table = 'doc_ai_jobs';

    protected $fillable = [
        'document_id',
        'version_id',
        'task_code',
        'requested_by',
        'idempotency_key',
        'input_snapshot_hash',
        'model_version',
        'checkpoint_sha256',
        'schema_version',
        'status',
        'confidence',
        'output_payload',
        'error_message',
        'started_at',
        'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'task_code' => AiTaskCode::class,
            'status' => AiJobStatus::class,
            'confidence' => 'decimal:4',
            'output_payload' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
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

    public function suggestions(): HasMany
    {
        return $this->hasMany(AiSuggestion::class, 'ai_job_id');
    }
}
