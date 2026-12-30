# DISCUSS_TEST_REPORT — Báo cáo kiểm thử phân hệ Discuss (DSC-MF-01 → DSC-MF-05)

- **Ngày chạy**: 2026-12-30
- **Nhánh**: `feature/discuss-core-completion`
- **Môi trường đã xác minh**: Windows, PHP 8.4.29 (`C:\workspace\ERP-Local\php\php.exe`), Laravel 13 ERP.Core (`C:\workspace\ERP-Local\PrivateCore\Runtime`), SQLite `:memory:` (`foreign_key_constraints=true`), Node.js v26.15.1 (`node --test`).

---

## 1. Kết quả kiểm tra tĩnh & đồng bộ

| Kiểm tra | Lệnh | Kết quả |
|---|---|---|
| Đồng bộ ERP.Core | `php sync-erp.php PrivateCore\Runtime --apply` | PASS (152 tệp nguồn, 0 xung đột) |
| Kiểm tra ranh giới module | Quét `doc_` và `Modules\Documents\Models\` trong `Modules/Discuss/**/*.php` | PASS (`OK boundary clean`) |
| Kiểm tra DOM an toàn | Quét `innerHTML`, `outerHTML`, `insertAdjacentHTML`, `document.write` trong `Modules/Discuss/Resources/**/*.{php,js}` | PASS (`OK zero unsafe DOM sinks`) |
| Kiểm tra cú pháp PHP | `php -l` toàn bộ `Modules`, `tools`, `tests`, `sync-erp.php` | PASS (`157 PHP files`) |

---

## 2. Kết quả chạy bộ kiểm thử tự động thực tế

### PHP Integration / Feature / Security Suites (SQLite `:memory:`)

| Suite | Phân loại | Số assertion PASS | Exit code |
|---|---|---:|---:|
| `tests/sync.php` | Sync / Conflict / Lock | PASS | 0 |
| `tests/check.php` | Hồi quy Discuss + Documents | **66** | 0 |
| `tests/hardening.php` | Schema hardening, Immutability, Mass assignment | **51** | 0 |
| `tests/discuss_core.php` | Hồi quy Discuss S1..S5 | **152** | 0 |
| `tests/discuss_extended.php` | Hồi quy Discuss C1..C5 | **124** | 0 |
| `tests/documents_core.php` | Hồi quy Documents | **138** | 0 |
| `tests/documents_extended.php` | Hồi quy Documents | **155** | 0 |
| `tests/ai_demo.php` | Hồi quy AI demo offline | **102** | 0 |
| `tests/discuss_mf01_channels.php` | TASK 01 & 02: Public/Private/DM, Avatar, Roles, Transfer, Leave | **53** | 0 |
| `tests/discuss_mf02_messaging.php` | TASK 03: Idempotency, Signal Event, Thread, Typing, Unread, Paging, Revoke | **39** | 0 |
| `tests/discuss_mf02_revisions.php` | TASK 04: Edit/Retract, Reason, Edit version conflict, History ACL | **31** | 0 |
| `tests/discuss_mf03_attachments.php` | TASK 06: Multi-upload, MIME check, Inline preview, Revoke/Reinstate, Fail-closed Doc ref | **25** | 0 |
| `tests/discuss_mf04_mentions_notifications.php` | TASK 07 & 08: Multi-mention, Sync on edit, Thread reply, Temp mute, Masking, Gateway | **32** | 0 |
| `tests/discuss_mf05_search.php` | TASK 09: Cross-channel, Highlight segments, Filters, Escaping, Pagination, ACL | **35** | 0 |
| `tests/discuss_security.php` | Unit isolation, XSS, Auth/CSRF middleware, Rate limit 429, Broadcast auth, Migration rollback | **25** | 0 |
| **Tổng cộng (14 suite có đếm)** | | **1.028** | **0** |

### JavaScript Unit Tests (`node --test tests/js/*.test.mjs`)

| File | Số test PASS | Fail | Thời gian |
|---|---:|---:|---:|
| `tests/js/mentions.test.mjs` | 3 | 0 | — |
| `tests/js/outbox.test.mjs` | 3 | 0 | — |
| `tests/js/transport.test.mjs` | 3 | 0 | — |
| **Tổng cộng** | **9** | **0** | ~159 ms |

---

## 3. Đối chiếu 20 kịch bản kiểm thử bắt buộc

| # | Kịch bản bắt buộc | File kiểm thử | Trạng thái |
|---|---|---|---|
| 1 | Tạo và tham gia kênh công khai | `discuss_mf01_channels.php` | PASS |
| 2 | Người ngoài không truy cập được kênh riêng tư | `discuss_mf01_channels.php`, `discuss_security.php` | PASS |
| 3 | Nhắn tin cá nhân (chống trùng cặp) | `discuss_mf01_channels.php` | PASS |
| 4 | Chuyển quyền chủ kênh | `discuss_mf01_channels.php` | PASS |
| 5 | Thành viên không thực hiện được quyền quản trị | `discuss_mf01_channels.php`, `discuss_extended.php` | PASS |
| 6 | Hai tài khoản nhắn tin thời gian thực (sync + signal event) | `discuss_mf02_messaging.php` | PASS *(polling/sync + event dispatch)* |
| 7 | Chỉnh sửa và thu hồi tin nhắn | `discuss_mf02_revisions.php` | PASS |
| 8 | Xem lịch sử chỉnh sửa đúng quyền | `discuss_mf02_revisions.php` | PASS |
| 9 | Hai người cập nhật đồng thời (`row_version` / `edit_version`) | `discuss_mf01_channels.php`, `discuss_mf02_revisions.php` | PASS *(mô phỏng lệch version → 409)* |
| 10 | Mất mạng và gửi lại tin nhắn | `tests/js/outbox.test.mjs` | PASS |
| 11 | Không tạo tin nhắn trùng khi retry | `discuss_mf02_messaging.php`, `tests/js/outbox.test.mjs` | PASS |
| 12 | Upload và tải file (chặn MIME giả, preview inline) | `discuss_mf03_attachments.php` | PASS |
| 13 | Thu hồi và khôi phục quyền tải file | `discuss_mf03_attachments.php`, `discuss_core.php` | PASS |
| 14 | Tag nhiều người & chặn tag người ngoài kênh | `discuss_mf04_mentions_notifications.php`, `mentions.test.mjs` | PASS |
| 15 | Tắt và bật thông báo (kể cả tạm thời) | `discuss_mf04_mentions_notifications.php`, `discuss_core.php` | PASS |
| 16 | Không gửi trùng thông báo | `discuss_mf04_mentions_notifications.php` | PASS |
| 17 | Tìm kiếm trên nhiều kênh + bộ lọc | `discuss_mf05_search.php`, `discuss_core.php` | PASS |
| 18 | Không tìm thấy dữ liệu không có quyền | `discuss_mf05_search.php`, `discuss_core.php` | PASS |
| 19 | Thu hồi quyền khi đang kết nối | `discuss_mf02_messaging.php`, `discuss_security.php`, `transport.test.mjs` | PASS *(sync 404 + client stop + signal-only payload)* |
| 20 | Kiểm tra hồi quy các chức năng cũ | `check.php`, `hardening.php`, `discuss_core.php`, `discuss_extended.php`, `documents_core.php`, `documents_extended.php`, `ai_demo.php` | PASS |

---

## 4. Hạng mục CHƯA xác minh (không báo PASS)

- **WebSocket / Laravel Reverb E2E thực tế**: ERP.Core cục bộ chưa cài `laravel/reverb` và Echo; chưa test kết nối WebSocket sống giữa hai trình duyệt qua Reverb server.
- **MySQL 8, PostgreSQL 15, Microsoft SQL Server 2019**: Chưa có instance thực tế để chạy migration và query; mới xác minh tương thích cú pháp/schema tĩnh và thực chạy trên SQLite `:memory:`.
- **Docker Compose & tải 100 người dùng đồng thời**: Chưa thực hiện.
- **Race condition song song thật (multi-process concurrent writes)**: SQLite `:memory:` chạy tuần tự nên mới kiểm chứng bằng stale `row_version`/`edit_version` và mã kiểm tra unique constraint.
- **Kiểm thử thủ công trên trình duyệt (UI 3 cột / kéo thả / IndexedDB thực / mobile viewport)**: Chưa chạy browser E2E tự động; cần người dùng mở `04-Chay-Discuss-Documents.cmd` (sau khi sao lưu DB và `storage/app/private`) để kiểm tra trực quan.

---

## 5. Lỗi phát hiện & đã xử lý trong quá trình kiểm thử

1. **`Event::fake()` lỗi thiếu `PHPUnit\Framework\Assert`** trong `discuss_mf02_messaging.php` → đổi sang `Event::listen()` để không phụ thuộc PHPUnit.
2. **`BinaryFileResponse::getContent()` rỗng** khi assert preview PNG trong `discuss_fixture.php` → hỗ trợ đọc file/stream từ `BinaryFileResponse`/`StreamedResponse`.
3. **Cache key băm bởi `ThrottleRequests`** làm `RateLimiter::clear()` không xóa được trong `discuss_security.php` → dùng `Cache::flush()` trước test rate limit.
4. **Tìm kiếm `@mention` không dấu nhiều từ** (`nguyen duc` với `Nguyễn Văn Đức`) → nâng cấp `filterMentionCandidates` thành khớp theo từng từ (token).
5. **Liên kết `scope=all` có `&around=` làm fail assertion cũ trong `discuss_core.php`** → khôi phục định dạng `?channel={id}#m{id}` ở `message-list.blade.php` (giữ `around=` cho API search modal).
