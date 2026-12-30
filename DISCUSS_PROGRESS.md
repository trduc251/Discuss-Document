# DISCUSS_PROGRESS — Tiến độ hoàn thiện phân hệ Discuss (DSC-MF-01 → DSC-MF-05)

- **Repository**: `C:\workspace\ERP-Local\Discuss-Document` (`https://github.com/trduc251/Discuss-Document.git`)
- **Nhánh làm việc**: `feature/discuss-core-completion` (tách từ `feat/ai-demo` @ `fd76e65`)
- **ERP.Core Runtime**: `C:\workspace\ERP-Local\PrivateCore\Runtime` (Laravel 13, PHP 8.4.29)
- **Phạm vi**: Hoàn thiện DSC-MF-01 → DSC-MF-05 (TASK 01 → TASK 09). **Không** triển khai AI DSC-MF-06 / DSC-MF-07.

---

## Tổng quan kiểm tra tiếp quản & đối chiếu 9 TASK (Phase 0)

- Không có file nào bị gián đoạn giữa chừng (working tree sạch tại `feat/ai-demo @ fd76e65`, `sync-erp.php --check` báo `0 xung đột`).
- Baseline trước khi sửa: `sync.php`, `check.php`, `hardening.php`, `discuss_core.php`, `discuss_extended.php` đều PASS.
- **Lưu ý môi trường**:
  - Core chưa cài `laravel/reverb`, `pusher-php-server` hay PHPUnit/Pest → dùng **Adaptive Polling** làm mặc định (kèm Event `ShouldBroadcast` & `Routes/channels.php` sẵn sàng cho Reverb), test PHP viết dạng script độc lập chạy SQLite `:memory:`, test JS viết bằng `node --test`.
  - Core chưa có cột đơn vị trên `User` → thêm `dsc_channels.unit_key` + `DiscussUnitResolver` (mặc định trả `null` = một đơn vị).
  - Không sửa `Modules/Documents` và ERP.Core.

| TASK | Mô tả | Trạng thái tiếp quản | Còn thiếu cần triển khai |
|---|---|---|---|
| TASK 01 | Quản lý kênh (DSC-MF-01) | Đang làm dở | Public channel + tham gia, DM + chống trùng, ảnh đại diện, rời kênh, đổi public↔private có xác nhận/lý do |
| TASK 02 | Phân quyền thành viên | Đang làm dở | Chuyển quyền sở hữu, chặn owner rời kênh, Policies/Gates, ma trận quyền |
| TASK 03 | Real-time & Thread (DSC-MF-02) | Đang làm dở | Adaptive polling, gửi AJAX, Thread panel, sửa/thu hồi live, typing, unread theo tin nhắn, auto-scroll, tải lịch sử, reconnect sync, broadcast events & auth |
| TASK 04 | Lịch sử chỉnh sửa | Đang làm dở | Lý do sửa/thu hồi, moderator thu hồi, nhãn "Đã chỉnh sửa", Drawer trước/sau, kiểm soát quyền xem nội dung đã thu hồi |
| TASK 05 | Offline Message Queue | Chưa thực hiện | IndexedDB outbox, state machine Pending/Sending/Sent/Failed, retry/cancel, partition user+unit, dọn khi logout |
| TASK 06 | Quản lý file đính kèm (DSC-MF-03) | Đang làm dở | Kéo thả, tiến trình upload, nhiều file, preview ảnh/PDF, metadata, panel File đã chia sẻ, finfo MIME, rate limit |
| TASK 07 | Tag nhiều người @Mention (DSC-MF-04) | Đang làm dở | Nhiều mention, bảng `dsc_message_mentions`, autocomplete bàn phím bỏ dấu, highlight, xử lý khi sửa/thu hồi |
| TASK 08 | Notification Center | Đang làm dở | Mute tạm thời, deep-link `around`, thông báo thread, `DiscussNotificationGateway`, job fan-out |
| TASK 09 | Tìm kiếm tin nhắn (DSC-MF-05) | Đang làm dở | Lọc người gửi/kênh/có file, `LOWER(body) LIKE` portable, highlight an toàn, nhảy đúng ngữ cảnh |

---

## Checklist theo Phase

- [x] **Phase 0**: Phân tích repo, kiểm tra Git/baseline, tạo nhánh `feature/discuss-core-completion`, mở rộng `ErpSync.php`, tạo `DISCUSS_PROGRESS.md`.
- [x] **Phase 1**: Database migration bổ sung, Enums, Contracts, Models, Policies, AuditLogger, Config & RateLimiter.
- [x] **Phase 2**: Quản lý kênh Public/Private/DM và phân quyền thành viên (TASK 01, TASK 02).
- [x] **Phase 3**: Real-time Messaging, Thread, Adaptive Polling & Reverb-ready Events (TASK 03).
- [x] **Phase 4**: Lịch sử chỉnh sửa & Offline Message Queue (TASK 04, TASK 05).
- [x] **Phase 5**: Quản lý file đính kèm, preview an toàn & quyền tải (TASK 06).
- [x] **Phase 6**: @Mention nhiều người & Notification Center (TASK 07, TASK 08).
- [x] **Phase 7**: Tìm kiếm tin nhắn nâng cao (TASK 09).
- [x] **Phase 8**: Giao diện UI/UX 3 cột responsive, dark/light mode, modal/drawer/toast.
- [x] **Phase 9**: Kiểm thử bảo mật, toàn bộ test cũ + mới + JS tests, sửa lỗi.
- [x] **Phase 10**: Hoàn thiện tài liệu bàn giao (`DISCUSS_ARCHITECTURE.md`, `DISCUSS_TEST_REPORT.md`, `DISCUSS_USER_GUIDE.md`, `CUSTOMIZATION.md`).

---

## Nhật ký thay đổi theo Phase

### Phase 0
- **Tạo nhánh**: `feature/discuss-core-completion` từ `feat/ai-demo` (`fd76e65`).
- **Chỉnh sửa**: `tools/ErpSync.php` (bổ sung `Policies|Events|Listeners` vào danh sách thư mục đồng bộ).
- **Tạo mới**: `DISCUSS_PROGRESS.md`.

### Phase 1
- **Tạo mới**:
  - `Modules/Discuss/Database/Migrations/2026_12_31_000001_extend_discuss_core.php`
  - `Modules/Discuss/Enums/ChannelKind.php`
  - `Modules/Discuss/Contracts/DiscussUnitResolver.php`, `DiscussNotificationGateway.php`
  - `Modules/Discuss/Models/DirectPair.php`, `MessageMention.php`
  - `Modules/Discuss/Policies/ChannelPolicy.php`, `MessagePolicy.php`, `AttachmentPolicy.php`
  - `Modules/Discuss/Services/AuditLogger.php`, `DefaultUnitResolver.php`
  - `Modules/Discuss/Config/discuss.php`, `Modules/Discuss/Routes/channels.php`
- **Chỉnh sửa**: `MessageRevisionAction.php`, `NotificationKind.php`, `Channel.php`, `ChannelMember.php`, `Message.php`, `Notification.php`, `ChannelAccessService.php`, `ModuleServiceProvider.php`.
- **Kiểm thử**: `sync` PASS, `check` PASS (66), `hardening` PASS (51), `discuss_core` PASS (152), `discuss_extended` PASS (124), `documents_core` PASS (138), `documents_extended` PASS (155).

### Phase 2
- **Tạo mới**:
  - Events (signal-only): `ChannelUpdated`, `MembershipChanged`, `MessageCreated`, `MessageUpdated`, `NotificationCreated`.
  - Services: `ChannelService`, `DirectMessageService`, `MembershipService`, `NotificationService`.
  - Job: `FanOutChannelNotification`.
  - Form Requests: `StoreChannelRequest`, `UpdateChannelRequest`, `ChangeVisibilityRequest`, `InviteMemberRequest`, `TransferOwnershipRequest`, `OpenDirectRequest`, `UpdateMemberRoleRequest`, `ArchiveChannelRequest`.
  - Controllers: `ChannelController`, `MemberController`, `DirectMessageController`.
  - Tests: `tests/discuss_fixture.php`, `tests/discuss_mf01_channels.php`.
- **Chỉnh sửa**: `ModuleServiceProvider.php`, `Routes/web.php`.
- **Kiểm thử**: `discuss_mf01_channels` PASS (53), `check` PASS (66), `discuss_core` PASS (152), `discuss_extended` PASS (124).

### Phases 3–7 (Backend API + Core JS Modules)
- **Tạo mới**:
  - Services: `MessageService`, `MessageRevisionService`, `SyncService`, `AttachmentService`, `MentionService`, `SearchService`.
  - Controllers: `MessageController`, `SyncController`, `AttachmentController`, `NotificationController`, `SearchController`, `AssetController`.
  - Form Requests: `SendMessageRequest`, `SearchRequest`.
  - Frontend ES Modules: `discuss-transport.js`, `discuss-outbox.js`, `discuss-mentions.js`.
  - Tests: `discuss_mf02_messaging.php`, `discuss_mf02_revisions.php`, `discuss_mf03_attachments.php`, `discuss_mf04_mentions_notifications.php`, `discuss_mf05_search.php`, `discuss_security.php`, `tests/js/{transport,outbox,mentions}.test.mjs`.
- **Chỉnh sửa**: `Routes/web.php`, `DiscussController.php` (delegate `download` sang `AttachmentService::serve`).
- **Kiểm thử**: `discuss_mf02_messaging` PASS (39), `discuss_mf02_revisions` PASS (31), `discuss_mf03_attachments` PASS (25), `discuss_mf04_mentions_notifications` PASS (32), `discuss_mf05_search` PASS (35), `discuss_security` PASS (25), `node --test tests/js` PASS (9/9).

### Phases 8–9 (UI 3 cột, Search nâng cao, CI & Kiểm thử toàn diện)
- **Tạo mới**: `discuss.css`, `discuss-ui.js`, `discuss-app.js`, 6 Blade partials (`sidebar`, `channel-header`, `message-list`, `composer`, `right-panel`, `modals`).
- **Chỉnh sửa**: `workspace.blade.php`, `DiscussController.php` (dữ liệu nhóm kênh/DM/unit), `.github/workflows/ci.yml` (thêm bước `node --test tests/js/*.test.mjs`).
- **Sửa lỗi**: khôi phục định dạng liên kết `?channel={id}#m{id}` trên `scope=all` trong `message-list.blade.php` (commit `217d421`).
- **Kiểm thử**: `php -l` 157 file OK, boundary clean, zero unsafe DOM sinks, 15/15 PHP test suites PASS (1.028 assertions), 9/9 JS unit tests PASS.

### Phase 10 (Tài liệu bàn giao)
- **Tạo mới**: `DISCUSS_ARCHITECTURE.md`, `DISCUSS_TEST_REPORT.md`, `DISCUSS_USER_GUIDE.md`.
- **Chỉnh sửa**: `DISCUSS_PROGRESS.md`, `Modules/Discuss/CUSTOMIZATION.md`.
- **Trạng thái Git**: Không push, không merge; toàn bộ thay đổi nằm trên nhánh `feature/discuss-core-completion`.
