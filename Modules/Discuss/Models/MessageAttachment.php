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
        'message_id',
        'channel_id',
        'source_type',
        'storage_path',
        'original_name',
        'mime_type',
        'size_bytes',
        'sha256',
        'ext_module',
        'ext_record_id',
        'ext_version_id',
        'uploaded_by',
        'created_at',
    ];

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
