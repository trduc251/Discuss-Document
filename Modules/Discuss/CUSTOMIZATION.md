# Discuss · phạm vi tích hợp cục bộ

Nguồn chính là Discuss/ tại commit 1eca6e6. Mã nguồn tích hợp nằm trong Modules/Discuss. Không thay đổi Training hoặc các module khác.

- DSC-MF-01…05. Kênh riêng, thành viên, tin và trả lời, lịch sử sửa, tệp riêng, thông báo và lưu trữ. Chủ kênh quản lý thành viên, tác giả sửa tin của mình. Dữ liệu dsc_*.
- Cổng kiểm tra gồm module.active, auth, can:access Discuss và quyền trên từng bản ghi. Phạm vi thử nghiệm một đơn vị trên máy cá nhân, chưa áp dụng chính sách liên đơn vị. Không tự động xoá dữ liệu.
- Migrations kế thừa từ bản Laravel cục bộ. Sao lưu DB và storage/app/private trước khi cập nhật, chạy migrate trên DB riêng, phục hồi cả hai từ cùng bản sao khi cần. Không rollback có dữ liệu thật.
- Kiểm thử luồng hợp lệ và truy cập sai quyền trên SQLite tách biệt. MF-06 và MF-07 giữ hợp đồng AI, chưa có checkpoint hoặc kết quả nghiệm thu.
- P1.1 hardening (`2026_12_29_000001_harden_discuss_schema`): kiểm tra dữ liệu chéo kênh trước khi thêm index cho `dsc_channel_members`, `dsc_messages`, `dsc_notifications`, `dsc_audit_logs`; siết `$fillable`, tự động gán timestamp bắt buộc và khóa sửa/xóa trên `AuditLog` & `MessageRevision`. Có `down()` rollback bảo toàn dữ liệu; mới kiểm thử trên SQLite in-memory.

## Hoàn thiện luồng nghiệp vụ cơ bản (S1..S6, không gồm AI)

### Tính năng & Route mới
- `POST /modules/discuss/attachments/revoke` (`modules.discuss.attachments.revoke`, `S2 / DSC-AC-03`): chủ kênh hoặc người tải lên thu hồi/khôi phục quyền tải attachment cho một thành viên kèm lý do; lưu `dsc_attachment_revocations` (`revoked_at`, `reinstated_at`, `reason`) và ghi `dsc_audit_logs` (`entity_type = attachment`). Tải `local_upload` bị chặn `404`; tải `documents_ref` bị chặn `403`.
- `POST /modules/discuss/mute` (`modules.discuss.mute`, `S3 / DSC-MF-04`): thành viên tự bật/tắt nhắc cho kênh của chính mình qua cột `dsc_channel_members.muted_at`. Thông báo khi tắt nhắc vẫn được lưu (`muted = true`) để truy vết nhưng không tính vào badge/unread. Khi lưu trữ kênh, gửi thông báo `kind = archive` cho các thành viên active (trừ người thao tác) với `event_key = archive:{channel}:{row_version}:{user}` chống trùng.
- Khóa lạc quan (`S4`): `POST /modules/discuss/archive` và `POST /modules/discuss/members` nhận `row_version` (`nullable|integer|min:1`), trả `409` nếu lệch; tự tăng `row_version` mỗi khi đổi trạng thái lưu trữ hoặc thay đổi thành viên.
- Tìm lịch sử (`S5 / DSC-MF-05, RQ-CORE-05`): `GET /modules/discuss?scope=all` tìm trên mọi kênh người dùng đang là thành viên active (gồm cả kênh đã lưu trữ), kèm tên kênh và liên kết `?channel=<id>#m<msg_id>`; loại tin đã thu hồi và đã xóa mềm khỏi kết quả tìm kiếm (cả `scope=channel` khi có bộ lọc và `scope=all`). Người đã rời kênh không thấy tin hoặc preview kênh đó.
- Đính kèm tài liệu Documents (`S1 / DSC-MF-03, RQ-CORE-03`): `POST /modules/discuss/messages` nhận `document_code` và `document_version` (tùy chọn), kiểm tra chỉ qua `Modules\Documents\Contracts\DocumentAccessContract` (không đọc trực tiếp bảng `doc_*`, không import `Modules\Documents\Models\*`). Yêu cầu người gửi có `canDownloadVersion()`; ghim phiên bản đã resolve từ `describe()`; KHÔNG tự cấp quyền cho thành viên kênh. Khi tải `documents_ref`, gọi `locateFile()` và stream từ disk `local` với header `Cache-Control: private, no-store` và `X-Content-Type-Options: nosniff` (trả `403` khi thiếu quyền hoặc bị thu hồi). Trong view, chỉ hiện tên tài liệu khi `describe()` khác `null` và không bị thu hồi; ngược lại hiển thị `"Tài liệu bị giới hạn"` (`DSC-AC-04`).

### Migration mới
- `2026_12_29_100001_add_muted_at_to_dsc_channel_members.php`: thêm cột nullable `muted_at` vào `dsc_channel_members` (có `down()` xóa cột và bảo toàn toàn bộ dữ liệu cũ; không động vào cột/index/FK của P1.1).

### Điểm chờ chốt G0 (đang dùng mặc định an toàn không mở rộng quyền)
- **Đính kèm tài liệu yêu cầu quyền `download`** (chờ chốt G0): người gửi phải có `canDownloadVersion()` mới được gắn `documents_ref`; tài liệu chỉ có `view` không được đính kèm.
- **Ngữ nghĩa tắt nhắc cá nhân** (chờ chốt G0): khi tắt nhắc (`muted_at != null`), hệ thống vẫn tạo bản ghi `dsc_notifications` với `muted = true` để truy vết, nhưng không cộng vào unread/badge.
- **Chính sách hiển thị tin đã thu hồi** (chờ chốt G0): vẫn giữ dòng giữ chỗ `"Tin nhắn đã được thu hồi"` khi duyệt lịch sử kênh bình thường để không che dấu vết, nhưng loại khỏi kết quả tìm kiếm (`scope=channel` khi tìm và `scope=all`) và không trích nội dung gốc.
- **Giới hạn phạm vi**: chưa kiểm chứng MySQL, PostgreSQL, SQL Server; chưa triển khai chính sách liên đơn vị hoặc AI (`DSC-MF-06/07`).

