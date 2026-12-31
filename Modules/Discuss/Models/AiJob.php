<?php

namespace Modules\Discuss\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Discuss\Enums\AiJobStatus;
use Modules\Discuss\Enums\AiTaskCode;

class AiJob extends Model
{
    protected $table = 'dsc_ai_jobs';

    protected $fillable = [
        'cutoff_at',
    ];

    protected function casts(): array
    {
        return [
            'thread_root_id' => 'integer',
            'task_code' => AiTaskCode::class,
            'status' => AiJobStatus::class,
            'cutoff_at' => 'datetime',
            'confidence' => 'decimal:4',
            'output_payload' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class, 'channel_id');
    }

    public function actionDrafts(): HasMany
    {
        return $this->hasMany(AiActionDraft::class, 'ai_job_id');
    }
}
