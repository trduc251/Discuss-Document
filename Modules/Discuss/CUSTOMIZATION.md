# Discuss · phạm vi tích hợp cục bộ

Nguồn chính là Discuss/ tại commit 1eca6e6. Mã nguồn tích hợp nằm trong Modules/Discuss. Không thay đổi Training hoặc các module khác.

- DSC-MF-01…05. Kênh riêng, thành viên, tin và trả lời, lịch sử sửa, tệp riêng, thông báo và lưu trữ. Chủ kênh quản lý thành viên, tác giả sửa tin của mình. Dữ liệu dsc_*.
- Cổng kiểm tra gồm module.active, auth, can:access Discuss và quyền trên từng bản ghi. Phạm vi thử nghiệm một đơn vị trên máy cá nhân, chưa áp dụng chính sách liên đơn vị. Không tự động xoá dữ liệu.
- Migrations kế thừa từ bản Laravel cục bộ. Sao lưu DB và storage/app/private trước khi cập nhật, chạy migrate trên DB riêng, phục hồi cả hai từ cùng bản sao khi cần. Không rollback có dữ liệu thật.
- Kiểm thử luồng hợp lệ và truy cập sai quyền trên SQLite tách biệt. MF-06 và MF-07 giữ hợp đồng AI, chưa có checkpoint hoặc kết quả nghiệm thu.
- P1.1 hardening (`2026_12_29_000001_harden_discuss_schema`): kiểm tra dữ liệu chéo kênh trước khi thêm index cho `dsc_channel_members`, `dsc_messages`, `dsc_notifications`, `dsc_audit_logs`; siết `$fillable`, tự động gán timestamp bắt buộc và khóa sửa/xóa trên `AuditLog` & `MessageRevision`. Có `down()` rollback bảo toàn dữ liệu; mới kiểm thử trên SQLite in-memory.

