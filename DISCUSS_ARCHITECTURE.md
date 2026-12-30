# DISCUSS_ARCHITECTURE — Kiến trúc phân hệ Thảo luận nội bộ (`Modules/Discuss`)

- **Phạm vi**: `DSC-MF-01` → `DSC-MF-05` (TASK 01 → TASK 09). Không bao gồm AI (`DSC-MF-06`, `DSC-MF-07`).
- **Nền tảng**: ERP.Core (Laravel 13, PHP 8.4, `nwidart/laravel-modules`, `spatie/laravel-permission`).
- **Nhánh**: `feature/discuss-core-completion`.

---

## 1. Kiến trúc tổng thể

```text
Modules/Discuss/
├── Config/
│   ├── config.php              # Metadata App Launcher ERP.Core
│   └── discuss.php             # Realtime driver, poll, upload, rate limits, edit window
├── Contracts/
│   ├── DiscussUnitResolver.php          # Phân tách đơn vị (mặc định single-unit = null)
│   └── DiscussNotificationGateway.php   # Nhận sự kiện thông báo từ module khác
├── Database/Migrations/
│   ├── 2026_12_27_000001_create_discuss_tables.php
│   ├── 2026_12_29_000001_harden_discuss_schema.php
│   ├── 2026_12_29_100001_add_muted_at_to_dsc_channel_members.php
│   └── 2026_12_31_000001_extend_discuss_core.php   # Migration bổ sung (rollback an toàn)
├── Enums/                      # PHP Backed Enum (không dùng DB ENUM)
├── Events/                     # ShouldBroadcast signal-only (payload không chứa body/file)
├── Http/
│   ├── Controllers/            # Controller gọn nhẹ (DiscussController legacy + API v1 controllers)
│   └── Requests/               # Form Requests kiểm tra dữ liệu đầu vào
├── Jobs/
│   └── FanOutChannelNotification.php
├── Models/                     # Strict $fillable, immutable AuditLog & MessageRevision
├── Policies/                   # ChannelPolicy, MessagePolicy, AttachmentPolicy (Gate::policy)
├── Providers/
│   └── ModuleServiceProvider.php
├── Resources/
│   ├── assets/css/discuss.css
│   ├── assets/js/              # ES Modules thuần (không build step, không innerHTML)
│   └── views/                  # Blade 3 cột + 6 partials + modal/drawer
├── Routes/
│   ├── web.php                 # Legacy routes + /modules/discuss/api/*
│   └── channels.php            # Broadcast auth (discuss.channel.{id}, discuss.user.{id})
└── Services/                   # Nghiệp vụ tập trung, Transaction, AuditLogger
```

### Nguyên tắc ranh giới phân hệ
- `Modules/Discuss` **không** truy vấn trực tiếp bảng của `Modules/Documents` và **không** import model nội bộ của Documents.
- Mọi kiểm tra/đọc tài liệu liên kết đều đi qua `Modules\Documents\Contracts\DocumentAccessContract` (fail-closed nếu contract chưa được bind hoặc thiếu quyền).
- Kiểm tra tự động trong CI (`.github/workflows/ci.yml`) đảm bảo không có chuỗi bị cấm trong `Modules/Discuss/**/*.php`.

---

## 2. Lược đồ cơ sở dữ liệu bổ sung (`2026_12_31_000001_extend_discuss_core.php`)

- **Không dùng DB-level `ENUM`**: tất cả cột trạng thái/loại/vai trò đều dùng `string` + PHP Backed Enum.
- **Tên index và khóa ngoại < 64 ký tự**: tương thích MySQL, PostgreSQL, SQL Server, SQLite.
- **Rollback an toàn**: `down()` xóa index trước rồi mới xóa cột/bảng.

| Bảng | Thay đổi | Mục đích |
|---|---|---|
| `dsc_channels` | + `kind`, `avatar_path`, `unit_key`, index `idx_dsc_ch_kind_vis_st`, `idx_dsc_ch_unit` | Hỗ trợ Public/Private/DM, ảnh đại diện, phân tách đơn vị |
| `dsc_direct_pairs` (mới) | `user_low_id`, `user_high_id`, `channel_id`, unique `uq_dsc_dm_pair` | Chống tạo trùng DM giữa hai người (portable, không phụ thuộc NULL unique) |
| `dsc_channel_members` | + `last_read_message_id`, `muted_until` | Đếm tin chưa đọc chính xác & tắt thông báo tạm thời |
| `dsc_messages` | + `has_attachments`, `reply_count`, `last_reply_at`, `edited_at`, `retracted_by`, index `idx_dsc_msg_ch_att`, `idx_dsc_msg_ch_upd` | Lọc có tệp, đếm trả lời Thread, sync sửa/thu hồi |
| `dsc_message_mentions` (mới) | `message_id`, `user_id`, unique `uq_dsc_mnt_msg_user`, index `idx_dsc_mnt_user` | Lưu và đồng bộ @mention nhiều người theo user ID |
| `dsc_notifications` | + `actor_id`, `title`, `source_module`, `external_link` | Hỗ trợ Notification Center & tiếp nhận sự kiện liên phân hệ |

---

## 3. Bảng ma trận quyền (thực thi qua `ChannelAccessService` + Policies)

| Thao tác | Owner | Moderator | Member | Người ngoài (cùng đơn vị) |
|---|:-:|:-:|:-:|:-:|
| Xem / Tham gia kênh **Public** | ✓ | ✓ | ✓ | Xem danh sách + Tham gia |
| Xem kênh **Private** / DM | ✓ | ✓ | ✓ | ✗ (404) |
| Gửi tin, trả lời Thread, đính kèm | ✓ | ✓ | ✓ | ✗ (404) |
| Sửa tin của chính mình | ✓ | ✓ | ✓ | ✗ |
| Thu hồi tin của chính mình (có lý do) | ✓ | ✓ | ✓ | ✗ |
| Thu hồi tin của người khác (bắt buộc lý do) | ✓ | ✓ (trừ tin của Owner) | ✗ | ✗ |
| Xem nội dung trước/sau khi tin **đã sửa** | ✓ | ✓ | Chỉ tin của mình | ✗ |
| Xem nội dung gốc khi tin **đã thu hồi** | ✓ | ✓ | ✗ | ✗ |
| Đổi tên / mô tả / ảnh đại diện kênh | ✓ | ✗ | ✗ | ✗ |
| Mời thành viên | ✓ | ✓ | ✗ | ✗ |
| Gỡ thành viên | ✓ (trừ mình) | Chỉ Member | ✗ | ✗ |
| Cấp / thu hồi vai trò Moderator | ✓ | ✗ | ✗ | ✗ |
| Chuyển quyền sở hữu | ✓ | ✗ | ✗ | ✗ |
| Đổi Public ↔ Private (xác nhận + lý do) | ✓ | ✗ | ✗ | ✗ |
| Lưu trữ / mở lại kênh | ✓ | ✗ | ✗ | ✗ |
| Thu hồi / khôi phục quyền tải tệp | ✓ | ✓ | Chỉ tệp mình tải lên | ✗ |
| Xem nhật ký kênh (`dsc_audit_logs`) | ✓ | ✗ | ✗ | ✗ |
| Tự rời kênh | Phải chuyển quyền trước (409) | ✓ | ✓ | – |
| Tắt / bật thông báo cá nhân | ✓ | ✓ | ✓ | – |

*Ghi chú về kênh DM*: mọi thao tác quản trị (đổi tên, mời, gỡ, đổi vai trò, chuyển quyền, đổi quyền riêng tư, lưu trữ, rời kênh) đều bị chặn `403`.

---

## 4. Kiến trúc Real-time & Bảo mật ("Signal-then-Fetch")

- **Mặc định (`polling`)**: `discuss-transport.js` chạy adaptive polling (`DISCUSS_POLL_MIN_MS` → `DISCUSS_POLL_MAX_MS`), tạm dừng khi tab ẩn, backoff mũ (tối đa 30s) khi mất kết nối, tự đồng bộ bù tin khi `online`.
- **Sẵn sàng Laravel Reverb & Echo (`reverb`)**:
  - 5 Event (`MessageCreated`, `MessageUpdated`, `ChannelUpdated`, `MembershipChanged`, `NotificationCreated`) implement `ShouldBroadcast` với `broadcastWhen(fn () => config('discuss.realtime.driver') === 'reverb')`.
  - **Payload chỉ chứa ID và version** (`channel_id`, `message_id`, `row_version`/`edit_version`), **tuyệt đối không chứa nội dung tin nhắn hay tên tệp**.
  - Client nhận signal sẽ gọi `GET /modules/discuss/api/channels/{id}/sync` có kiểm tra quyền server-side. Nếu thành viên đã bị gỡ khỏi kênh, server trả `404`, transport ngừng hẳn và xóa nội dung đang hiển thị.
  - Callback xác thực kênh tại `Modules/Discuss/Routes/channels.php` (`discuss.channel.{channelId}`, `discuss.user.{userId}`).

---

## 5. Offline Message Queue (`discuss-outbox.js`)

- Lưu tin nhắn **văn bản** trong IndexedDB (`erp-discuss-outbox`) phân tách theo `ownerKey = "{userId}:{unitKey}"`.
- Máy trạng thái: `pending` → `sending` → `sent` | `failed`.
- Giữ nguyên `client_req_id` (UUID) qua mọi lần retry → server chống trùng bằng unique `(channel_id, author_id, client_req_id)`.
- Tự gửi lại khi `online`, có nút **Gửi lại** thủ công và **Hủy**.
- Lỗi vĩnh viễn (`403/404/409/422`) dừng retry và chuyển trạng thái `failed`.
- Xóa dữ liệu của user khác khi mở trang (`purgeForeignUsers`) và cảnh báo/dọn sạch khi đăng xuất (`clearForLogout`).

---

## 6. Biến môi trường bổ sung vào `.env.example` (của ERP.Core)

```dotenv
# Discuss Real-time & Transport
DISCUSS_REALTIME_DRIVER=polling      # polling | reverb
DISCUSS_POLL_MIN_MS=2000
DISCUSS_POLL_MAX_MS=15000

# Discuss Upload Limits
DISCUSS_UPLOAD_MAX_KB=10240          # 10 MB / file
DISCUSS_UPLOAD_MAX_FILES=5           # Tối đa 5 file / tin

# Discuss Rate Limits (per minute, per user)
DISCUSS_RATE_SEND_PER_MINUTE=60
DISCUSS_RATE_UPLOAD_PER_MINUTE=20
DISCUSS_RATE_SEARCH_PER_MINUTE=60

# Discuss Message Edit Policy
DISCUSS_EDIT_WINDOW_MINUTES=         # Để trống = không giới hạn thời gian sửa
```

---

## 7. Hướng dẫn cài đặt, chạy Local, WebSocket và Queue

### Chạy Local (Windows PowerShell)
```powershell
Set-Location C:\workspace\ERP-Local
# 1. Kiểm tra đồng bộ không ghi file
.\php\php.exe .\Discuss-Document\sync-erp.php .\PrivateCore\Runtime --check
# 2. Đồng bộ mã sang ERP.Core Runtime
.\php\php.exe .\Discuss-Document\sync-erp.php .\PrivateCore\Runtime --apply
# 3. Sao lưu DB & storage/app/private trước khi migrate trên môi trường có dữ liệu thật!
# 4. Chạy migration & reset cache quyền trong ERP.Core
Set-Location .\PrivateCore\Runtime
..\php\php.exe artisan migrate
..\php\php.exe artisan permission:cache-reset
# 5. Chạy Queue Worker (cho FanOutChannelNotification & tác vụ nền)
..\php\php.exe artisan queue:work --queue=documents,examples,default
```
Hoặc dùng trực tiếp `C:\workspace\ERP-Local\04-Chay-Discuss-Documents.cmd` theo hướng dẫn `BAT-DAU.md`.

### Kích hoạt Laravel Reverb (khi Leader cài đặt vào ERP.Core)
1. Trong ERP.Core: `composer require laravel/reverb` và `php artisan reverb:install`.
2. Đặt `DISCUSS_REALTIME_DRIVER=reverb` và `BROADCAST_CONNECTION=reverb` trong `.env`.
3. Chạy `php artisan reverb:start` song song với `queue:work`.
4. Khởi tạo `window.Echo` trên layout lõi (hoặc nạp Echo qua Vite của lõi); `discuss-transport.js` sẽ tự đăng ký `discuss.channel.{id}`.

---

## 8. Bảng đối chiếu yêu cầu (TASK 01 → TASK 09)

| TASK | Mã | Thành phần Backend chính | Thành phần Frontend / Test |
|---|---|---|---|
| TASK 01 | DSC-MF-01 | `ChannelService`, `DirectMessageService`, `ChannelController`, `DirectMessageController`, `dsc_direct_pairs` | `sidebar.blade.php`, `modals.blade.php`, `discuss_mf01_channels.php` |
| TASK 02 | DSC-MF-01 | `MembershipService`, `ChannelAccessService`, `ChannelPolicy`, `AuditLogger`, `MemberController` | `right-panel.blade.php`, `discuss_mf01_channels.php`, `discuss_security.php` |
| TASK 03 | DSC-MF-02 | `MessageService`, `SyncService`, `MessageController`, `SyncController`, `Events/*`, `Routes/channels.php` | `discuss-transport.js`, `discuss-app.js`, `discuss_mf02_messaging.php`, `transport.test.mjs` |
| TASK 04 | DSC-MF-02 | `MessageRevisionService`, `MessagePolicy`, `dsc_message_revisions` | `modals.blade.php` (Drawer/Modal), `discuss_mf02_revisions.php` |
| TASK 05 | DSC-MF-02 | Idempotent `(channel_id, author_id, client_req_id)` trong `MessageService` | `discuss-outbox.js`, `discuss-app.js`, `outbox.test.mjs` |
| TASK 06 | DSC-MF-03 | `AttachmentService`, `AttachmentPolicy`, `AttachmentController`, `DocumentAccessContract` | `composer.blade.php` (drag/drop + XHR progress), `right-panel.blade.php` (Files), `discuss_mf03_attachments.php` |
| TASK 07 | DSC-MF-04 | `MentionService`, `dsc_message_mentions` | `discuss-mentions.js`, `discuss-app.js`, `discuss_mf04_mentions_notifications.php`, `mentions.test.mjs` |
| TASK 08 | DSC-MF-04 | `NotificationService`, `DiscussNotificationGateway`, `FanOutChannelNotification`, `NotificationController` | `workspace.blade.php` (Notification Center), `right-panel.blade.php` (Temp mute), `discuss_mf04_mentions_notifications.php` |
| TASK 09 | DSC-MF-05 | `SearchService`, `SearchRequest`, `SearchController` | `channel-header.blade.php`, `modals.blade.php` (API Search + `<mark>`), `discuss_mf05_search.php` |

---

## 9. Giới hạn kỹ thuật & hạng mục chưa xác minh

- **WebSocket / Reverb E2E**: Chưa cài `laravel/reverb` trong ERP.Core cục bộ nên chỉ mới xác minh sự kiện `ShouldBroadcast` (signal-only payload) và `Routes/channels.php` logic; chưa kiểm thử kết nối WebSocket thực tế qua Reverb server.
- **Đa hệ quản trị CSDL thực tế**: Chưa có MySQL, PostgreSQL, SQL Server thực tế trên máy. Migration và truy vấn (`LOWER(body) LIKE ? ESCAPE '!'`, không DB ENUM, index < 64 ký tự) đã thiết kế khả chuyển nhưng mới thực chạy trên SQLite `:memory:`.
- **Docker & Load test 100 người dùng đồng thời**: Chưa thực hiện.
- **Đính kèm file khi Offline**: Outbox IndexedDB chỉ lưu tin nhắn văn bản để tránh rò rỉ dữ liệu nhị phân trên máy dùng chung.
- **Full-text search**: Không dùng engine FTS riêng của từng DBMS (Elasticsearch/MySQL FULLTEXT/pg_trgm) để giữ tương thích đa DB.
- **Phân tách đơn vị liên module**: Đã thiết kế `DiscussUnitResolver` và cột `unit_key` (đã test bằng fake resolver trong `discuss_security.php`), mặc định ERP.Core chưa có cột đơn vị trên `users` nên hoạt động ở chế độ một đơn vị.
