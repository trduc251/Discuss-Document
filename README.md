# Discuss và Documents

Hai phân hệ độc lập chạy trên ERP.Core. Repo nhóm chứa mã của hai bài, bản mẫu HTML và kiểm thử. Mỗi thành viên cần một bản ERP.Core riêng đã được cấp quyền. Bản tham chiếu dùng để đối chiếu là 135f5a7.

| Bài | Mã Laravel | Hướng dẫn kiểm tra | Bản HTML | AI |
|---|---|---|---|---|
| Discuss | [Modules/Discuss](Modules/Discuss) | [Kênh và tin nhắn](docs/Discuss/README.md) | [Mở tệp](prototypes/Discuss/discuss_prototype.html) | [Hai tác vụ](AI/Discuss/README.md) |
| Documents | [Modules/Documents](Modules/Documents) | [Thư mục và phiên bản](docs/Documents/README.md) | [Mở tệp](prototypes/Documents/documents_web_app.html) | [Hai tác vụ](AI/Documents/README.md) |

## Chạy với ERP.Core

1. Chuẩn bị bản sao phát triển của lõi có PHP 8.4, Laravel 13, dependency, khóa ứng dụng và cơ sở dữ liệu thử nghiệm. Đọc CUSTOMIZATION_GUIDE.md, AI_REQUIREMENTS_STANDARD.md và STUDENT_EXAMPLES.md tại thư mục lõi. Các liên kết đến tài liệu chung trong REQUIREMENTS.md được bố trí theo cây thư mục sau khi tích hợp.
2. Sao lưu database và storage/app/private trước khi cập nhật. Mở bản Git của dự án (có `.git`), thay đường dẫn dưới đây bằng thư mục có artisan. Lệnh kiểm tra liệt kê các tệp sẽ thay đổi. Chỉ dùng `--apply` khi đã xem xong.

```powershell
$core = 'C:\workspace\ERP-Local\PrivateCore\Runtime'
php sync-erp.php $core --check
php sync-erp.php $core --apply
php tests/check.php $core
```

Nếu PHP chưa có trong PATH và dùng bố trí máy hiện tại, thay php bằng `..\php\php.exe`. Kiểm thử dùng SQLite trong bộ nhớ. Tắt cache cấu hình của bản phát triển trước khi chạy.

3. Trong thư mục lõi, kiểm tra migration đang chờ bằng `php artisan migrate:status`. Chạy `php artisan migrate` trên database phát triển và `php artisan permission:cache-reset`. Bật hai module, cấp quyền access Discuss và access Documents cho tài khoản thử tương ứng theo hướng dẫn của lõi.
4. Tại repo Git, chạy `php tools/serve-erp.php $core` để đồng bộ, mở web trên [cổng 8080](http://127.0.0.1:8080) và khởi động worker. Đăng nhập rồi mở [Discuss](http://127.0.0.1:8080/modules/discuss) hoặc [Documents](http://127.0.0.1:8080/modules/documents). Nhấn Ctrl+C để dừng. Tùy chọn `--migrate` chạy thêm migration và đặt lại cache quyền một lần trước khi mở web.

### Khi làm việc với Git

- Xem đường dẫn, nhánh và commit ở dòng `[Git]`. Công cụ đọc cả tệp đã lưu chưa commit trong hai module. Mã từ GitHub chỉ có hiệu lực sau khi bạn cập nhật nhánh trên máy. Công cụ không tự pull, chuyển nhánh, commit hoặc push.
- Trong khi web chạy, sau hai lần quét liên tiếp có cùng nội dung, tệp thay đổi được chép sang ERP.Core. Khi thấy thông báo hoàn tất, tải lại trang. Khi mã PHP ngoài Blade thay đổi, worker nhận lệnh khởi động lại sau khi hoàn tất công việc hiện tại. Worker cần dùng chung cache với lệnh Artisan, ví dụ `CACHE_STORE=database`.
- Tắt máy chủ trước khi đổi nhánh hoặc cập nhật các migration. Khi lưu mã, công cụ không tự nâng cấp database. Nếu ERP.Core có chỉnh sửa riêng, hãy so sánh và giữ lại phần cần thiết trong repo trước khi khôi phục tệp đích. Không xoá `storage/app/dd-sync.json` để xử lý xung đột.
- Chạy `php tests/sync.php` để kiểm tra đồng bộ trong thư mục tạm, không cần database hoặc bản ERP.Core.

## Quy ước

- Chỉ sửa trong Modules/Discuss và Modules/Documents của repo này. Công cụ đồng bộ một chiều không xóa tệp cũ. Khi đổi tên cần kiểm tra thủ công. Không chạy đồng thời công cụ đồng bộ của bản cũ và bản này trên cùng một lõi.
- Các bản HTML lưu dữ liệu riêng trong trình duyệt. Chúng không ghi vào database Laravel.
- MF-01 đến MF-05 của Documents đã hoàn thiện thêm hợp đồng `DocumentAccessContract`, chia sẻ/kế thừa quyền thư mục, xác nhận mở rộng ACL khi di chuyển, thùng rác/khôi phục/đề nghị xóa/giữ lưu trữ, khóa lạc quan `row_version` và cảnh báo `RenderText` (một số mặc định chính sách chờ chốt G0). Chưa nghiệm thu phân quyền liên đơn vị, thời gian thực, PDF/OCR và bốn tác vụ AI. Chưa xác minh MySQL, PostgreSQL, SQL Server hay Docker.
- Không đưa bản lõi, mật khẩu, dữ liệu cá nhân, tệp người dùng hay trọng số mô hình lên repo. Mở pull request để nhóm xem xét trước khi tích hợp.
