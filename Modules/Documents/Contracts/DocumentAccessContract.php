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
}
