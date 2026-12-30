<?php

namespace Modules\Documents\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Documents\Enums\PermissionResourceType;
use Modules\Documents\Enums\PermissionSubjectType;

class Permission extends Model
{
    protected $table = 'doc_permissions';

    protected $fillable = [
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'resource_type' => PermissionResourceType::class,
            'subject_type' => PermissionSubjectType::class,
            'actions_json' => 'array',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }
}
