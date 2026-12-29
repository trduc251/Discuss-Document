<?php

namespace Modules\Documents\Contracts;

/**
 * Hợp đồng lỏng để các module khác (vd: Discuss, AI, Sign) kiểm tra quyền
 * truy cập tài liệu/phiên bản hiện hành mà không đọc thẳng bảng doc_*.
 */
interface DocumentAccessContract
{
    public function canViewVersion(int $userId, string $documentCode, ?int $versionNo = null): bool;

    public function canDownloadVersion(int $userId, string $documentCode, ?int $versionNo = null): bool;

    /**
     * null nếu user không có quyền xem; ngược lại trả
     * ['code' => string, 'title' => string, 'version_no' => int, 'filename' => string]
     * (version_no đã được resolve, null nghĩa là bản hiện hành).
     */
    public function describe(int $userId, string $documentCode, ?int $versionNo = null): ?array;

    /**
     * null nếu user không có quyền tải hoặc version chưa ở trạng thái stored; ngược lại trả
     * ['path' => string (trên disk 'local'), 'filename' => string, 'mime' => string].
     */
    public function locateFile(int $userId, string $documentCode, ?int $versionNo = null): ?array;
}
