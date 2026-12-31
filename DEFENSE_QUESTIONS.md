# DEFENSE_QUESTIONS.md — 30 câu hỏi bảo vệ đồ án & trả lời dựa trên Source Code

*(Mọi câu trả lời đều bám sát file mã nguồn thực tế, kết quả đo kiểm thực nghiệm và thừa nhận trung thực giới hạn kỹ thuật.)*

---

## Nhóm 1: Kiến trúc & Ranh giới Module (1–6)

**1. Làm thế nào đảm bảo Discuss và Documents thực sự độc lập về nghiệp vụ và dữ liệu?**
- Discuss chỉ dùng tiền tố bảng `dsc_*`, Documents chỉ dùng `doc_*`. Không có foreign key hay query chéo giữa 2 module. Điểm giao tiếp duy nhất là interface `Modules\Documents\Contracts\DocumentAccessContract` với đúng 4 phương thức (`canDownloadVersion`, `canViewVersion`, `describe`, `locateFile`), được kiểm chứng tự động (`BOUNDARY_DSC: []`, `BOUNDARY_DOC: []`).

**2. Nếu quản trị viên tắt module Documents đột ngột, Discuss xử lý các tin nhắn có đính kèm tài liệu như thế nào?**
- Trong `DocumentAccessService::isModuleActive()` và `roleNamesForUser()`, hệ thống **cố ý không cache** để phản ánh trạng thái tắt module/thu hồi quyền ngay lập tức. Khi `DocumentAccessContract::describe()` trả về `null`, `DiscussController` và `MessageService` che nội dung thành `"Tài liệu bị giới hạn"` mà không làm crash trang Discuss.

**3. Hai module dùng chung cơ chế xác thực nào với ERP.Core?**
- Cả hai dùng Laravel session guard `auth` của ERP.Core và Spatie Permission middleware riêng biệt: `can:access Discuss` (`Modules/Discuss/Routes/web.php`) và `can:access Documents` (`Modules/Documents/Routes/web.php`), cộng thêm `cache.headers:no_store;private` để tránh cache ngược trên trình duyệt.

**4. Tại sao lại dùng `nwidart/laravel-modules` và quy trình đồng bộ `sync-erp.php`?**
- Repository `Discuss-Document` chỉ quản lý 2 module độc lập và AI offline; `PrivateCore/Runtime` là ERP.Core riêng. Script `sync-erp.php` / `tools/ErpSync.php` đồng bộ an toàn có lock file, phát hiện xung đột, và `serve-erp.php` tự đồng bộ trực tiếp khi dev local.

**5. Tại sao hệ thống có các cột `row_version` và `edit_version`?**
- Để chống race condition (Optimistic Concurrency Control). Khi hai người cùng đổi quyền kênh/sửa tin nhắn/tải phiên bản mới dựa trên phiên bản cũ, backend kiểm tra `expected_row_version` hoặc `edit_version` và trả về **HTTP 409 Conflict** thay vì ghi đè âm thầm (xem `DocumentService::upload()`, `MessageRevisionService::edit()`).

**6. Vì sao các model quan trọng để `$fillable` rất hẹp hoặc rỗng (`[]`)?**
- Chống lỗ hổng Mass Assignment (`tests/hardening.php` 51/51). Ví dụ `MessageReaction` đặt `$fillable = []`, `Message` chỉ cho `['reply_to_id', 'client_req_id', 'body']`. Các cột đặc quyền (`owner_id`, `status`, `pinned_by`, `current_version_id`) bắt buộc gán trong Service qua `forceCreate()`/`forceFill()`.

---

## Nhóm 2: Bảo mật & Phân quyền (7–12)

**7. Tại sao `Modules/Documents` tuyệt đối không có thẻ `<script>` và `<svg>`?**
- Đây là ràng buộc an toàn XSS nghiêm ngặt được kiểm thử trong `tests/documents_extended.php` (`!str_contains($mdHtml, '<script') && !str_contains($mdHtml, '<svg')`). Toàn bộ tính năng UI như **tab inspector 3×2, collapsible sidebar, Dark/Light mode, context menu `⋯`, multi-file dropzone** đều viết bằng HTML5 + CSS thuần (`:checked`, `<details>`, `<label>`).

**8. Chỉ ra chính xác vị trí dùng `{!! !!}` trong `Documents` và lý do an toàn?**
- `Modules/Documents/Resources/views/workspace.blade.php` chỉ dùng `{!! !!}` đúng 2 biến: `$renderedPreview` và `$renderedCompare`. Cả hai đều đi qua `SafeMarkdownRenderer` (loại bỏ `<script>`, `<svg>`, `<iframe>`, `onerror=`, chặn `<img>` tracker ngoài, lọc URL `javascript:`/`data:`). Các file trong `partials/*.blade.php` có **0** `{!! !!}`.

**9. Discuss render tin nhắn, mention và emoji động mà không dùng `innerHTML` bằng cách nào?**
- Toàn bộ DOM động trong `Modules/Discuss/Resources/assets/js/discuss-app.js` được tạo qua helper `el(tag, attrs, children)` trong `discuss-ui.js`, sử dụng `document.createElement` và `textContent`/`createTextNode`. Kiểm tra tĩnh xác nhận **0** lệnh `innerHTML`, `outerHTML`, `insertAdjacentHTML`, `document.write`.

**10. Khi upload file `.md` chứa `<script>alert('xss')</script>` trên trình duyệt thật thì chuyện gì xảy ra?**
- Thực nghiệm Phase 14 cho thấy PHP `finfo` phát hiện file chứa `<script>` là `text/html`, không nằm trong `mimetypes:` allowlist của `DocumentsController::upload()`, nên backend **từ chối ngay ở bước validation**! Ngay cả nếu bypass mime header như trong unit test, `SafeMarkdownRenderer` vẫn vô hiệu hóa hoàn toàn thẻ nguy hiểm.

**11. Chức năng Sao chép tài liệu (Copy Document) có làm lộ quyền chia sẻ cũ không?**
- Không. `DocumentService::copyDocument()` tạo `code` ngẫu nhiên mới (`bin2hex(random_bytes(16))`), nhân bản file vật lý sang `storage_path` UUID mới, đặt `owner_id = $actorId`, `visibility = 'restricted'`, và **tuyệt đối không sao chép** `doc_permissions` hay `doc_share_links`.

**12. Tại sao nhật ký kiểm toán (`doc_audit_logs` & `dsc_audit_logs`) lại bất biến và ẩn với Viewer?**
- Audit log không expose route sửa/xóa và được bảo vệ immutable trong `tests/hardening.php`. Trong `DocumentsController::index()`, `$auditLogs` chỉ query khi `$owner === true`; Viewer nhận collection rỗng và giao diện ẩn tiêu đề `Nhật ký kiểm toán (chỉ chủ sở hữu)`.

---

## Nhóm 3: Nghiệp vụ Discuss & Realtime (13–18)

**13. Hệ thống hiện có dùng Laravel Reverb không? Realtime hoạt động thế nào?**
- Trung thực: `laravel/reverb` **chưa được cài** trong `composer.json` ERP.Core. Hệ thống đang chạy **Adaptive Polling** (`DISCUSS_REALTIME_DRIVER=polling`, `SyncController::sync` + `discuss-transport.js`, backoff `2.5s → 15s`), đạt độ trễ đo thực tế `2140–2388ms`. Đồng thời mã nguồn đã có sẵn 5 Broadcast Events (`MessageCreated`, `MessageUpdated`, `ChannelUpdated`, `MembershipChanged`, `NotificationCreated`) và `Routes/channels.php` để bật Reverb khi triển khai production.

**14. Chuyện gì xảy ra khi người dùng mất mạng 5 giây trong lúc có 3 tin nhắn mới?**
- `discuss-transport.js` lắng nghe sự kiện `offline`/`online`, tạm dừng polling và hiển thị banner cảnh báo. Khi có mạng trở lại, nó gọi `syncOnce()` với `after_id` cũ để backfill đủ 3 tin mới; `mergeMessages` và `upsertMessageNode` khử trùng lặp theo `id`, đảm bảo số lượng DOM mỗi tin đúng **`[1, 1, 1]`** (thời gian phục hồi đo được `1431ms`).

**15. Lỗi đồng bộ emoji/ghim nào đã được phát hiện khi test live 2 trình duyệt?**
- `discuss-transport.js` ban đầu viết `if (revisionCursor !== null) qs.set('revision_cursor', ...); else if (sinceTime) qs.set('since', ...)`. Khi bật `revision_cursor`, tham số `since` không được gửi khiến backend bỏ qua thay đổi `updated_at` từ reaction/pin. Sửa thành `if (sinceTime)` (chạy song song với `revision_cursor`) đã giải quyết triệt để và verified live với emoji `🔥` & `pinned_count=1`.

**16. Trạng thái Online/Offline có gây khóa ghi SQLite (write lock contention) khi polling liên tục không?**
- Không. `SyncService::touchPresence()` lưu trạng thái online trong **Cache TTL 45 giây** (`discuss:presence:{$userId}`) và chỉ ghi `dsc_channel_members.last_seen_at` vào DB tối đa **1 lần / 15 giây / user** nhờ khóa `Cache::add("discuss:presence_db:{$userId}", 1, 15)`.

**17. Cơ chế idempotency khi gửi tin nhắn và upload tài liệu hoạt động ra sao?**
- Discuss gửi kèm `client_req_id` (UUID) + `request_fingerprint` (SHA-256 của body/reply/doc/mentions/file hashes). Retry cùng UUID & nội dung trả bản ghi cũ (200 OK, `duplicate: true`); cùng UUID nhưng khác nội dung trả **409 Conflict** (`MessageService::send()`). Documents làm tương tự với `(created_by, client_req_id)` và `sha256` trên `doc_versions`.

**18. Vì sao `MessageService::formatCollection()` không bị N+1 query dù thêm reactions và pins?**
- Tất cả dữ liệu liên quan được nạp theo batch bằng `whereIn`: `roleOf`, `dsc_message_mentions`, `dsc_message_reactions`, `users` (gộp cả `author_id`, `replyTo.author_id`, `mention.user_id`, `pinned_by` vào 1 truy vấn duy nhất!), và `dsc_attachment_revocations` (chỉ khi có tệp). Thực nghiệm: 1 tin = 5/7 query, 50 tin = 5/7 query, 200 tin = 7 query (O(1) tuyệt đối).

---

## Nhóm 4: Nghiệp vụ Documents & Lưu trữ (19–22)

**19. Upload nhiều tệp và kéo-thả hoạt động thế nào khi không dùng JavaScript?**
- Trong `workspace.blade.php`, `<label class="doc-dropzone">` bọc `<input type="file" name="files[]" multiple>` được style `position: absolute; inset: 0; opacity: 0`. Trình duyệt HTML5 bản địa tự hỗ trợ kéo-thả nhiều file từ OS vào input mà không cần 1 dòng JS nào. Controller `DocumentsController::upload()` lặp tối đa 10 file và tái sử dụng `DocumentService::upload()`.

**20. Quyền `Viewer` và `Editor` ánh xạ ra sao trong `DocumentsController::share()`?**
- Mẫu `preset=viewer` ánh xạ sang `['view', 'download']`; `preset=editor` ánh xạ sang `['view', 'download', 'upload', 'manage']`. Vẫn giữ nguyên tham số `actions[]` chi tiết để tương thích ngược toàn bộ hệ thống test cũ.

**21. Khi thu hồi quyền chia sẻ của một user, độ trễ hiệu lực là bao lâu?**
- **Ngay lập tức (0 giây)**. `DocumentAccessService` không cache bảng `doc_permissions` hay `roles`. Live E2E xác nhận ngay sau khi chủ sở hữu bấm Thu hồi, phiên `sv.documents.02` truy cập lại lập tức nhận **HTTP 404**.

**22. Retention Hold và Xóa vĩnh viễn khác nhau thế nào với Thùng rác?**
- Thùng rác (`status='trashed'`) vẫn giữ file vật lý và có thể khôi phục. Nếu bật **Retention Hold** (`retention_hold=true`), mọi thao tác xóa vĩnh viễn (`purge`) đều bị chặn. Chỉ khi không giữ hold, chủ sở hữu nhập lý do xóa thì hệ thống mới xóa file vật lý và chuyển sang `pending_purge`.

---

## Nhóm 5: Trí tuệ nhân tạo Offline (23–27)

**23. Cả 4 mô hình AI chạy bằng API bên ngoài hay nội bộ? Làm sao chống giả mạo checkpoint?**
- 100% offline bằng Python thuần (0 network imports). Cả `AI/Documents/infer.py` và `AI/Discuss/infer.py` đều gọi `verify_checkpoint()` kiểm tra **mã băm SHA-256** của `checkpoint.json` đối chiếu `checkpoint.sha256` trước mỗi lần suy luận.

**24. Vì sao `DOC-AI-01` đạt `Macro-F1 = 1.0000` trên tập test? Có phải overfitting không?**
- **Có — đó là overfitting vào dữ liệu tổng hợp có cấu trúc template.** Trong kiểm toán Phase 16 (`AI/evaluate_phase16_audit.py`), khi bỏ title/filename và thậm chí bỏ 2 dòng header đầu trên test tổng hợp, điểm vẫn `1.0000` vì pool từ khóa từng lớp tách biệt hoàn toàn. Nhưng khi đưa **42 văn bản tự do OOD mới** (có dấu, không dấu, typo), điểm giảm còn **`Macro-F1 = 0.1087` (`Acc = 19.05%`)** do mô hình từ chối về `unknown` trên 34/36 văn bản.

**25. Khi `DOC-AI-01` thất bại trên văn bản tự do, nó có tự động xếp sai thư mục tài liệu của người dùng không?**
- **Không.** Thay vì đoán sai sang lớp nghiệp vụ khác (`0` ca false-cross-class trong OOD matrix!), nó trả về `unknown` (safe abstention) và mọi đề xuất phân loại đều bắt buộc người dùng nhấn Chấp nhận/Từ chối (Human-in-the-loop) — không bao giờ tự động di chuyển file hay thay đổi ACL.

**26. Vì sao `DSC-AI-01` (`OOD Macro-F1 = 0.9222`) và `DSC-AI-02` (`OOD Macro-F1 = 0.9492`) khái quát hóa tốt hơn `DOC-AI-01`?**
- Vì tin nhắn chat ngắn có các tín hiệu ngôn ngữ phổ quát (`chốt`, `thống nhất`, `chưa đồng ý`, `dời lịch`, `hủy`, `xong`) được chuẩn hóa bỏ dấu (`strip_accents()`), kết hợp character n-grams và đặc trưng cấu trúc luồng (`reply_to_id`, `prior_had_action`). Tuy nhiên cần lưu ý tập train/test của 2 model này có `57.8%–73.5%` câu template ngắn trùng skeleton (`group_id_overlap = 0`).

**27. `DOC-AI-02` có khả năng xử lý các mẫu biểu (layout) chưa từng gặp khi huấn luyện không?**
- Có. Bộ dữ liệu `doc_ai_02/dataset.py` giữ riêng **5 layout biến thể chưa từng thấy (`v16–v20`)** chỉ đưa vào test (`template_skeleton_overlap = 0.56%`). Mô hình đạt **`F1 = 0.9476`** trên test đó và trích xuất đúng **`9/13` trường chính** trên tập OOD tự do.

---

## Nhóm 6: Hiệu năng, Kiểm thử & Triển khai (28–30)

**28. Tại sao load test 50 và 100 người dùng đồng thời trên localhost Windows bị timeout ở 15 giây?**
- Vì `php artisan serve` / `php -S` trên Windows là **server đơn tiến trình tuần tự (FIFO)** (~`3.3 req/s`), trong khi CPU máy chỉ ở `30–39%` và RAM `~70%`. Lỗi timeout đến từ hàng đợi HTTP tuần tự chứ không phải SQL hay rò rỉ bộ nhớ. Lên production cần **Nginx + PHP-FPM / Laravel Octane + Redis + MySQL/PostgreSQL + Reverb**.

**29. Anh/chị đã kiểm thử thực tế những gì ngoài unit test?**
- Ngoài 21 bộ test PHP (1,300+ assertions), 16 test JS và 128 test Python AI, nhóm đã dùng **Chrome Headless CDP** chạy 2 phiên đăng nhập độc lập song song để test end-to-end toàn bộ tính năng Discuss (16/16), Documents (13/13), đo realtime 2 chiều, test mất mạng/phục hồi, và chụp/đánh giá 24 ảnh BEFORE/AFTER ở 4 kích thước (`1920x1080`, `1366x768`, `768x1024`, `390x844`).

**30. Nếu có thêm 1 tháng phát triển trước khi đưa vào doanh nghiệp thật, ưu tiên số 1–3 là gì?**
1. **Dữ liệu AI thực tế:** Thu thập tài liệu & hội thoại doanh nghiệp đã ẩn danh để huấn luyện lại `DOC-AI-01` (văn bản tự do) và đánh giá template-disjoint cho `DSC-AI-01/02`.
2. **Hạ tầng realtime & đa tiến trình:** Cài `laravel/reverb` + Nginx/PHP-FPM + Redis + PostgreSQL/MySQL và chạy load test lại ở 100–500 VUs.
3. **OCR cục bộ & giám sát:** Tích hợp OCR offline (ví dụ Tesseract local) cho PDF scan, thêm observability metrics (Prometheus/OpenTelemetry) và tự động hóa Playwright CI.
