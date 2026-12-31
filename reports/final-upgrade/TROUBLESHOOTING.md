# TROUBLESHOOTING.md — Hướng dẫn Xử lý Lỗi Thường gặp

| Hiện tượng | Nguyên nhân phổ biến | Cách khắc phục |
| --- | --- | --- |
| **HTTP 429 · Quá nhiều yêu cầu** | Vượt ngưỡng `RateLimiter` (Documents: upload 30/p, download 60/p, AI 15/p, share 30/p, mutate 60/p). | Đợi theo header `Retry-After` (thường 1–60 giây) hoặc điều chỉnh trong `Modules/Documents/Config/config.php`. |
| **HTTP 404 khi mở kênh/tài liệu** | Tài khoản chưa là thành viên kênh hoặc không có quyền đọc tài liệu (chống dò ID). | Đăng nhập đúng chủ sở hữu hoặc mời thành viên / cấp quyền chia sẻ. |
| **Tác vụ AI kẹt ở trạng thái `queued`** | Chưa khởi chạy Queue Worker hoặc `QUEUE_CONNECTION=database` chưa có tiến trình xử lý. | Mở terminal chạy `php artisan queue:work --queue=ai,documents,default --tries=3` tại `PrivateCore/Runtime`. |
| **AI báo `failed` hoặc thiếu checkpoint** | Sai đường dẫn `DISCUSS_AI_PYTHON` / `DOCUMENTS_AI_PYTHON` hoặc checksum SHA-256 lệch. | Kiểm tra `.env` trỏ đúng Python `3.15` và chạy lại `AI/*/tests/test_ai_integration.py`. |
| **PDF chỉ hiện "Cần OCR / đối chiếu file gốc"** | PDF dạng ảnh scan không có text stream `/FlateDecode` và chưa cài Tesseract. | Tải bản gốc hoặc cài Tesseract OCR (`vie+eng`) và đặt `DOCUMENTS_OCR_BINARY` trong `.env`. |
| **Lỗi `syntax error` trong Blade sau khi sửa** | Viết `@endif` / `@if` dính liền ký tự chữ (`\w@endif`) khiến regex Blade không nhận diện. | Thêm khoảng trắng trước `@if`/`@endif` rồi chạy `php artisan view:clear` và `sync-erp.php --apply`. |
| **Lỗi `config:cache` hoặc UTF-8 BOM ở `.env`** | File `.env` lưu có BOM `EF BB BF` gây lỗi đọc biến môi trường. | Gỡ 3 byte BOM đầu file (đã sao lưu tại `backup-final-upgrade-20261231/env.bak`), chạy `php artisan config:clear`. |
| **Cổng `8080` đã được sử dụng** | Đã có tiến trình `php.exe` chạy `serve-erp.php` trước đó. | Kiểm tra `Get-CimInstance Win32_Process -Filter "Name='php.exe'"` để tránh chạy trùng. |
| **Lỗi PostgreSQL `value_json LIKE ?`** | Khi chuyển từ SQLite/MySQL sang PostgreSQL (`json`/`jsonb`). | Sửa `DocumentsController.php:302` sang `CAST(value_json AS TEXT) LIKE ? ESCAPE '!'`. |
| **Rollback về mốc trước nâng cấp** | Cần khôi phục mã nguồn hoặc DB gốc. | Git: `git checkout integration/fullstack-upgrade` (`795b5a9`); DB/AI v1/`.env`: khôi phục từ `C:\workspace\ERP-Local\backup-final-upgrade-20261231\`. |
