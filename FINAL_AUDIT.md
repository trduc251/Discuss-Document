# FINAL_AUDIT.md — Nghiệm thu toàn diện dự án Discuss & Documents

- **Ngày audit:** 31/12/2026
- **Repository duy nhất:** `C:\workspace\ERP-Local\Discuss-Document`
- **Nhánh Git:** `integration/fullstack-upgrade`
- **ERP.Core Runtime:** `C:\workspace\ERP-Local\PrivateCore\Runtime` (Laravel 13, PHP 8.4.29, SQLite)
- **Bản sao lưu an toàn gần nhất:** `C:\workspace\ERP-Local\backup-phase12-20261231\database.sqlite` (`PRAGMA integrity_check=ok`, `users=48`, SHA-256 `2CE64082DF5CFD4BC61A997E13EF16FD9BE45E6AAEA8DF9C58F1EA57D23A4EC0`)

## 1. Tổng quan kiến trúc hai module độc lập

Hệ thống gồm 2 module Laravel (`nwidart/laravel-modules`) hoàn toàn độc lập về nghiệp vụ và dữ liệu:

- **`Modules/Discuss`:** Giao tiếp nội bộ thời gian thực (kênh công khai, riêng tư, DM 1-1, vai trò Owner/Moderator/Member, chuyển quyền sở hữu, luồng trả lời, đề cập `@mention`, phản ứng cảm xúc emoji, ghim tin nhắn, trạng thái Online/Offline, đang nhập, sửa/thu hồi có lịch sử phiên bản, tệp đính kèm & xem trước ảnh/PDF, tìm kiếm tiếng Việt, thông báo/tắt nhắc, AI offline `DSC-AI-01` & `DSC-AI-02`).
- **`Modules/Documents`:** Quản lý kho tài liệu an toàn (cây thư mục lồng nhau & ACL, upload đơn/nhiều tệp & vùng kéo-thả HTML5 thuần, đổi tên/di chuyển/sao chép bản riêng, xem trước Markdown/TXT/DOCX chống XSS, lọc & tìm kiếm, chế độ Danh sách & Lưới, Yêu thích & Gần đây, Thùng rác/Khôi phục/Lưu trữ/Retention Hold/Xóa vĩnh viễn, lịch sử phiên bản & Diff, chia sẻ User/Role theo mẫu Viewer/Editor & Share Link, nhật ký kiểm toán bất biến, AI offline `DOC-AI-01` & `DOC-AI-02` chạy qua Queue Worker).
- **Ranh giới module (đã kiểm chứng tự động):**
  - `BOUNDARY_DSC: []` — không có `doc_` hay `Modules\Documents\Models\` trong `Modules/Discuss/**`; chỉ tham chiếu duy nhất qua `Modules\Documents\Contracts\DocumentAccessContract`.
  - `BOUNDARY_DOC: []` — không có `dsc_` hay `Modules\Discuss\` trong `Modules/Documents/**`.

## 2. Tuân thủ bảo mật & ràng buộc kỹ thuật

| Hạng mục | Kết quả kiểm tra tự động |
| --- | --- |
| DOM sinks nguy hiểm (`innerHTML`, `outerHTML`, `insertAdjacentHTML`, `document.write`) trong `Modules/Discuss/Resources` | **0 vi phạm** (`DOM_SINKS: []`) |
| `{!! !!}` trong `Modules/Documents/Resources/views/workspace.blade.php` | **Đúng allowlist:** `['$renderedCompare', '$renderedPreview']` |
| `{!! !!}` trong `Modules/Documents/Resources/views/partials/*.blade.php` | **0 vi phạm** (`DOC_PARTIALS_UNESCAPED: []`) |
| Thẻ `<script>` và `<svg>` trong HTML render của `/modules/documents` (List, Grid, Preview) | **0 `<script>`, 0 `<svg>`** (kiểm chứng trực tiếp trên Chrome thật) |
| Bản xem trước TXT/DOCX | Thẻ `<pre>` trần, escape HTML đầy đủ |
| Nhật ký kiểm toán chủ sở hữu (Documents) | Ẩn hoàn toàn với Viewer/non-owner, tiêu đề chính xác `Nhật ký kiểm toán (chỉ chủ sở hữu)` |
| Hardened `$fillable` & `AuditLog` bất biến | `hardening.php`: **PASS 51/51** |
| Tài khoản & mật khẩu | Không lộ mật khẩu/API key trong mã nguồn, tài liệu hay Git |

## 3. Hạn chế thực tế & trung thực khi nghiệm thu

1. **Laravel Reverb chưa được cài đặt:** `PrivateCore\Runtime\composer.json` không chứa `laravel/reverb`, chưa có `config/broadcasting.php`. Discuss đang chạy ổn định bằng **Adaptive Polling** (`DISCUSS_REALTIME_DRIVER=polling`, độ trễ đo thực tế ~`2.1–2.4s`, tự kết nối lại & backfill 0 trùng lặp) kèm sẵn các Broadcast Event (`MessageCreated`, `MessageUpdated`, `ChannelUpdated`, `MembershipChanged`, `NotificationCreated`) và `Routes/channels.php` để sẵn sàng chuyển sang Reverb khi triển khai production.
2. **Dữ liệu AI là dữ liệu tổng hợp (synthetic):** Cả 4 model đều huấn luyện 100% offline từ bộ sinh dữ liệu tiếng Việt trong `AI/`. Đặc biệt **`DOC-AI-01` đạt Macro-F1 = 1.0 trên test tổng hợp nhưng giảm xuống Macro-F1 = 0.1087 trên văn bản tự do OOD** (tự động từ chối về `unknown` trên 34/36 văn bản). Chi tiết tại [AI_EVALUATION.md](file:///C:/workspace/ERP-Local/Discuss-Document/AI_EVALUATION.md).
3. **Môi trường load test là PHP built-in server trên Windows:** Đơn tiến trình (~`3.3 req/s`), do đó khi chạy đồng thời 10–25+ người dùng độ trễ tăng tuyến tính. Production cần Nginx + PHP-FPM / Octane + PostgreSQL/MySQL + Redis + Reverb.
4. **Cơ sở dữ liệu kiểm chứng:** Mới kiểm chứng toàn diện trên SQLite (`database.sqlite` + `:memory:`); chưa chạy trực tiếp trên MySQL/PostgreSQL do môi trường máy local chỉ có SQLite.
5. **PDF/OCR cục bộ:** Hệ thống chưa tích hợp bộ OCR cục bộ cho file PDF scan (hiển thị cảnh báo minh bạch và vẫn cho tải bản gốc).
