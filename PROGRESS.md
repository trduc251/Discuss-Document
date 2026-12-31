# PROGRESS.md — Tiến độ thực thi (`integration/fullstack-upgrade`)

Cập nhật lần cuối: `2026-12-31`

| Stage | Hạng mục | Trạng thái | Kết quả xác minh |
|---:|---|---|---|
| 0 | Backup Runtime & tách nhánh Git | **DONE** | `backup-fullstack-20261231` SHA-256 & `PRAGMA integrity_check=ok` (`users=48`). Nhánh `integration/fullstack-upgrade` (`c6c31ec`). |
| 1 | Kiểm toán & khởi tạo 8 file tracking | **DONE** | Đủ 8 file tại gốc repo `C:\workspace\ERP-Local\Discuss-Document`. |
| 2 | Hợp nhất `AI/Documents` & `Modules/Documents` | **DONE** | Lossless merge, migration clone & live PASS (`37ms` + `12ms`, `users=48`), `AI/Documents` 64/64 PASS. |
| 3 | Backend & Database hardening | **DONE** | `hardening.php` 51/51, rollback `down()->up()` Discuss & Documents PASS. |
| 4 | Xác minh Discuss core | **DONE** | 12 PHP suites + 16 JS unit tests PASS. |
| 5 | Xác minh Documents core & AI | **DONE** | `check` 66, `documents_core` 138, `documents_extended` 155, `ai_demo` 102, `run_documents_tests` 30, `DocumentsFeatureTest` 42 PASS. |
| 6 | Nâng cấp UI/UX toàn diện | **DONE** | Documents 3 cột zero-JS/zero-SVG CSS tabs, topbar liên thông; Discuss topnav `@can('access Documents')` + AI badge. |
| 7 | AI offline Discuss (`DSC-AI-01/02`) & nối Runtime | **DONE** | `DSC-AI-01` F1=0.9570, `DSC-AI-02` F1=0.9003 (20 error analyses mỗi task), 64/64 Python tests, `discuss_ai_model.php` 26/26, live `DOC-AI-01/02` E2E PASS. |
| 8 | Kiểm tra bảo mật & phân quyền | **DONE** | Boundary clean, 0 DOM sinks, Blade `{!! !!}` allowlist exact, AST 21 `.py` files 0 network imports, fresh role/module checks. |
| 9 | Tối ưu hiệu năng | **DONE** | `GET /modules/documents?document=1`: 44→34 SQL queries (`doc_folders` 4→3), batch counts & default schemas. |
| 10 | Kiểm thử toàn hệ thống & browser QA | **DONE** | Strict gate: 0 FAILED (1,252 PHP assertions + 16 JS + 128 Python AI). Localhost `/`, `/login` 200 OK & guest redirects sạch. |
| 11 | Tài liệu bàn giao & kịch bản demo | **DONE** | Cập nhật đủ 8 file tracking + `HANDOFF.md` demo runbook 10 phút + `walkthrough.md`. |
