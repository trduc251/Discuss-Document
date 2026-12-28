<?php

namespace Modules\Discuss\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Discuss\Enums\ChannelStatus;
use Modules\Discuss\Enums\ChannelVisibility;

class Channel extends Model
{
    protected $table = 'dsc_channels';

    protected $fillable = [
        'slug',
        'name',
        'purpose',
        'visibility',
        'status',
        'owner_id',
        'row_version',
        'archived_at',
        'archived_by',
    ];

    protected function casts(): array
    {
        return [
            'visibility' => ChannelVisibility::class,
            'status' => ChannelStatus::class,
            'row_version' => 'integer',
            'archived_at' => 'datetime',
        ];
    }

    public function members(): HasMany
    {
        return $this->hasMany(ChannelMember::class, 'channel_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class, 'channel_id');
    }

    public function aiJobs(): HasMany
    {
        return $this->hasMany(AiJob::class, 'channel_id');
    }
}
