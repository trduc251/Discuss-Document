# DEMO_CHECKLIST.md — Danh sách Kiểm tra Trước Khi Demo Bảo vệ

## 1. Kiểm tra Môi trường & Dịch vụ (5 phút trước giờ chấm)
- [ ] `http://127.0.0.1:8080/login` trả HTTP `200` (chạy `tools/serve-erp.php`).
- [ ] Chỉ 1 tiến trình `serve-erp.php` chạy (không trùng cổng `8080`).
- [ ] Mở terminal chạy `php artisan queue:work --queue=ai,documents,default --tries=3` trong `PrivateCore/Runtime` (để tác vụ AI & RenderText không kẹt ở `queued`).
- [ ] `sync-erp.php C:\workspace\ERP-Local\PrivateCore\Runtime --check` báo `0 cần cập nhật, 0 xung đột`.
- [ ] Kiểm tra DB: `PRAGMA integrity_check = ok`, `foreign_key_check = 0` (khuyến nghị trỏ `DB_DATABASE` sang `database.demo.sqlite` nếu muốn danh sách sạch).
- [ ] Chuẩn bị sẵn 2 cửa sổ trình duyệt ẩn danh (hoặc 2 profile Chrome) cho 4 tài khoản `sv.discuss.01/02`, `sv.documents.01/02` (mật khẩu tại `storage/app/private/training-students/student_accounts.md`).

## 2. Kiểm tra nhanh Discuss (theo `DEMO_SCRIPT_DISCUSS.md`)
- [ ] Đăng nhập tk 01 & tk 02, mở kênh riêng tư, kiểm tra outsider nhận `404`.
- [ ] Gửi tin, `@mention`, thread reply, reaction, ghim, sửa tin & xem lịch sử.
- [ ] Dùng **Gợi ý trả lời** offline và **Chuyển tiếp tin nhắn** sang kênh khác.
- [ ] Thử xóa mềm & khôi phục kênh bằng tài khoản Owner (tk 02 bị chặn `403`).
- [ ] Chạy AI Discuss (`DSC-AI-01/02`), chỉ rõ độ tin cậy, `message_ids` và trạng thái `abstained`.
- [ ] Bật Dark Mode & kiểm tra DevTools Console (`0` lỗi, `0` tràn ngang).

## 3. Kiểm tra nhanh Documents (theo `DEMO_SCRIPT_DOCUMENTS.md`)
- [ ] Xác nhận `workspace.blade.php` thuần HTML5 (`0 <script>`, `0 <svg>`), chuyển **List ↔ Grid** & **Sáng ↔ Tối**.
- [ ] Upload 2 tệp (`.md` + `.txt`), kiểm tra thanh **Dung lượng (Quota)** ở sidebar.
- [ ] Mở bản xem Markdown an toàn, tải phiên bản mới và xem **Diff** + **Văn bản đánh số dòng**.
- [ ] Gắn tag tự do (`ke-toan, quy-4`), lọc nâng cao, thử **Thao tác hàng loạt** thuần HTML5.
- [ ] Tạo **Share Link có mật khẩu** → mở bằng tk 02 → nhập sai bị chặn → nhập đúng xem được và tăng `access_count`.
- [ ] Chạy AI Documents (`DOC-AI-01/02`), xem smart JSON polling tại `/ai/{id}`, sửa nhãn đề xuất (HITL).

## 4. Phương án dự phòng (Rollback)
- Git nền ổn định: `integration/fullstack-upgrade @ 795b5a9`.
- Backup DB / `.env` / AI v1: `C:\workspace\ERP-Local\backup-final-upgrade-20261231\`.
