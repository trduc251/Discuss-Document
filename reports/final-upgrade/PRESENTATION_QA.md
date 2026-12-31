# PRESENTATION_QA.md — Ngân hàng Câu hỏi Phản biện Bảo vệ (≥20 câu / Đồ án)

Mọi câu trả lời bám trực tiếp vào mã nguồn thực tế (`upgrade/final-completion`) và số liệu đo được.

---

## PHẦN A — MODULE DISCUSS (20 Câu hỏi & Trả lời)

1. **Module Discuss độc lập với Documents như thế nào?**
   Chỉ giao tiếp qua hợp đồng `Modules\Documents\Contracts\DocumentAccessContract` (4 hàm đọc ACL). Kiểm tra tĩnh xác nhận `BOUNDARY_DSC = 0` (`0` tham chiếu `doc_*` hay `Modules\Documents\Models\*`).
2. **Tại sao người ngoài kênh riêng tư nhận HTTP `404` thay vì `403`?**
   Chống tấn công dò ID kênh (resource enumeration) — kẻ không thuộc kênh không biết kênh có tồn tại hay không.
3. **Làm sao chống gửi trùng tin nhắn khi mạng chập chờn?**
   Mỗi tin mang `client_req_id` (UUID unique per channel) để backend xử lý idempotent; phía client khử trùng theo `id` tin nhắn khi reconnect.
4. **Cơ chế chống ghi đè khi sửa/thu hồi tin nhắn đồng thời?**
   Sử dụng optimistic locking qua `edit_version` (trả HTTP `409 Conflict` nếu lệch phiên bản) và lưu lịch sử trong `dsc_message_revisions`.
5. **Khi chuyển tiếp tin nhắn (Forward), hệ thống kiểm quyền những gì?**
   `MessageService::forward()` kiểm tra: kênh nguồn/đích chưa bị xóa mềm/archived, người dùng là thành viên active của cả hai kênh, tin nhắn chưa bị thu hồi (`409`), kiểm tra `dsc_attachment_revocations` và `DocumentAccessContract::canDownloadVersion()`.
6. **Xóa mềm kênh có thể do Admin thực hiện không?**
   Không. Chỉ **Owner** (`role=owner`), kênh không phải DM, bắt buộc gửi `confirmed=true`, `reason`, và khớp `row_version`. Kênh xóa mềm bị ẩn khỏi sidebar và `SearchService`.
7. **Tại sao chưa dùng Laravel Reverb live mà vẫn dùng Adaptive Polling?**
   `laravel/reverb` chưa có trong `PrivateCore/Runtime/composer.json` và nguyên tắc dự án không tự ý sửa ERP.Core dùng chung. Đã chuẩn bị sẵn `discuss.channel.{id}`, `discuss.presence.{id}`, `discuss.user.{id}` trong `Modules/Discuss/Routes/channels.php` và `REVERB_INTEGRATION_PROPOSAL.md`.
8. **Discuss có dùng `innerHTML` không? Chống XSS kiểu gì?**
   `0` lần gọi `innerHTML|outerHTML|insertAdjacentHTML|document.write|eval(` trong `Modules/Discuss/Resources/assets/js/*` (có unit test khóa trong `tests/js/discuss-upgrade.test.mjs`); mọi DOM dựng qua `el()` và `textContent`.
9. **Lỗi N+1 nào đã được phát hiện và sửa ở Giai đoạn 6?**
   Trong `MessageService::formatCollection()`, `$m->attachments` bị lazy-load N lần (`1/50/200` tin nhắn tốn `6/55/205` queries). Đã thêm `loadMissing('attachments')`, giảm còn **`6/6/6` queries** (**34.2×** ở 200 tin).
10. **Rate limiting của Discuss bảo vệ những thao tác nào?**
    3 named limiters (`discuss-send`, `discuss-upload`, `discuss-search`) gắn trên 5 route gửi tin, forward, upload tệp và tìm kiếm.
11. **`DSC-AI-01` hoạt động bằng thuật toán gì?**
    Mô hình tuyến tính Softmax Salience tự huấn luyện (`AI/Discuss/dsc_ai_01/`), dùng TF-IDF từ/char n-gram, chuẩn hóa viết tắt chat (`normalize_chat_abbrevs()`), vị trí và đồ thị reply, kèm temperature calibration (`ECE = 0.0244`).
12. **Vì sao tỷ lệ trùng skeleton của Discuss AI giảm từ 73.48%/57.76% xuống 0.0%?**
    Đã tách hoàn toàn pool mẫu theo nhóm (template-disjoint split) giữa train và test; audit mù `evaluate_phase16_audit.py` xác nhận `0/83` (`DSC-AI-01`) và `0/114` (`DSC-AI-02`).
13. **`DSC-AI-02` xử lý thế nào khi tin nhắn chỉ là câu hỏi, không phải giao việc?**
    Cơ chế phân cực (`agreed`/`proposed`/`question`) và abstain trả về `status = abstained` (được kiểm chứng trong `tests/discuss_ai_model.php`).
14. **Làm sao đảm bảo AI Discuss không rò rỉ dữ liệu ra Internet?**
    Python 3.15 stdlib thuần, AST guard trong `test_ai_integration.py` (64/64 PASS, `12` file, `0` import mạng), và Docker khai báo mạng `erp_ai_internal` (`internal: true`).
15. **Kết quả F1 cao như `0.9896`/`1.0000` có đáng tin không?**
    Cần trung thực: chỉ số này đo trên tập synthetic rời template và tập OOD stress nhỏ (25/20 ca). Đánh giá trên hội thoại doanh nghiệp thật (`DATA-01`) vẫn là `🔒 BLOCKED` vì chưa có ≥500 mẫu ẩn danh gán nhãn 2 người.
16. **Tính năng Gợi ý trả lời (`ReplySuggestionService`) có gọi LLM ngoài không?**
    Không. Hoạt động hoàn toàn offline trên PHP, kiểm tra ACL thành viên kênh trước khi gợi ý (`404` cho outsider).
17. **Nếu tệp đính kèm bị thu hồi quyền rồi, forward có làm lộ tệp không?**
    Không. `MessageService::forward()` đối chiếu `dsc_attachment_revocations` của người gửi trước khi sao chép tham chiếu tệp.
18. **Cách rollback nếu migration Discuss Giai đoạn 3 gặp sự cố?**
    Migration `2026_12_31_000004_discuss_forward_and_soft_delete.php` có hàm `down()` sạch đã kiểm chứng `up → down → up` trên SQLite `:memory:` với `foreign_key_constraints=true` (`FK=0`).
19. **Kiểm thử tự động của Discuss hiện có bao nhiêu suite?**
    14 suite PHP (bao gồm `discuss_final_upgrade.php` PASS 35 & `discuss_ai_model.php` PASS 26), `19/19` bài test JS (`node --test`), `64/64` bài test Python AI.
20. **Vì sao không dùng kết quả `php -S` để kết luận chịu tải 100 CCU?**
    `php -S` chỉ chạy 1 tiến trình tuần tự (~5.3–6.6 req/s trên Windows dev), gây timeout 5% ở 100 CCU. Triển khai production phải dùng Nginx + PHP-FPM/OPcache + Redis + PostgreSQL (`deploy/docker/`).

---

## PHẦN B — MODULE DOCUMENTS (20 Câu hỏi & Trả lời)

1. **Tại sao `workspace.blade.php` cấm hoàn toàn `<script>` và `<svg>`?**
   Tối thiểu hóa bề mặt tấn công XSS theo kiến trúc Pure-HTML5 + CSS (grid/list, dark mode, collapse sidebar, dropzone, bulk actions đều chạy bằng HTML5/CSS thuần). Mọi bài test `documents_extended` và `documents_phase14_features` đều khóa cứng invariant này.
2. **Làm sao render Markdown đẹp mà vẫn chống XSS?**
   Qua `SafeMarkdownRenderer`, lọc bỏ `script`/`svg`/`iframe`/`on*`/URI nguy hiểm, chặn `<img>` ngoài để tránh tracking pixel. Allowlist `{!! !!}` chỉ chứa đúng `["$renderedCompare", "$renderedPreview"]`.
3. **Cơ chế chống zip bomb & XXE khi upload `.docx`?**
   `DocxTextExtractor.php` stream-read với giới hạn cứng `5 MB` cho `word/document.xml` và `1 MB` cho `[Content_Types].xml`, chặn regex `<!DOCTYPE`/`<!ENTITY`, dùng `LIBXML_NONET`.
4. **Cải tiến PDF trong Giai đoạn 4 là gì?**
   `RenderText.php` xác thực `hash_file('sha256')` streaming, giải nén `/FlateDecode` PHP thuần giới hạn **`256 KB`/stream & `2 MB` tổng**, hỗ trợ mảng `TJ`, gắn cờ `needs_ocr` nếu PDF scan không có text, và có hook Tesseract cục bộ qua config `DOCUMENTS_OCR_BINARY`.
5. **Tại sao cần bảng `doc_user_quotas` và `lockForUpdate()`?**
   Tránh race condition khi người dùng upload hoặc sao chép nhiều tệp đồng thời vượt hạn mức 100 MB. Transaction khóa hàng quota trước khi cộng byte (`assertAndReserve`) và hoàn trả byte khi `purge`.
6. **Vì sao sao chép tài liệu không giữ lại quyền chia sẻ cũ?**
   Để tránh vô tình lộ dữ liệu nhạy cảm cho người từng được chia sẻ ở tài liệu gốc; bản sao luôn là riêng tư của người tạo bản sao và vẫn kiểm tra quota.
7. **Share Link được bảo mật như thế nào?**
   Token 64 hex ký tự chỉ hiển thị 1 lần qua flash session, DB chỉ lưu `SHA-256(token)`. Nếu đặt mật khẩu, DB chỉ lưu `Hash::make(password)`, xác thực bằng `Hash::check()`, khóa preview/download cho tới khi mở khóa qua session, ghi audit thất bại/thành công và tăng `access_count`.
8. **Bulk Actions thuần HTML5 hoạt động ra sao khi không có JavaScript?**
   Toolbar khai báo `<form id="doc-bulk-form" method="post" action="/modules/documents/bulk">@csrf`, còn mỗi dòng/thẻ có `<input type="checkbox" name="document_ids[]" value="{{ $doc->id }}" form="doc-bulk-form">`. Backend kiểm ACL **từng tài liệu** (bỏ qua doc người khác).
9. **Rate Limiting Documents có bao nhiêu limiter và route?**
   5 named limiters (`documents-upload`, `documents-download`, `documents-ai`, `documents-share`, `documents-mutate`) gắn trên **20 route**, trả HTTP `429` tiếng Việt kèm header `Retry-After` (đã test tự động trong `documents_final_upgrade.php`).
10. **Tại sao phải thay auto-refresh 2s trong `ai.blade.php`?**
    Full-page reload mỗi 2s gây nháy giao diện và tốn tải server. Giai đoạn 1 thêm `GET /modules/documents/ai/{id}/status` JSON và polling tiến trình `2s→3s→5s` an toàn qua `textContent`.
11. **`DOC-AI-01` làm sao tăng OOD Macro-F1 từ `0.1087` lên `1.0000`?**
    Tạo dataset đa phong cách rời template (`3,255` docs, `skeleton_overlap=0/201`), áp dụng **feature-group dropout 35%** để mô hình bớt lệ thuộc tiêu đề/layout, chuẩn hóa viết tắt văn phòng tiếng Việt, huấn luyện 3 seeds + temperature calibration (`ECE=0.0533`).
12. **Bằng chứng nào cho thấy `DOC-AI-01` học ngữ nghĩa thay vì học vẹt layout?**
    Thử nghiệm ablation bỏ hoàn toàn đặc trưng title/layout đạt Macro-F1 **`0.9738`** (cao hơn cả khi giữ layout `0.9404`).
13. **`DOC-AI-02` có tự bịa metadata khi tài liệu thiếu thông tin không?**
    Không. Báo cáo mù `ai-audit-after.json` xác nhận **`FP on missing = 0`**, blind OOD recall **`92.31% (12/13)`**, unseen variants `v16–v20` đạt `0.9936`.
14. **Tính năng Human-in-the-loop của Documents AI hoạt động thế nào?**
    Tại tab **AI Phân loại**, chủ tài liệu có thể **sửa nhãn (`override_doc_type`)** và **chọn lại thư mục (`override_folder_id`)** trước khi áp dụng; hệ thống lưu lại dấu vết audit `ai_suggestion_override`.
15. **Làm sao đảm bảo phân quyền khi lọc/tìm kiếm nâng cao (`ext`, `tag`, `creator`, `in_content`)?**
    Mọi bộ lọc đều nối tiếp trên truy vấn `$this->visible()` (chỉ lấy tài liệu người dùng sở hữu hoặc được chia sẻ hợp lệ), mọi `LIKE` đi qua `escapeLike()` với `ESCAPE '!'`.
16. **Phát hiện tương thích PostgreSQL nào cần sửa trước khi lên production?**
    Dòng `DocumentsController.php:302` đang dùng `value_json LIKE ? ESCAPE '!'`; trên PostgreSQL (`json`/`jsonb`) cần đổi sang `CAST(value_json AS TEXT) LIKE ? ESCAPE '!'`.
17. **Số lượng SQL queries của trang danh sách Documents khi dữ liệu tăng?**
    Đo thực tế với `with(['currentVersion', 'folder', 'tags'])` + `StorageQuotaService::summaryForUser()`: cố định **`7/7/7` queries** cho `1/20/50` tài liệu (**O(1)**).
18. **Cách xử lý CSRF trong 59 form POST của hai module?**
    Quét tĩnh xác nhận **`59/59` form POST đều có `@csrf` (`MISSING_CSRF = 0`)**.
19. **Hạn chế lớn nhất của bộ dữ liệu AI Documents hiện tại là gì?**
    Chưa có corpus doanh nghiệp thật ≥500 mẫu do 2 người gán nhãn độc lập (`DATA-01 🔒 BLOCKED`), và slice `multi_type` trên tập test tổng hợp còn `0.7561` (cần dữ liệu thật để huấn luyện v3).
20. **Documents đã xử lý lỗi vỡ dòng mobile `390px` (BUG-12) như thế nào?**
    Thêm `@media(max-width:520px)` trong `workspace.blade.php` để `.doc-row` `flex-wrap:wrap` và `.doc-item-actions` nằm gọn hàng dưới, không tràn ngang ở `360px`/`390px`.
