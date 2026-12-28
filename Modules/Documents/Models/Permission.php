<?php

namespace Modules\Documents\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Documents\Enums\PermissionResourceType;
use Modules\Documents\Enums\PermissionSubjectType;

class Permission extends Model
{
    protected $table = 'doc_permissions';

    protected $fillable = [
        'resource_type',
        'resource_id',
        'subject_type',
        'subject_id',
        'actions_json',
        'expires_at',
        'revoked_at',
        'granted_by',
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
