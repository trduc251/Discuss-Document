# AGENT_COORDINATION.md — Phối hợp đa Agent (Antigravity ↔ ChatGPT Codex)

- **Repository chính thức:** `C:\workspace\ERP-Local\Discuss-Document`
- **Runtime dùng chung:** `C:\workspace\ERP-Local\PrivateCore\Runtime`
- **Nhánh Git đang làm việc:** `upgrade/final-completion` (tạo từ `integration/fullstack-upgrade @ 795b5a9`)
- **Commit HEAD gần nhất (trước khi cập nhật):** `cb83fd3` (Stage 6 Performance xong; chuẩn bị commit Stage 8 & 9)
- **Cập nhật lần cuối:** 2026-12-31 (sau khi hoàn tất Giai đoạn 8 & Giai đoạn 9)
- **Thư mục sao lưu an toàn (ngoài Git):** `C:\workspace\ERP-Local\backup-final-upgrade-20261231\` (`env.bak`, `database.sqlite`, `ai-checkpoints-v1/`)

> **Quy tắc phối hợp bắt buộc cho mọi Agent:**
> - **KHÔNG** chạy `git reset`, `git clean`, `git stash`, `git merge`, `git push` hoặc `git add -A` / `git add .` (luôn `git add` từng file cụ thể mình sửa).
> - **KHÔNG** ghi đè thay đổi của Agent khác; kiểm tra `git status --short` và bảng khóa file bên dưới trước khi sửa bất kỳ file nào.
> - **KHÔNG** chỉnh sửa bản dự án cũ tại `C:\Users\LE THANH TU\Downloads\Discuss-Document-main (1)\Discuss-Document-main`.
> - **KHÔNG** chỉnh sửa mã lõi ERP.Core dùng chung (`PrivateCore/Runtime/app/`, `composer.json`, `config/`).
> - **KHÔNG** xóa dữ liệu trong `PrivateCore/Runtime/database/database.sqlite` live (đã có riêng `database.demo.sqlite` sạch).
> - **KHÔNG** in/commit nội dung `.env`, API key, mật khẩu, token hoặc trọng số AI lớn.

---

## 1. Những công việc đã hoàn thành

### Giai đoạn 0 — Kiểm tra & Lập kế hoạch (trên `795b5a9`)
- Tạo nhánh `upgrade/final-completion` từ `integration/fullstack-upgrade @ 795b5a9`.
- Xác nhận baseline: PHP `8.4.29`, Laravel `13.49.0`, Python `3.15` (stdlib), Node.js, Chrome có sẵn; Docker/Tesseract/`pdftotext`/`k6`/`ab`/`laravel/reverb` chưa có.
- Baseline checks PASS: `php -l` `178/178`, `tests/sync.php` PASS, JS `16/16` PASS, Python Discuss AI `64/64` + Documents AI `64/64` PASS, Repo ↔ Runtime diff `0`.
- Đã tạo: `reports/final-upgrade/{IMPLEMENTATION_PLAN,TASK_CHECKLIST,BASELINE_REPORT,CHANGELOG,BLOCKERS}.md`.

### Giai đoạn 1 — Khắc phục P0/P1 (commit `04cabae`)
- **Xóa UTF-8 BOM ở `PrivateCore/Runtime/.env` (BUG-07):** Sao lưu `env.bak`, gỡ đúng 3 byte BOM (`661 → 658` byte), chạy `config:clear` thành công.
- **Backup & DB demo sạch (BUG-06):** Sao lưu nóng `database.sqlite` (`integrity=ok`, `fk=0`, `users=48`, `jobs=0`, `failed=0`), xuất `reports/final-upgrade/DEMO_DATA_CLEANUP_PROPOSAL.md`, tạo riêng `PrivateCore/Runtime/database/database.demo.sqlite` sạch (gỡ 15 kênh QA, 3 doc QA, 2 folder QA; DB live giữ nguyên).
- **Rate Limiting Documents (BUG-04):** Bổ sung 5 named `RateLimiter` (`documents-upload`, `documents-download`, `documents-ai`, `documents-share`, `documents-mutate`) với HTTP `429` tiếng Việt + `Retry-After` trên **16/46 routes**.
- **Smart Polling AI Documents (BUG-05):** Thêm `GET /modules/documents/ai/{id}/status` JSON và thay vòng reload toàn trang 2s trong `Modules/Documents/Resources/views/ai.blade.php` bằng polling tiến trình (`2s→3s→5s`, `textContent` an toàn, reload 1 lần khi xong).
- **Kiểm chứng:** `sync-erp.php --apply` (5 file, 0 xung đột), 5/5 PHP suites Documents PASS (`documents_core`, `documents_extended`, `documents_phase14_features`, `ai_demo`, `check`), smoke test `serve-erp.php` HTTP `200` trên `127.0.0.1:8080/login`.

### Giai đoạn 2 — Nâng cấp toàn diện 4 mô hình AI Offline v2 (commit `e179434`)
- Sao lưu toàn bộ checkpoint v1 ngoài Git tại `C:\workspace\ERP-Local\backup-final-upgrade-20261231\ai-checkpoints-v1\`.
- **`DOC-AI-01` v2:** Dataset đa phong cách rời template (`3,255` docs, `skeleton_overlap=0/201`), feature-group dropout 35%, chuẩn hóa viết tắt VP, 3 seeds, temperature calibration (`ECE=0.0533`). Test Macro-F1 `0.9404`, **blind OOD Macro-F1 tăng `0.1087 → 1.0000` (42/42)**, size `2,318.2 KB`, cold p50 `144.3 ms`.
- **`DOC-AI-02` v2:** Mở rộng synonym/unaccented keys & generalized code regex (`skeleton_overlap=0/179`). Test Field F1 **`0.9958`** (unseen `0.9936`), **blind OOD recall `69.23% (9/13) → 92.31% (12/13)`**, `FP on missing = 0`, size `43.9 KB`.
- **`DSC-AI-01` v2:** Template-disjoint pool (`720` threads, `skeleton_overlap` **`73.48% → 0.0%`**), `normalize_chat_abbrevs()`. Test Macro-F1 **`0.9896`** (`ECE=0.0244`), blind OOD **`1.0000`**, size `435.8 KB`.
- **`DSC-AI-02` v2:** Template-disjoint pool (`720` threads, `1,775` instances, `skeleton_overlap` **`57.76% → 0.0%`**). Test Macro-F1 **`1.0000`**, blind OOD **`1.0000`**, size `282.7 KB`.
- **UI & Real-data Kit:** Thêm override nhãn/thư mục AI đề xuất (Human-in-the-loop + audit `ai_suggestion_override`) cho Documents; hiển thị độ tin cậy/abstain warning trên Discuss AI; tạo `AI/{Documents,Discuss}/ingest_real_data.py` + CSV templates + 5 tài liệu AI (`AI_DATA_AUDIT.md`, `AI_TRAINING_REPORT.md`, `AI_EVALUATION_REPORT.md`, `AI_MODEL_CARD.md`, `DATA_COLLECTION_GUIDE.md`).
- **Kiểm chứng:** Cả 2 suite Python AI (`64/64` + `64/64` PASS, `0` import mạng), 6/6 PHP suites PASS (`documents_core`, `documents_extended`, `documents_phase14_features`, `discuss_ai_model`, `discuss_ai_threads`, `ai_demo`), script mù `AI/evaluate_phase16_audit.py` KHÔNG bị sửa.

### Giai đoạn 3 — Hoàn thiện Discuss Module (commit `3ae387b`)
- Migration additive `2026_12_31_000004_discuss_forward_and_soft_delete.php`, Forward tin nhắn kiểm ACL/tệp, Soft Delete/Restore kênh Owner-only, `ReplySuggestionService` offline, Reverb Presence channel `discuss.presence.{channelId}` + `REVERB_INTEGRATION_PROPOSAL.md`, UI an toàn (`0 innerHTML`, `apiJson`).
- **Kiểm chứng:** 13/13 Discuss PHP suites PASS + 16/16 JS tests PASS.

### Giai đoạn 4 — Hoàn thiện Documents Module (commit hiện tại)
- Migration additive `2026_12_31_000003_documents_tags_quota_and_share_password.php`, `Tag.php`, `StorageQuotaService.php` (100 MB, warn 80%, `lockForUpdate()`), `TagService.php`, `BulkDocumentService.php` (max 50, ACL từng doc).
- Cập nhật `DocumentService`, `RenderText` (streaming SHA-256, `/FlateDecode` bounded + `TJ`, optional Tesseract hook), `DocumentsController`, `routes/web.php`, và 4 Blade views (`workspace`, `sidebar`, `inspector_panel`, `share_link`) + sửa BUG-12 mobile `<=520px`.
- **Kiểm chứng:** `workspace.blade.php` invariants (`0 <script>`, `0 <svg>`, raw=`["$renderedCompare", "$renderedPreview"]`), `sync-erp.php --apply` (`0 xung đột`), `documents_core` PASS 138, `documents_extended` PASS 155, `documents_phase14_features` PASS 29, `ai_demo` PASS 102, `check` PASS 66, `sync` OK.

---

## 2. Những công việc đang thực hiện (Antigravity)

- **Giai đoạn 10 — Kiểm toán lại độc lập, 11 báo cáo cuối cùng & khởi động `localhost:8080`:** Tổng hợp `FINAL_REPORT.md`, `DISCUSS_FINAL_REPORT.md`, `DOCUMENTS_FINAL_REPORT.md`, `REMAINING_TASKS.md`, `DEMO_CHECKLIST.md`, `AGENT_HANDOFF.md`, commit cuối và bật `serve-erp.php` live.

---

## 3. Những công việc chưa thực hiện

- [x] **Giai đoạn 3:** Hoàn thiện Discuss Module (Forward, Soft Delete/Restore, Reply Suggestions, Reverb Presence prep, UI/UX)
- [x] **Giai đoạn 4:** Hoàn thiện Documents Module (Quota dung lượng, Tag tự do `doc_tags`, lọc nâng cao, Share Link password + `access_count`, Bulk Actions thuần HTML5, PDF `/FlateDecode` + OCR hook, sửa mobile `360px`/`390px`)
- [x] **Giai đoạn 5:** Rà soát bảo mật & database (`up → down → up`, XSS/SQLi/boundary/secrets/SQL portability, `SECURITY_REPORT.md`)
- [x] **Giai đoạn 6:** Kiểm tra hiệu năng O(1) SQL + load test cô lập 10→25→50→100 CCU (`PERFORMANCE_REPORT.md`)
- [x] **Giai đoạn 7:** Bộ cấu hình Docker Compose production (`deploy/docker/`, `DEPLOYMENT_REPORT.md`)
- [x] **Giai đoạn 8:** Kiểm thử toàn diện (tất cả 22 runnable PHP suites, 19 JS tests, 64+64 Python AI, Chrome CDP E2E 5 viewports `360/390/768/1366/1920` × 4 tài khoản, `TEST_REPORT.md`)
- [x] **Giai đoạn 9:** Bộ tài liệu bảo vệ tiếng Việt (`DISCUSS_THESIS_DOC.md`, `DOCUMENTS_THESIS_DOC.md`, demo scripts 7–10 phút, Q&A ≥20 câu/đồ án, `INSTALLATION_GUIDE.md`, `TROUBLESHOOTING.md`)
- [ ] **Giai đoạn 10:** Kiểm toán lại độc lập + hoàn thiện 11 báo cáo cuối + khởi động & kiểm chứng `localhost:8080` + worker

---

## 4. Danh sách file và thư mục đang chỉnh sửa / LOCKED

| Thư mục / Tệp | Chủ sở hữu / Trạng thái | Ghi chú cho Agent khác |
| --- | :---: | --- |
| `Modules/Discuss/**` | 🔒 **LOCKED (Antigravity)** | Đã xong GĐ 3, giữ khóa cho kiểm thử GĐ 5/8 — **KHÔNG sửa** |
| `Modules/Documents/**` | 🔒 **LOCKED (Antigravity)** | Đã xong GĐ 4, giữ khóa cho kiểm thử GĐ 5/8 — **KHÔNG sửa** |
| `tests/discuss_final_upgrade.php`, `tests/documents_final_upgrade.php`, `tests/js/discuss-upgrade.test.mjs` | 🔒 **LOCKED (Antigravity)** | Dành cho Giai đoạn 3/4/8 |
| `PrivateCore/Runtime/**` (`sync-erp.php`, `artisan migrate`, `database.sqlite`) | 🔒 **LOCKED (Antigravity)** | Chỉ Antigravity chạy đồng bộ & migration |
| `AI/**` | ✅ **FROZEN (Hoàn tất v2)** | Không sửa khi chưa chạy lại `test_ai_integration.py` + `evaluate_phase16_audit.py` |
| `reports/independent-audit-20261231/**` | 📖 **READ-ONLY** | Mốc kiểm toán cũ, không sửa/xóa |
| `reports/final-upgrade/{IMPLEMENTATION_PLAN,TASK_CHECKLIST,BASELINE_REPORT,CHANGELOG,BLOCKERS,DEMO_DATA_CLEANUP_PROPOSAL,AI_*}.md` | 🔒 **Antigravity quản lý** | Chỉ đọc để lấy số liệu thật |
| `deploy/docker/**`, `reports/final-upgrade/DEPLOYMENT_REPORT.md` | ✅ **HOÀN TẤT (Antigravity GĐ 7)** | Đã tạo & xác minh tĩnh 9 file (runtime Docker `🔒 BLOCKED`) |
| `reports/final-upgrade/docs/**`, `DEMO_SCRIPT_*.md`, `PRESENTATION_QA.md`, `INSTALLATION_GUIDE.md`, `TROUBLESHOOTING.md` | ✅ **HOÀN TẤT (Antigravity GĐ 9)** | Đã tạo đủ bộ tài liệu tiếng Việt bám mã nguồn thật & kết quả GĐ 8 |
| `tools/load_test_isolated.py`, `tools/check_sql_portability.py` | 🟢 **MỞ — Giao được cho Codex (Track C3)** | Zero overlap với Antigravity |

---

## 5. Các nhiệm vụ có thể giao ngay cho ChatGPT Codex

| Track | Phạm vi file ĐỘC LẬP (zero conflict) | Mô tả nhiệm vụ | Trạng thái |
| :---: | --- | --- | :---: |
| **C1 — DevOps Docker** | `deploy/docker/{Dockerfile,compose.yaml,.dockerignore,.env.example,nginx/default.conf,php/php.ini,php/opcache.ini,scripts/backup.sh,scripts/restore.sh}` + `reports/final-upgrade/DEPLOYMENT_REPORT.md` | Tạo bộ Docker Compose production (Nginx + PHP 8.4-FPM + OPcache + PostgreSQL 16 + MySQL 8 profile + Redis + queue-worker + Reverb profile + internal egress-deny AI network + healthcheck + JSON log rotation + HTTPS template + `SESSION_SECURE_COOKIE=true`). Ghi rõ runtime Docker chưa cài trên máy Windows (`🔒 BLOCKED`). | ✅ Antigravity hoàn tất GĐ 7 |
| **C2 — Tài liệu bảo vệ tiếng Việt** | `reports/final-upgrade/docs/{DISCUSS_THESIS_DOC,DOCUMENTS_THESIS_DOC}.md`, `reports/final-upgrade/{DEMO_SCRIPT_DISCUSS,DEMO_SCRIPT_DOCUMENTS,PRESENTATION_QA,INSTALLATION_GUIDE,TROUBLESHOOTING}.md` | Viết tài liệu đồ án đại học tiếng Việt đủ 20 mục + Mermaid (Use Case, ERD, Sequence), kịch bản demo 7–10 phút/đồ án, ≥20 câu hỏi phản biện/đồ án bám mã nguồn thật (`Modules/Discuss`, `Modules/Documents`, `AI/`). Để marker `[UPDATE_AFTER_STAGE_8]` cho số liệu test cuối nếu viết trước khi Giai đoạn 8 xong. | ✅ Antigravity hoàn tất GĐ 9 |
| **C3 — Công cụ hiệu năng & DB portability** | `tools/load_test_isolated.py`, `tools/check_sql_portability.py` | Viết script load test cô lập Python stdlib (clone SQLite, cổng `8091`, 10/25/50/100 CCU, đo throughput/P50/P95/P99/error rate/CPU/RAM, tự dừng & xóa clone) và script kiểm tra tĩnh tương thích migration/raw SQL trên SQLite/MySQL/PostgreSQL/SQL Server. **Không** đặt script mạng vào `AI/`. | 🟡 Codex đang làm · feat/agent02-isolated-checks |

*Khi Codex nhận Track nào, vui lòng cập nhật cột Trạng thái thành `🟡 Codex đang làm` và không chạm vào file ngoài Track đã nhận.*

---

## 6. Các dependency và hợp đồng API cần giữ nguyên

1. **Ranh giới liên module:** Discuss CHỈ giao tiếp Documents qua `Modules\Documents\Contracts\DocumentAccessContract` (4 hàm). Kiểm tra tĩnh bắt buộc: `BOUNDARY_DSC: []`, `BOUNDARY_DOC: []` (không `doc_*` hay `Modules\Documents\Models\*` trong `Modules/Discuss`).
2. **Documents Pure-HTML5 Invariant:** `Modules/Documents/Resources/views/workspace.blade.php` bắt buộc giữ **`0 <script>`**, **`0 <svg>`**, và allowlist `{!! !!}` chính xác là `['$renderedCompare', '$renderedPreview']`.
3. **AI Offline & Zero-Network Guard:** `AI/Discuss/**/*.py` & `AI/Documents/**/*.py` chỉ dùng Python 3.15 stdlib, `0` import mạng (`requests`, `urllib`, `http`, `socket`, `httpx`, `openai`, `anthropic`, `google`, `aiohttp`), xác thực SHA-256 checkpoint trước suy luận. Không sửa `AI/evaluate_phase16_audit.py`.
4. **Backward-compatible Routes:** Giữ nguyên toàn bộ **65** route Discuss hiện có + **46** route Documents hiện có (kể cả legacy routes) + **5** named `RateLimiter` của Documents (`documents-upload`, `documents-download`, `documents-ai`, `documents-share`, `documents-mutate`).
5. **Discuss Frontend Security:** 0 DOM sinks nguy hiểm (`innerHTML`, `outerHTML`, `insertAdjacentHTML`, `document.write`) trong `Modules/Discuss/Resources/assets/js/*`; luôn dùng `el()` và `textContent`.
6. **Sync & Migration:** Đồng bộ một chiều qua `tools/ErpSync.php` / `sync-erp.php`; mọi migration mới phải là additive và có `down()` an toàn trên SQLite/MySQL/PostgreSQL/SQL Server.
7. **Middleware ERP.Core:** Giữ `web`, `EnsureModuleIsActive:<Module>`, `auth`, `can:access <Module>`, `cache.headers:no_store;private`.

---

## 7. Nhánh Git và commit hiện tại

- **Nhánh hiện tại:** `upgrade/final-completion`
- **Nhánh nền (rollback):** `integration/fullstack-upgrade @ 795b5a9`
- **Lịch sử commit trên nhánh nâng cấp:**
  - `795b5a9` — Mốc kiểm toán độc lập trước nâng cấp
  - `04cabae` — `fix(stage-1): add Documents rate limiting, smart AI status polling, and Stage 0/1 reports`
  - `e179434` — `feat(stage-2): template-disjoint AI v2 upgrade, real-data ingestion kit, override UI, and 5 AI reports`
  - `b2f41fd` — `docs: add AGENT_COORDINATION.md for Antigravity and ChatGPT Codex`
  - `3ae387b` — `feat(stage-3): Discuss forward message, channel soft-delete/restore, offline reply suggestions, and Reverb presence channel`
  - `71cdf79` — `feat(stage-4): Documents storage quota, freeform tags, advanced filters, password share links, bulk actions, PDF FlateDecode, and mobile wrap fix`
  - `82dd216` — `docs(stage-5): Security & DB audit report, verified migrations and rollback`
  - `094d116` — `feat(stage-7): Docker production compose package and DEPLOYMENT_REPORT.md`
  - `cb83fd3` — `perf(stage-6): fix Discuss formatCollection N+1, verify O(1) SQL and isolated load test`
  - *(commit hiện tại)* — `test+docs(stage-8-9): upgrade test suites, 5-viewport E2E report, screenshots, and Vietnamese defense docs`
- **Uncommitted có chủ đích:** `reports/independent-audit-20261231/` (giữ nguyên làm mốc tham chiếu chỉ đọc).

---

## 8. Các lỗi / blocker chưa giải quyết

| Mã | Mức | Trạng thái | Mô tả |
| --- | :---: | :---: | --- |
| **BUG-08 / BLK-04** | P2 | 🔒 BLOCKED | Chưa cài `laravel/reverb` trong ERP.Core (sẽ bổ sung Presence channel + proposal ở Giai đoạn 3). |
| **BUG-09 / BLK-06** | P2 | ⚪ UNVERIFIED | `100 CCU < 5s` chưa xác minh được trên production Nginx + PHP-FPM/Octane (máy local chỉ có PHP built-in server). |
| **BUG-10** | P2 | 🟡 PARTIAL | File nguyên khối lớn (`DocumentsController.php`, `discuss-app.js`) & một số alias route song song (tách nhẹ khi thêm tính năng nếu cần, ưu tiên giữ ổn định & 100% pass). |
| **BUG-11 / BLK-03** | P2 | 🔒 BLOCKED | Chưa cài Tesseract OCR cục bộ (sẽ thêm `/FlateDecode` PHP thuần + hook Tesseract tùy chọn ở Giai đoạn 4). |
| **BUG-12** | P3 | ✅ ĐÃ SỬA (chờ E2E GĐ 8) | List View Documents ở `<=520px` đã thêm responsive flex-wrap cho `.doc-row` và `.doc-item-actions`. |
| **BLK-01** | P1 | 🔒 BLOCKED | Thiếu dữ liệu doanh nghiệp thật đã ẩn danh & gán nhãn 2 người cho `DATA-01` (đã có pipeline `ingest_real_data.py`). |
| **BLK-02** | P2 | 🔒 BLOCKED | `docker` chưa cài trên máy Windows (đã mở Track C1 để chuẩn bị đầy đủ file). |
| **BLK-05** | P2 | ⚪ UNVERIFIED | Chưa test chạy migration trực tiếp trên MySQL / PostgreSQL / SQL Server. |
| **BLK-07** | P2 | ⚪ UNVERIFIED | Chưa cấu hình HTTPS/TLS + `SESSION_SECURE_COOKIE=true` (local chạy HTTP). |
| **BLK-08** | P2 | 🔒 BLOCKED | Chưa xóa dữ liệu QA trên `database.sqlite` live vì chờ xác nhận người dùng (đã có `database.demo.sqlite` sạch). |
