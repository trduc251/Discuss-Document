# Documents · phạm vi tích hợp cục bộ

Nguồn chính là Documents/ tại commit 1eca6e6. Mã nguồn tích hợp nằm trong Modules/Documents. Không thay đổi Training hoặc các module khác.

- DOC-MF-01…05. Cây thư mục theo chủ sở hữu, phiên bản bất biến, chia sẻ đọc theo tài khoản, tìm kiếm, thu hồi và lưu trữ. Dữ liệu doc_*. Worker xử lý bản xem trước văn bản.
- Cổng kiểm tra gồm module.active, auth, can:access Documents và quyền trên từng bản ghi. Phạm vi thử nghiệm một đơn vị trên máy cá nhân, chưa áp dụng chính sách liên đơn vị. Không tự động xoá dữ liệu.
- Migrations kế thừa từ bản Laravel cục bộ. Sao lưu DB và storage/app/private trước khi cập nhật, chạy migrate trên DB riêng, phục hồi cả hai từ cùng bản sao khi cần. Không rollback có dữ liệu thật.
- Kiểm thử luồng hợp lệ và truy cập sai quyền trên SQLite tách biệt. MF-06 và MF-07 giữ hợp đồng AI, chưa có checkpoint hoặc kết quả nghiệm thu.

