<?php

namespace Modules\Documents\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShareLink extends Model
{
    protected $table = 'doc_share_links';

    public $timestamps = false;

    protected $fillable = [
        'expires_at',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $shareLink): void {
            $shareLink->created_at ??= now();
        });
    }

    protected function casts(): array
    {
        return [
            'allowed_actions' => 'array',
            'access_count' => 'integer',
            'last_accessed_at' => 'datetime',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(DocumentVersion::class, 'version_id');
    }
}
