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
