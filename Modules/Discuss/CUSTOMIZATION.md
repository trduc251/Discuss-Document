# Discuss · phạm vi tích hợp cục bộ

Nguồn chính là Discuss/ tại commit 1eca6e6. Mã nguồn tích hợp nằm trong Modules/Discuss. Không thay đổi Training hoặc các module khác.

- DSC-MF-01…05. Kênh riêng, thành viên, tin và trả lời, lịch sử sửa, tệp riêng, thông báo và lưu trữ. Chủ kênh quản lý thành viên, tác giả sửa tin của mình. Dữ liệu dsc_*.
- Cổng kiểm tra gồm module.active, auth, can:access Discuss và quyền trên từng bản ghi. Phạm vi thử nghiệm một đơn vị trên máy cá nhân, chưa áp dụng chính sách liên đơn vị. Không tự động xoá dữ liệu.
- Migrations kế thừa từ bản Laravel cục bộ. Sao lưu DB và storage/app/private trước khi cập nhật, chạy migrate trên DB riêng, phục hồi cả hai từ cùng bản sao khi cần. Không rollback có dữ liệu thật.
- Kiểm thử luồng hợp lệ và truy cập sai quyền trên SQLite tách biệt. MF-06 và MF-07 giữ hợp đồng AI, chưa có checkpoint hoặc kết quả nghiệm thu.
- P1.1 hardening (`2026_12_29_000001_harden_discuss_schema`): kiểm tra dữ liệu chéo kênh trước khi thêm index cho `dsc_channel_members`, `dsc_messages`, `dsc_notifications`, `dsc_audit_logs`; siết `$fillable`, tự động gán timestamp bắt buộc và khóa sửa/xóa trên `AuditLog` & `MessageRevision`. Có `down()` rollback bảo toàn dữ liệu; mới kiểm thử trên SQLite in-memory.

## Hoàn thiện luồng nghiệp vụ cơ bản (S1..S6, không gồm AI)

### Tính năng & Route mới
- `POST /modules/discuss/attachments/revoke` (`modules.discuss.attachments.revoke`, `S2 / DSC-AC-03`): chủ kênh, điều phối viên hoặc người tải lên thu hồi/khôi phục quyền tải attachment cho một thành viên kèm lý do; lưu `dsc_attachment_revocations` (`revoked_at`, `reinstated_at`, `reason`) và ghi `dsc_audit_logs` (`entity_type = attachment`). Tải `local_upload` bị chặn `404`; tải `documents_ref` bị chặn `403`.
- `POST /modules/discuss/mute` (`modules.discuss.mute`, `S3 / DSC-MF-04`): thành viên tự bật/tắt nhắc cho kênh của chính mình qua cột `dsc_channel_members.muted_at`. Thông báo khi tắt nhắc vẫn được lưu (`muted = true`) để truy vết nhưng không tính vào badge/unread. Khi lưu trữ kênh, gửi thông báo `kind = archive` cho các thành viên active (trừ người thao tác) với `event_key = archive:{channel}:{row_version}:{user}` chống trùng.
- Khóa lạc quan (`S4`): `POST /modules/discuss/archive` và `POST /modules/discuss/members` nhận `row_version` (`nullable|integer|min:1`), trả `409` nếu lệch; tự tăng `row_version` mỗi khi đổi trạng thái lưu trữ hoặc thay đổi thành viên.
- Tìm lịch sử (`S5 / DSC-MF-05, RQ-CORE-05`): `GET /modules/discuss?scope=all` tìm trên mọi kênh người dùng đang là thành viên active (gồm cả kênh đã lưu trữ), kèm tên kênh và liên kết `?channel=<id>#m<msg_id>`; loại tin đã thu hồi và đã xóa mềm khỏi kết quả tìm kiếm (cả `scope=channel` khi có bộ lọc và `scope=all`). Người đã rời kênh không thấy tin hoặc preview kênh đó.
- Đính kèm tài liệu Documents (`S1 / DSC-MF-03, RQ-CORE-03`): `POST /modules/discuss/messages` nhận `document_code` và `document_version` (tùy chọn), kiểm tra chỉ qua `Modules\Documents\Contracts\DocumentAccessContract` (không truy vấn trực tiếp bảng nội bộ của Documents, không import model nội bộ của Documents). Yêu cầu người gửi có `canDownloadVersion()`; ghim phiên bản đã resolve từ `describe()`; KHÔNG tự cấp quyền cho thành viên kênh. Khi tải `documents_ref`, gọi `locateFile()` và stream từ disk `local` với header `Cache-Control: private, no-store` và `X-Content-Type-Options: nosniff` (trả `403` khi thiếu quyền hoặc bị thu hồi). Trong view, chỉ hiện tên tài liệu khi `describe()` khác `null` và không bị thu hồi; ngược lại hiển thị `"Tài liệu bị giới hạn"` (`DSC-AC-04`).

### Migration mới
- `2026_12_29_100001_add_muted_at_to_dsc_channel_members.php`: thêm cột nullable `muted_at` vào `dsc_channel_members` (có `down()` xóa cột và bảo toàn toàn bộ dữ liệu cũ; không động vào cột/index/FK của P1.1).

## Phần nâng cao thực chất (C1..C5, không gồm AI)

### Tính năng & Route mới
- **C1 — `ChannelAccessService`, sửa thông tin kênh & vai trò `moderator`:**
  - `Modules/Discuss/Services/ChannelAccessService.php` (đăng ký singleton trong `ModuleServiceProvider`) tập trung toàn bộ logic thành viên active, `owner`, `moderator`, mời/gỡ thành viên, đổi role, thu hồi/khôi phục attachment, lưu trữ kênh và xem nhật ký kênh.
  - `POST /modules/discuss/channels/update` (`modules.discuss.channels.update`): chỉ chủ kênh sửa `name`/`purpose` với `row_version` bắt buộc (lệch trả `409`, kênh lưu trữ trả `409`, tăng `row_version`, ghi `dsc_audit_logs` với `before_state` và `after_state`).
  - `POST /modules/discuss/members/role` (`modules.discuss.members.role`): chỉ chủ kênh đổi vai trò thành viên active (không phải chủ kênh) giữa `member` và `moderator` với `row_version` bắt buộc (lệch/lưu trữ trả `409`, ghi audit `before_state`/`after_state`).
  - Chặn mọi thao tác ghi khi kênh đã lưu trữ (`409`); kiểm tra quyền (`403`) trước khi kiểm tra lưu trữ/phiên bản (`409`).
- **C2 — Trung tâm thông báo (`scope=notifications`) & đánh dấu đã đọc:**
  - `GET /modules/discuss?scope=notifications`: hiển thị tối đa 50 thông báo mới nhất của `auth()->id()` kèm loại sự kiện, thời điểm, trạng thái `muted`/`read_at`. Nếu người dùng không còn là thành viên active của kênh (`DSC-AC-04`), che toàn bộ tên kênh, nội dung và liên kết, chỉ hiển thị `"Kênh không còn quyền truy cập"`.
  - `POST /modules/discuss/notifications/read` (`modules.discuss.notifications.read`): đánh dấu 1 thông báo (`notification=<id>`, khác `user_id` trả `404`) hoặc tất cả (`all=1`) đã đọc.
  - Sidebar có liên kết `"Thông báo"` kèm tổng số chưa đọc (loại trừ `muted = true` và kênh đã rời).
- **C3 — Endpoint polling JSON an toàn (`GET /modules/discuss/poll`):**
  - `GET /modules/discuss/poll` (`modules.discuss.poll`): kế thừa middleware `auth`, `can:access Discuss`, `cache.headers:no_store;private`; nhận `channel`, `after_id`, `since_version`. Kiểm tra thành viên active qua `ChannelAccessService` (trả `404` ngay khi không có quyền).
  - Trả JSON gồm `channel` (`id`, `name`, `row_version`, `archived`), `channel_changed`, `unread_total`, `channel_unread`, `messages` (tối đa 50 tin; chỉ plain text `body`; tin `retracted` trả `body: ""`, `retracted: true`, `attachments: []`; `documents_ref` chỉ hiện tên khi `DocumentAccessContract::describe()` khác `null`, ngược lại `"Tài liệu bị giới hạn"` và `allowed: false`; `local_upload` bị thu hồi đánh dấu `revoked: true`), và `retracted_ids`.
  - Giao diện kênh bổ sung nút `"Làm mới"` và tùy chọn `"Tự làm mới (15s)"` **mặc định TẮT**; JavaScript chỉ dùng DOM API an toàn (`textContent`, `createElement`), không dùng `innerHTML`/`outerHTML`/`insertAdjacentHTML`/`document.write`.
- **C4 — Kiểm tra toàn vẹn `sha256`, escape wildcard `LIKE` & xem nhật ký kênh:**
  - `GET /modules/discuss/attachments/{id}` với `local_upload`: kiểm tra tệp tồn tại trên disk `local` (`404` nếu mất) và đối chiếu `hash_file('sha256', ...)` bằng `hash_equals()` với `$attachment->sha256`; nếu sai lệch thì ghi log cảnh báo + audit `attachment_integrity_failed` và trả `409` (không phục vụ tệp hỏng), giữ nguyên header `Cache-Control: private, no-store` và `X-Content-Type-Options: nosniff`.
  - Thoát ký tự wildcard SQL `LIKE` (`!`, `%`, `_`) bằng `ESCAPE '!'` (SQL chuẩn ANSI, đã kiểm chứng trên SQLite) cho tham số `q` ở cả `scope=channel` và `scope=all`.
  - Bổ sung khối `<details>` `"Nhật ký kênh (chỉ chủ kênh)"` hiển thị tối đa 30 dòng `dsc_audit_logs` mới nhất của kênh (gồm cả nhật ký attachment thuộc kênh); điều phối viên và thành viên thường không nhìn thấy.
- **C5 — Kiểm thử mở rộng:** `tests/discuss_extended.php` kiểm thử toàn bộ C1..C4 trên SQLite `:memory:` (`foreign_key_constraints=true`).

### Điểm chờ chốt G0 (đang dùng mặc định an toàn không mở rộng quyền)
- **Đính kèm tài liệu yêu cầu quyền `download`** (chờ chốt G0): người gửi phải có `canDownloadVersion()` mới được gắn `documents_ref`; tài liệu chỉ có `view` không được đính kèm.
- **Ngữ nghĩa tắt nhắc cá nhân** (chờ chốt G0): khi tắt nhắc (`muted_at != null`), hệ thống vẫn tạo bản ghi `dsc_notifications` với `muted = true` để truy vết, nhưng không cộng vào unread/badge.
- **Chính sách hiển thị tin đã thu hồi** (chờ chốt G0): vẫn giữ dòng giữ chỗ `"Tin nhắn đã được thu hồi"` khi duyệt lịch sử kênh bình thường để không che dấu vết, nhưng loại khỏi kết quả tìm kiếm (`scope=channel` khi tìm và `scope=all`) và không trích nội dung gốc.
- **Phạm vi quyền của vai trò `moderator`** (chờ chốt G0): được mời/gỡ `member` thường và thu hồi/khôi phục attachment theo thành viên; KHÔNG được gỡ/đổi vai trò của `owner` hay `moderator` khác, KHÔNG được sửa thông tin kênh, KHÔNG được lưu trữ/mở lại kênh và KHÔNG được xem nhật ký kênh.
- **Polling JSON thay cho WebSocket/Reverb** (chờ chốt G0): dùng endpoint `GET /modules/discuss/poll` với tùy chọn tự làm mới 15 giây mặc định TẮT thay vì triển khai hạ tầng WebSocket/Reverb riêng.
- **Chính sách che thông báo kênh đã rời** (chờ chốt G0): giữ bản ghi thông báo để truy vết nhưng che toàn bộ tên kênh, nội dung và liên kết bằng `"Kênh không còn quyền truy cập"` (`DSC-AC-04`).
- **Xử lý tệp `local_upload` hỏng checksum** (chờ chốt G0): chặn tải với HTTP `409`, ghi log cảnh báo và bản ghi `dsc_audit_logs` (`attachment_integrity_failed`), không tự xóa tệp để phục vụ đối soát.
- **Giới hạn phạm vi**: chưa kiểm chứng MySQL, PostgreSQL, SQL Server; chưa triển khai WebSocket/Reverb, chính sách liên đơn vị hoặc AI (`DSC-MF-06/07`).

## Hoàn thiện toàn diện DSC-MF-01 → DSC-MF-05 (`feature/discuss-core-completion`)

- **Migration bổ sung**: `2026_12_31_000001_extend_discuss_core.php` (bổ sung `kind`, `avatar_path`, `unit_key` cho `dsc_channels`; bảng `dsc_direct_pairs` chống trùng DM; `last_read_message_id`, `muted_until` cho `dsc_channel_members`; `has_attachments`, `reply_count`, `last_reply_at`, `edited_at`, `retracted_by` cho `dsc_messages`; bảng `dsc_message_mentions`; `actor_id`, `title`, `source_module`, `external_link` cho `dsc_notifications`; có `down()` rollback an toàn và backfill portable).
- **Contracts, Policies & Config**: `DiscussUnitResolver`, `DiscussNotificationGateway`, `ChannelPolicy`, `MessagePolicy`, `AttachmentPolicy`, `Config/discuss.php`, rate limiters (`discuss-send`, `discuss-upload`, `discuss-search`), `Routes/channels.php`.
- **Services & Events**: `AuditLogger`, `ChannelService`, `DirectMessageService`, `MembershipService`, `MessageService`, `MessageRevisionService`, `SyncService`, `AttachmentService`, `MentionService`, `NotificationService`, `SearchService`, `FanOutChannelNotification` job và 5 signal-only broadcast events (`ShouldBroadcast`).
- **JSON API v1 (`/modules/discuss/api/*`)**: giữ nguyên toàn bộ 14 route legacy; bổ sung đầy đủ API cho kênh Public/Private/DM, chuyển quyền sở hữu, rời kênh, đồng bộ adaptive polling/Reverb, typing, thread, lịch sử sửa trước/sau, tệp đính kèm & preview inline (`?inline=1`), @mention nhiều người, tắt nhắc tạm thời, Notification Center và tìm kiếm nâng cao.
- **Giao diện 3 cột**: tách `workspace.blade.php` thành 6 Blade partials + `discuss.css` (Light/Dark, responsive) + 5 ES modules thuần (`discuss-ui.js`, `discuss-transport.js`, `discuss-outbox.js`, `discuss-mentions.js`, `discuss-app.js`), không dùng `innerHTML`/`outerHTML`/`insertAdjacentHTML`/`document.write`.
- **Tài liệu chi tiết**: xem `DISCUSS_PROGRESS.md`, `DISCUSS_ARCHITECTURE.md`, `DISCUSS_TEST_REPORT.md` và `DISCUSS_USER_GUIDE.md` ở gốc repository.
