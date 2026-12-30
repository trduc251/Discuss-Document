<?php

namespace Modules\Discuss\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MessageMention extends Model
{
    protected $table = 'dsc_message_mentions';

    public $timestamps = false;

    protected $fillable = [];

    protected static function booted(): void
    {
        static::creating(function (self $mention): void {
            $mention->created_at ??= now();
        });
    }

    protected function casts(): array
    {
        return [
            'message_id' => 'integer',
            'user_id' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'message_id');
    }
}
