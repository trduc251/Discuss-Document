# KỊCH BẢN DEMO BẢO VỆ — MODULE DISCUSS (7–10 PHÚT)

- **Tài khoản chuẩn bị:** 2 cửa sổ trình duyệt độc lập (`sv.discuss.01@erp.test` và `sv.discuss.02@erp.test`; lấy mật khẩu riêng trong `storage/app/private/training-students/student_accounts.md`).
- **Dữ liệu khuyến nghị:** Dùng `database.demo.sqlite` sạch hoặc kênh riêng mới tạo.

| Thời gian | Bước trình diễn | Thao tác thực tế | Điểm nhấn cần nói với Hội đồng |
| :---: | --- | --- | --- |
| **0:00–1:00** | 1. Đăng nhập & Tổng quan | Mở `http://127.0.0.1:8080/modules/discuss` trên 2 cửa sổ (tài khoản 01 & 02). | RBAC độc lập `can:access Discuss`; ranh giới ERP chỉ qua `DocumentAccessContract`. |
| **1:00–2:30** | 2. Kênh, Thành viên & Bảo mật | Tạo kênh riêng tư trên tk 01 → thử truy cập từ tk 02 (bị chặn HTTP `404`) → mời tk 02 vào kênh → mở lại thành công. | Chống dò ID (404 thay vì 403); quản lý vai trò `owner/admin/member`. |
| **2:30–4:30** | 3. Nhắn tin, Thread, Reaction, Ghim | Gửi tin kèm `@sv.discuss.02`, trả lời thread, thả reaction, ghim tin, sửa nội dung & xem lịch sử revision. | Idempotency `client_req_id`, optimistic locking `edit_version`, **O(1) SQL `6/6/6` queries** sau sửa N+1. |
| **4:30–5:45** | 4. Forward & Gợi ý trả lời offline | Dùng **Gợi ý trả lời** offline → chuyển tiếp tin nhắn sang kênh đích → thử thu hồi rồi forward (bị chặn HTTP `409`). | Kiểm tra ACL cả kênh nguồn & đích, kiểm `dsc_attachment_revocations`, ghi `message.forwarded` audit. |
| **5:45–6:45** | 5. Xóa mềm & Khôi phục kênh | Tk 02 thử xóa kênh (bị `403`). Tk 01 xóa mềm kênh (nhập lý do + xác nhận) → kênh biến khỏi sidebar & search → khôi phục lại. | Owner-only, non-DM, `row_version`, ẩn khỏi `SearchService` & khôi phục sạch. |
| **6:45–8:30** | 6. AI Discuss Offline (`DSC-AI-01/02`) | Mở trang AI của luồng hội thoại → chạy tóm tắt & trích việc → chỉ rõ `confidence`, `message_ids`, cơ chế `abstained` trên câu hỏi thuần. | `0` import mạng (64/64 PASS), skeleton overlap `0.0%` (từ `73.48%`/`57.76%`), `DSC-AI-01` F1 `0.9896`, `DSC-AI-02` F1 `1.0000`. |
| **8:30–9:30** | 7. Giao diện & Responsive | Chuyển Dark/Light Mode, thu nhỏ cửa sổ `360px`/`390px`, mở DevTools kiểm Console. | `0` lỗi Console, `0` tràn ngang, `0` DOM sink nguy hiểm (`innerHTML`/`eval`). |
