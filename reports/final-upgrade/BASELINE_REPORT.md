# BASELINE_REPORT.md — Hiện trạng hệ thống trước nâng cấp (Giai đoạn 0)

- **Ngày kiểm tra:** 2026-12-31
- **Repository:** `C:\workspace\ERP-Local\Discuss-Document`
- **Nhánh gốc:** `integration/fullstack-upgrade @ 795b5a9`
- **Nhánh nâng cấp:** `upgrade/final-completion` (tạo mới từ `795b5a9`)
- **Đồng bộ Repo ↔ Runtime:** `168 tệp nguồn, 0 cần cập nhật, 0 xung đột`

## 1. Phiên bản công cụ & môi trường
| Thành phần | Trạng thái / Phiên bản | Ghi chú |
| --- | --- | --- |
| PHP | `8.4.29` (`C:\workspace\ERP-Local\php\php.exe`) | NTS x64 |
| Laravel | `13.49.0` (`PrivateCore/Runtime`) | SQLite, `queue=database`, `cache=database`, `session=database` |
| Node.js | Có sẵn (`C:\Program Files\nodejs\node.exe`) | Chạy test `.mjs` |
| Python | `Python 3.15` (chỉ stdlib + `python-docx`) | Không có numpy/sklearn/torch |
| Google Chrome | Có sẵn (`C:\Program Files\Google\Chrome\Application\chrome.exe`) | Headless CDP E2E |
| Microsoft Edge | Có sẵn | Dự phòng E2E |
| Docker | `NOT_FOUND` | Không cài tự động (tuân thủ nguyên tắc #17) |
| Tesseract OCR | `NOT_FOUND` | Không cài tự động |
| `pdftotext` | `NOT_FOUND` | Dùng extractor PHP thuần + FlateDecode |
| `k6` / `ab` | `NOT_FOUND` | Dùng `tools/load_test_isolated.py` |
| `laravel/reverb` | Chưa cài trong `PrivateCore/Runtime/composer.json` | Không sửa ERP.Core dùng chung |

## 2. Trạng thái dịch vụ & cấu hình Runtime
- **Port `127.0.0.1:8080`:** `DOWN` (cần khởi động `tools/serve-erp.php`).
- **Queue Worker:** Không chạy (`jobs=0`, `failed_jobs=0`).
- **File `Runtime/.env`:** Trước xử lý có **UTF-8 BOM** (`len=661`, `BOM=True`).
- **Biến cấu hình an toàn đã xác nhận:** `APP_ENV=local`, `APP_DEBUG=false`, `DB_CONNECTION=sqlite`, `QUEUE_CONNECTION=database`, `CACHE_STORE=database`, `SESSION_DRIVER=database`, `DISCUSS_AI_ENGINE=model`.

## 3. Trạng thái Database Live (`database.sqlite`)
- `PRAGMA integrity_check`: `ok`
- `PRAGMA foreign_key_check`: `0` vi phạm
- `users`: `48`
- `jobs`: `0`, `failed_jobs`: `0`
- `dsc_channels`: `19` (4 kênh người dùng/DM + 15 kênh `QA *`), `dsc_messages`: `20`, `dsc_channel_members`: `35`, `dsc_ai_jobs`: `0`
- `doc_folders`: `2` (đều tên `QA P14 *`), `doc_documents`: `3` (đều tên `qa-*`), `doc_versions`: `4`, `doc_ai_jobs`: `2`

## 4. Kết quả kiểm thử Baseline (đo lại thực tế)
- **PHP Lint:** `178/178` file, `0` lỗi cú pháp.
- **`tests/sync.php`:** `PASS`.
- **JavaScript (`node --test tests/js/*.test.mjs`):** `16/16 PASS` (223 ms).
- **Python Discuss AI (`test_ai_integration.py`):** `64/64 PASS` (11 file zero network imports).
- **Python Documents AI (`test_ai_integration.py`):** `64/64 PASS` (10 file zero network imports).

## 5. Điểm kiểm toán tham chiếu trước nâng cấp (`reports/independent-audit-20261231/`)
- **Discuss:** `86.5%` (Frontend `90%`, Backend `90%`, Database `90%`, Security `93.3%`, AI `65%`, Performance `70%`, Testing `90%`, Documentation `80%`)
- **Documents:** `82.5%` (Frontend `86.7%`, Backend `88%`, Database `90%`, Security `83.3%`, AI `45%`, Performance `80%`, Testing `90%`, Documentation `80%`)
- **AI Audit trước nâng cấp (`AI_EVALUATION.md`):**
  - `DOC-AI-01`: synthetic `Macro-F1=1.0000`, OOD `Macro-F1=0.1087` (`Acc=19.05%`), skeleton overlap `13.8%`
  - `DOC-AI-02`: synthetic `F1=0.9476`, OOD recall `69.23% (9/13)`, skeleton overlap `0.56%`
  - `DSC-AI-01`: synthetic `Macro-F1=0.9570`, OOD `Macro-F1=0.9222`, skeleton overlap `73.48%`
  - `DSC-AI-02`: synthetic `Macro-F1=0.9003`, OOD `Macro-F1=0.9492`, skeleton overlap `57.76%`
