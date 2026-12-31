# DEVELOPMENT_PLAN.md — Kế hoạch phát triển & hợp nhất 11 giai đoạn

- **Repository:** `C:\workspace\ERP-Local\Discuss-Document`
- **Nhánh:** `integration/fullstack-upgrade` (local, không push/merge lên GitHub)

| Giai đoạn | Mục tiêu | Kết quả đã xác minh | Trạng thái |
|---:|---|---|---|
| **0** | Backup Runtime & tách nhánh Git | Backup `backup-fullstack-20261231` verified (`SHA-256`, `PRAGMA integrity_check=ok`, `users=48`), nhánh `integration/fullstack-upgrade @ c6c31ec` | **DONE** |
| **1** | Audit & 8 file tracking | Tạo đủ `PROJECT_AUDIT.md` → `HANDOFF.md` | **DONE** |
| **2** | Hợp nhất `AI/Documents` & `Modules/Documents` | Lossless merge, sửa D-01..D-08, clone migration PASS, live migration PASS (`37ms` + `12ms`, `users=48`) | **DONE** |
| **3** | Backend & Database hardening | `hardening.php` 51/51 PASS, rollback `down()->up()` cho migration mới Discuss & Documents PASS | **DONE** |
| **4** | Discuss Core verification | 11 PHP test suites + 16 JS unit tests PASS | **DONE** |
| **5** | Documents Core & Feature verification | `check.php` 66, `documents_core.php` 138, `documents_extended.php` 155, `ai_demo.php` 102, `run_documents_tests.php` 30, `DocumentsFeatureTest.php` 42 PASS | **DONE** |
| **6** | Nâng cấp UI/UX toàn diện | Documents 3 cột zero-JS/zero-SVG CSS radio tabs, xác nhận xóa 2 bước `<details>`, topbar liên thông; Discuss topnav `@can('access Documents')` + AI badge | **DONE** |
| **7** | AI offline tự huấn luyện Discuss (`DSC-AI-01/02`) & nối Runtime | `AI/Discuss` (660 threads/task, unseen test paraphrases, 20 error analyses, 64/64 tests PASS), `DiscussAiRunner`, `tests/discuss_ai_model.php` 26/26 PASS, live `RunDocumentAiJob` E2E PASS | **DONE** |
| **8** | Bảo mật & phân quyền | Boundary clean, 0 DOM sinks, Blade `{!! !!}` allowlist exact, AST 21 `.py` files 0 network imports, fresh `isModuleActive()` & `roleNamesForUser()`, draft metadata hidden from non-owners | **DONE** |
| **9** | Tối ưu hiệu năng | Giảm SQL `GET /modules/documents?document=1` từ 44→34 queries (`doc_folders` 4→3), batch aggregate `$counts`, batch default schema check, `formatCollection` ≤ 6 queries/50 tin | **DONE** |
| **10** | Kiểm thử toàn hệ thống & localhost browser QA | Strict test gate: 20/20 PHP suites (1,252 assertions) + 16 JS + 128 Python AI tests, 0 FAILED; `localhost:8080` `/`, `/login` 200 OK & guest redirects sạch | **DONE** |
| **11** | Tài liệu bàn giao & kịch bản demo | Cập nhật đủ 8 file tracking + `HANDOFF.md` demo runbook 10 phút + `walkthrough.md`, commit sạch trên `integration/fullstack-upgrade` | **DONE** |
