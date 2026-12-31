# Tài liệu kỹ thuật & Kiểm tra phân hệ Documents

Đọc kèm [yêu cầu nghiệp vụ](../../Modules/Documents/REQUIREMENTS.md) và [phạm vi tích hợp](../../Modules/Documents/CUSTOMIZATION.md). Tệp [huong-dan-goc.txt](huong-dan-goc.txt) lưu hướng dẫn ban đầu.

## Kiến trúc đã triển khai (`Modules/Documents`)

- **Database (bổ sung, tương thích đa DBMS SQLite/MySQL/PgSQL/SQL Server):**
  - Giữ nguyên migration gốc `2026_12_27_000002_create_documents_tables.php`.
  - Bổ sung `2026_12_31_000001_enhance_documents_lifecycle_and_indexes.php` (thêm `trash_reason`, `trashed_at`, `retention_reason`, `purged_at`, `line_count`, `warning_flags_json` và các index hiệu năng).
- **Services layer:**
  - `DocumentAccessService` (triển khai `DocumentAccessContract`): ACL trực tiếp + kế thừa cây thư mục + granular actions (`view`, `download`, `upload`, `share`, `delete`, `manage`) + Share Links có token SHA-256 (`403` thu hồi/hết hạn, `410` đã lưu trữ/xóa).
  - `FolderService`: Tạo/đổi tên/cập nhật visibility & `inherit_acl`/di chuyển chống vòng lặp có khóa hàng/thùng rác/khôi phục.
  - `DocumentService`: Upload bất biến + idempotency + optimistic lock (`409`), chọn phiên bản hiện hành, lưu trữ, thùng rác, Retention Hold, xóa vĩnh viễn có đối soát audit.
  - `MarkdownSanitizerService`: Escape HTML chống XSS, render Markdown an toàn có anchor `#src-line-N`, đánh số dòng nguồn và diff dòng giữa các phiên bản.
  - `MetadataService`: Quản lý 3 schema mặc định (`invoice`, `contract`, `meeting_minutes`) và giá trị metadata theo phiên bản kèm truy vết dòng nguồn.
  - `DocumentAiService`: Quản lý hàng đợi `doc_ai_jobs` & `doc_ai_suggestions`, chấp nhận/từ chối có kiểm tra quyền & freshness (tự hết hạn khi đổi phiên bản/lưu trữ/xóa).
- **Queue Jobs:**
  - `RenderText`: Parse nền UTF-8 (`txt`, `md`, `csv`, `json`), `.docx` (qua `ZipArchive`), kiểm tra sơ bộ `.pdf` (gắn cờ `needs_ocr` khi ít chữ), phát hiện HTML nguy hiểm (`sanitized_html`).
  - `RunDocumentAiJob`: Gọi tiến trình Python offline `AI/Documents/infer.py` qua `proc_open` (không shell interpolation, có timeout, kiểm tra lại ACL trước & sau suy luận).
- **Giao diện Blade 3 cột:** `workspace.blade.php` + partials (`sidebar`, `document_viewer`, `inspector_panel`, `share_preview`), gồm chỉnh sửa/xác nhận metadata thủ công theo phiên bản, danh sách tác vụ `DOC-AI-01`/`DOC-AI-02`, chia sẻ theo `user`/`role` và form cập nhật thông tin tài liệu (`POST /modules/documents/update`, optimistic lock `409`).
- **HTML Prototype:** `prototypes/Documents/documents_web_app.html` đã đồng bộ thêm nút **Khóa lưu giữ (Retention Hold)** và **Xóa vĩnh viễn** (`409` khi đang khóa) cho `DOC-MF-05`.

## Kịch bản kiểm tra thủ công

1. **DOC-MF-01:** Tạo 2 cấp thư mục (có bật/tắt kế thừa ACL), đổi tên, thử di chuyển cha vào con (phải bị chặn).
2. **DOC-MF-02:** Tải tệp `.md` có `<script>alert(1)</script>` và kiểm tra: preview vô hiệu script, hiển thị badge cảnh báo `sanitized_html`. Tải `.pdf` scan kiểm tra cảnh báo `needs_ocr`.
3. **DOC-MF-03:** Tải phiên bản V2 (có `expected_row_version`), mở so sánh **Diff** giữa V1 và V2, chọn lại V1 làm hiện hành mà vẫn giữ nguyên lịch sử V2.
4. **DOC-MF-04:** Chia sẻ tài liệu / thư mục cho tài khoản thứ 2 (kèm hạn hết hạn), tạo Share Link ghim V1, kiểm tra truy cập `200`, thu hồi kiểm tra `403`.
5. **DOC-MF-05:** Bật Retention Hold → chuyển vào thùng rác (link báo `410`) → thử xóa vĩnh viễn (phải bị chặn `409`) → gỡ hold → xóa vĩnh viễn và kiểm tra nhật ký audit.
6. **DOC-MF-06 & 07:** Mở tab **AI Phân loại** và **AI Metadata**, chạy worker (`php artisan queue:work --queue=documents,examples,default`), bấm nhãn `Dòng X` để nhảy tới vị trí nguồn, thử chấp nhận/từ chối đề xuất.

## Lệnh kiểm thử

```powershell
# Kiểm thử AI offline (không cần ERP.Core)
$env:PYTHONUTF8 = '1'
python AI/Documents/tests/test_ai_integration.py

# Kiểm thử unit PHP độc lập (cần PHP CLI)
php Modules/Documents/Tests/run_documents_tests.php

# Kiểm thử tích hợp đầy đủ với ERP.Core (chạy sau khi Supervisor đồng bộ)
php tests/check.php <ERP_ROOT>
php Modules/Documents/Tests/DocumentsFeatureTest.php <ERP_ROOT>
```
