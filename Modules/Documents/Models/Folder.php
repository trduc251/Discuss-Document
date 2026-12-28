<?php

namespace Modules\Documents\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Documents\Enums\FolderStatus;
use Modules\Documents\Enums\FolderVisibility;

class Folder extends Model
{
    protected $table = 'doc_folders';

    protected $fillable = [
        'code',
        'parent_id',
        'name',
        'visibility',
        'inherit_acl',
        'owner_id',
        'status',
        'depth',
        'row_version',
    ];

    protected function casts(): array
    {
        return [
            'visibility' => FolderVisibility::class,
            'inherit_acl' => 'boolean',
            'status' => FolderStatus::class,
            'depth' => 'integer',
            'row_version' => 'integer',
        ];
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
