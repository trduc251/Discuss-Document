# REMAINING_TASKS.md — Các Hạng mục Còn lại (`BLOCKED` / `UNVERIFIED` / Phối hợp)

Các hạng mục dưới đây **không thể tự động hoàn tất** trên máy Windows hiện tại mà không có dữ liệu/quyền/phần mềm cấp hệ điều hành. Tất cả đã được chuẩn bị sẵn pipeline hoặc cấu hình để kích hoạt ngay khi đủ điều kiện.

| Mã | Ưu tiên | Trạng thái | Công việc còn lại | Cách gỡ chặn |
| --- | :---: | :---: | --- | --- |
| **BLK-01 / DATA-01** | P1 | 🔒 BLOCKED | Đánh giá AI trên corpus doanh nghiệp thật ≥500 mẫu (2 người gán nhãn độc lập) | Thu thập dữ liệu ẩn danh qua `AI/*/templates/*_labeling_template.csv` rồi chạy `AI/*/ingest_real_data.py`. |
| **BLK-02** | P2 | 🔒 BLOCKED | Build & chạy `deploy/docker/compose.yaml` thực tế | Cài Docker Engine/Desktop và chạy `docker compose -f deploy/docker/compose.yaml up -d --build`. |
| **BLK-03** | P2 | 🔒 BLOCKED | OCR PDF scan tiếng Việt bằng Tesseract cục bộ | Cài Tesseract (`vie` + `eng`) và đặt `DOCUMENTS_OCR_BINARY` trong `.env`. |
| **BLK-04** | P2 | 🔒 BLOCKED | WebSocket Laravel Reverb live trên 2 phiên | Cài `laravel/reverb` trong ERP.Core theo `reports/final-upgrade/REVERB_INTEGRATION_PROPOSAL.md`. |
| **BLK-05** | P2 | ⚪ UNVERIFIED | Kiểm thử migration & query trên MySQL / PostgreSQL / SQL Server live | Sửa `DocumentsController.php:302` (`CAST(value_json AS TEXT) LIKE ?`) cho PostgreSQL rồi chạy test trên container DBMS tương ứng. |
| **BLK-06** | P2 | ⚪ UNVERIFIED | Nghiệm thu tải `100 CCU < 5s`, error `< 1%` trên production | Chạy lại `k6`/`wrk` trên stack Nginx + PHP-FPM/OPcache + Redis + PostgreSQL (`deploy/docker/`). |
| **BLK-07** | P2 | ⚪ UNVERIFIED | HTTPS/TLS + `SESSION_SECURE_COOKIE=true` live | Gắn chứng chỉ TLS vào `deploy/docker/certs/` và bỏ comment server block 443 trong `nginx/default.conf`. |
| **BLK-08** | P2 | 🔒 BLOCKED | Dọn bản ghi QA khỏi `database.sqlite` live | Chờ xác nhận người dùng; hiện dùng riêng `database.demo.sqlite` sạch để demo. |
| **CODEX-C3** | P3 | 🟡 Đang làm (Codex) | Hoàn tất & commit `tools/load_test_isolated.py`, `tools/check_sql_portability.py` | ChatGPT Codex đang thực hiện trên worktree riêng `C:\workspace\Discuss-Agent02-C3` (`feat/agent02-isolated-checks`). |
