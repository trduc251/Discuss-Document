# DISCUSS_USER_GUIDE — Hướng dẫn sử dụng phân hệ Discuss

Truy cập phân hệ tại **`/modules/discuss`** sau khi đăng nhập bằng tài khoản có quyền **`access Discuss`**.

---

## 1. Bố cục giao diện 3 khu vực

- **Cột trái (Điều hướng)**: Tìm nhanh kênh (`Ctrl+K` / `Cmd+K`), trung tâm **Thông báo** kèm số chưa đọc, danh sách **Kênh công khai**, **Kênh riêng tư**, **Tin nhắn cá nhân (DM)**, nút **Khám phá** kênh công khai và nút **＋** tạo kênh mới.
- **Khu vực trung tâm (Hội thoại)**: Header thông tin kênh, trạng thái kết nối, bộ lọc tìm kiếm, danh sách tin nhắn, chỉ báo người đang nhập, hàng đợi tin ngoại tuyến và khung nhập tin nhắn.
- **Cột phải (Chi tiết kênh)**: 5 tab gồm **Thông tin**, **Thành viên**, **Tệp**, **Thông báo** và **Thread**.

Trên màn hình Tablet/Mobile, cột trái và cột phải chuyển thành ngăn kéo trượt (mở bằng nút `☰` và `Thông tin`).

---

## 2. Quản lý kênh & tin nhắn cá nhân (TASK 01)

- **Tạo kênh**: Nhấn nút **＋** ở cột trái → nhập tên, chọn **Công khai** hoặc **Riêng tư**, mô tả và ảnh đại diện (PNG/JPG/WEBP, tối đa 2 MB).
- **Tham gia kênh công khai**: Nhấn **Khám phá** → chọn **Tham gia** kênh công khai mong muốn.
- **Nhắn tin cá nhân (DM)**: Nhấn **＋ DM** → chọn đồng nghiệp. Hệ thống tự động mở lại cuộc trò chuyện cũ nếu đã tồn tại (không tạo trùng).
- **Chỉnh sửa kênh & đổi quyền riêng tư** (chỉ Chủ kênh): Mở tab **Thông tin** → sửa tên/mục đích hoặc nhấn **Đổi quyền riêng tư** (bắt buộc tick xác nhận và nhập lý do).
- **Lưu trữ / mở lại kênh** (chỉ Chủ kênh): Nhấn **Lưu trữ kênh** trong tab **Thông tin** để khóa gửi tin mới trong khi vẫn giữ lịch sử.

---

## 3. Phân quyền thành viên (TASK 02)

- **Mời thành viên** (Chủ kênh / Điều phối): Vào tab **Thành viên** → nhập email tài khoản có quyền Discuss.
- **Cấp / hạ Điều phối** (chỉ Chủ kênh): Nhấn **Cấp điều phối** / **Hạ thành viên** cạnh tên thành viên.
- **Gỡ thành viên**: Chủ kênh gỡ được mọi thành viên (trừ chính mình); Điều phối chỉ gỡ được thành viên thường.
- **Chuyển quyền chủ kênh** (chỉ Chủ kênh): Tab **Thông tin** → **Chuyển quyền chủ kênh**. Chủ kênh cũ tự động chuyển thành Điều phối.
- **Tự rời kênh**: Thành viên thường/Điều phối nhấn **Rời kênh**. Chủ kênh bắt buộc phải chuyển quyền trước (hoặc lưu trữ nếu là người duy nhất).

---

## 4. Nhắn tin thời gian thực & Thread (TASK 03)

- Nhập nội dung và nhấn **Enter** để gửi (**Shift+Enter** để xuống dòng).
- Nhấn **Làm mới** hoặc bật **Tự làm mới (15s)** (mặc định tắt) để đồng bộ tin nhắn mới, sửa/thu hồi và trạng thái đang nhập.
- **Thread**: Nhấn **Thread** trên tin nhắn để mở luồng trả lời riêng ở cột phải.
- Nhấn **↑ Tải thêm lịch sử** ở đầu khung chat để xem các tin cũ hơn.
- Khi bị mất quyền khỏi kênh, hệ thống tự động ngắt đồng bộ và ẩn nội dung.

---

## 5. Lịch sử chỉnh sửa & thu hồi (TASK 04)

- Nhấn **Sửa** trên tin nhắn của bạn để chỉnh sửa (hỗ trợ nhập lý do). Tin đã sửa hiển thị nhãn **Đã chỉnh sửa**.
- Nhấn **Thu hồi** (bắt buộc nhập lý do). Chủ kênh/Điều phối có thể thu hồi tin của thành viên khác (Điều phối không thu hồi được tin của Chủ kênh).
- Nhấn **Đã chỉnh sửa** hoặc **Lịch sử** để mở **Drawer lịch sử** xem người thực hiện, thời gian, lý do và nội dung trước/sau (nội dung chi tiết chỉ hiển thị cho người có quyền; nội dung tin đã thu hồi chỉ Chủ kênh và Điều phối xem được).

---

## 6. Gửi tin khi mất mạng (TASK 05)

- Khi mất mạng, thanh cảnh báo ngoại tuyến sẽ xuất hiện. Tin nhắn văn bản bạn gửi sẽ được lưu tạm trong trình duyệt với trạng thái **Đang chờ gửi (Pending)**.
- Khi có mạng trở lại, hệ thống tự động gửi lại (**Đang gửi → Đã gửi**) và giữ nguyên mã yêu cầu để không bao giờ tạo tin trùng.
- Nếu gửi thất bại (**Gửi thất bại**), bạn có thể nhấn **Gửi lại** hoặc **Hủy**.
- Tin có tệp đính kèm cần có mạng để tải lên. Khi đăng xuất, hệ thống sẽ cảnh báo và xóa toàn bộ tin tạm khỏi trình duyệt.

---

## 7. Đính kèm tệp & xem trước (TASK 06)

- Nhấn **📎 Đính kèm** hoặc **kéo thả** tệp trực tiếp vào khung nhập tin (tối đa **5 tệp/tin**, **10 MB/tệp**; hỗ trợ PDF, TXT, PNG, JPG, WEBP, GIF, CSV, DOCX, XLSX, ZIP).
- Thanh tiến trình upload hiển thị theo thời gian thực.
- Ảnh hiển thị thumbnail trực tiếp; ảnh và PDF có nút **Xem trước** ngay trong hộp thoại.
- Mở tab **Tệp** để xem tất cả tệp đã chia sẻ trong kênh.
- **Thu hồi / khôi phục quyền tải**: Chủ kênh, Điều phối hoặc người tải lên nhấn **Quyền tệp** dưới tệp → chọn thành viên, nhập lý do → **Thu hồi** hoặc **Khôi phục**.
- **Liên kết tài liệu Documents**: Mở mục **📄 Tài liệu** trong khung soạn tin để nhập mã tài liệu và phiên bản (không tự cấp quyền tài liệu cho thành viên khác).

---

## 8. Đề cập nhiều người @Mention (TASK 07)

- Gõ `@` trong khung soạn tin để mở danh sách gợi ý (hỗ trợ tìm tiếng Việt không dấu).
- Dùng phím **↑ / ↓** để di chuyển, **Enter / Tab** để chọn, **Esc** để đóng.
- Có thể đề cập nhiều người trong cùng một tin nhắn; tên được highlight nổi bật và không gửi thông báo trùng.

---

## 9. Thông báo & tắt nhắc (TASK 08)

- Nhấn **Thông báo** ở cột trái để mở Notification Center (xem đề cập, trả lời, trả lời luồng, mời vào kênh, chuyển chủ, lưu trữ).
- Nhấn **Mở kênh** để nhảy đến đúng tin nhắn, hoặc **Đánh dấu đã đọc / Đánh dấu tất cả đã đọc**.
- Vào tab **Thông báo** ở cột phải để tắt nhắc tạm thời (**1 giờ / 8 giờ / 24 giờ**), **Vĩnh viễn** hoặc **Bật lại**.
- Thông báo từ kênh bạn đã rời sẽ tự động được che nội dung.

---

## 10. Tìm kiếm tin nhắn (TASK 09)

- Dùng thanh tìm kiếm ở đầu kênh: chọn phạm vi (**Kênh này** / **Tất cả kênh**), từ khóa, **Người gửi**, khoảng ngày (**Từ ngày / Đến ngày**) và tùy chọn **Có tệp**.
- Nhấn **Tìm** để lọc trực tiếp trên trang, hoặc **Tìm nâng cao** để xem kết quả dạng hộp thoại có **highlight từ khóa**, phân trang và nút **Mở đúng ngữ cảnh →**.

---

## 11. Phím tắt & Giao diện Sáng/Tối

| Phím tắt | Tác dụng |
|---|---|
| `Ctrl + K` / `Cmd + K` | Chuyển nhanh tới ô tìm kiếm kênh |
| `Enter` | Gửi tin nhắn |
| `Shift + Enter` | Xuống dòng |
| `ArrowUp` (khi ô nhập trống) | Chỉnh sửa tin nhắn gần nhất của bạn |
| `Esc` | Đóng hộp thoại / drawer / menu gợi ý @mention |

Nhấn nút **☾ Tối / ☀ Sáng** trên thanh đầu trang để chuyển chế độ giao diện.
