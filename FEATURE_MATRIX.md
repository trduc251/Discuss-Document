# FEATURE_MATRIX.md — Ma trận trạng thái chức năng (Discuss & Documents)

Quy ước 6 trạng thái theo yêu cầu nghiệm thu:
- **Đã triển khai** · **Đã kiểm thử tự động** · **Đã kiểm thử trên trình duyệt** · **Chưa hoàn thành** · **Đang gặp lỗi** · **Chưa đủ điều kiện xác minh**

*(Ghi chú: Không gắn "Đã kiểm thử trên trình duyệt" nếu chỉ mới chạy unit test hoặc HTTP 200.)*

## A. Module Discuss

| Chức năng | Đã triển khai | Đã kiểm thử tự động | Đã kiểm thử trên trình duyệt | Chưa hoàn thành | Đang gặp lỗi | Chưa đủ điều kiện xác minh | Ghi chú thực tế |
| --- | :---: | :---: | :---: | :---: | :---: | :---: | --- |
| Tạo kênh công khai & riêng tư | ✅ | ✅ | ✅ | | | | E2E `phase13-discuss-e2e.mjs` (2 tài khoản) |
| Khám phá & tham gia kênh công khai | ✅ | ✅ | ✅ | | | | `sv.discuss.02` tự tìm & join kênh công khai |
| Tạo/mở cuộc trò chuyện cá nhân (DM) | ✅ | ✅ | ✅ | | | | `dmId=6`, khóa cặp `user_low_id/high_id` |
| Gửi & nhận tin nhắn giữa 2 tài khoản | ✅ | ✅ | ✅ | | | | Gửi qua UI composer + nhận qua phiên thứ 2 |
| Realtime không cần tải lại trang | ✅ | ✅ | ✅ | | | | Adaptive Polling ~`1.8–2.4s` (`poll-auto`) |
| Laravel Reverb WebSocket thực tế | | | | | | ✅ | `laravel/reverb` chưa cài trong `composer.json` ERP.Core; mới có Broadcast Events + `Routes/channels.php` sẵn sàng |
| Tự kết nối lại & backfill sau mất mạng | ✅ | ✅ | ✅ | | | | Offline 3s+, gửi 3 tin, online lại backfill `[1,1,1]` sau `1431ms` |
| Trạng thái Online / Offline | ✅ | ✅ | ✅ | | | | Heartbeat Cache TTL 45s + `last_seen_at` (throttle 15s) |
| Trạng thái đang nhập (Typing) | ✅ | ✅ | ✅ | | | | Hiển thị realtime trên phiên `sv.discuss.02` |
| Đã đọc / chưa đọc & badge | ✅ | ✅ | ✅ | | | | `markRead` + `last_read_message_id` |
| Reaction & Emoji (allowlist 8 emoji) | ✅ | ✅ | ✅ | | | | Migration `dsc_message_reactions`; đồng bộ live 🔥 giữa 2 trình duyệt sau fix `discuss-transport.js` |
| Reply & `@mention` nhiều người | ✅ | ✅ | ✅ | | | | Tạo thông báo đề cập/trả lời đúng kênh & anchor `#m{id}` |
| Chỉnh sửa & thu hồi tin nhắn + lịch sử | ✅ | ✅ | ✅ | | | | Optimistic locking `edit_version`, lý do thu hồi bắt buộc |
| Ghim / bỏ ghim tin nhắn & tab Ghim | ✅ | ✅ | ✅ | | | | RBAC Owner/Moderator (DM: cả 2), `pinned_count` đồng bộ realtime |
| Gửi hình ảnh & tệp, xem trước thumbnail | ✅ | ✅ | ✅ | | | | Upload PNG qua UI `#dsc-file-input`, hiện `.dsc-att-thumb` |
| Tìm kiếm tin nhắn tiếng Việt | ✅ | ✅ | ✅ | | | | API `/api/search` trả segment highlight tiếng Việt |
| Quản lý thành viên (mời/gỡ/rời) | ✅ | ✅ | ✅ | | | | Kiểm thử `discuss_mf01_channels` + E2E mời thành viên |
| Phân quyền Moderator / Admin | ✅ | ✅ | ✅ | | | | Cấp điều phối `u2=moderator` qua browser E2E |
| Chuyển quyền sở hữu kênh | ✅ | ✅ | ✅ | | | | Chuyển `u1 -> u2` kèm `row_version` & lý do |
| Thông báo & tắt nhắc (mute) | ✅ | ✅ | ✅ | | | | Xác minh `items[]` notification sau mention/reply |
| Chức năng AI (`DSC-AI-01`, `DSC-AI-02`) | ✅ | ✅ | ✅ | | | | Offline Python model SHA-256; chạy live qua `/modules/discuss/ai/{id}` (`2516ms`) |
| Sidebar thu gọn & Dark/Light Mode | ✅ | ✅ | ✅ | | | | Nút `[◧]` desktop + drawer mobile + toggle Sáng/Tối |

## B. Module Documents

| Chức năng | Đã triển khai | Đã kiểm thử tự động | Đã kiểm thử trên trình duyệt | Chưa hoàn thành | Đang gặp lỗi | Chưa đủ điều kiện xác minh | Ghi chú thực tế |
| --- | :---: | :---: | :---: | :---: | :---: | :---: | --- |
| Upload & Download tập tin | ✅ | ✅ | ✅ | | | | Kiểm tra quyền tải & chống path traversal |
| Upload nhiều tập tin (`files[]`) | ✅ | ✅ | ✅ | | | | Tạo đồng thời nhiều doc từ 1 form (tối đa 10 tệp) |
| Kéo-thả tập tin (Dropzone HTML5 thuần) | ✅ | ✅ | ✅ | | | | `<label class="doc-dropzone">` phủ `<input multiple>` — 0 `<script>` |
| Tạo & quản lý cây thư mục | ✅ | ✅ | ✅ | | | | CRUD, đổi tên, di chuyển, ACL thư mục |
| Đổi tên & di chuyển tài liệu | ✅ | ✅ | | | | | Đã kiểm thử tự động (`documents_core`, `documents_extended`); thao tác cơ bản đã có trên UI Manage |
| Sao chép tài liệu (Copy Document) | ✅ | ✅ | ✅ | | | | Blob & `code` độc lập, KHÔNG sao chép quyền/ACL cũ |
| Xem trước Markdown / TXT / DOCX | ✅ | ✅ | ✅ | | | | Markdown lọc XSS & chặn ảnh ngoài; TXT `<pre>` trần; 0 `<script>/<svg>` |
| Xem trước / OCR PDF scan | | | | ✅ | | | Chưa có bộ OCR cục bộ; hiện thông báo minh bạch & cho tải gốc |
| Tìm kiếm & bộ lọc loại tài liệu | ✅ | ✅ | ✅ | | | | Tìm tên/mã/filename + filter `doc_type` |
| Grid View & List View | ✅ | ✅ | ✅ | | | | Chuyển qua `?layout=grid|list`, 0 `<script>`/`<svg>` |
| Yêu thích (Starred) & Tài liệu gần đây | ✅ | ✅ | ✅ | | | | Bảng `doc_favorites` + `scope=starred|recent` |
| Thùng rác & Khôi phục | ✅ | ✅ | ✅ | | | | Đưa vào thùng rác + khôi phục qua Chrome E2E |
| Xóa vĩnh viễn & Retention Hold | ✅ | ✅ | | | | | Đã kiểm thử tự động (`documents_core`, `documents_extended`) |
| Quản lý phiên bản (V2, Diff, chọn bản) | ✅ | ✅ | ✅ | | | | Upload V2 trên Chrome (`versions=2`) + Diff tự động |
| Chia sẻ theo User / Role & Share Link | ✅ | ✅ | ✅ | | | | Share Link token hash một lần; mẫu quyền Viewer/Editor |
| Thu hồi quyền chia sẻ tức thời | ✅ | ✅ | ✅ | | | | Thu hồi xong `sv.documents.02` bị chặn ngay **HTTP 404** |
| Phân quyền Owner / Editor / Viewer | ✅ | ✅ | ✅ | | | | Preset `viewer` (view+download), `editor` (+upload+manage); test 404/403 chuẩn |
| Lịch sử hoạt động (Audit Log) | ✅ | ✅ | ✅ | | | | Chủ sở hữu xem 30 dòng mới nhất; Viewer bị ẩn hoàn toàn |
| Chức năng AI (`DOC-AI-01`, `DOC-AI-02`) | ✅ | ✅ | ✅ | | | | Chạy live qua Queue Worker (`1228ms`); xem lưu ý OOD của `DOC-AI-01` ở `AI_EVALUATION.md` |
| Sidebar thu gọn & Dark/Light Mode | ✅ | ✅ | ✅ | | | | Thuần CSS `#doc-sidebar-toggle:checked` & `#doc-theme-toggle:checked` (0 `<script>`) |
| Tương thích MySQL / PostgreSQL | | | | | | ✅ | Migration chuẩn Laravel Schema portable nhưng môi trường local chỉ có SQLite |
