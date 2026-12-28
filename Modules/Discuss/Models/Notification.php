<?php

namespace Modules\Discuss\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Discuss\Enums\NotificationKind;

class Notification extends Model
{
    protected $table = 'dsc_notifications';

    public $timestamps = false;

    protected $fillable = [
        'event_key',
        'user_id',
        'channel_id',
        'message_id',
        'kind',
        'read_at',
        'muted',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'kind' => NotificationKind::class,
            'read_at' => 'datetime',
            'muted' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class, 'channel_id');
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'message_id');
    }
}
