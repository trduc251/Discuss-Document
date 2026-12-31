# TASKS.md — Danh sách công việc chi tiết

## Stage 0 — Backup & Git Setup
- [x] Sao lưu `database.sqlite`, `storage/app/private`, `Modules/{Discuss,Documents}`, `dd-sync.json`, `.env`, Git patch & 4 file untracked vào `C:\workspace\ERP-Local\backup-fullstack-20261231`.
- [x] Xác minh SHA-256 và `PRAGMA integrity_check=ok` (`users=48`, `system_modules=24`, `dsc_channels=3`).
- [x] Tạo nhánh `integration/fullstack-upgrade` và commit checkpoint Discuss (`c6c31ec`), giữ nguyên `feature/discuss-core-completion` (`249d59c`).

## Stage 1 — Audit & Tracking Docs
- [x] Tạo và cập nhật xuyên suốt 8 file: `PROJECT_AUDIT.md`, `DEVELOPMENT_PLAN.md`, `TASKS.md`, `PROGRESS.md`, `CHANGELOG.md`, `BUG_REPORT.md`, `TEST_REPORT.md`, `HANDOFF.md`.

## Stage 2 — Lossless Merge (`AI/Documents` & `Modules/Documents`) & Safe Runtime Sync
- [x] Tích hợp `AI/Documents` từ Downloads, tái tạo dataset/checkpoint SHA-256, xác nhận `test_ai_integration.py` 64/64 PASS.
- [x] Viết migration `2026_12_31_000001_enhance_documents_lifecycle_and_indexes.php` không trùng `idx_doc_ver_creator_req`.
- [x] Hợp nhất Models giữ nguyên mass-assignment hardening & auto-timestamps.
- [x] Hợp nhất `DocumentAccessService` (4 hàm `DocumentAccessContract` + helper Agent 02 + request-scoped folder memoization).
- [x] Tích hợp & harden `MarkdownSanitizerService`, `MetadataService`, `FolderService`, `DocumentService` (sửa D-07), `DocumentAiService`, `RenderText`, `RunDocumentAiJob`.
- [x] Hợp nhất `DocumentsController`, `Routes/web.php`, `Config/config.php`, `ModuleServiceProvider`.
- [x] Hợp nhất `workspace.blade.php` & partials (giữ exact `{!! $renderedPreview !!}`, `{!! $renderedCompare !!}`).
- [x] Copy `Modules/Documents/Tests/*`, `docs/Documents/README.md`, `prototypes/Documents/documents_web_app.html`.
- [x] Thử migration trên `test-clone.sqlite` trước khi migrate Runtime DB thật (`37ms` + `12ms`, `users=48`).

## Stage 3 — Backend & Database Hardening
- [x] Kiểm tra rollback `down()` → `up()` cho `2026_12_31_000001_enhance_documents_lifecycle_and_indexes.php` và `2026_12_31_000002_discuss_delivery_and_thread_scope.php`.
- [x] `hardening.php` 51/51 PASS.

## Stage 4 & 5 — Discuss & Documents Verification
- [x] Toàn bộ 12 bộ test PHP Discuss + 16 JS unit tests PASS.
- [x] Toàn bộ 6 bộ test PHP Documents + `ai_demo.php` PASS (khắc phục 5 lỗi hồi quy phát hiện qua kiểm tra nghiêm ngặt).

## Stage 6 — UI/UX Upgrade
- [x] Documents UI 3 cột hiện đại, zero-JS CSS radio tabs, xác nhận xóa 2 bước `<details>`, selectable flash Share Link input, topbar liên thông, chỉ hiện form upload khi là chủ thư mục.
- [x] Discuss topnav liên kết `Documents` (`@can('access Documents')`), nhãn trạng thái AI model/baseline rõ ràng.

## Stage 7 — Offline Self-Trained AI (`DSC-AI-01/02` + `DOC-AI-01/02`)
- [x] Xây dựng `AI/Discuss/` đầy đủ (dataset 660 threads/task + unseen test paraphrases, 2 baseline, 2 ablation, checkpoint SHA-256, 20 error/borderline analyses/task, `infer.py`, 64/64 tests, 0 network imports).
- [x] Thêm `DiscussAiRunner.php`, cập nhật `AiAssistant.php` & `config/discuss.php`, sửa lỗi ghi đè `due_at` trong `AI/Discuss/infer.py`.
- [x] Cấu hình forward-slash AI env vars vào `Runtime\.env` và kiểm chứng E2E cả `DOC-AI-01`, `DOC-AI-02` và `discuss_ai_model.php` (26/26 PASS).

## Stage 8, 9, 10, 11 — Security, Perf, Full Gate, Browser QA & Handoff
- [x] Static security/boundary/Blade/AST audit clean.
- [x] Tối ưu SQL `GET /modules/documents?document=1` từ 44→34 queries (`doc_folders` 4→3).
- [x] Strict full test gate: 20/20 PHP suites (1,252 assertions) + 16 JS + 128 Python AI tests, 0 FAILED.
- [x] Localhost `127.0.0.1:8080` + Queue Worker browser QA (guest landing `/`, `/login`, redirects sạch, 0 lỗi 500/console) và dừng daemon gọn gàng.
- [x] Hoàn thiện 8 tài liệu tracking + `HANDOFF.md` demo runbook 10 phút + `walkthrough.md`.
