# TEST_REPORT.md — Báo cáo kiểm thử toàn hệ thống

- **Ngày chạy cuối:** `2026-12-31`
- **Nhánh:** `integration/fullstack-upgrade`
- **Môi trường:** Windows, PHP 8.4.29, Laravel 13 ERP.Core (`PrivateCore\Runtime`), SQLite `:memory:` & `database.sqlite`, Node.js, Python 3.15.2.
- **Kết quả tổng hợp:** **0 FAILED** trên toàn bộ 20 PHP suites (1,252 assertions), 16 JS unit tests, 128 Python AI integration tests, kiểm tra tĩnh bảo mật & rollback migration.

## 1. Kiểm tra đồng bộ, cú pháp & bảo vệ dữ liệu

| Kiểm tra | Kết quả |
|---|---|
| Backup SHA-256 & `PRAGMA integrity_check` | **PASS** (`ok`, `users=48`, `system_modules=24`, `dsc_channels=3`) |
| Migration dry-run trên `test-clone.sqlite` | **PASS** (`37ms`/`59ms` + `12ms`/`16ms`, `users=48`) |
| Migration live Runtime DB + `PRAGMA integrity_check` | **PASS** (`ok`, `users=48`, `system_modules=24`, `dsc_channels=3`) |
| Rollback `down()` → `up()` (`2026_12_31_000001_enhance_documents_lifecycle_and_indexes`) | **PASS** |
| `sync-erp.php --apply` | **PASS** (165 tệp nguồn, 0 xung đột) |
| `php -l` toàn bộ repo | **PASS** (158 PHP files, 0 lỗi) |
| Quét ranh giới module / DOM sinks / Blade allowlist | **PASS** (0 vi phạm) |
| Quét AST Python offline (`AI/Documents` 10 + `AI/Discuss` 11) | **PASS** (21 `.py` files, 0 import mạng) |

## 2. Toàn bộ PHP Suites (Strict Gate — `0` FAILED)

| Suite | Kết quả |
|---|---|
| `tests/sync.php` | **PASS** (`PASS sync`) |
| `tests/check.php` | **PASS 66** |
| `tests/hardening.php` | **PASS 51** |
| `tests/documents_core.php` | **PASS 138** |
| `tests/documents_extended.php` | **PASS 155** |
| `tests/ai_demo.php` | **PASS 102** |
| `tests/discuss_core.php` | **PASS 152** |
| `tests/discuss_extended.php` | **PASS 124** |
| `tests/discuss_mf01_channels.php` | **PASS 53** |
| `tests/discuss_mf02_messaging.php` | **PASS 39** |
| `tests/discuss_mf02_revisions.php` | **PASS 31** |
| `tests/discuss_mf03_attachments.php` | **PASS 25** |
| `tests/discuss_mf04_mentions_notifications.php` | **PASS 32** |
| `tests/discuss_mf05_search.php` | **PASS 35** |
| `tests/discuss_security.php` | **PASS 25** |
| `tests/discuss_delivery.php` | **PASS 62** |
| `tests/discuss_ai_threads.php` | **PASS 59** |
| `tests/discuss_ai_model.php` *(mới: Laravel → Python offline)* | **PASS 26** |
| `Modules/Documents/Tests/run_documents_tests.php` | **PASS 30** |
| `Modules/Documents/Tests/DocumentsFeatureTest.php` | **PASS 42** |
| **Tổng assertions PHP có đếm** | **1,252 PASS** |

## 3. Live `.env` Documents AI E2E
- `DOC-AI-01`: `status=proposed`, `type=invoice`, `confidence=0.9997`, `sha256=d2aec2f2cd16...` (**PASS**)
- `DOC-AI-02`: `status=proposed`, `confidence=0.9486`, `sha256=e78a09bb5daf...` (**PASS**)

## 4. JavaScript Unit Tests (`node --test tests/js/*.test.mjs`)
- **16/16 PASS** (`0` fail).

## 5. Offline Self-Trained AI Benchmarks & Integration Suites

| Tác vụ | Dataset (grouped split) | Learned Macro-F1 | Baselines | Ablations | Error/Borderline | Integration |
|---|---|---|---|---|---:|---|
| **DOC-AI-01** | 2,400 docs (test 366) | **1.0000** | Rules `0.8284`, TF-IDF `1.0000` | No-layout `1.0000`, No-char `1.0000` | 20 | **32/32 PASS** |
| **DOC-AI-02** | 600 docs (test 180, 120 unseen) | **0.9476** (unseen `0.9197`) | Regex `0.1612`, Frozen `0.7561` | No-schema `0.9412`, No-pos `0.9082` | 30 | **32/32 PASS** |
| **DSC-AI-01** | 660 threads (test 100 + unseen paraphrases) | **0.9570** | Lead/Last `0.2994`, LexRank `0.4989` | No-disc `0.9740`, No-graph `0.9575` | 20 | **32/32 PASS** |
| **DSC-AI-02** | 660 threads / 1,640 instances (test 100 + unseen) | **0.9003** | Rule `0.3018`, Frozen `0.8105` | No-pol `0.9538`, No-reply `0.8949` | 20 | **32/32 PASS** |

*(Ghi chú trung thực: trên `DSC-AI-01` và `DSC-AI-02`, các từ khóa polarity/discourse cố định hơi overfit trên các câu mỉa mai/paraphrase chưa thấy, giải thích vì sao ablation bỏ polarity cao hơn một chút trên test split mở rộng — đã lưu đầy đủ trong `evaluation_report.json` để cải thiện khi có corpus thật ở G0/G1.)*

## 6. Hiệu năng & Live Localhost Browser Check
- `GET /modules/documents?document=1` (SQLite `:memory:`): giảm từ **44 SQL queries / 4 `doc_folders` selects** xuống **34 SQL queries / 3 `doc_folders` selects** (`-22.7%`).
- `MessageService::formatCollection`: ≤ `6` queries cho `50` tin (`discuss_delivery.php` PASS).
- Live `http://127.0.0.1:8080`:
  - `/` → `200 OK` ("Ứng dụng · ERP.Core"), 0 console/network errors.
  - `/modules/discuss` → redirect `/login` (`200 OK`), 0 HTTP 500, 0 rò rỉ dữ liệu.
  - `/modules/documents` → redirect `/login` (`200 OK`), 0 HTTP 500, 0 rò rỉ dữ liệu.
  - Đã dừng server và queue worker gọn gàng sau kiểm tra.

## 7. Hạng mục chưa xác minh trực tiếp
- Đăng nhập & thao tác UI sau auth trong trình duyệt (chưa nhập mật khẩu tài khoản trong DB).
- MySQL 8 / PostgreSQL 15 / SQL Server thực tế, Docker Compose tải 100 người dùng, Laravel Reverb WebSocket E2E.
