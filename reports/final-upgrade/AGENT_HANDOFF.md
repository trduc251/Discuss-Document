# AGENT_HANDOFF.md — Tài liệu Bàn giao Trạng thái Dự án

- **Thời điểm bàn giao:** 2026-12-31
- **Nhánh Git:** `upgrade/final-completion` (từ `integration/fullstack-upgrade @ 795b5a9`)
- **Commit gần nhất trước Giai đoạn 10:** `1022f15`
- **Repository:** `C:\workspace\ERP-Local\Discuss-Document`
- **Runtime:** `C:\workspace\ERP-Local\PrivateCore\Runtime`
- **Sao lưu ngoài Git:** `C:\workspace\ERP-Local\backup-final-upgrade-20261231\` (`env.bak`, `database.sqlite`, `ai-checkpoints-v1/`)

## 1. Công việc đã hoàn thành (11/11 giai đoạn: 0 → 10)
- `04cabae` — GĐ 1: Rate Limiting Documents, smart JSON polling `ai.blade.php`, xóa BOM `.env`, `database.demo.sqlite`.
- `e179434` — GĐ 2: AI Offline v2.0 rời template (`0.0%` overlap), `DOC-AI-01` OOD `0.1087 → 1.0000`, `DOC-AI-02` OOD recall `69.23% → 92.31%`, `ingest_real_data.py`, HITL override UI, 5 báo cáo AI.
- `b2f41fd` — Khởi tạo `AGENT_COORDINATION.md` (Antigravity ↔ ChatGPT Codex).
- `3ae387b` — GĐ 3: Discuss Forward, Soft Delete/Restore kênh, Reply Suggestions offline, Presence channel prep.
- `71cdf79` — GĐ 4: Documents Quota `lockForUpdate()`, Tags, Advanced Filters, Share Link mật khẩu, Bulk HTML5, PDF `/FlateDecode` + OCR hook, BUG-12 mobile fix.
- `82dd216` — GĐ 5: Chạy 2 migration additive trên live DB (`integrity=ok, fk=0`), test rollback `up → down → up`, audit bảo mật/boundary/CSRF/SQL portability, `SECURITY_REPORT.md`.
- `094d116` — GĐ 7: Gói `deploy/docker/` (9 file, static 6/6 PASS), `DEPLOYMENT_REPORT.md`.
- `cb83fd3` — GĐ 6: Sửa lỗi N+1 `MessageService::formatCollection()` (`6/55/205` → `6/6/6`), Documents O(1) (`7/7/7`), load test cô lập `10/25/50/100 CCU`, `PERFORMANCE_REPORT.md`.
- `1022f15` — GĐ 8 & GĐ 9: 3 suite kiểm thử mới, full regression (`php -l 183/183`, `22/22` PHP suites, `19/19` JS, `64+64` Python AI, CDP E2E `20/20` 5 viewports × 4 tài khoản, 11 PNG), đủ bộ tài liệu bảo vệ tiếng Việt.
- *(commit GĐ 10)* — Kiểm toán lại độc lập + hoàn tất đủ 11 báo cáo cuối trong `reports/final-upgrade/`.

## 2. Công việc đang chạy / Tránh ghi đè
- **Worktree song song của ChatGPT Codex (KHÔNG chạm):** `C:\workspace\Discuss-Agent02-C3` (nhánh `feat/agent02-isolated-checks`, uncommitted `tools/check_sql_portability.py` & `tools/load_test_isolated.py`).
- **Mốc kiểm toán cũ (READ-ONLY, không commit/xóa):** `reports/independent-audit-20261231/`.
- **ERP.Core dùng chung (KHÔNG sửa):** `PrivateCore/Runtime/app/`, `composer.json`, `config/`, `PrivateCore/Runtime/docker-compose.yml`.
- **Thư mục cũ (KHÔNG sửa):** `C:\Users\LE THANH TU\Downloads\Discuss-Document-main (1)\Discuss-Document-main`.

## 3. Lỗi chưa xử lý / Blocker mở
Xem đầy đủ tại `reports/final-upgrade/BLOCKERS.md` và `REMAINING_TASKS.md` (`DATA-01`, Docker runtime, Tesseract OCR, Laravel Reverb live, non-SQLite DBMS live + sửa `DocumentsController.php:302` khi chuyển PostgreSQL, `100 CCU` production, HTTPS/TLS, dọn DB live chờ xác nhận).

## 4. Nhiệm vụ tiếp theo cho AI/Nhóm sau
1. Khi Codex hoàn tất Track C3, review và cherry-pick/checkout riêng `tools/load_test_isolated.py` & `tools/check_sql_portability.py` nếu hữu ích.
2. Khi có dữ liệu thật (`DATA-01`), chạy `AI/*/ingest_real_data.py` và tái đánh giá bằng `AI/evaluate_phase16_audit.py`.
3. Khi chuyển sang PostgreSQL, cập nhật `DocumentsController.php:302` sang `CAST(value_json AS TEXT) LIKE ?`.
4. Chạy `docker compose -f deploy/docker/compose.yaml up -d --build` trên máy có Docker và đo lại `100 CCU` bằng `k6`.
