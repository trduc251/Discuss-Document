# SECURITY_REPORT.md — Báo cáo Rà soát Bảo mật & Database (Giai đoạn 5)

- **Ngày thực hiện:** 2026-12-31
- **Nhánh Git:** `upgrade/final-completion` (sau commit `71cdf79`)
- **Phạm vi:** `Modules/Discuss/**`, `Modules/Documents/**`, `PrivateCore/Runtime/database/database.sqlite` (chỉ kiểm tra phòng thủ, không chỉnh sửa ERP.Core dùng chung).

---

## 1. Tóm tắt kết quả tổng quan

| Hạng mục | Trạng thái | Bằng chứng thực tế |
| --- | :---: | --- |
| Migration live (2 bản additive mới) | ✅ PASS | `php artisan migrate --no-interaction`: `2026_12_31_000003_documents_tags_quota_and_share_password` (`30.59ms`), `2026_12_31_000004_discuss_forward_and_soft_delete` (`29.86ms`). |
| Toàn vẹn SQLite live | ✅ PASS | `PRAGMA integrity_check = ok`, `PRAGMA foreign_key_check = 0` lỗi. |
| Rollback `up → down → up` (cô lập) | ✅ PASS | SQLite `:memory:` với `foreign_key_constraints=true`: `PASS ROLLBACK UP->DOWN->UP (2 migrations, FK=0)`. |
| Ranh giới liên module | ✅ PASS | `BOUNDARY_DSC = 0` (`doc_*`, `Modules\Documents\Models\*` trong Discuss); `BOUNDARY_DOC = 0` (`dsc_*`, `Modules\Discuss\*` trong Documents). |
| CSRF trên form POST | ✅ PASS | `59/59` thẻ `<form method="post">` trong `Modules/**/*.blade.php` đều có `@csrf` (`MISSING_CSRF = 0`). |
| XSS / DOM Sinks | ✅ PASS | `0` match `innerHTML|outerHTML|insertAdjacentHTML|document.write|eval(` trong `Modules/Discuss/Resources/assets/js/*`; `workspace.blade.php` Documents giữ **`0 <script>`**, **`0 <svg>`**, `{!! !!}` chỉ `["$renderedCompare", "$renderedPreview"]`. |
| SQL Injection (tham số hóa) | ✅ PASS | Mọi `whereRaw`/`selectRaw` đều dùng `?` binding hoặc hằng số literal (`1 = 0`). Mọi `LIKE` đều đi qua `escapeLike()` với `ESCAPE '!'`. |
| Rate Limiting | ✅ PASS | Discuss: `3` named limiters (`discuss-send`, `discuss-upload`, `discuss-search`) trên `5` route nhạy cảm. Documents: `5` named limiters (`documents-upload`, `documents-download`, `documents-ai`, `documents-share`, `documents-mutate`) trên **`20` route** (tăng từ `16` sau Giai đoạn 4). |
| Bảo vệ tệp tải lên & Parser | ✅ PASS | DOCX: `ZipArchive` stream cap (`MAX_DOCUMENT_XML_BYTES = 5 MB`, `MAX_CONTENT_TYPES_BYTES = 1 MB`), chặn `<!DOCTYPE`/`<!ENTITY` XXE, `LIBXML_NONET`. PDF: `hash_file('sha256')` streaming + `/FlateDecode` cap `256 KB`/stream & `2 MB` tổng chống zlib bomb. |
| Vệ sinh mã & Bí mật | ✅ PASS | `0` match `dd()/dump()/var_dump()/print_r()/console.log()/TODO:/FIXME:` trong `Modules/`; `0` secret/API key/private key/APP_KEY; `Runtime/.env` đã gỡ UTF-8 BOM (`661 → 658` byte). |
| Phân quyền chia sẻ & AI | ✅ PASS | Forward kiểm tra quyền thành viên nguồn/đích + `DocumentAccessContract::canDownloadVersion` + `dsc_attachment_revocations`. Share link có mật khẩu dùng `Hash::make`/`Hash::check` + session unlock + `access_count` + `throttle:documents-share`. |
| HTTPS / `SESSION_SECURE_COOKIE` | ⚪ UNVERIFIED | Máy dev chạy HTTP `127.0.0.1:8080`; template production đã chuẩn bị trong Giai đoạn 7 (`SESSION_SECURE_COOKIE=true`). |
| Tương thích MySQL / PostgreSQL / SQL Server | ⚪ UNVERIFIED | Chưa có engine live trên máy Windows; đã quét tĩnh (xem Mục 4 bên dưới). |

---

## 2. Chi tiết kiểm tra Migration & Database

### 2.1. Migration đã áp dụng lên `PrivateCore/Runtime/database/database.sqlite`
1. `2026_12_31_000003_documents_tags_quota_and_share_password` (`30.59ms`):
   - Tạo bảng mới: `doc_user_quotas`, `doc_tags`, `doc_document_tag`.
   - Thêm cột nullable vào `doc_share_links`: `password_hash`, `access_count`, `last_accessed_at`.
2. `2026_12_31_000004_discuss_forward_and_soft_delete` (`29.86ms`):
   - Thêm cột nullable vào `dsc_channels`: `deleted_at`, `deleted_by`, `delete_reason`.
   - Thêm cột nullable vào `dsc_messages`: `forwarded_from_message_id`, `forwarded_from_channel_id`.
- Đã chạy `php artisan permission:cache-reset` sau migration.
- Kiểm chứng lại trên file live: `integrity=[('ok',)]`, `fk_errors=0`.

### 2.2. Kiểm tra Rollback (`up → down → up`)
- Thực thi trên SQLite `:memory:` bật `foreign_key_constraints=true` bằng script tạm ngoài repository (đã xóa sau khi chạy).
- Kết quả: `PASS ROLLBACK UP->DOWN->UP (2 migrations, FK=0)`.

---

## 3. Kiểm soát truy cập, CSRF, XSS & Parser

- **Authentication & Authorization:** Toàn bộ route thuộc nhóm middleware `['auth', 'can:access Discuss', 'cache.headers:no_store;private']` hoặc `['auth', 'can:access Documents', 'cache.headers:no_store;private']`.
- **Raw Blade `{!! !!}` Allowlist:**
  - `Modules/Documents/Resources/views/workspace.blade.php`: chỉ `$renderedPreview` & `$renderedCompare` (qua `SafeMarkdownRenderer` lọc XSS, chặn `<img>`/`<iframe>`/`script`/`svg`/`on*`).
  - `Modules/Documents/Resources/views/share_link.blade.php`: chỉ `$renderedPreview`.
  - `Modules/Discuss/Resources/views/workspace.blade.php`: chỉ `json_encode(...)` trong thẻ dữ liệu `<script type="application/json" id="dsc-config">`.
- **Discuss JS DOM Sinks:** `0` lần gọi `innerHTML`, `outerHTML`, `insertAdjacentHTML`, `document.write`, `eval(`.
- **CSRF:** `59/59` biểu mẫu POST trong cả hai module đều có `@csrf` (`MISSING_CSRF=0`).
- **Rate Limiting:**
  - Discuss (`Modules/Discuss/Providers/ModuleServiceProvider.php`): `discuss-send`, `discuss-upload`, `discuss-search` gắn trên 5 route.
  - Documents (`Modules/Documents/Providers/ModuleServiceProvider.php`): `documents-upload`, `documents-download`, `documents-ai`, `documents-share`, `documents-mutate` gắn trên **20 route** (bao gồm `/bulk`, `/tags`, `/tags/detach`, `/s/{token}/unlock`).
- **Upload & Parser Hardening:**
  - DOCX (`Modules/Documents/Services/DocxTextExtractor.php`): giới hạn stream `5 MB` (`word/document.xml`) & `1 MB` (`[Content_Types].xml`), regex chặn `<!DOCTYPE`/`<!ENTITY`, `LIBXML_NONET`.
  - PDF (`Modules/Documents/Jobs/RenderText.php`): xác thực `hash_file('sha256')` streaming; `/FlateDecode` giới hạn **`262,144` byte (`256 KB`) mỗi stream** và **`2,097,152` byte (`2 MB`) tổng** (lưu ý nhỏ: comment dòng 201 ghi "2 MB cap per stream" nhưng mã thực tế chặt hơn — `256 KB` mỗi stream).

---

## 4. Quét tĩnh tương thích đa hệ quản trị CSDL (SQL Portability)

- Đã quét `Modules/**/*.php` cho các mẫu đặc thù DBMS (`PRAGMA`, `AUTOINCREMENT`, `strftime(`, `json_extract(`, `ILIKE`, `value_json LIKE`, `ESCAPE '!'`).
- Kết quả: `0` match `PRAGMA`, `AUTOINCREMENT`, `strftime(`, `json_extract(`, `ILIKE`.
- **Phát hiện thực tế cần lưu ý khi triển khai PostgreSQL:**
  1. `Modules/Documents/Http/Controllers/DocumentsController.php:302` dùng `whereRaw("value_json LIKE ? ESCAPE '!'", [$like])`. Hoạt động tốt trên SQLite/MySQL nhưng trên **PostgreSQL** (`json`/`jsonb`), cần `CAST(value_json AS TEXT) LIKE ? ESCAPE '!'`.
  2. `DocumentsController.php:297-300` dùng `title LIKE ?`, `original_filename LIKE ?` — không phân biệt hoa/thường trên SQLite/MySQL default collation nhưng phân biệt hoa/thường trên PostgreSQL (nên bọc `LOWER(...)`).
  3. `Modules/Discuss/Services/SearchService.php:26` và `ChannelController.php:214` đã dùng chuẩn `LOWER(...) LIKE ? ESCAPE '!'`.
- *(Ghi chú: ChatGPT Codex đang triển khai công cụ kiểm tra tự động `tools/check_sql_portability.py` tại Track C3; báo cáo sẽ được đối chiếu bổ sung nếu Track C3 hoàn tất.)*

---

## 5. Khuyến nghị bảo mật & triển khai tiếp theo

1. Đưa hệ thống sau Nginx TLS với `SESSION_SECURE_COOKIE=true`, `APP_ENV=production`, `APP_DEBUG=false` (xem `deploy/docker/`).
2. Sửa nhẹ `DocumentsController.php:302` (`CAST(value_json AS TEXT)`) nếu chuyển CSDL chính sang PostgreSQL và kiểm thử trực tiếp trên container Postgres/MySQL.
3. Chạy kiểm thử hồi quy toàn diện (Giai đoạn 8) và quét lại log Laravel sau E2E 5 viewport.
