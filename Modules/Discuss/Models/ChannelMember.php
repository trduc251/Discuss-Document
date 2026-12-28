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
        'channel_id',
        'user_id',
        'role',
        'status',
        'joined_at',
        'removed_at',
        'added_by',
    ];

    protected function casts(): array
    {
        return [
            'role' => ChannelMemberRole::class,
            'status' => ChannelMemberStatus::class,
            'joined_at' => 'datetime',
            'removed_at' => 'datetime',
        ];
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class, 'channel_id');
    }
}
