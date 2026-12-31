# DEMO_SCRIPT.md — Kịch bản trình diễn bảo vệ đồ án (Discuss & Documents)

- **Địa chỉ truy cập:** `http://127.0.0.1:8080/login`
- **Tài khoản thử nghiệm:** Tra cứu email & mật khẩu trong `PrivateCore/Runtime/STUDENT_ACCOUNTS.md` (file mật khẩu riêng nằm tại `storage/app/private/training-students/student_accounts.md` — **không in mật khẩu vào tài liệu này**).
  - Discuss: `sv.discuss.01@erp.test` (Chủ kênh) & `sv.discuss.02@erp.test` (Thành viên / Điều phối)
  - Documents: `sv.documents.01@erp.test` (Chủ sở hữu) & `sv.documents.02@erp.test` (Viewer / Editor)

---

## Phần 1 — Giới thiệu & Ranh giới kiến trúc (1 phút)
1. Mở `http://127.0.0.1:8080/login`, đăng nhập **2 cửa sổ trình duyệt ẩn danh** riêng biệt cho 2 tài khoản `sv.discuss.01` và `sv.discuss.02`.
2. Chỉ ra 2 module **Discuss** và **Documents** tách biệt hoàn toàn quyền (`access Discuss` chỉ thấy Discuss; `access Documents` chỉ thấy Documents) và chỉ kết nối duy nhất qua `DocumentAccessContract`.

## Phần 2 — Trình diễn Discuss thời gian thực (4 phút)
1. **Kênh & phân quyền:**
   - Ở cửa sổ 1 (`sv.discuss.01`), nhấn **`＋`** tạo kênh công khai hoặc riêng tư; nhấn **Khám phá** ở cửa sổ 2 (`sv.discuss.02`) để tham gia kênh công khai.
   - Mở tab **Thành viên**: chỉ vào **chấm xanh Trực tuyến / xám Ngoại tuyến** (heartbeat 45s). Thử **Cấp điều phối** (Moderator).
2. **Realtime không reload, Emoji, Ghim & Typing:**
   - Bật checkbox **`Tự làm mới`** ở cửa sổ 2.
   - Gõ tin nhắn ở cửa sổ 1 → cửa sổ 2 thấy trạng thái **`đang nhập tin nhắn…`** rồi nhận tin nhắn sau ~1.8–2.3s **không cần F5**.
   - Bấm **`☺+`** thả cảm xúc **`🔥`** → đồng bộ live sang cửa sổ 2.
   - Bấm **`Ghim`** → pill **`📌 1 đã ghim`** hiện trên header ở cả 2 cửa sổ; mở tab **Ghim** để xem & nhảy về tin gốc.
3. **Reply, `@mention`, Sửa/Thu hồi, Đính kèm & Tìm kiếm:**
   - Nhấn **`Trả lời`**, gõ `@` để đề cập người dùng, đính kèm ảnh PNG → thumbnail xem trước trực tiếp.
   - Bấm **`Sửa`** → kiểm tra tab **`Lịch sử`** (lưu diff phiên bản).
   - Mở thanh **`Tìm kiếm`** tìm từ khóa tiếng Việt có/không dấu.
4. **AI Discuss (`DSC-AI-01` & `DSC-AI-02`):**
   - Nhấn **`✦ Tóm tắt kênh và tìm việc cần làm`** (hoặc **`Thử AI với hội thoại mẫu`**) → chỉ rõ chạy **100% offline** bằng Python checkpoint SHA-256, tách riêng Quyết định / Còn mở / Hành động + hạn chót tiếng Việt.
5. **UI/UX:** Thử nút thu gọn thanh bên **`[◧]`** và đổi theme **Sáng / Tối**.

## Phần 3 — Trình diễn Documents an toàn (4 phút)
1. Mở 2 cửa sổ khác cho `sv.documents.01@erp.test` (Owner) và `sv.documents.02@erp.test` (Viewer/Editor).
2. **Zero-`<script>` & Zero-`<svg>`:** Nhấn F12 → Console kiểm tra không lỗi; xem Page Source chỉ rõ **0 thẻ `<script>`, 0 thẻ `<svg>`** nhưng vẫn có đủ **Collapsible Sidebar (`[◧]`), Dark/Light Mode, Grid/List View, Context Menu `⋯`, Tab Inspector 3×2**.
3. **Upload đa tệp & Dropzone:**
   - Mở **`Tải lên tài liệu (1 hoặc nhiều tệp)`**, kéo thả 2 file (`.md` + `.txt`) vào khung nét đứt.
   - Chuyển đổi giữa **Danh sách (`☰`)** và **Lưới (`⊞`)**.
   - Nhấn ngôi sao **`☆`** để thêm vào mục **Yêu thích** và kiểm tra mục **Gần đây**.
4. **Xem trước an toàn & Phiên bản:**
   - Mở file Markdown (lọc XSS, chặn ảnh tracker) và file TXT (`<pre>` trần).
   - Sang tab **Phiên bản** → tải bản V2 → nhấn **So sánh Diff**.
5. **Chia sẻ, Sao chép, Thu hồi & Audit Log:**
   - Sang tab **Chia sẻ**, chọn mẫu **`Viewer (Chỉ xem & tải)`** cho `sv.documents.02`.
   - Bên `sv.documents.02`, mở tài liệu, thử nhấn **`⋯` → `Sao chép bản riêng`** (xác minh bản sao độc lập không kế thừa quyền cũ), và kiểm tra tab **Nhật ký** (không thấy log của chủ sở hữu).
   - Quay lại `sv.documents.01`, bấm **Thu hồi** → `sv.documents.02` reload bị chặn ngay **HTTP 404**.
6. **AI Documents (`DOC-AI-01` & `DOC-AI-02`) qua Queue Worker:**
   - Mở tab **AI Phân loại** & **AI Metadata** → nhấn chạy → Queue Worker nền xử lý (~1.2s) trả về đề xuất có truy vết dòng nguồn & nút Chấp nhận/Từ chối (Human-in-the-loop).

## Phần 4 — Minh bạch kỹ thuật & kết luận (1 phút)
- Mở `AI_EVALUATION.md` và `PERFORMANCE_REPORT.md` chủ động trình bày:
  1. Phát hiện trung thực về **`DOC-AI-01` (`Macro-F1=1.0` trên synthetic nhưng `0.1087` trên OOD văn bản tự do)**.
  2. Trạng thái **Adaptive Polling + sẵn sàng Reverb** khi triển khai production.
  3. Điểm nghẽn tuyến tính của PHP built-in server trên Windows (~3.3 req/s) & giải pháp Nginx + PHP-FPM/Octane.
