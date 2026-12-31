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

## Phase 12–18: Real-World Browser Testing, Upgrade, Deep AI Audit, Performance & Defense Docs (2026-12-31)
- **Phase 12:** Pre-Phase-12 online SQLite backup verified (`backup-phase12-20261231`, `integrity_check=ok`, `users=48`). Built zero-dependency Chrome CDP harness (`cdp-qa.mjs`), captured 12 BEFORE screenshots across 4 viewports (`1920x1080`, `1366x768`, `768x1024`, `390x844`), completed independent Senior UI/UX critique.
- **Phase 13 (Discuss):** Added migration `2026_12_31_000003_discuss_presence_reactions_pins.php` (`dsc_message_reactions`, `pinned_at/pinned_by`, `last_seen_at`). Implemented Online/Offline presence (Cache TTL 45s, DB throttle 15s), Emoji Reactions (8-emoji allowlist), Pin/Unpin + Pins tab. Fixed real bugs caught in live testing (`DiscussController::__construct $sync`, `discuss-transport.js` sending `since` alongside `revision_cursor`). Verified **89/89** unit checks + **16/16** live 2-account Chrome E2E checks (0 errors).
- **Phase 14 (Documents):** Added migration `2026_12_31_000002_documents_favorites_and_indexes.php` (`doc_favorites`). Implemented Multi-file upload + native HTML5 drag-and-drop dropzone (0 `<script>`), Copy Document (isolated blob & private ACL), Grid/List views (`?layout=grid|list`), Favorites/Recent (`scope=starred|recent`), Viewer/Editor presets. Fixed `DocumentService::copyDocument` column names (`render_error`/`change_note`). Verified **29/29** unit checks + **13/13** live 2-account Chrome E2E checks (0 errors; live DOC-AI-01/02 via Queue Worker in `1228ms`).
- **Phase 15 (UI/UX):** Redesigned Discuss (`discuss.css` + 3×2 right tabs, `[◧]` desktop sidebar collapse, balanced 1040px reading width, unified mobile composer) & Documents (pure HTML5+CSS collapsible sidebar, Dark/Light mode, collapsed `Tạo thư mục`, default-collapsed mobile sidebar, unclipped search, clean mobile nav wrapping, `◈` glyph, Grid pills). Verified `overflowX=false` on all 4 viewports, `scripts=0/svgs=0` in Documents, 0 DOM sinks in Discuss. Independent AFTER subagent review: **PASS (6/6 items)**.
- **Phase 16 (AI Audit):** Built read-only `AI/evaluate_phase16_audit.py`. Exposed `DOC-AI-01` synthetic overfitting (`test Macro-F1=1.0` vs `OOD Macro-F1=0.1087`, safe abstention to `unknown` on 34/36 prose docs). `DOC-AI-02` `test F1=0.9476`, `OOD recall=69.2% (9/13)`. `DSC-AI-01` `test=0.9570`, `OOD Macro-F1=0.9222`. `DSC-AI-02` `test=0.9003`, `OOD Macro-F1=0.9492`. All 4 models verified live in UI.
- **Phase 17 (Perf & Realtime):** Documented Reverb absent (Adaptive Polling + Reverb-ready events). Measured 2-session realtime (`2140/2264/2388ms`), offline disconnect/reconnect backfill (`[1,1,1]`, `1431ms`, 0 duplicates), Chrome Nav Timings, O(1) SQL/N+1 on 500 msgs (`formatCollection`: `1=7, 50=7, 200=7`) & 200 docs (`48–50 queries`). Isolated load test `10→25→50→100` completed safely (`CPU<=38.7%`, `RAM<=71.8%`), identifying Windows PHP single-process FIFO bottleneck (`~3.3 req/s`).
- **Phase 18 (Docs & Gate):** 21/21 PHP suites PASS (0 FAILED), static audits clean. Authored `FINAL_AUDIT.md`, `FEATURE_MATRIX.md`, `UI_UX_REVIEW.md`, `AI_EVALUATION.md`, `PERFORMANCE_REPORT.md`, `FINAL_TEST_REPORT.md`, `DEMO_SCRIPT.md`, `DEFENSE_QUESTIONS.md` (30 Q&As).
