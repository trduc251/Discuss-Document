<?php

namespace Modules\Discuss\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Discuss\Enums\AttachmentSourceType;

class MessageAttachment extends Model
{
    protected $table = 'dsc_message_attachments';

    public $timestamps = false;

    protected $fillable = [
        'original_name',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $attachment): void {
            $attachment->created_at ??= now();
        });
    }

    protected function casts(): array
    {
        return [
            'source_type' => AttachmentSourceType::class,
            'size_bytes' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'message_id');
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class, 'channel_id');
    }

    public function revocations(): HasMany
    {
        return $this->hasMany(AttachmentRevocation::class, 'attachment_id');
    }
}
