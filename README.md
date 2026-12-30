# Discuss và Documents

Hai phân hệ độc lập chạy trên ERP.Core. Repo nhóm chứa mã của hai bài, bản mẫu HTML, bộ chuẩn AI (G0/G1/G2), CI kiểm tra tự động và các bộ kiểm thử. Mỗi thành viên cần một bản ERP.Core riêng đã được cấp quyền. Bản tham chiếu dùng để đối chiếu là `135f5a7`.

| Bài | Mã Laravel | Hướng dẫn kiểm tra | Bản HTML | AI (chuẩn G0/G1/G2) |
|---|---|---|---|---|
| Discuss | [Modules/Discuss](Modules/Discuss) | [Kênh và tin nhắn](docs/Discuss/README.md) | [Mở tệp](prototypes/Discuss/discuss_prototype.html) | [Hai tác vụ (`CHƯA ĐẠT`)](AI/Discuss/README.md) |
| Documents | [Modules/Documents](Modules/Documents) | [Thư mục và phiên bản](docs/Documents/README.md) | [Mở tệp](prototypes/Documents/documents_web_app.html) | [Hai tác vụ (`CHƯA ĐẠT`)](AI/Documents/README.md) |

## Chạy thử AI cục bộ

Trên Windows, mở [Demo-AI.cmd](Demo-AI.cmd) ở thư mục repo, giữ cửa sổ lệnh mở và truy cập [Discuss](http://127.0.0.1:8088/modules/discuss/ai/demo) hoặc [Documents](http://127.0.0.1:8088/modules/documents/ai/demo). Nhấn `Ctrl+C` để dừng. Dùng PHP 8.4 có mbstring và thư viện Composer của ERP.Core. Nếu vị trí lõi khác mặc định, đặt biến môi trường `ERP_CORE` trỏ tới thư mục chứa `vendor/autoload.php`.

Máy chủ mẫu chỉ lắng nghe trên máy này. Nó dùng mã của nhánh hiện tại và thư viện Laravel, không khởi động ERP, không yêu cầu tài khoản, migration, worker hay API key. Chỉ nhập văn bản minh họa. Nội dung mẫu do nhóm tự nhập không được ghi vào bảng nghiệp vụ hay dùng để huấn luyện.

1. Trong **Discuss**, đổi 16h thành 18h trong lời nhận việc của Chi, bấm **Phân tích lại** và chọn mã tin để đối chiếu. Mẫu **Chưa thống nhất** cho thấy cách xử lý câu hỏi và phủ định.
2. Trong **Documents**, chọn **Hợp đồng**, sửa ngày ký thành 31/02/2026 rồi chạy lại. Trường ngày sẽ bị bỏ qua kèm cảnh báo. Chọn số dòng để kiểm tra từng giá trị.

| Tác vụ | Cách chạy thử | Giới hạn |
|---|---|---|
| DSC-AI-01 | LexRank trên TF-IDF chọn tối đa 5 tin, gắn nhãn và dẫn nguồn | Đọc 40 tin đầu trong mẫu hoặc 40 tin gần nhất của kênh, bỏ tin thu hồi/xóa |
| DSC-AI-02 | Nhận diện yêu cầu, lời nhận việc, thay đổi qua trả lời, hoàn thành, hủy | Chỉ suy ra người nhận khi tự cam kết. Hạn cần cả giờ và ngày theo giờ Việt Nam |
| DOC-AI-01 | So khớp tiêu đề, từ khóa và tên thư mục theo 4 loại | Nhiều loại hoặc quá ít dấu hiệu thì không kết luận. Chỉ đề xuất một thư mục khi khớp duy nhất |
| DOC-AI-02 | Hóa đơn, hợp đồng, biên bản và đơn mua hàng. Trích số hiệu, ngày, tiền VND, trường lặp và dòng nguồn | Mỗi dòng một cặp tên và giá trị. Dùng tối đa 16.000 ký tự văn bản. Chưa đọc PDF hoặc ảnh quét |

Trong ERP.Core ở môi trường `local` hoặc `testing`, đăng nhập với quyền tương ứng rồi mở thanh bên để thử mẫu. Muốn lưu đánh giá, chọn kênh đang tham gia hoặc tài liệu đang hoạt động do mình sở hữu có bản xem trước hiện hành (TXT, Markdown hoặc DOCX). Chọn nút ✦ rồi **Phân tích ngay**. Worker hàng đợi `default` xử lý hai tác vụ sau khi giao dịch hoàn tất.

Kết quả riêng theo tài khoản và nội dung. Tác vụ kiểm tra lại quyền và phiên bản khi chạy, hiển thị và duyệt. Chấp nhận hoặc từ chối ghi quyết định và nhật ký. Hệ thống không gửi tin, tạo nhiệm vụ, di chuyển tệp, đổi ACL hay ghi đè metadata. Các đề xuất có thể chứa trích đoạn nguồn trong bảng AI, kể cả khi kết quả cũ bị ẩn. Chỉ dùng dữ liệu được phép thử nghiệm.

## Trạng thái hiện tại

### Đã triển khai ở mức baseline & mở rộng nghiệp vụ
- **Luồng lõi MF-01..05 (nền `164ee4d`):**
  - **Documents:** `DocumentAccessContract` & `DocumentAccessService`, chia sẻ thư mục/kế thừa ACL, xác nhận `confirm_acl=1` khi `move` mở rộng quyền, thùng rác/khôi phục/đề nghị xóa/giữ lưu trữ (`retention_hold`), khóa lạc quan `row_version` (`409`), trạng thái/cảnh báo `RenderText` (`afterCommit`).
  - **Discuss:** đính kèm `documents_ref` chỉ qua `DocumentAccessContract` (không truy cập trực tiếp `doc_*`), thu hồi/khôi phục file theo từng thành viên, tắt nhắc kênh (`muted_at`), thông báo lưu trữ (`kind=archive`), khóa lạc quan `row_version` (`409`), tìm lịch sử `scope=all` loại tin thu hồi/đã xóa.
- **Tính năng nâng cao trên `feat/full-baseline` (đang hoàn thiện/xác minh qua `tests/*_extended.php`):**
  - **Documents (E1..E4):** Safe Markdown preview (`SafeMarkdownRenderer`, loại XSS và ảnh URL ngoài theo `LOCAL-02`), trích xuất `.docx` thuần PHP (chặn `.docm`, zip bomb > 5 MB, XXE), share links chỉ lưu SHA-256 `token_hash` (trả `410` khi revoked/expired/inactive), metadata schemas & values CRUD theo kiểu nghiêm ngặt, role-based ACL (`subject_type=role`) & quyền `upload` cho contributor, escape wildcard `LIKE`, nhật ký kiểm toán chỉ chủ sở hữu xem.
  - **Discuss (C1..C4):** `ChannelAccessService`, sửa thông tin kênh & vai trò `moderator`, trung tâm thông báo (`scope=notifications`, che kênh đã rời theo `DSC-AC-04`), endpoint polling JSON (`GET /modules/discuss/poll`, tự làm mới mặc định tắt, DOM API an toàn), kiểm tra `sha256` khi tải `local_upload`, escape wildcard `LIKE`, nhật ký kênh chỉ chủ sở hữu xem.
- **CI tự động (`.github/workflows/ci.yml`):** kiểm tra `php -l` trên `Modules/`, `tools/`, `tests/`, `sync-erp.php`; validate JSON (`Modules/*/Examples/*.json`, `AI/**/*.json`); chạy `php tests/sync.php`; kiểm tra ranh giới module `Modules/Discuss` không tham chiếu `doc_*` hoặc `Modules\Documents\Models\*`.
- **AI (G0/G1/G2):** đã có bộ tài liệu chuẩn (`experiment_protocol.md`, `dataset_manifest.schema.json`, `labeling_guide.md`, `model_card_template.md`, `local_network_allowlist.md`) trong [AI/Discuss](AI/Discuss/README.md) và [AI/Documents](AI/Documents/README.md).

### Chưa hoàn thành / Chưa kiểm chứng
- **4 mô hình AI (`DSC-AI-01/02`, `DOC-AI-01/02`):** **`CHƯA ĐẠT / chưa có dữ liệu & model huấn luyện thật`** (`G0: chưa chốt`, `G1–G4: chưa đạt`). Chưa có dataset đã duyệt, checkpoint hay số liệu đo thực nghiệm.
- **Cơ sở dữ liệu & hạ tầng:** **chưa kiểm chứng** MySQL, PostgreSQL, SQL Server hay Docker (toàn bộ kiểm thử tích hợp hiện chạy trên SQLite `:memory:`).
- **Tệp & thời gian thực:** chưa có PDF/OCR binary cục bộ; chưa có WebSocket/Reverb (hiện dùng polling JSON opt-in); chưa có tác vụ xóa vật lý sau `pending_purge`; chưa có chính sách phân quyền liên đơn vị; một số mặc định chính sách chờ chốt G0 (xem `Modules/*/CUSTOMIZATION.md`).

## Chạy với ERP.Core

1. Chuẩn bị bản sao phát triển của lõi có PHP 8.4, Laravel 13, dependency, khóa ứng dụng và cơ sở dữ liệu thử nghiệm. Đọc `CUSTOMIZATION_GUIDE.md`, `AI_REQUIREMENTS_STANDARD.md` và `STUDENT_EXAMPLES.md` tại thư mục lõi. Các liên kết đến tài liệu chung trong `REQUIREMENTS.md` được bố trí theo cây thư mục sau khi tích hợp.
2. Sao lưu database và `storage/app/private` trước khi cập nhật. Mở bản Git của dự án (có `.git`), thay đường dẫn dưới đây bằng thư mục có `artisan`. Lệnh kiểm tra liệt kê các tệp sẽ thay đổi. Chỉ dùng `--apply` khi đã xem xong.

```powershell
$core = 'C:\workspace\ERP-Local\PrivateCore\Runtime'
php sync-erp.php $core --check
php sync-erp.php $core --apply
```

Nếu PHP chưa có trong PATH và dùng bố trí máy hiện tại, thay `php` bằng `..\php\php.exe`. Tắt cache cấu hình của bản phát triển trước khi chạy.

### Bộ kiểm thử

- **Độc lập (không cần DB/ERP.Core — chạy trên CI):**
  - `php tests/sync.php` — kiểm tra đồng bộ trong thư mục tạm.
- **6 bộ kiểm thử tích hợp cục bộ (cần bản ERP.Core riêng, chạy trên SQLite `:memory:`):**
  1. `php tests/check.php $core` — luồng cơ bản hai phân hệ.
  2. `php tests/hardening.php $core` — ràng buộc schema, index/FK và rollback P1.1.
  3. `php tests/documents_core.php $core` — D1..D5 (hợp đồng, ACL kế thừa, move confirm, thùng rác/retention, `row_version`, `RenderText`).
  4. `php tests/discuss_core.php $core` — S1..S5 (`documents_ref`, thu hồi file, tắt nhắc/thông báo lưu trữ, `row_version`, `scope=all`).
  5. `php tests/documents_extended.php $core` — E1..E4 (Safe Markdown, DOCX, share links, metadata, role ACL/contributor, LIKE escaping, audit).
  6. `php tests/discuss_extended.php $core` — C1..C4 (`ChannelAccessService`, `moderator`, notifications center, polling JSON, `sha256`, LIKE escaping, audit).
  7. `php tests/ai_demo.php $core` — mẫu tự sửa, nguồn trích dẫn, hàng đợi, kiểm tra quyền, chống lặp và duyệt đề xuất.

3. Trong thư mục lõi, kiểm tra migration đang chờ bằng `php artisan migrate:status`. Chạy `php artisan migrate` trên database phát triển và `php artisan permission:cache-reset`. Bật hai module, cấp quyền `access Discuss` và `access Documents` cho tài khoản thử tương ứng theo hướng dẫn của lõi.
4. Tại repo Git, chạy `php tools/serve-erp.php $core` để đồng bộ, mở web trên [cổng 8080](http://127.0.0.1:8080) và khởi động worker. Đăng nhập rồi mở [Discuss](http://127.0.0.1:8080/modules/discuss) hoặc [Documents](http://127.0.0.1:8080/modules/documents). Nhấn `Ctrl+C` để dừng. Tùy chọn `--migrate` chạy thêm migration và đặt lại cache quyền một lần trước khi mở web.

### Khi làm việc với Git

- Xem đường dẫn, nhánh và commit ở dòng `[Git]`. Công cụ đọc cả tệp đã lưu chưa commit trong hai module. Mã từ GitHub chỉ có hiệu lực sau khi bạn cập nhật nhánh trên máy. Công cụ không tự pull, chuyển nhánh, commit hoặc push.
- Trong khi web chạy, sau hai lần quét liên tiếp có cùng nội dung, tệp thay đổi được chép sang ERP.Core. Khi thấy thông báo hoàn tất, tải lại trang. Khi mã PHP ngoài Blade thay đổi, worker nhận lệnh khởi động lại sau khi hoàn tất công việc hiện tại. Worker cần dùng chung cache với lệnh Artisan, ví dụ `CACHE_STORE=database`.
- Tắt máy chủ trước khi đổi nhánh hoặc cập nhật các migration. Khi lưu mã, công cụ không tự nâng cấp database. Nếu ERP.Core có chỉnh sửa riêng, hãy so sánh và giữ lại phần cần thiết trong repo trước khi khôi phục tệp đích. Không xoá `storage/app/dd-sync.json` để xử lý xung đột.

## Quy ước

- Chỉ sửa trong phạm vi phân hệ/công việc được phân công. Công cụ đồng bộ một chiều không xóa tệp cũ. Khi đổi tên cần kiểm tra thủ công. Không chạy đồng thời công cụ đồng bộ của bản cũ và bản này trên cùng một lõi.
- Các bản HTML trong `prototypes/` lưu dữ liệu riêng trong trình duyệt. Chúng không ghi vào database Laravel.
- Không đưa bản lõi, mật khẩu, dữ liệu cá nhân, tệp người dùng hay trọng số mô hình lên repo. Mở pull request để nhóm xem xét trước khi tích hợp.
