# DEPLOYMENT_REPORT.md — Báo cáo Gói Triển khai Docker Production (Giai đoạn 7)

- **Ngày thực hiện:** 2026-12-31
- **Thư mục gói triển khai:** `deploy/docker/` (tách biệt hoàn toàn, **không** ghi đè `PrivateCore/Runtime/Dockerfile` hoặc `PrivateCore/Runtime/docker-compose.yml` dùng chung).
- **Trạng thái kiểm chứng tĩnh:** ✅ PASS
- **Trạng thái chạy container thực tế (`docker compose up`):** 🔒 BLOCKED (`docker` chưa được cài đặt trên máy Windows hiện tại; theo quy tắc không tự cài phần mềm cấp hệ điều hành).

---

## 1. Kiến trúc Docker Compose (`deploy/docker/compose.yaml`)

| Service | Image / Build | Profile | Mạng | Vai trò |
| --- | --- | :---: | --- | --- |
| `nginx` | `nginx:1.27-alpine` | mặc định | `erp_frontend` | Reverse proxy HTTP/HTTPS, header bảo mật, giới hạn upload `12 MB`, `/healthz` |
| `app` | `deploy/docker/Dockerfile` (`php:8.4-fpm-alpine`) | mặc định | `erp_frontend`, `erp_backend`, `erp_ai_internal` | Laravel + Discuss + Documents + Python 3 AI offline (chạy non-root `erp`) |
| `queue-worker` | `erp-discuss-documents-app:latest` | mặc định | `erp_backend`, `erp_ai_internal` | `queue:work --queue=ai,documents,default --tries=3 --timeout=120 --max-jobs=500` |
| `reverb` | `erp-discuss-documents-app:latest` | `realtime` | `erp_frontend`, `erp_backend` | WebSocket server Laravel Reverb (tùy chọn, sau khi cài `laravel/reverb`) |
| `postgres` | `postgres:16-alpine` | mặc định | `erp_backend` | CSDL chính production, persistent volume `pg_data` |
| `mysql` | `mysql:8.4` | `mysql` | `erp_backend` | Lựa chọn thay thế MySQL, persistent volume `mysql_data` |
| `redis` | `redis:7.4-alpine` | mặc định | `erp_backend` | Cache, Session, Queue (`--appendonly yes`, yêu cầu mật khẩu) |

### Cách ly mạng & Bảo mật
- `erp_backend`: `internal: true` (DB và Redis không lộ cổng ra host).
- `erp_ai_internal`: `internal: true` (**chặn toàn bộ egress Internet** cho suy luận Python AI offline).
- Log rotation: `json-file` (`max-size: 10m`, `max-file: 5`) cho mọi service.
- `deploy/docker/.env.example`: **0 secret thật**; mặc định `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, `SESSION_HTTP_ONLY=true`, `SESSION_SAME_SITE=lax`.
- `deploy/docker/nginx/default.conf`: chặn dotfile & file `.env/.sqlite/.bak/.log/.sql`, kèm block HTTPS TLSv1.2/1.3 HSTS mẫu.
- `deploy/docker/php/opcache.ini`: bật OPcache (`memory_consumption=192`, `validate_timestamps=0`) cho production.

---

## 2. Danh sách file đã tạo

1. `deploy/docker/Dockerfile`
2. `deploy/docker/compose.yaml`
3. `deploy/docker/.dockerignore`
4. `deploy/docker/.env.example`
5. `deploy/docker/nginx/default.conf`
6. `deploy/docker/php/php.ini`
7. `deploy/docker/php/opcache.ini`
8. `deploy/docker/scripts/backup.sh`
9. `deploy/docker/scripts/restore.sh`

---

## 3. Kết quả kiểm tra tĩnh

| Kiểm tra | Kết quả |
| --- | :---: |
| Danh sách đủ 9 file | ✅ PASS (`FILES=9`) |
| `compose.yaml` (không tab, đủ service/network/internal/healthcheck) | ✅ PASS (`YAML_STATIC=OK`) |
| `nginx/default.conf` (ngoặc cân bằng, `client_max_body_size 12m`) | ✅ PASS (`NGINX_STATIC=OK`) |
| `php/php.ini` & `php/opcache.ini` | ✅ PASS (`INI_STATIC=OK`) |
| `.env.example` (`SESSION_SECURE_COOKIE=true`, `APP_DEBUG=false`, 0 secret) | ✅ PASS (`ENV_EXAMPLE_STATIC=OK`) |
| `backup.sh` & `restore.sh` (`set -euo pipefail`, checksum SHA-256) | ✅ PASS (`SCRIPTS_STATIC=OK`) |
| `docker compose config / build / up` | 🔒 BLOCKED (`DOCKER_CMD=NOT_INSTALLED`) |

---

## 4. Hướng dẫn khởi động, dừng & backup/restore (khi máy có Docker)

```bash
# 1. Chuẩn bị file môi trường (điền mật khẩu mạnh & APP_KEY)
cp deploy/docker/.env.example deploy/docker/.env

# 2. Kiểm tra cấu hình và khởi động
docker compose -f deploy/docker/compose.yaml config
docker compose -f deploy/docker/compose.yaml up -d --build

# (Tùy chọn) Bật profile realtime (cần cài laravel/reverb trước) hoặc mysql
docker compose -f deploy/docker/compose.yaml --profile realtime up -d

# 3. Chạy migration & reset cache phân quyền
docker compose -f deploy/docker/compose.yaml exec app php artisan migrate --force
docker compose -f deploy/docker/compose.yaml exec app php artisan permission:cache-reset

# 4. Backup & Restore có kiểm tra SHA-256
bash deploy/docker/scripts/backup.sh
bash deploy/docker/scripts/restore.sh <TIMESTAMP>

# 5. Dừng hệ thống (giữ nguyên dữ liệu volume)
docker compose -f deploy/docker/compose.yaml down
```

---

## 5. Lưu ý chuyển đổi sang PostgreSQL / HTTPS
1. Cài đặt chứng chỉ TLS vào `deploy/docker/certs/{fullchain.pem,privkey.pem}`, bỏ comment block HTTPS trong `deploy/docker/nginx/default.conf`, giữ `SESSION_SECURE_COOKIE=true`.
2. Trước khi dùng PostgreSQL làm CSDL chính, cần cập nhật `DocumentsController.php:302` từ `value_json LIKE ?` sang `CAST(value_json AS TEXT) LIKE ?` và kiểm thử lại (xem `SECURITY_REPORT.md` Mục 4).
