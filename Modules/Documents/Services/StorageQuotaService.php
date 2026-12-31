<?php

namespace Modules\Documents\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Enforces per-user storage quotas transactionally to stay accurate under concurrent uploads.
 */
final class StorageQuotaService
{
    public function defaultQuotaBytes(): int
    {
        return max(1024, (int) config('documents.documents.user_quota_bytes', 104857600));
    }

    public function warnPercent(): int
    {
        return max(1, min(99, (int) config('documents.documents.quota_warn_percent', 80)));
    }

    public function isAvailable(): bool
    {
        return Schema::hasTable('doc_user_quotas');
    }

    /**
     * @return array{quota_bytes: int, used_bytes: int, percent: float, warning: bool, exceeded: bool}
     */
    public function summaryForUser(int $userId): array
    {
        $default = $this->defaultQuotaBytes();
        if (! $this->isAvailable()) {
            $used = $this->calculateLiveBytes($userId);
            $pct = round(min(100.0, ($used / $default) * 100), 1);

            return ['quota_bytes' => $default, 'used_bytes' => $used, 'percent' => $pct, 'warning' => $pct >= $this->warnPercent(), 'exceeded' => $used > $default];
        }

        $row = DB::table('doc_user_quotas')->where('user_id', $userId)->first();
        if (! $row) {
            $used = $this->recalculateUsage($userId);
            $quota = $default;
        } else {
            $used = (int) $row->used_bytes;
            $quota = $row->quota_bytes !== null ? max(1024, (int) $row->quota_bytes) : $default;
        }

        $pct = round(min(100.0, ($used / max(1, $quota)) * 100), 1);

        return [
            'quota_bytes' => $quota,
            'used_bytes' => $used,
            'percent' => $pct,
            'warning' => $pct >= $this->warnPercent(),
            'exceeded' => $used > $quota,
        ];
    }

    public function recalculateUsage(int $userId): int
    {
        $used = $this->calculateLiveBytes($userId);
        if ($this->isAvailable()) {
            $exists = DB::table('doc_user_quotas')->where('user_id', $userId)->exists();
            if ($exists) {
                DB::table('doc_user_quotas')->where('user_id', $userId)->update([
                    'used_bytes' => $used,
                    'updated_at' => now(),
                ]);
            } else {
                DB::table('doc_user_quotas')->insert([
                    'user_id' => $userId,
                    'quota_bytes' => null,
                    'used_bytes' => $used,
                    'updated_at' => now(),
                ]);
            }
        }

        return $used;
    }

    /**
     * Call inside an active DB::transaction() so concurrent uploads serialize on the quota row.
     */
    public function assertAndReserve(int $userId, int $additionalBytes): void
    {
        if (! $this->isAvailable() || $additionalBytes <= 0) {
            return;
        }

        $exists = DB::table('doc_user_quotas')->where('user_id', $userId)->exists();
        if (! $exists) {
            DB::table('doc_user_quotas')->insertOrIgnore([
                'user_id' => $userId,
                'quota_bytes' => null,
                'used_bytes' => $this->calculateLiveBytes($userId),
                'updated_at' => now(),
            ]);
        }

        $row = DB::table('doc_user_quotas')->where('user_id', $userId)->lockForUpdate()->first();
        $quota = ($row && $row->quota_bytes !== null) ? max(1024, (int) $row->quota_bytes) : $this->defaultQuotaBytes();
        $current = $row ? (int) $row->used_bytes : 0;
        $projected = $current + $additionalBytes;

        if ($projected > $quota) {
            $availMb = number_format(max(0, $quota - $current) / 1048576, 2);
            $limitMb = number_format($quota / 1048576, 1);
            throw ValidationException::withMessages([
                'file' => "Vượt hạn mức dung lượng lưu trữ ({$limitMb} MB). Dung lượng còn trống: {$availMb} MB.",
            ]);
        }

        DB::table('doc_user_quotas')->where('user_id', $userId)->update([
            'used_bytes' => $projected,
            'updated_at' => now(),
        ]);
    }

    public function release(int $userId, int $bytes): void
    {
        if (! $this->isAvailable() || $bytes <= 0) {
            return;
        }
        $row = DB::table('doc_user_quotas')->where('user_id', $userId)->lockForUpdate()->first();
        if (! $row) {
            $this->recalculateUsage($userId);

            return;
        }
        $next = max(0, (int) $row->used_bytes - $bytes);
        DB::table('doc_user_quotas')->where('user_id', $userId)->update([
            'used_bytes' => $next,
            'updated_at' => now(),
        ]);
    }

    private function calculateLiveBytes(int $userId): int
    {
        return (int) DB::table('doc_versions')
            ->join('doc_documents', 'doc_documents.id', '=', 'doc_versions.document_id')
            ->where('doc_documents.owner_id', $userId)
            ->whereNull('doc_documents.deleted_at')
            ->where('doc_versions.storage_status', 'stored')
            ->sum('doc_versions.size_bytes');
    }
}
