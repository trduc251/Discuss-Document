<?php

namespace Modules\Discuss\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Discuss\Enums\MessageRevisionAction;

class MessageRevision extends Model
{
    protected $table = 'dsc_message_revisions';

    public $timestamps = false;

    protected $fillable = [
        'message_id',
        'edit_version',
        'body_snapshot',
        'action',
        'reason',
        'acted_by',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'action' => MessageRevisionAction::class,
            'edit_version' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'message_id');
    }
}
