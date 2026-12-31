<?php

namespace Modules\Discuss\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Discuss\Enums\MessageStatus;

class Message extends Model
{
    use SoftDeletes;

    protected $table = 'dsc_messages';

    protected $fillable = [
        'reply_to_id',
        'client_req_id',
        'body',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $message): void {
            $message->sent_at ??= now();
        });
    }

    protected function casts(): array
    {
        return [
            'status' => MessageStatus::class,
            'edit_version' => 'integer',
            'has_attachments' => 'boolean',
            'reply_count' => 'integer',
            'last_reply_at' => 'datetime',
            'edited_at' => 'datetime',
            'retracted_by' => 'integer',
            'pinned_at' => 'datetime',
            'pinned_by' => 'integer',
            'forwarded_from_message_id' => 'integer',
            'forwarded_from_channel_id' => 'integer',
            'sent_at' => 'datetime',
        ];
    }

    public function reactions(): HasMany
    {
        return $this->hasMany(MessageReaction::class, 'message_id');
    }

    public function mentions(): HasMany
    {
        return $this->hasMany(MessageMention::class, 'message_id');
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class, 'channel_id');
    }

    public function replyTo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reply_to_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'reply_to_id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(MessageRevision::class, 'message_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(MessageAttachment::class, 'message_id');
    }
}
