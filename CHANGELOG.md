# CHANGELOG.md — Nhật ký thay đổi (`integration/fullstack-upgrade`)

Tất cả thay đổi tuân thủ chuẩn Keep a Changelog. Không push/merge lên GitHub.

## [Unreleased] — `integration/fullstack-upgrade`

### Added
- Checkpoint Discuss WIP (`c6c31ec`): `2026_12_31_000002_discuss_delivery_and_thread_scope.php`, `tests/discuss_ai_threads.php`, `tests/discuss_delivery.php`, `tests/js/discuss-reliability.test.mjs`.
- Offline self-trained AI cho **Documents** (`AI/Documents/`): `common/text_utils.py`, `doc_ai_01/*`, `doc_ai_02/*`, `infer.py`, `tests/test_ai_integration.py`, artifacts (SHA-256 checkpoints).
- Offline self-trained AI cho **Discuss** (`AI/Discuss/`): `common/text_utils.py`, `dsc_ai_01/*` (660 threads, unseen test paraphrases, 2 baselines, 2 ablations, 20 error/borderline analyses), `dsc_ai_02/*` (660 threads / 1,640 instances, unseen test paraphrases, 2 baselines, 2 ablations, 20 error/borderline analyses), `infer.py`, `tests/test_ai_integration.py`, `README.md`.
- `Modules/Discuss/Services/DiscussAiRunner.php` & `tests/discuss_ai_model.php` (tích hợp Laravel → Queue → Python offline).
- `Modules/Documents/`: migration không xung đột `2026_12_31_000001_enhance_documents_lifecycle_and_indexes.php`, services (`MarkdownSanitizerService`, `MetadataService`, `FolderService`, `DocumentService`, `DocumentAiService`), job `RunDocumentAiJob`, modular partials (`sidebar.blade.php`, `inspector_panel.blade.php`), `Tests/{run_documents_tests.php, DocumentsFeatureTest.php}`, `docs/Documents/README.md`, `prototypes/Documents/documents_web_app.html`.
- Bộ 8 tài liệu quản trị tiến độ tại gốc repo (`PROJECT_AUDIT.md`, `DEVELOPMENT_PLAN.md`, `TASKS.md`, `PROGRESS.md`, `CHANGELOG.md`, `BUG_REPORT.md`, `TEST_REPORT.md`, `HANDOFF.md`).

### Changed
- Hợp nhất `DocumentsController`, `DocumentAccessService`, `RenderText`, `Models/{Document,Folder,DocumentVersion}`, `Config/config.php`, `ModuleServiceProvider`, `Routes/web.php` giữ 100% tương thích ngược và hardening.
- Nâng cấp UI/UX Documents 3 cột (zero-JS CSS radio tabs, xác nhận xóa 2 bước `<details>`, selectable Share Link input, topbar liên thông); bổ sung link `Documents` (`@can`) và AI engine badge trong Discuss.
- Tối ưu `DocumentsController::index()`, `MetadataService::ensureDefaultSchemas()`, và `DocumentAccessService::activeFolderMap()` (44 → 34 SQL queries).
- Cấu hình forward-slash AI paths vào `PrivateCore\Runtime\.env` (bổ sung an toàn, giữ nguyên mọi biến lõi).

### Fixed
- **D-01..D-08:** Xử lý trùng index `idx_doc_ver_creator_req`, giữ 4 hàm `DocumentAccessContract` + `MetadataValueType::Boolean`, giữ hardened `$fillable` + `parent_scope_id`, giữ `{!! !!}` allowlist, sửa `moveDocument()` không xóa nhầm đề xuất `DOC-AI-02`, nối AI offline vào Runtime.
- **AI-DSC-02:** Sửa lỗi `AI/Discuss/infer.py` ghi đè hạn `due_at` cũ bằng ngày mới không có giờ mặc định (`17:00`) khi không có từ khóa dời hạn.
- **SEC-DOC-01..03:** Không cache `isModuleActive()` và `roleNamesForUser()` để thu hồi quyền/tắt module có hiệu lực tức thời; ẩn metadata `draft` khỏi người xem không có quyền quản lý; chỉ hiển thị form tải tài liệu cho chủ thư mục.
- **DOC-REG-01..04:** Chuyển `workspace.blade.php` sang zero `<script>`/`<svg>`, giữ `<pre>` trần cho TXT, bắt buộc `reason` cho Retention Hold, trả `409` khi khôi phục `pending_purge`, giữ message PDF no-OCR chuẩn, khôi phục heading nhật ký kiểm toán và helper `isUniqueVersionConflict`.
- **ENV-01:** Dùng forward slash trong `Runtime\.env` để tránh lỗi escape sequence của Laravel Dotenv trên Windows.

### Security
- Verified backup `C:\workspace\ERP-Local\backup-fullstack-20261231` (SHA-256 + `PRAGMA integrity_check=ok`), `users=48`, không reset DB, không push/merge GitHub.
