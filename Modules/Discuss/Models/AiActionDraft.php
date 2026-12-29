<?php

namespace Modules\Discuss\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Discuss\Enums\ActionDetectedStatus;
use Modules\Discuss\Enums\AiDecisionStatus;

class AiActionDraft extends Model
{
    protected $table = 'dsc_ai_action_drafts';

    protected $fillable = [
        'title',
        'due_at',
        'decision_reason',
    ];

    protected function casts(): array
    {
        return [
            'detected_status' => ActionDetectedStatus::class,
            'decision_status' => AiDecisionStatus::class,
            'source_message_ids' => 'array',
            'confidence' => 'decimal:4',
            'due_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }

    public function aiJob(): BelongsTo
    {
        return $this->belongsTo(AiJob::class, 'ai_job_id');
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class, 'channel_id');
    }
}
