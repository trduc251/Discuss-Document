# Discuss — Giao diện theo phong cách Discord

Phạm vi: `discuss_prototype.html`, `discuss-ui.css`, `discuss-ui.js`. Đã đọc hướng dẫn custom của ERP.Core và yêu cầu Discuss. Nguồn nghiệp vụ: `Discuss/REQUIREMENTS.md`; bố cục tham khảo Discord, không dùng tài nguyên hoặc dịch vụ Discord.

Truy vết: DSC-FR/MF-01 tạo kênh và thành viên; 02 gửi và trả lời; 03 tệp; 04 đề cập và thông báo; 05 tìm kiếm và lưu trữ; 06–07 giao diện tóm tắt và hành động có nguồn.

Đây là prototype phía trình duyệt, dữ liệu localStorage, không phải hệ thống đa người dùng. Phân quyền chỉ mô phỏng; cần kiểm tra ở backend khi tích hợp. AI hiện dùng rule baseline, chưa có model tự huấn luyện và chưa đạt tiêu chí AI của đề bài. Tệp mẫu chưa phải kho Documents thật. Không thay đổi ERP core, dependency hay database.

Chạy: mở `discuss_prototype.html` bằng trình duyệt. Tạo kênh, gửi tin, trả lời, tìm kiếm, đổi tài khoản và tải lại trang để kiểm tra trạng thái. Trên màn hình nhỏ dùng nút Kênh và Chi tiết để chuyển các bảng.
