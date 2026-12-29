<?php

namespace Modules\Discuss\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttachmentRevocation extends Model
{
    protected $table = 'dsc_attachment_revocations';

    public $timestamps = false;

    protected $fillable = [
        'reason',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $revocation): void {
            $revocation->revoked_at ??= now();
        });
    }

    protected function casts(): array
    {
        return [
            'revoked_at' => 'datetime',
            'reinstated_at' => 'datetime',
        ];
    }

    public function attachment(): BelongsTo
    {
        return $this->belongsTo(MessageAttachment::class, 'attachment_id');
    }
}
