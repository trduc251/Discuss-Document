<?php

namespace Modules\Discuss\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttachmentRevocation extends Model
{
    protected $table = 'dsc_attachment_revocations';

    public $timestamps = false;

    protected $fillable = [
        'attachment_id',
        'user_id',
        'reason',
        'revoked_by',
        'revoked_at',
        'reinstated_at',
    ];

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
