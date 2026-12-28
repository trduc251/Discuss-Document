<?php

namespace Modules\Discuss\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    protected $table = 'dsc_audit_logs';

    public $timestamps = false;

    protected $fillable = [
        'actor_id',
        'entity_type',
        'entity_id',
        'action',
        'before_state',
        'after_state',
        'reason',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'before_state' => 'array',
            'after_state' => 'array',
            'created_at' => 'datetime',
        ];
    }
}
