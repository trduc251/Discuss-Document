# HANDOFF.md — Tài liệu bàn giao & Kịch bản Demo 10 phút

- **Repository chính thức duy nhất:** `C:\workspace\ERP-Local\Discuss-Document`
- **Nhánh làm việc:** `integration/fullstack-upgrade` (tách từ `feature/discuss-core-completion @ 249d59c`, không push/merge GitHub)
- **Runtime ERP.Core:** `C:\workspace\ERP-Local\PrivateCore\Runtime`
- **Bản sao lưu gốc đã xác minh:** `C:\workspace\ERP-Local\backup-fullstack-20261231` (`PRAGMA integrity_check=ok`, `users=48`, `system_modules=24`, `dsc_channels=3`)
- **Thư mục nguồn ban đầu (giữ nguyên không xóa):** `c:\Users\LE THANH TU\Downloads\Discuss-Document-main (1)\Discuss-Document-main`

## 1. Cấu hình AI Offline trong `PrivateCore\Runtime\.env`
Các biến môi trường cục bộ đã được bổ sung (dùng dấu `/` để tương thích Dotenv trên Windows):
- `DOCUMENTS_AI_PYTHON="<path-to-python.exe>"`
- `DOCUMENTS_AI_SCRIPT="C:/workspace/ERP-Local/Discuss-Document/AI/Documents/infer.py"`
- `DISCUSS_AI_ENGINE=model`
- `DISCUSS_AI_PYTHON="<path-to-python.exe>"`
- `DISCUSS_AI_SCRIPT="C:/workspace/ERP-Local/Discuss-Document/AI/Discuss/infer.py"`

## 2. Tái tạo Checkpoints AI trên máy mới (100% offline, ~25 giây mỗi module)
```powershell
cd C:\workspace\ERP-Local\Discuss-Document\AI\Documents
python doc_ai_01/dataset.py; python doc_ai_01/train.py; python doc_ai_01/evaluate.py
python doc_ai_02/dataset.py; python doc_ai_02/train.py; python doc_ai_02/evaluate.py
python tests/test_ai_integration.py

cd C:\workspace\ERP-Local\Discuss-Document\AI\Discuss
python dsc_ai_01/dataset.py; python dsc_ai_01/train.py; python dsc_ai_01/evaluate.py
python dsc_ai_02/dataset.py; python dsc_ai_02/train.py; python dsc_ai_02/evaluate.py
python tests/test_ai_integration.py
```

## 3. Khởi chạy Demo trên Localhost
Cách nhanh: chạy `C:\workspace\ERP-Local\04-Chay-Discuss-Documents.cmd` (hoặc hai terminal PowerShell):
```powershell
# Terminal 1 — Web server
Set-Location C:\workspace\ERP-Local\PrivateCore\Runtime
& C:\workspace\ERP-Local\php\php.exe artisan serve --host=127.0.0.1 --port=8080

# Terminal 2 — Queue Worker (xử lý RenderText, DOC-AI-01/02, DSC-AI-01/02)
Set-Location C:\workspace\ERP-Local\PrivateCore\Runtime
& C:\workspace\ERP-Local\php\php.exe artisan queue:work --queue=documents,examples,default --sleep=1 --tries=2
```
Mở `http://127.0.0.1:8080` và đăng nhập bằng tài khoản được liệt kê trong `PrivateCore\Runtime\STUDENT_ACCOUNTS.md` (ví dụ `sv.discuss.01@erp.test` / `sv.discuss.02@erp.test` cho Discuss, `sv.documents.01@erp.test` / `sv.documents.02@erp.test` cho Documents — không ghi mật khẩu vào Git).

## 4. Kịch bản Demo 10 phút
1. **Phút 0–1 (Launcher & Auth):** Mở `http://127.0.0.1:8080`, chứng minh khách chưa đăng nhập truy cập `/modules/discuss` hoặc `/modules/documents` đều redirect về `/login` (0 rò rỉ dữ liệu).
2. **Phút 1–4 (Discuss — `DSC-MF-01..05`):**
   - Đăng nhập `sv.discuss.01@erp.test`, tạo kênh riêng & mời `sv.discuss.02@erp.test`.
   - Gửi tin kèm `@mention`, trả lời theo luồng, đính kèm tệp TXT/PNG, sửa tin để xem lịch sử revision.
   - Mở trình duyệt thứ 2 (`sv.discuss.02@erp.test`) kiểm tra thông báo, tìm kiếm, tải tệp; sau đó gỡ thành viên để chứng minh mất quyền ngay lập tức (`404`).
3. **Phút 4–5 (Discuss Offline AI — `DSC-AI-01/02`):**
   - Gửi chuỗi hội thoại có giao việc + hạn `16h ngày mai` + cam kết `Mình nhận ...` + câu hỏi không phải cam kết.
   - Bấm mở AI của luồng → xác nhận hiển thị nhãn **AI tự huấn luyện · Offline**, trích dẫn đúng `message_ids`, `owner_id`, chuẩn hóa ngày giờ `Asia/Ho_Chi_Minh`, chấp nhận/từ chối đề xuất.
4. **Phút 5–8 (Documents — `DOC-MF-01..05`):**
   - Đăng nhập `sv.documents.01@erp.test`, tạo cây thư mục `Tài chính / Hóa đơn 2026`.
   - Upload file Markdown có chứa `<script>alert(1)</script>` và ảnh ngoài → chứng minh `SafeMarkdownRenderer` chặn XSS & `<img>` tracker, xem tab **Văn bản đánh số dòng**.
   - Tải phiên bản V2 → mở tab **So sánh Diff**; tạo **Share Link** (chỉ hiện token 1 lần); bật **Retention Hold** và đưa vào thùng rác.
5. **Phút 8–10 (Documents Offline AI — `DOC-AI-01/02` & Chốt):**
   - Ở tab **AI Phân loại**, chạy `DOC-AI-01` → queue worker gọi `AI/Documents/infer.py`, hiển thị loại `invoice`, độ tin cậy hiệu chuẩn, dòng dẫn chứng `#src-line-N`; chấp nhận không làm thay đổi ACL và không mất đề xuất `DOC-AI-02`.
   - Ở tab **AI Metadata**, chạy `DOC-AI-02` → xem JSON typed metadata trích xuất có dòng nguồn & lưu bản nháp / xác nhận thủ công.

## 5. Khôi phục khẩn cấp (nếu cần)
1. Dừng web server và queue worker.
2. Chép `C:\workspace\ERP-Local\backup-fullstack-20261231\runtime-db\database.sqlite` đè lại `PrivateCore\Runtime\database\database.sqlite` và chép lại `runtime-storage\private\*` nếu cần.
