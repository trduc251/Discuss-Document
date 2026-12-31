# PROJECT_AUDIT.md — Kiểm toán toàn diện hệ thống Discuss & Documents (ERP.Core)

- **Ngày hoàn tất kiểm toán:** 2026-12-31
- **Repository chính thức duy nhất:** `C:\workspace\ERP-Local\Discuss-Document`
- **Nhánh làm việc:** `integration/fullstack-upgrade` (tách từ `feature/discuss-core-completion @ 249d59c`, giữ nguyên nhánh cũ)
- **Runtime ERP.Core:** `C:\workspace\ERP-Local\PrivateCore\Runtime` (Laravel 13, PHP 8.4.29, SQLite)
- **Nguồn tham khảo Documents (chỉ đọc, không sửa/xóa):** `c:\Users\LE THANH TU\Downloads\Discuss-Document-main (1)\Discuss-Document-main`
- **Bản sao lưu đã xác minh:** `C:\workspace\ERP-Local\backup-fullstack-20261231` (SHA-256 matched, `PRAGMA integrity_check=ok`, `users=48`, `system_modules=24`, `dsc_channels=3`)

## 1. Kết quả hợp nhất & nâng cấp hai phân hệ độc lập

| Phân hệ | Kiến trúc sau hợp nhất | Trạng thái |
|---|---|---|
| **Discuss** (`DSC-MF-01..07`) | 11 controllers, 16 services (thêm `DiscussAiRunner`), 3 policies, 5 signal-only events, 10 Form Requests, 2 jobs, 5 migrations, UI 3 cột + 6 JS ES modules + topnav `Documents` (`@can`). Offline AI Python `AI/Discuss` (`DSC-AI-01`, `DSC-AI-02`) tự huấn luyện có checkpoint SHA-256 & 20 error/borderline analyses mỗi tác vụ. | **Verified** (12 PHP suites + 16 JS tests + 64 Python AI tests PASS) |
| **Documents** (`DOC-MF-01..07`) | Giữ nguyên 100% hardening/contracts ERP-Local (`DocumentAccessContract` 4 hàm, `MetadataValueType::Boolean`, `DocxTextExtractor`, `SafeMarkdownRenderer`, `AiController`, Mass Assignment & AuditLog immutability). Tích hợp đầy đủ `FolderService`, `DocumentService`, `MetadataService`, `DocumentAiService`, `MarkdownSanitizerService`, `RunDocumentAiJob`, migration `2026_12_31_000001_enhance_documents_lifecycle_and_indexes.php`, UI 3 cột zero-JS (`workspace.blade.php` + partials), và offline AI Python `AI/Documents` (`DOC-AI-01`, `DOC-AI-02`). | **Verified** (7 PHP suites + 64 Python AI tests + rollback test + live `.env` AI E2E PASS) |

## 2. Xác nhận ranh giới & bảo mật
- `Modules/Discuss` chỉ tham chiếu `Modules\Documents\Contracts\DocumentAccessContract`, **0** truy vấn bảng `doc_*`.
- `Modules/Documents` **0** tham chiếu bảng `dsc_*` hoặc lớp thuộc `Modules\Discuss`.
- Discuss JS/Blade: **0** unsafe DOM sinks (`innerHTML`, `outerHTML`, `insertAdjacentHTML`, `document.write`).
- Documents `workspace.blade.php`: allowlist `{!! !!}` chính xác `['$renderedPreview', '$renderedCompare']`; **0** `{!! !!}` trong partials; **0** `<script>`, `<svg>`, `<iframe>` trên toàn trang `workspace.blade.php`.
- Offline AI: **21** file `.py` (`10` trong `AI/Documents` + `11` trong `AI/Discuss`) đạt **0** import mạng qua quét AST.
- Tối ưu hiệu năng `GET /modules/documents?document=1`: giảm từ `44` SQL queries (`4` `doc_folders` SELECTs) xuống `34` SQL queries (`3` `doc_folders` SELECTs), đồng thời giữ **fresh** kiểm tra `isModuleActive()` và `roleNamesForUser()` để thu hồi quyền có hiệu lực tức thời.

## 3. Giới hạn trung thực chưa nghiệm thu
- Chưa đăng nhập kiểm thử E2E các màn hình có auth trực tiếp trong trình duyệt (đã xác minh `/`, `/login` 200 OK và guest redirect trên `/modules/discuss` & `/modules/documents` với 0 lỗi console/HTTP 500; chưa thử đoán mật khẩu tài khoản trong DB).
- Chưa kiểm thử MySQL 8 / PostgreSQL 15 / SQL Server thực tế, Docker Compose tải 100 người dùng đồng thời, hoặc WebSocket Reverb thật (đang dùng Adaptive Polling + Signal-Only Events Reverb-ready).
- Dữ liệu AI là benchmark tiếng Việt/Anh tổng hợp có kiểm soát theo nhóm (unseen test paraphrases được tách riêng); cần corpus doanh nghiệp thật tại G0/G1 để mở rộng thêm.
