# INSTALLATION_GUIDE.md — Hướng dẫn Cài đặt & Khởi chạy Hệ thống

## 1. Yêu cầu môi trường
- **Chạy cục bộ (Windows / Linux / macOS):** PHP `>= 8.2` (đã kiểm chứng trên `8.4.29 NTS`), Composer, Node.js `>= 20` (đã kiểm chứng `v26.15.1`), Python `>= 3.10` (đã kiểm chứng `3.15.2`, chỉ cần stdlib + `python-docx`).
- **Chạy Docker (Production):** Docker Engine + Docker Compose v2 (xem `reports/final-upgrade/DEPLOYMENT_REPORT.md`).

## 2. Khởi chạy cục bộ (Khuyến nghị khi chấm đồ án)
```powershell
# 1. Đồng bộ mã nguồn Discuss & Documents vào Runtime (một chiều, không ghi đè ERP.Core)
C:\workspace\ERP-Local\php\php.exe C:\workspace\ERP-Local\Discuss-Document\sync-erp.php C:\workspace\ERP-Local\PrivateCore\Runtime --apply

# 2. Chạy migration additive (KHÔNG dùng migrate:fresh hoặc db:wipe!)
cd C:\workspace\ERP-Local\PrivateCore\Runtime
C:\workspace\ERP-Local\php\php.exe artisan migrate --no-interaction
C:\workspace\ERP-Local\php\php.exe artisan permission:cache-reset
C:\workspace\ERP-Local\php\php.exe artisan config:clear

# 3. Khởi động server local tại http://127.0.0.1:8080
C:\workspace\ERP-Local\php\php.exe C:\workspace\ERP-Local\Discuss-Document\tools\serve-erp.php

# 4. (Tùy chọn) Mở cửa sổ thứ 2 chạy Queue Worker cho tác vụ AI/RenderText bất đồng bộ
C:\workspace\ERP-Local\php\php.exe artisan queue:work --queue=ai,documents,default --tries=3
```

## 3. Dùng cơ sở dữ liệu Demo sạch (tùy chọn)
Bản sao dữ liệu sạch (đã bỏ 15 kênh QA, 3 tài liệu QA, 2 thư mục QA) nằm tại:
`C:\workspace\ERP-Local\PrivateCore\Runtime\database\database.demo.sqlite`
Khi muốn demo bằng DB sạch, đặt biến môi trường `DB_DATABASE` trỏ tới file trên thay vì xóa bản ghi trong `database.sqlite` live.

## 4. Triển khai Docker Production
```bash
cp deploy/docker/.env.example deploy/docker/.env
# Chỉnh sửa APP_KEY, DB_PASSWORD, REDIS_PASSWORD, APP_URL trong deploy/docker/.env
docker compose -f deploy/docker/compose.yaml up -d --build
docker compose -f deploy/docker/compose.yaml exec app php artisan migrate --force
docker compose -f deploy/docker/compose.yaml exec app php artisan permission:cache-reset
```

## 5. Tài khoản kiểm thử
Danh sách tài khoản sinh viên (4 tài khoản: `sv.discuss.01/02`, `sv.documents.01/02`) lưu kín trong:
`C:\workspace\ERP-Local\PrivateCore\Runtime\storage\app\private\training-students\student_accounts.md`
*(Không commit hoặc chia sẻ công khai mật khẩu.)*
