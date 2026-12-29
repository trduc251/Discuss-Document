# Kiểm tra Documents

Đọc [yêu cầu](../../Modules/Documents/REQUIREMENTS.md) và [phạm vi](../../Modules/Documents/CUSTOMIZATION.md). Tệp [huong-dan-goc.txt](huong-dan-goc.txt) lưu hướng dẫn cũ trước khi chuyển thư mục.

> **Phạm vi kiểm thử:** Các kịch bản bên dưới bao phủ luồng cơ bản (`DOC-MF-01..05`), các luồng D1..D5 đã có trên nền `164ee4d` và các tính năng nâng cao E1..E4 trên nhánh `feat/full-baseline` (xác minh tự động cuối cùng qua `tests/documents_core.php` và `tests/documents_extended.php` trên SQLite `:memory:`). Chưa có PDF/OCR binary, chưa có xóa vật lý sau `pending_purge`, chưa kiểm chứng MySQL/PostgreSQL/SQL Server/Docker và chưa có mô hình AI huấn luyện thật (`DOC-AI-01/02`).

## A. Luồng cơ bản (Core)

1. Tạo hai cấp thư mục và tải TXT hoặc Markdown UTF-8. Chạy worker, tải lại trang và kiểm tra bản xem trước.
2. Thêm phiên bản mới, mở phiên bản trước rồi chọn lại phiên bản hiện hành.
3. Chia sẻ cho tài khoản thứ hai. Kiểm tra tải tệp trước và sau thu hồi quyền.
4. Lưu trữ rồi khôi phục. Quyền chia sẻ cũ không được tự khôi phục.

## B. Kịch bản QA thủ công bổ sung (D1..D5 & E1..E4)

5. **Chia sẻ thư mục & kế thừa ACL (`POST /modules/documents/folders/access`, `scope=shared`):**
   - Chủ thư mục cấp quyền cho tài khoản thứ hai ở cấp thư mục cha. Kiểm tra tài khoản thứ hai nhìn thấy thư mục và các tài liệu `visibility=inherit` ở `scope=shared` (chỉ đọc).
   - Đặt tài liệu sang `visibility=restricted` (hoặc đặt thư mục con `inherit_acl=false`): kiểm tra quyền kế thừa không còn áp dụng ngoài phạm vi được phép.
   - Thu hồi quyền trên thư mục và xác nhận quyền truy cập/tải mất hiệu lực ngay ở cả danh sách, tìm kiếm, xem trước và Discuss `documents_ref`.
6. **Xác nhận mở rộng ACL khi di chuyển (`POST /modules/documents/move`):**
   - Thử di chuyển thư mục vào chính nó hoặc thư mục con → phải bị chặn (`DOC-AC-01`).
   - Di chuyển tài liệu hoặc thư mục sang thư mục đích có tập quyền hiệu lực rộng hơn (xét đủ cặp `(subject_type, subject_id, action)`) mà không gửi `confirm_acl=1` → server yêu cầu xác nhận. Gửi kèm `confirm_acl=1` → di chuyển thành công và ghi audit `before_state`/`after_state`.
7. **Thùng rác, khôi phục, đề nghị xóa & giữ lưu trữ (`/trash`, `/restore`, `/purge-request`, `/retention`):**
   - Đưa tài liệu vào thùng rác (`scope=trash`): kiểm tra quyền trực tiếp & share link bị thu hồi, tài liệu không còn mở được qua link cũ hay `DocumentAccessContract`.
   - Khôi phục tài liệu từ `trashed` về `active`: kiểm tra quyền trực tiếp và share link cũ **không** tự khôi phục.
   - Bật giữ lưu trữ (`retention_hold=true` kèm `reason`), sau đó thử gửi `/purge-request` trên tài liệu trong thùng rác → phải bị chặn **`409`**. Tắt `retention_hold` (kèm `reason`) rồi gửi lại `/purge-request` → chuyển `pending_purge` (chưa xóa vật lý file hay dòng dữ liệu).
8. **Liên kết chia sẻ có băm token (`/share-links`, `/share-links/revoke`, `GET /modules/documents/s/{token}`):**
   - Chủ sở hữu tạo share link: kiểm tra URL chứa token gốc **chỉ hiển thị một lần** qua flash session; kiểm tra trong DB chỉ lưu `token_hash` (SHA-256) và nhật ký audit không ghi token gốc.
   - Mở `/modules/documents/s/{token}` khi link hợp lệ: xem thông tin/preview an toàn; thử `?download=1` khi link **chỉ** cho phép `view` → bị từ chối; khi có `download` → tải về kèm header `Cache-Control: private, no-store` và `X-Content-Type-Options: nosniff`.
   - Kiểm tra token sai/không tồn tại trả **`404`**; link đã thu hồi (`revoked_at`), hết hạn (`expires_at`), hoặc tài liệu không còn `active` (vd đã `archived`/`trashed`) trả **`410 Gone`** và không lộ tiêu đề tài liệu.
9. **Xem trước an toàn: Safe Markdown (`.md`), Plain Text (`.txt`) & DOCX thuần PHP (`.docx`):**
   - Tải `.md` chứa `<script>alert(1)</script>`, thuộc tính `onerror=`, link `javascript:`/`data:` và ảnh ngoài `![tracker](https://example.com/pixel.png)`: xác nhận bản xem trước render formatting Markdown nhưng loại bỏ XSS và **thay ảnh ngoài thành cảnh báo văn bản** (không phát sinh egress tracking pixel theo `LOCAL-02`).
   - Tải `.txt` chứa `<script>bad()</script>`: xác nhận hiển thị trong `<pre>` đã escape, không render HTML thô.
   - Tải `.docx` hợp lệ (có `word/document.xml` và `[Content_Types].xml`) → chạy worker `RenderText` → trích văn bản bình thường; kiểm tra `.docm` (có macro), file giả đổi đuôi sang `.docx`, file có DTD/XXE hoặc `word/document.xml` giải nén vượt 5 MB đều bị từ chối an toàn.
   - Kiểm tra tệp chỉ có khoảng trắng hoặc ký tự thay thế `U+FFFD`/điều khiển: `RenderText` chuyển `processing` khi bắt đầu và gắn cảnh báo `"cần đối chiếu/OCR"`.
10. **Metadata Schemas & Values (`POST /modules/documents/metadata/schemas`, `POST /modules/documents/metadata/values`):**
    - Tạo schema với các trường `string`, `number`, `date`, `boolean`, `list` (gồm cả `required`). Thử nhập sai kiểu dữ liệu (vd chữ vào `number`, ngày sai định dạng) → bị từ chối.
    - Chủ sở hữu lưu giá trị metadata hợp lệ cho một phiên bản cụ thể (`status = confirmed`) và kiểm tra cập nhật không tạo dòng trùng (`uq_doc_meta_ver_sch_fld`).
    - Mở bằng tài khoản người xem có quyền `view`: chỉ thấy metadata `confirmed`, không thấy biểu mẫu sửa; mở bằng tài khoản không có quyền xem → bị chặn.
11. **Phân quyền theo role (`subject_type=role`) & Người đóng góp (`upload`):**
    - Cấp quyền theo tên role hợp lệ trong bảng `roles` (vd `upload` hoặc `view`/`download`).
    - Đăng nhập tài khoản thuộc role có quyền `upload`: xác nhận tải được **phiên bản mới** lên tài liệu `active` đang tồn tại, nhưng bị chặn khi thử `trash`, `restore`, `archive`, `move`, `share`, quản lý share link hoặc sửa metadata.
12. **Khóa lạc quan `row_version` (`409 Conflict`) & upload đồng thời:**
    - Mở cùng một tài liệu trên hai tab; ở tab 1 thực hiện thao tác thay đổi (`selectVersion`, `upload`, `share`, `move`, `archive`, `trash`, `restore`, `purgeRequest`, `retention`, metadata). Gửi form cũ từ tab 2 mang `row_version` cũ → phải trả `409`.
    - Hai yêu cầu tải phiên bản mới đồng thời trùng số version → xử lý thành `409`, không ghi đè bản hiện hành.
13. **Escape wildcard `LIKE` & Nhật ký kiểm toán (Audit Log):**
    - Tìm kiếm chuỗi chứa `%`, `_`, `!`: xác nhận không khớp nhầm tiêu đề tài liệu khác.
    - Chủ sở hữu mở mục `<details>` **Nhật ký kiểm toán**, kiểm tra tối đa 30 dòng `doc_audit_logs` mới nhất (không chứa plaintext share-link token). Tài khoản `viewer` hoặc `contributor` không thấy mục này.

## C. Kiểm thử tự động liên quan

- Cần ERP.Core riêng (SQLite `:memory:`): `tests/check.php`, `tests/hardening.php`, `tests/documents_core.php`, `tests/documents_extended.php`.
- Kiểm tra tự động trên GitHub runner (không cần ERP.Core): `.github/workflows/ci.yml` (`php -l`, validate JSON, `tests/sync.php`, kiểm tra ranh giới Discuss).
