# KỊCH BẢN DEMO BẢO VỆ — MODULE DOCUMENTS (7–10 PHÚT)

- **Tài khoản chuẩn bị:** 2 cửa sổ (`sv.documents.01@erp.test` và `sv.documents.02@erp.test`).
- **Điểm nhấn đặc biệt:** `workspace.blade.php` thuần HTML5 + CSS (`0 <script>`, `0 <svg>`).

| Thời gian | Bước trình diễn | Thao tác thực tế | Điểm nhấn cần nói với Hội đồng |
| :---: | --- | --- | --- |
| **0:00–1:00** | 1. Đăng nhập & Giao diện | Mở `/modules/documents`, bật/tắt **Sáng/Tối**, thu gọn Sidebar, chuyển **List ↔ Grid View**. | Thiết kế thuần HTML5/CSS (`0 <script>`, `0 <svg>`); `overflowX=false` trên cả 5 viewport. |
| **1:00–2:30** | 2. Thư mục, Upload đa tệp & Quota | Tạo thư mục đa cấp → kéo thả 2 tệp (`.md` + `.txt`) → chỉ vào thanh **Dung lượng (Quota)** ở sidebar. | Giao dịch `lockForUpdate()` trên `doc_user_quotas` (100 MB, cảnh báo ≥80%), `hash_file('sha256')` streaming, `DOCX` chặn XXE/zip bomb. |
| **2:30–4:00** | 3. Xem trước an toàn, Version & Diff | Mở tệp Markdown (lọc XSS) → tải phiên bản V2 → chuyển tab **So sánh Diff** & **Văn bản đánh số dòng**. | `{!! !!}` allowlist đúng `["$renderedCompare", "$renderedPreview"]`; truy vết dòng nguồn. |
| **4:00–5:30** | 4. Tag tự do, Lọc nâng cao & Bulk | Vào tab **Quản lý** gắn `ke-toan, quy-4` → mở **Bộ lọc nâng cao** lọc theo tag/định dạng/nội dung → tick 2 tài liệu thực hiện **Thao tác hàng loạt**. | `doc_tags`/`doc_document_tag`, Bulk thuần HTML5 (`form="doc-bulk-form"`), ACL kiểm từng doc ở backend. |
| **5:30–7:00** | 5. Chia sẻ & Link mật khẩu | Cấp quyền Viewer cho tk 02 → tạo **Share Link có mật khẩu** → mở ở tk 02 → thấy form khóa (không lộ nội dung) → nhập sai báo lỗi → nhập đúng xem được và tăng `access_count`. | Chỉ lưu `SHA-256(token)` & `Hash::make(password)`; URL hiển thị 1 lần; Rate limit **20 route** trả HTTP `429`. |
| **7:00–8:30** | 6. AI Documents & Human-in-the-loop | Mở tab **AI Phân loại** & trang `/modules/documents/ai/{id}` (smart JSON polling, không reload toàn trang) → sửa nhãn AI đề xuất & áp dụng. | `DOC-AI-01` blind OOD **`0.1087 → 1.0000` (42/42)**; `DOC-AI-02` OOD recall **`69.23% → 92.31%`**, `FP=0`; `0` import mạng. |
| **8:30–9:30** | 7. Vòng đời, Thùng rác & Audit | Mở tab **Nhật ký** (chỉ chủ sở hữu xem) → đưa tệp vào thùng rác → khôi phục hoặc giải thích Retention Hold & `purge`. | Soft delete an toàn, hoàn trả quota khi `purge`, audit log đầy đủ. |
