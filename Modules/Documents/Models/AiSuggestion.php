<?php

namespace Modules\Documents\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Documents\Enums\AiDecisionStatus;
use Modules\Documents\Enums\AiSuggestionType;

class AiSuggestion extends Model
{
    protected $table = 'doc_ai_suggestions';

    protected $fillable = [
        'ai_job_id',
        'document_id',
        'version_id',
        'suggestion_type',
        'suggested_folder_id',
        'suggested_doc_type',
        'payload_json',
        'decision_status',
        'decision_reason',
        'decided_by',
        'decided_at',
    ];

    protected function casts(): array
    {
        return [
            'suggestion_type' => AiSuggestionType::class,
            'payload_json' => 'array',
            'decision_status' => AiDecisionStatus::class,
            'decided_at' => 'datetime',
        ];
    }

    public function aiJob(): BelongsTo
    {
        return $this->belongsTo(AiJob::class, 'ai_job_id');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(DocumentVersion::class, 'version_id');
    }

    public function suggestedFolder(): BelongsTo
    {
        return $this->belongsTo(Folder::class, 'suggested_folder_id');
    }
}
