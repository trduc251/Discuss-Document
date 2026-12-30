<?php

namespace Modules\Documents\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    protected $table = 'doc_audit_logs';

    public $timestamps = false;

    protected $fillable = [];

    protected static function booted(): void
    {
        static::creating(function (self $auditLog): void {
            $auditLog->created_at ??= now();
        });

        static::updating(function (): void {
            throw new \LogicException('Documents AuditLog is immutable and cannot be updated.');
        });

        static::deleting(function (): void {
            throw new \LogicException('Documents AuditLog is immutable and cannot be deleted.');
        });
    }

    protected function casts(): array
    {
        return [
            'before_state' => 'array',
            'after_state' => 'array',
            'created_at' => 'datetime',
        ];
    }
}
