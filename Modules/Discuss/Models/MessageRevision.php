<?php

namespace Modules\Discuss\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Discuss\Enums\MessageRevisionAction;

class MessageRevision extends Model
{
    protected $table = 'dsc_message_revisions';

    public $timestamps = false;

    protected $fillable = [];

    protected static function booted(): void
    {
        static::creating(function (self $revision): void {
            $revision->created_at ??= now();
        });

        static::updating(function (): void {
            throw new \LogicException('MessageRevision is immutable and cannot be updated.');
        });

        static::deleting(function (): void {
            throw new \LogicException('MessageRevision is immutable and cannot be deleted.');
        });
    }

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
