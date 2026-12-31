<?php

namespace Modules\Discuss\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Modules\Discuss\Enums\ChannelKind;
use Modules\Discuss\Enums\ChannelStatus;
use Modules\Discuss\Enums\ChannelVisibility;

class Channel extends Model
{
    protected $table = 'dsc_channels';

    protected $fillable = [
        'name',
        'purpose',
        'visibility',
    ];

    protected function casts(): array
    {
        return [
            'kind' => ChannelKind::class,
            'visibility' => ChannelVisibility::class,
            'status' => ChannelStatus::class,
            'row_version' => 'integer',
            'archived_at' => 'datetime',
            'deleted_at' => 'datetime',
            'deleted_by' => 'integer',
        ];
    }

    public function isDirect(): bool
    {
        return $this->kind === ChannelKind::Direct;
    }

    public function isPublic(): bool
    {
        return ! $this->isDirect() && $this->visibility === ChannelVisibility::Public;
    }

    public function directPair(): HasOne
    {
        return $this->hasOne(DirectPair::class, 'channel_id');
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
