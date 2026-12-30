<?php

namespace Modules\Discuss\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DirectPair extends Model
{
    protected $table = 'dsc_direct_pairs';

    public $timestamps = false;

    protected $fillable = [];

    protected static function booted(): void
    {
        static::creating(function (self $pair): void {
            $pair->created_at ??= now();
        });
    }

    protected function casts(): array
    {
        return [
            'user_low_id' => 'integer',
            'user_high_id' => 'integer',
            'channel_id' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class, 'channel_id');
    }
}
