<?php

namespace Modules\Discuss\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Discuss\Enums\ChannelMemberRole;
use Modules\Discuss\Enums\ChannelMemberStatus;

class ChannelMember extends Model
{
    protected $table = 'dsc_channel_members';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $member): void {
            $member->joined_at ??= now();
        });
    }

    protected function casts(): array
    {
        return [
            'role' => ChannelMemberRole::class,
            'status' => ChannelMemberStatus::class,
            'joined_at' => 'datetime',
            'removed_at' => 'datetime',
            'muted_at' => 'datetime',
            'muted_until' => 'datetime',
            'last_read_message_id' => 'integer',
            'last_seen_at' => 'datetime',
        ];
    }

    public function isMutedNow(): bool
    {
        if ($this->muted_at !== null) {
            return true;
        }

        return $this->muted_until !== null && $this->muted_until->isFuture();
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class, 'channel_id');
    }
}
