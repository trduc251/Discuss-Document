# TÀI LIỆU ĐỒ ÁN ĐẠI HỌC — MODULE DISCUSS (ERP.Core)

**Nhánh mã nguồn:** `upgrade/final-completion` | **Nền tảng:** Laravel 13.49.0 · PHP 8.4.29 · Python 3.15.2 (AI Offline) · SQLite / Docker Compose (PostgreSQL 16 / MySQL 8)

---

## 1. Tổng quan đề tài
Module **Discuss** là phân hệ giao tiếp nội bộ doanh nghiệp chạy độc lập trong hệ sinh thái `ERP.Core`. Hệ thống hỗ trợ trao đổi theo kênh công khai, kênh riêng tư, nhắn tin trực tiếp (DM), chuỗi trả lời (thread), chuyển tiếp tin nhắn có kiểm tra quyền tệp, cảm xúc (reaction), ghim tin, tìm kiếm, gợi ý trả lời offline và hai tác vụ AI tự huấn luyện cục bộ (`DSC-AI-01`, `DSC-AI-02`).

## 2. Mục tiêu
- Xây dựng không gian cộng tác nhóm theo hướng Slack/Teams nhưng giữ bản sắc ERP và ranh giới bảo mật nội bộ.
- Đảm bảo kiểm soát truy cập chặt ở backend (RBAC, membership, ACL tệp đính kèm liên module qua hợp đồng duy nhất `DocumentAccessContract`).
- Tích hợp AI offline hoàn toàn (`0` gọi API bên ngoài), có độ tin cậy hiệu chuẩn và cơ chế từ chối dự đoán (`abstained`).

## 3. Phạm vi
- **Trong phạm vi:** Quản lý kênh (CRUD, lưu trữ, xóa mềm/khôi phục), thành viên & vai trò (Owner/Admin/Member), nhắn tin idempotent, thread, sửa/thu hồi có `edit_version`, chuyển tiếp tin nhắn, reaction, ghim, typing/presence polling + Reverb presence channel prep, tìm kiếm, thông báo mention, AI tóm tắt & trích xuất hành động.
- **Ngoài phạm vi (chờ hạ tầng):** Cài đặt `laravel/reverb` trực tiếp vào ERP.Core dùng chung (`🔒 BLOCKED`), đánh giá AI trên corpus doanh nghiệp thật ≥500 mẫu (`DATA-01 🔒 BLOCKED`).

## 4. Yêu cầu chức năng
- **FR-01 Kênh hội thoại:** Kênh public/private/DM; tạo, đổi tên/mô tả, đổi visibility, lưu trữ, chuyển quyền sở hữu, rời kênh, xóa mềm (Owner-only, non-DM, bắt buộc `confirmed=true` + `reason` + `row_version`) và khôi phục.
- **FR-02 Tin nhắn:** Gửi/nhận idempotent (`client_req_id`), sửa/thu hồi có lịch sử `dsc_message_revisions`, reply thread, **forward tin nhắn** sang kênh đích (kiểm ACL nguồn/đích + thu hồi tệp), reaction, ghim/bỏ ghim, trạng thái đã đọc/chưa đọc, phân trang.
- **FR-03 Tệp đính kèm & Hợp đồng ERP:** Upload riêng tư, kiểm MIME/kích thước, thu hồi quyền xem tệp (`dsc_attachment_revocations`), tham chiếu tài liệu `Documents` qua `DocumentAccessContract` (4 hàm).
- **FR-04 Realtime & Fallback:** Chuẩn bị Private/Presence channel (`discuss.channel.{id}`, `discuss.presence.{id}`, `discuss.user.{id}`) trong `Modules/Discuss/Routes/channels.php`; giữ Adaptive Polling fallback và khử trùng ID tin nhắn phía client.
- **FR-05 AI Discuss:** `DSC-AI-01` (tóm tắt luồng hội thoại kèm trích dẫn `message_ids`), `DSC-AI-02` (trích xuất hành động có chủ thể, hạn chót tương đối, trạng thái `agreed/proposed`), và `ReplySuggestionService` gợi ý trả lời offline.

## 5. Yêu cầu phi chức năng
- **Bảo mật:** RBAC (`can:access Discuss`), CSRF `100%` form POST, `0` DOM sink nguy hiểm (`innerHTML`/`outerHTML`/`eval`), rate limit (`discuss-send`, `discuss-upload`, `discuss-search`).
- **Hiệu năng:** Loại bỏ N+1 trong `MessageService::formatCollection()` (`loadMissing('attachments')`, cố định **6 queries** cho `1/50/200` tin nhắn).
- **Responsive:** Hoạt động không tràn ngang trên `360px`, `390px`, `768px`, `1366px`, `1920px`; hỗ trợ Sáng/Tối.
- **Offline AI:** AST guard `0` import mạng; xác thực SHA-256 checkpoint trước suy luận.

## 6. Kiến trúc hệ thống
```mermaid
flowchart LR
    U["Trình duyệt (JS thuần, el()/textContent)"] -->|HTTP/CSRF + Polling| W["Discuss Web/API Routes"]
    W --> C["ChannelController / MessageController / DiscussController"]
    C --> S["ChannelService / MessageService / ReplySuggestionService"]
    S --> DB[("SQLite / PostgreSQL (dsc_*)")]
    S -->|DocumentAccessContract| DOC["Module Documents (read ACL)"]
    S -->|Queue / Sync| AI["Python 3.15 Offline AI (AI/Discuss/infer.py)"]
    AI --> CK["Checkpoints v2.0 (SHA-256 verified)"]
```

## 7. Biểu đồ Use Case
```mermaid
flowchart LR
    Member(("Thành viên"))
    Owner(("Chủ kênh"))
    AI(("AI Offline"))

    UC1["Gửi / sửa / thu hồi tin nhắn"]
    UC2["Chuyển tiếp tin nhắn có kiểm ACL"]
    UC3["Reaction, ghim, reply thread"]
    UC4["Tìm kiếm & nhận gợi ý trả lời"]
    UC5["Quản lý thành viên & chuyển Owner"]
    UC6["Xóa mềm / khôi phục kênh"]
    UC7["Tóm tắt luồng (DSC-AI-01) & trích việc (DSC-AI-02)"]

    Member --> UC1
    Member --> UC2
    Member --> UC3
    Member --> UC4
    Member --> UC7
    Owner --> UC5
    Owner --> UC6
    AI --> UC7
```

## 8. Biểu đồ thực thể liên kết (ERD rút gọn)
```mermaid
erDiagram
    DSC_CHANNELS ||--o{ DSC_CHANNEL_MEMBERS : has
    DSC_CHANNELS ||--o{ DSC_MESSAGES : contains
    DSC_MESSAGES ||--o{ DSC_MESSAGE_REVISIONS : versions
    DSC_MESSAGES ||--o{ DSC_MESSAGE_ATTACHMENTS : attaches
    DSC_MESSAGES ||--o{ DSC_MESSAGE_MENTIONS : mentions
    DSC_MESSAGES ||--o{ DSC_MESSAGE_REACTIONS : reacts
    DSC_MESSAGES ||--o{ DSC_MESSAGE_ATTACHMENTS : revokes
    DSC_CHANNELS ||--o{ DSC_AI_JOBS : analyzes
    DSC_AI_JOBS ||--o{ DSC_AI_ACTION_DRAFTS : extracts

    DSC_CHANNELS {
        bigint id PK
        string slug UK
        string name
        string visibility
        bigint owner_id FK
        int row_version
        timestamp deleted_at
        bigint deleted_by
        string delete_reason
    }
    DSC_MESSAGES {
        bigint id PK
        uuid code UK
        bigint channel_id FK
        bigint author_id FK
        text body
        string client_req_id
        int edit_version
        bigint forwarded_from_message_id
        bigint forwarded_from_channel_id
    }
```

## 9. Sequence Diagram — Chuyển tiếp tin nhắn & AI
```mermaid
sequenceDiagram
    actor User as Thành viên
    participant UI as discuss-app.js
    participant API as MessageController::forward
    participant SVC as MessageService::forward
    participant ACL as DocumentAccessContract
    participant DB as SQLite/PgSQL

    User->>UI: Chọn kênh đích + xác nhận chuyển tiếp
    UI->>API: POST /api/messages/{id}/forward
    API->>SVC: Kiểm tra deleted_at, active member nguồn & đích
    alt Tin đã thu hồi / kênh archived
        SVC-->>UI: HTTP 409 Conflict
    else Đủ quyền
        SVC->>ACL: canDownloadVersion() (nếu có doc ref)
        SVC->>DB: INSERT dsc_messages (forwarded_from_*) + dsc_audit_logs
        DB-->>UI: HTTP 201 Created + message payload
    end
```

## 10. Mô tả cơ sở dữ liệu
Các bảng chính mang tiền tố `dsc_` (độc lập với `doc_*`):
- `dsc_channels`, `dsc_channel_members`, `dsc_messages`, `dsc_message_revisions`, `dsc_message_attachments`, `dsc_attachment_revocations`, `dsc_message_mentions`, `dsc_message_reactions`, `dsc_notifications`, `dsc_audit_logs`, `dsc_ai_jobs`, `dsc_ai_action_drafts`.
- Migration mới Giai đoạn 3 (`2026_12_31_000004_discuss_forward_and_soft_delete.php`): bổ sung nullable `forwarded_from_message_id`, `forwarded_from_channel_id` trên `dsc_messages` và `deleted_at`, `deleted_by`, `delete_reason` trên `dsc_channels`. Đã xác minh rollback `up → down → up` (`FK=0`).

## 11. Danh sách API chính (Nhóm route `/modules/discuss`)
- **Trang & Legacy:** `GET /`, `GET /ai/{id}`, `POST /ai/{id}`, `POST /ai/{id}/review`, `POST /channels`, `POST /members`, `POST /messages`, `POST /read`, `POST /archive`.
- **REST API Kênh:** `GET/POST /api/channels`, `GET /api/channels/deleted`, `PATCH /api/channels/{id}`, `POST /api/channels/{id}/archive`, **`DELETE /api/channels/{id}`**, **`POST /api/channels/{id}/restore`**, `POST /api/channels/{id}/members`, `DELETE /api/channels/{id}/members/{uid}`.
- **REST API Tin nhắn:** `GET/POST /api/channels/{id}/messages`, `PATCH /api/messages/{id}`, `POST /api/messages/{id}/retract`, **`POST /api/messages/{messageId}/forward`**, `POST /api/messages/{id}/reactions`, `POST /api/messages/{id}/pin`, `GET /api/channels/{id}/pins`, **`GET /api/channels/{id}/reply-suggestions`**.
- **Sync & Search:** `GET /api/channels/{id}/sync`, `GET /api/search`, `POST /api/presence/ping`.

## 12. Phân quyền (Authorization)
- Middleware toàn cục: `auth`, `can:access Discuss`, `cache.headers:no_store;private`.
- Vai trò trong kênh (`dsc_channel_members.role`): `owner` (xóa mềm/khôi phục, chuyển Owner, archive), `admin` (quản lý thành viên), `member` (nhắn tin, forward nếu là thành viên cả nguồn lẫn đích).
- Outsider luôn nhận HTTP `404` để chống dò ID kênh riêng tư.

## 13. Mô tả thuật toán AI (`DSC-AI-01`, `DSC-AI-02`)
- **`DSC-AI-01` (v2.0 — Softmax Salience Summarizer):** Trích xuất đặc trưng câu hội thoại (TF-IDF từ/char n-gram + từ khóa quyết định tiếng Việt + chuẩn hóa viết tắt `normalize_chat_abbrevs()` + vị trí & đồ thị reply), huấn luyện tuyến tính regularized đa seed và temperature calibration để gán điểm quan trọng kèm `message_ids` trích dẫn.
- **`DSC-AI-02` (v2.0 — Structured Action Extractor):** Nhận diện câu giao việc/đồng thuận, phân cực `agreed`/`proposed`/`question` (từ chối câu hỏi thuần), gán chủ thể `owner_id` và chuẩn hóa hạn chót tương đối tiếng Việt.
- **`ReplySuggestionService`:** Gợi ý trả lời offline dựa trên mẫu hội thoại an toàn theo ngữ cảnh tin nhắn gần nhất.

## 14. Quy trình huấn luyện
- Chia tập **template-disjoint split** theo nhóm mẫu (seed cố định): **`0.0%` skeleton overlap** (`DSC-AI-01`: `0/83`, giảm từ `73.48%`; `DSC-AI-02`: `0/114`, giảm từ `57.76%`).
- Đóng gói checkpoint JSON có mã băm SHA-256; lưu trữ bản sao v1 ngoài Git để rollback.
- Pipeline tiếp nhận dữ liệu thực tế: `AI/Discuss/ingest_real_data.py` + `templates/*_labeling_template.csv` (kiểm PII, Cohen's Kappa, SHA-256 manifest).

## 15. Kết quả đánh giá AI thực tế (`ai-audit-after.json`)
- **`DSC-AI-01` v2.0:** Test Macro-F1 **`0.9896`** (Acc `0.9864`, ECE `0.0244`, baseline LexRank `0.4155`), blind OOD **`1.0000`**, size `435.8 KB`, cold latency p50 `116.1 ms`.
- **`DSC-AI-02` v2.0:** Test Macro-F1 **`1.0000`** (baseline Frozen Lexical `0.5500`), blind OOD **`1.0000`**, size `282.7 KB`, cold latency p50 `112.7 ms`.
- Kiểm thử tích hợp: **`64/64 PASS`**, `12` file Python, `0` import mạng.
- **Lưu ý học thuật:** Các số trên đo trên tập synthetic template-disjoint & OOD stress nhỏ; `DATA-01` (corpus doanh nghiệp thật) vẫn `🔒 BLOCKED`.

## 16. Hướng dẫn cài đặt
Xem chi tiết tại `reports/final-upgrade/INSTALLATION_GUIDE.md` (hỗ trợ cả chạy local PHP `8.4` + SQLite và gói Docker `deploy/docker/`).

## 17. Hướng dẫn sử dụng
1. Đăng nhập tài khoản có quyền `access Discuss` tại `/login`.
2. Truy cập `/modules/discuss`, tạo kênh mới hoặc mở kênh hiện có.
3. Gửi tin nhắn, dùng `@mention`, phản hồi thread, bấm biểu tượng chuyển tiếp để chuyển sang kênh khác hoặc bấm "Gợi ý trả lời".
4. Chủ kênh mở bảng bên phải để quản lý thành viên, lưu trữ hoặc xóa mềm/khôi phục kênh.
5. Nhấn biểu tượng AI để xem tóm tắt (`DSC-AI-01`), đề xuất công việc (`DSC-AI-02`) kèm độ tin cậy và duyệt/từ chối.

## 18. Kết quả kiểm thử
- Bộ PHP Discuss: **14/14 suites PASS** (bao gồm `discuss_final_upgrade.php` PASS 35 và `discuss_ai_model.php` PASS 26 sau cập nhật `v2.0`).
- Bộ JavaScript (`node --test`): **19/19 PASS** (`0` DOM sinks nguy hiểm).
- Bộ Python AI Discuss: **64/64 PASS**.
- E2E Chrome CDP 5 viewports (`360/390/768/1366/1920`) × tài khoản `sv.discuss.01`/`sv.discuss.02`: xem số liệu chi tiết tại `reports/final-upgrade/TEST_REPORT.md`.

## 19. Hạn chế
- `laravel/reverb` chưa cài trên ERP.Core nên realtime chạy qua Adaptive Polling (`🔒 BLOCKED`).
- Đánh giá AI chưa có corpus hội thoại doanh nghiệp thực tế có 2 người gán nhãn (`DATA-01 🔒 BLOCKED`).
- Load test local `php -S` đơn tiến trình chỉ đạt ~5.3–6.6 req/s (production Nginx+PHP-FPM `⚪ UNVERIFIED`).

## 20. Hướng phát triển
- Cài đặt Laravel Reverb + Redis pub/sub theo `REVERB_INTEGRATION_PROPOSAL.md`.
- Thu thập ≥500 hội thoại nội bộ ẩn danh qua `ingest_real_data.py` để đánh giá và tinh chỉnh v3.
- Bổ sung tìm kiếm ngữ nghĩa hybrid (BM25 + embeddings cục bộ) và tóm tắt đa kênh theo ngày.
