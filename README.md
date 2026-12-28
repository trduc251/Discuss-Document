# Discuss và Documents

Hai phân hệ độc lập chạy trên ERP.Core. Repo nhóm chứa mã của hai bài, bản mẫu HTML và kiểm thử. Mỗi thành viên cần một bản ERP.Core riêng đã được cấp quyền. Bản tham chiếu dùng để đối chiếu là 135f5a7.

| Bài | Mã Laravel | Hướng dẫn kiểm tra | Bản HTML | AI |
|---|---|---|---|---|
| Discuss | [Modules/Discuss](Modules/Discuss) | [Kênh và tin nhắn](docs/Discuss/README.md) | [Mở tệp](prototypes/Discuss/discuss_prototype.html) | [Hai tác vụ](AI/Discuss/README.md) |
| Documents | [Modules/Documents](Modules/Documents) | [Thư mục và phiên bản](docs/Documents/README.md) | [Mở tệp](prototypes/Documents/documents_web_app.html) | [Hai tác vụ](AI/Documents/README.md) |

## Chạy với ERP.Core

1. Chuẩn bị bản sao phát triển của lõi có PHP 8.4, Laravel 13, dependency, khóa ứng dụng và cơ sở dữ liệu thử nghiệm. Đọc CUSTOMIZATION_GUIDE.md, AI_REQUIREMENTS_STANDARD.md và STUDENT_EXAMPLES.md tại thư mục lõi. Các liên kết đến tài liệu chung trong REQUIREMENTS.md được bố trí theo cây thư mục sau khi tích hợp.
2. Sao lưu database và storage/app/private trước khi cập nhật. Đứng tại repo này, chạy lệnh đầu để kiểm tra. Thay đường dẫn ví dụ bằng thư mục có artisan. Lệnh thứ hai ghi các tệp của hai module khi không có xung đột.

```powershell
$core = 'C:\workspace\ERP-Local\PrivateCore\Runtime'
php sync-erp.php $core
php sync-erp.php $core --apply
php tests/check.php $core
```

Nếu PHP chưa có trong PATH và dùng bố trí máy hiện tại, thay php bằng `..\php\php.exe`. Kiểm thử dùng SQLite trong bộ nhớ. Tắt cache cấu hình của bản phát triển trước khi chạy.

3. Trong thư mục lõi, kiểm tra migration đang chờ bằng `php artisan migrate:status`. Chạy `php artisan migrate` trên database phát triển và `php artisan permission:cache-reset`. Bật hai module, cấp quyền access Discuss và access Documents cho tài khoản thử tương ứng theo hướng dẫn của lõi.
4. Chạy web theo cấu hình của lõi và worker `php artisan queue:work --queue=documents,examples,default`. Mở `/modules/discuss` và `/modules/documents` sau khi đăng nhập. Khởi động lại worker sau khi đổi mã.

## Quy ước

- Chỉ sửa trong Modules/Discuss và Modules/Documents của repo này. Công cụ đồng bộ một chiều không xóa tệp cũ. Khi đổi tên cần kiểm tra thủ công. Không chạy đồng thời công cụ đồng bộ của bản cũ và bản này trên cùng một lõi.
- Các bản HTML lưu dữ liệu riêng trong trình duyệt. Chúng không ghi vào database Laravel.
- MF-01 đến MF-05 mới có các luồng chính. Chưa nghiệm thu phân quyền liên đơn vị, kế thừa quyền thư mục, thời gian thực, PDF/OCR và bốn tác vụ AI. Chưa xác minh MySQL, PostgreSQL, SQL Server hay Docker.
- Không đưa bản lõi, mật khẩu, dữ liệu cá nhân, tệp người dùng hay trọng số mô hình lên repo. Mở pull request để nhóm xem xét trước khi tích hợp.