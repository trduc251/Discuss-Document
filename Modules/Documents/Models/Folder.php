<?php

namespace Modules\Documents\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Documents\Enums\FolderStatus;
use Modules\Documents\Enums\FolderVisibility;

class Folder extends Model
{
    protected $table = 'doc_folders';

    /**
     * Hardened allowlist — privileged columns (owner_id, depth, status,
     * parent_scope_id, code, row_version, trashed_at) must use forceFill().
     */
    protected $fillable = [
        'parent_id',
        'name',
        'visibility',
        'inherit_acl',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $folder): void {
            $folder->parent_scope_id = $folder->parent_id ?? 0;
        });
    }

    protected function casts(): array
    {
        return [
            'parent_scope_id' => 'integer',
            'visibility' => FolderVisibility::class,
            'inherit_acl' => 'boolean',
            'status' => FolderStatus::class,
            'depth' => 'integer',
            'row_version' => 'integer',
            'trashed_at' => 'datetime',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', FolderStatus::Active->value);
    }

    public function scopeArchived(Builder $query): Builder
    {
        return $query->where('status', FolderStatus::Archived->value);
    }

    public function scopeTrashed(Builder $query): Builder
    {
        return $query->where('status', FolderStatus::Trashed->value);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class, 'folder_id');
    }
}
