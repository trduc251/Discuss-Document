# Kiểm tra Discuss

Đọc [yêu cầu](../../Modules/Discuss/REQUIREMENTS.md) và [phạm vi](../../Modules/Discuss/CUSTOMIZATION.md). Tệp [huong-dan-goc.txt](huong-dan-goc.txt) lưu hướng dẫn cũ trước khi chuyển thư mục.

> **Phạm vi kiểm thử:** Các kịch bản bên dưới bao phủ luồng cơ bản (`DSC-MF-01..05`), các luồng S1..S5 đã có trên nền `164ee4d` và các tính năng nâng cao C1..C4 trên nhánh `feat/full-baseline` (xác minh tự động cuối cùng qua `tests/discuss_core.php` và `tests/discuss_extended.php` trên SQLite `:memory:`). Chưa có WebSocket/Reverb, chưa kiểm chứng MySQL/PostgreSQL/SQL Server/Docker và chưa có mô hình AI huấn luyện thật (`DSC-AI-01/02`).

## A. Luồng cơ bản (Core)

1. Dùng hai tài khoản thử ở hai phiên trình duyệt. Tạo kênh riêng, mời thành viên, gửi tin kèm TXT và nhắc tên.
2. Tải lại trang ở phiên thứ hai, kiểm tra thông báo, trả lời và tải tệp.
3. Gỡ thành viên. Kiểm tra người đó không còn đọc được tin hoặc tải tệp qua liên kết cũ (`404`).
4. Lưu trữ kênh. Chủ kênh vẫn tra được lịch sử và không thể gửi tin mới.

## B. Kịch bản QA thủ công bổ sung (S1..S5 & C1..C4)

5. **Đính kèm tài liệu Documents (`documents_ref`, `DSC-MF-03`):**
   - Trong phiên người gửi **có** quyền `download` trên tài liệu Documents, gửi tin kèm `document_code` (và tùy chọn `document_version`). Xác nhận phiên bản được ghim đúng từ `DocumentAccessContract::describe()`.
   - Thử đính kèm tài liệu mà người gửi chỉ có `view` hoặc không có quyền → server phải từ chối (không gắn `documents_ref`).
   - Mở kênh ở phiên thành viên **chưa được chia sẻ** tài liệu gốc: kiểm tra giao diện chỉ hiển thị `"Tài liệu bị giới hạn"` (`DSC-AC-04`), gọi trực tiếp `/modules/discuss/attachments/{id}` phải trả `403` (header `Cache-Control: private, no-store`, `X-Content-Type-Options: nosniff`).
6. **Thu hồi / khôi phục tệp đính kèm theo thành viên (`POST /modules/discuss/attachments/revoke`):**
   - Chủ kênh hoặc người tải lên thu hồi quyền tải một tệp đối với thành viên B kèm lý do.
   - Thành viên B tải lại `local_upload` → phải nhận `404`; tải `documents_ref` → phải nhận `403`.
   - Khôi phục quyền cho B và xác nhận B tải lại bình thường; kiểm tra bản ghi được ghi vào nhật ký kênh.
7. **Tắt nhắc cá nhân (`POST /modules/discuss/mute`):**
   - Thành viên B tắt nhắc cho kênh, sau đó tài khoản A gửi tin có `@mention` B.
   - Tải lại phiên B: thông báo vẫn xuất hiện với trạng thái `muted = true` để truy vết, nhưng **không** cộng vào số chưa đọc (unread/badge). Bật lại nhắc và kiểm tra tin nhắc mới được tính bình thường.
8. **Thông báo lưu trữ (`kind = archive`):**
   - Chủ kênh lưu trữ kênh có nhiều thành viên active → các thành viên khác nhận đúng 1 thông báo loại `archive` (trừ người thao tác, không nhân đôi khi tải lại/retry).
9. **Trung tâm thông báo (`GET /modules/discuss?scope=notifications` & `POST /modules/discuss/notifications/read`):**
   - Mở mục **Thông báo** trên sidebar, kiểm tra danh sách tối đa 50 thông báo mới nhất kèm loại sự kiện, thời điểm, `muted`/`read_at`.
   - Gỡ thành viên B khỏi kênh rồi tải lại `scope=notifications` ở phiên B: **tên kênh, nội dung và liên kết phải bị che hoàn toàn** (`"Kênh không còn quyền truy cập"`, `DSC-AC-04`), và tổng unread không tính thông báo của kênh đã rời.
   - Đánh dấu đã đọc 1 thông báo (thử đổi ID sang thông báo của người khác phải trả `404`) và thử nút đánh dấu tất cả (`all=1`).
10. **Tìm kiếm lịch sử toàn cục (`GET /modules/discuss?scope=all`) & escape wildcard `LIKE`:**
    - Từ khóa xuất hiện ở kênh đang hoạt động và kênh đã lưu trữ đều hiển thị kèm tên kênh và liên kết `?channel=<id>#m<msg_id>`.
    - Thu hồi hoặc xóa mềm một tin chứa từ khóa → tin đó không còn xuất hiện trong kết quả `scope=all` (và khi lọc trên `scope=channel`).
    - Người đã rời kênh không thấy bất kỳ tin hoặc tên kênh nào trong kết quả tìm.
    - Tìm chuỗi có ký tự `%`, `_` hoặc `!`: xác nhận hệ thống tìm theo ký tự thuần (không khớp nhầm các tin không liên quan).
11. **Khóa lạc quan `row_version` (`409 Conflict`):**
    - Mở cùng một kênh trên hai tab trình duyệt. Ở tab 1 thay đổi thành viên / lưu trữ kênh / đổi tên kênh / đổi vai trò thành viên. Ở tab 2 gửi form cũ mang `row_version` cũ → server phải trả `409` và không ghi đè dữ liệu.
12. **Quản lý thông tin kênh & vai trò `moderator` (`POST /modules/discuss/channels/update`, `POST /modules/discuss/members/role`):**
    - Chủ kênh sửa `name`/`purpose` trên kênh đang hoạt động và kiểm tra nhật ký ghi cả `before_state` lẫn `after_state`.
    - Chủ kênh đổi vai trò một thành viên active sang `moderator`: kiểm tra `moderator` mời/gỡ được `member` thường và thu hồi/khôi phục attachment, nhưng **bị chặn** khi cố gỡ/đổi vai trò `owner` hoặc `moderator` khác, sửa thông tin kênh hoặc lưu trữ/mở lại kênh.
    - Khi kênh đã lưu trữ: mọi thao tác ghi (gửi tin, sửa thông tin, đổi vai trò, quản lý thành viên) phải bị chặn (`409`).
13. **Polling JSON (`GET /modules/discuss/poll`):**
    - Mặc định tùy chọn tự làm mới ở giao diện phải **TẮT**. Bấm nút **"Làm mới"** (hoặc bật tự làm mới) và kiểm tra tin mới/tin vừa thu hồi/`documents_ref` bị hạn chế cập nhật đúng dạng plain text (không thực thi HTML/JS độc hại như `<script>` hay `onerror`).
    - Gọi `GET /modules/discuss/poll?channel=<id>` bằng tài khoản không còn là thành viên active → phải trả `404` và header `Cache-Control: private, no-store`.
14. **Kiểm tra toàn vẹn `sha256` của tệp `local_upload`:**
    - Trên bản phát triển cục bộ (không làm trên dữ liệu thật), sửa 1 byte của tệp đính kèm trong `storage/app/private` rồi tải lại → phải trả `409` (không phục vụ tệp hỏng). Xóa tệp đó → phải trả `404`.
15. **Nhật ký kênh (Audit Log):**
    - Chủ kênh mở mục `<details>` **Nhật ký kênh**, xác nhận thấy tối đa 30 dòng sự kiện gần nhất. Mở bằng tài khoản `member` hoặc `moderator` → không được hiển thị.

## C. Kiểm thử tự động liên quan

- Cần ERP.Core riêng (SQLite `:memory:`): `tests/check.php`, `tests/hardening.php`, `tests/discuss_core.php`, `tests/discuss_extended.php`.
- Kiểm tra ranh giới module: `Modules/Discuss` PHP không tham chiếu trực tiếp bảng `doc_*` hay `Modules\Documents\Models\*` (chạy tự động trong `.github/workflows/ci.yml`).
