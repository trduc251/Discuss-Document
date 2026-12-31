# CHANGELOG.md — Nhật ký thay đổi nhánh `upgrade/final-completion`

## Giai đoạn 0 — Kiểm tra & Lập kế hoạch (2026-12-31)
- Tạo nhánh `upgrade/final-completion` từ `integration/fullstack-upgrade @ 795b5a9`.
- Xác nhận baseline: PHP lint `178/178`, `tests/sync.php` PASS, JS `16/16` PASS, Python AI `64/64 + 64/64` PASS, Repo↔Runtime diff `0`.
- Tạo 5 tài liệu quản lý: `IMPLEMENTATION_PLAN.md`, `TASK_CHECKLIST.md`, `BASELINE_REPORT.md`, `CHANGELOG.md`, `BLOCKERS.md`.

## Giai đoạn 1 — Khắc phục P0/P1 (2026-12-31)
- **Bảo mật Documents (BUG-04):** Bổ sung 5 named `RateLimiter` (`documents-upload`, `documents-download`, `documents-ai`, `documents-share`, `documents-mutate`) với HTTP 429 tiếng Việt + `Retry-After` cho **16/46 routes**.
- **Smart Polling AI (BUG-05):** Thêm `GET /modules/documents/ai/{id}/status` JSON và thay auto-reload toàn trang mỗi 2s trong `ai.blade.php` bằng polling trạng thái tại chỗ (progressive backoff `2s→3s→5s`, `textContent` an toàn, reload đúng 1 lần khi hoàn tất).
- **Cấu hình `.env` (BUG-07):** Sao lưu `env.bak`, gỡ đúng 3 byte UTF-8 BOM (`661 → 658` byte), chạy `config:clear` thành công, không thay đổi giá trị cấu hình.
- **Dữ liệu demo (BUG-06):** Sao lưu nóng SQLite (`integrity=ok, fk=0, users=48`), xuất `DEMO_DATA_CLEANUP_PROPOSAL.md`, tạo riêng `database.demo.sqlite` sạch (gỡ 15 kênh QA, 3 doc QA, 2 folder QA) không đụng DB live.
- **Kiểm chứng:** `sync-erp.php --apply` (5 file, 0 xung đột), 5/5 PHP suites Documents PASS (`documents_core`, `documents_extended`, `documents_phase14_features`, `ai_demo`, `check`), smoke test `serve-erp.php` trên `127.0.0.1:8080/login` HTTP 200.

## Giai đoạn 2 — Nâng cấp toàn diện AI Offline (2026-12-31)
- Sao lưu checkpoint v1 ngoài Git tại `C:\workspace\ERP-Local\backup-final-upgrade-20261231\ai-checkpoints-v1\`.
- **`DOC-AI-01` v2:** Dataset đa phong cách rời template (`3,255` docs, `skeleton_overlap=0/201`), feature-group dropout `35%`, chuẩn hóa viết tắt VP, 3 seeds, temperature calibration (`ECE=0.0533`). Blind OOD `evaluate_phase16_audit.py` tăng từ **`0.1087` → `1.0000`** (`42/42`), synthetic template-disjoint test `0.9404`.
- **`DOC-AI-02` v2:** Mở rộng synonym/unaccented keys & generalized code regex (`skeleton_overlap=0/179`). Test Field F1 **`0.9958`** (unseen `0.9936`), blind OOD recall **`69.23% → 92.31% (12/13)`**, `FP on missing = 0`.
- **`DSC-AI-01` v2:** Template-disjoint pool (`720` threads, `skeleton_overlap` **`73.48% → 0.0%`**), `normalize_chat_abbrevs()`. Test Macro-F1 **`0.9896`** (`ECE=0.0244`), blind OOD **`1.0000`**.
- **`DSC-AI-02` v2:** Template-disjoint pool (`720` threads, `1,775` instances, `skeleton_overlap` **`57.76% → 0.0%`**). Test Macro-F1 **`1.0000`**, blind OOD **`1.0000`**.
- **UI & Pipeline dữ liệu thật:** Thêm ghi đè nhãn/thư mục AI đề xuất (Human-in-the-loop + audit) cho Documents; hiển thị độ tin cậy/abstain warning trên Discuss AI; tạo `ingest_real_data.py` + CSV templates + 5 tài liệu AI (`AI_DATA_AUDIT.md`, `AI_TRAINING_REPORT.md`, `AI_EVALUATION_REPORT.md`, `AI_MODEL_CARD.md`, `DATA_COLLECTION_GUIDE.md`).
- **Offline Guard:** `AI/Documents` (11 file, 64/64 PASS) & `AI/Discuss` (12 file, 64/64 PASS) — `0` import mạng.

## Giai đoạn 3 — Hoàn thiện Discuss Module (2026-12-31, commit `3ae387b`)
- Thêm migration additive `2026_12_31_000004_discuss_forward_and_soft_delete.php` (`forwarded_from_*` trên `dsc_messages`; `deleted_at`/`deleted_by`/`delete_reason` trên `dsc_channels`, có `down()` sạch).
- Bổ sung chuyển tiếp tin nhắn (`POST /modules/discuss/api/messages/{messageId}/forward`) có kiểm tra ACL nguồn/đích, tệp đính kèm (`DocumentAccessContract::canDownloadVersion` + `dsc_attachment_revocations`), audit `message.forwarded`.
- Bổ sung xóa mềm & khôi phục kênh Owner-only, non-DM (`DELETE /api/channels/{id}`, `POST /api/channels/{id}/restore`, `GET /api/channels/deleted`) kèm khóa `row_version`, xác nhận `confirmed=true` + `reason`.
- Bổ sung `ReplySuggestionService` offline (`GET /api/channels/{id}/reply-suggestions`), kênh Presence Reverb `discuss.presence.{channelId}` + `REVERB_INTEGRATION_PROPOSAL.md`, và UI an toàn (`0 innerHTML`).
- **Kiểm chứng:** 13/13 Discuss PHP suites PASS + 16/16 JS tests PASS.

## Giai đoạn 4 — Hoàn thiện Documents Module (2026-12-31)
- Thêm migration additive `2026_12_31_000003_documents_tags_quota_and_share_password.php` (`doc_user_quotas`, `doc_tags`, `doc_document_tag`, bổ sung `password_hash`/`access_count`/`last_accessed_at` trên `doc_share_links`, có `down()` sạch).
- Thêm `StorageQuotaService` (100 MB mặc định, cảnh báo ≥80%, giao dịch `lockForUpdate()` trên upload/copy/purge), `TagService` (tag tự do có dấu phẩy + audit), `BulkDocumentService` (`favorite`/`move`/`trash`/`restore`, tối đa 50 doc/lần, kiểm ACL từng doc).
- Cập nhật `RenderText` (SHA-256 streaming `hash_file`, giải nén PDF `/FlateDecode` có giới hạn 256 KB/stream & 2 MB tổng + `TJ`, hook Tesseract tùy chọn qua config).
- Bổ sung route có rate limit: `POST /bulk`, `POST /tags`, `POST /tags/detach`, `POST /s/{token}/unlock` cùng bộ lọc nâng cao (`ext`, `tag`, `date_from`, `date_to`, `creator`, `sort`, `in_content`).
- Cập nhật 4 Blade views (`workspace`, `partials/sidebar`, `partials/inspector_panel`, `share_link`) giữ nguyên invariant **`0 <script>`**, **`0 <svg>`**, `{!! !!}` chỉ `["$renderedCompare", "$renderedPreview"]`; sửa BUG-12 responsive mobile `<=520px`; sửa khoảng trắng `@if`/`@endif` ở `share_link.blade.php`.
- **Kiểm chứng:** `sync-erp.php --apply` (`0 xung đột`), `documents_core` PASS 138, `documents_extended` PASS 155, `documents_phase14_features` PASS 29, `ai_demo` PASS 102, `check` PASS 66, `sync` OK.

## Giai đoạn 5 — Rà soát Bảo mật & Database (2026-12-31)
- Áp dụng 2 migration additive lên `PrivateCore/Runtime/database/database.sqlite` (`2026_12_31_000003_documents_tags_quota_and_share_password` `30.59ms`, `2026_12_31_000004_discuss_forward_and_soft_delete` `29.86ms`) + `permission:cache-reset`.
- Kiểm chứng live DB `PRAGMA integrity_check = ok`, `PRAGMA foreign_key_check = 0`, và rollback `up → down → up` SQLite `:memory:` với `foreign_key_constraints=true` PASS.
- Quét tĩnh: `BOUNDARY_DSC=0`, `BOUNDARY_DOC=0`, `DOM_SINKS=0`, `POST_FORMS=59 / MISSING_CSRF=0`, `HYGIENE=0`, `SECRETS=0`, Documents **20** route có rate-limit & Discuss **5** route có rate-limit.
- Phát hiện portability PostgreSQL tại `DocumentsController.php:302` (`value_json LIKE ?`) và ghi nhận trung thực trong `reports/final-upgrade/SECURITY_REPORT.md`.

## Giai đoạn 7 — Gói triển khai Docker Production (2026-12-31)
- Tạo 9 file cấu hình production độc lập tại `deploy/docker/` (`Dockerfile`, `compose.yaml`, `.dockerignore`, `.env.example`, `nginx/default.conf`, `php/php.ini`, `php/opcache.ini`, `scripts/backup.sh`, `scripts/restore.sh`) — không đụng `PrivateCore/Runtime/docker-compose.yml`.
- Tích hợp Nginx + PHP 8.4-FPM + OPcache + PostgreSQL 16 + MySQL 8 profile + Redis + Queue Worker + Reverb profile + mạng `erp_ai_internal` (`internal: true`) + healthchecks + JSON log rotation + HTTPS template (`SESSION_SECURE_COOKIE=true`).
- Kiểm tra tĩnh 6/6 PASS (`YAML/NGINX/INI/ENV_EXAMPLE/SCRIPTS`); ghi nhận trung thực runtime Docker chưa cài trên Windows (`🔒 BLOCKED`) trong `reports/final-upgrade/DEPLOYMENT_REPORT.md`.

## Giai đoạn 6 — Hiệu năng & Load Test Cô lập (2026-12-31)
- Phát hiện và sửa lỗi N+1 thực tế trong `Modules/Discuss/Services/MessageService.php::formatCollection()` (`loadMissing('attachments')`): giảm số queries ở `1/50/200` tin nhắn từ `6/55/205` xuống **`6/6/6`** (**34.2×** ở 200 tin nhắn).
- Xác nhận Documents eager loading + quota đạt **O(1)** (`7/7/7` queries cho `1/20/50` tài liệu, paginate 25).
- Load test cô lập (`127.0.0.1:8091`, SQLite clone, `i5-12450H` / `15.7 GB RAM`, `php -S` đơn tiến trình): `10 CCU` (`5.40 rps`, P95 `1,924.5ms`, err `0%`), `25 CCU` (`5.30 rps`, P95 `4,497.0ms`, err `0%`), `50 CCU` (`5.92 rps`, P95 `8,070.4ms`, err `0%`), `100 CCU` (`6.64 rps`, P95 `14,969.2ms`, err `5.0%` timeout 15s). Ghi rõ `100 CCU < 5s` production remains `⚪ UNVERIFIED`.
- Kiểm chứng hồi quy: `discuss_delivery` **PASS 62**, `discuss_mf02_messaging` **PASS 39**.

## Giai đoạn 8 — Kiểm thử Toàn diện & E2E 5 Viewport (2026-12-31)
- Tạo 3 suite kiểm thử mới: `tests/documents_final_upgrade.php` (**PASS 59**), `tests/discuss_final_upgrade.php` (**PASS 35**), `tests/js/discuss-upgrade.test.mjs` (**3 tests mới**).
- Cập nhật assert `model_version` `v1.0 → v2.0` trong `tests/discuss_ai_model.php` (**PASS 26**).
- Full regression: `php -l` **183/183 (0 lỗi)**, `sync-erp.php --check` **0 diffs/0 xung đột**, **22/22 PHP suites PASS** (14 Discuss + 8 Documents/Core gồm `tests/sync.php`), JS **19/19 PASS**, Python AI **`64/64 + 64/64` PASS**.
- Headless Chrome CDP E2E (clone SQLite cổng `8092`, 4 tài khoản × 5 viewports `360/390/768/1366/1920`): **`20/20` checks PASS, `0` overflowX, `0` console errors, `0` page errors**, `11` ảnh PNG minh chứng tại `reports/final-upgrade/screenshots/`, xác nhận `hasQuota=true, hasAdvFilter=true, hasScripts=0, hasSvgs=0` và sửa dứt điểm BUG-12.

## Giai đoạn 9 & 10 — Tài liệu bảo vệ, Kiểm toán lại & 11 Báo cáo cuối (2026-12-31)
- Hoàn tất bộ tài liệu bảo vệ tiếng Việt (`DISCUSS_THESIS_DOC.md`, `DOCUMENTS_THESIS_DOC.md`, `DEMO_SCRIPT_*`, `PRESENTATION_QA.md` 40 câu, `INSTALLATION_GUIDE.md`, `TROUBLESHOOTING.md`).
- Kiểm toán lại độc lập theo thang điểm gốc: Discuss **`86.5% → 92.5%`**, Documents **`82.5% → 92.7%`**, trung bình **`84.5% → 92.6%`** (giữ trung thực toàn bộ mục `BLOCKED`/`UNVERIFIED`).
- Xuất đủ 11 báo cáo bắt buộc trong `reports/final-upgrade/` (thêm `DISCUSS_FINAL_REPORT.md`, `DOCUMENTS_FINAL_REPORT.md`, `FINAL_REPORT.md`, `REMAINING_TASKS.md`, `DEMO_CHECKLIST.md`, `AGENT_HANDOFF.md`).
- Khởi động & kiểm chứng live `tools/serve-erp.php` tại `http://127.0.0.1:8080`.
