# TÀI LIỆU ĐỒ ÁN ĐẠI HỌC — MODULE DOCUMENTS (ERP.Core)

**Nhánh mã nguồn:** `upgrade/final-completion` | **Nền tảng:** Laravel 13.49.0 · PHP 8.4.29 · Python 3.15.2 (AI Offline) · SQLite / Docker Compose (PostgreSQL 16 / MySQL 8)

---

## 1. Tổng quan đề tài
Module **Documents** là hệ thống quản lý tài liệu doanh nghiệp (DMS) theo trải nghiệm Google Drive / OneDrive, tích hợp độc lập trong `ERP.Core`. Module cung cấp quản lý cây thư mục đa cấp, tải lên nhiều tệp có kiểm soát hạn mức dung lượng, phiên bản hóa, xem trước Markdown/TXT/DOCX/PDF an toàn, gắn thẻ (tag) tự do, lọc nâng cao, thao tác hàng loạt thuần HTML5, chia sẻ theo người dùng/vai trò/link có mật khẩu, nhật ký kiểm toán và hai mô hình AI offline (`DOC-AI-01`, `DOC-AI-02`).

## 2. Mục tiêu
- Xây dựng kho lưu trữ tài liệu nội bộ an toàn tuyệt đối (zero `<script>`, zero `<svg>` trong `workspace.blade.php`, sanitize Markdown XSS).
- Đảm bảo nhất quán dung lượng lưu trữ khi tải lên/sao chép đồng thời bằng giao dịch `lockForUpdate()`.
- Giảm phụ thuộc vào mẫu cố định của AI phân loại & trích xuất metadata tiếng Việt (`DOC-AI-01`, `DOC-AI-02`) và hỗ trợ con người sửa nhãn trực tiếp (Human-in-the-loop).

## 3. Phạm vi
- **Trong phạm vi:** Quản lý thư mục/tài liệu, multi-file upload, quota 100 MB (cảnh báo ≥80%), version history & diff, soft delete/trash/restore/purge, retention hold, freeform tags, advanced filters, bulk actions (≤50 doc/lần), share links (thời hạn, mật khẩu, `access_count`), rate limiting 5 limiters trên 20 route, PDF `/FlateDecode` extraction & optional Tesseract hook, AI phân loại & metadata.
- **Ngoài phạm vi (chờ hạ tầng):** Cài Tesseract OCR cục bộ (`🔒 BLOCKED`), đánh giá `DATA-01` trên tài liệu doanh nghiệp thật (`🔒 BLOCKED`), live Docker/PostgreSQL (`🔒 BLOCKED` / `⚪ UNVERIFIED`).

## 4. Yêu cầu chức năng
- **FR-01 Quản lý tài liệu & thư mục:** Cây thư mục nhiều cấp, upload đơn/đa tệp (`files[]`, tối đa 10 tệp/lần, 10 MB/tệp), đổi tên, di chuyển, sao chép riêng tư không kế thừa ACL cũ, yêu thích, gần đây, lưu trữ, thùng rác, khôi phục, xóa vĩnh viễn có Retention Hold.
- **FR-02 Quản lý dung lượng:** `StorageQuotaService` theo dõi byte thực tế qua `doc_user_quotas`, cảnh báo ≥80%, chặn upload/copy khi vượt 100 MB, hoàn trả dung lượng khi `purge`.
- **FR-03 Tag, tìm kiếm & Bulk:** Gắn/gỡ thẻ tự do (`doc_tags`, `doc_document_tag`), lọc theo `q`, `doc_type`, `ext`, `tag`, `date_from`, `date_to`, `creator`, `sort`, `in_content`; bulk `favorite`/`move`/`trash`/`restore` thuần HTML5 (`form="doc-bulk-form"`).
- **FR-04 Chia sẻ & bảo mật:** Cấp/thu hồi quyền Viewer/Editor/tùy chỉnh cho user/role, link chia sẻ token SHA-256 + hạn dùng + **mật khẩu bảo vệ (`Hash::make`/`Hash::check`)** + đếm `access_count`.
- **FR-05 AI Documents & HITL:** `DOC-AI-01` (phân loại 7 nhãn + đề xuất thư mục), `DOC-AI-02` (trích metadata theo schema có dòng nguồn), smart JSON polling tại `/modules/documents/ai/{id}/status`, ghi đè nhãn/thư mục AI có audit log.

## 5. Yêu cầu phi chức năng
- **Pure-HTML5 UI Security:** `workspace.blade.php` bắt buộc giữ **`0 <script>`**, **`0 <svg>`**, và allowlist `{!! !!}` chính xác là `["$renderedCompare", "$renderedPreview"]`.
- **Rate Limiting:** 5 named limiters trả HTTP `429` tiếng Việt + `Retry-After` trên **20 route**.
- **Hiệu năng & Bộ nhớ:** Eager loading đạt **O(1)** (`7 queries` cố định cho `1/20/50` tài liệu); `hash_file('sha256')` streaming; `/FlateDecode` giới hạn `256 KB`/stream & `2 MB` tổng chống zlib bomb.
- **Responsive:** Hoạt động mượt ở `360px`–`1920px`, đã sửa lỗi BUG-12 wrapping `.doc-row` dưới `520px`, hỗ trợ Grid/List & Sáng/Tối.

## 6. Kiến trúc hệ thống
```mermaid
flowchart LR
    B["Trình duyệt (Pure HTML5 + CSS, 0 JS ở workspace)"] -->|HTTP/CSRF| R["Documents Routes (20 route có Throttle)"]
    R --> CTRL["DocumentsController / AiController"]
    CTRL --> SVC["DocumentService / StorageQuotaService / TagService / BulkDocumentService"]
    SVC --> DB[("SQLite / PostgreSQL (doc_*)")]
    SVC --> FS[("Private Disk (storage/app/private)")]
    SVC -->|Queue Job| JOB["RenderText (DOCX XXE / PDF FlateDecode)"]
    SVC -->|Queue Job| AI["Python 3.15 Offline AI (AI/Documents/infer.py)"]
```

## 7. Biểu đồ Use Case
```mermaid
flowchart LR
    Owner(("Chủ tài liệu"))
    Viewer(("Người được chia sẻ"))
    AI(("AI Offline"))

    UC1["Tải lên đa tệp / xem trước / diff"]
    UC2["Theo dõi quota & thao tác bulk"]
    UC3["Gắn tag tự do & lọc nâng cao"]
    UC4["Chia sẻ user/role & link mật khẩu"]
    UC5["Duyệt / ghi đè nhãn & metadata AI"]
    UC6["Mở khóa link mật khẩu & tải về"]

    Owner --> UC1
    Owner --> UC2
    Owner --> UC3
    Owner --> UC4
    Owner --> UC5
    Viewer --> UC6
    AI --> UC5
```

## 8. Biểu đồ thực thể liên kết (ERD rút gọn)
```mermaid
erDiagram
    DOC_FOLDERS ||--o{ DOC_DOCUMENTS : contains
    DOC_DOCUMENTS ||--o{ DOC_VERSIONS : versions
    DOC_DOCUMENTS ||--o{ DOC_PERMISSIONS : grants
    DOC_DOCUMENTS ||--o{ DOC_SHARE_LINKS : shares
    DOC_DOCUMENTS ||--o{ DOC_DOCUMENT_TAG : tagged
    DOC_TAGS ||--o{ DOC_DOCUMENT_TAG : used_in
    DOC_DOCUMENTS ||--o{ DOC_AI_JOBS : analyzed
    DOC_USER_QUOTAS ||--|| USERS : tracks

    DOC_SHARE_LINKS {
        bigint id PK
        bigint document_id FK
        string token_hash UK
        json allowed_actions
        string password_hash
        int access_count
        timestamp last_accessed_at
        timestamp expires_at
    }
    DOC_USER_QUOTAS {
        bigint user_id PK
        bigint quota_bytes
        bigint used_bytes
    }
```

## 9. Sequence Diagram — Upload đa tệp có Quota & AI
```mermaid
sequenceDiagram
    actor U as Chủ sở hữu
    participant W as DocumentsController::upload
    participant Q as StorageQuotaService
    participant DS as DocumentService
    participant J as RenderText Job
    participant AI as DOC-AI-01/02

    U->>W: POST /modules/documents/upload (files[])
    W->>DS: Transaction bắt đầu
    DS->>Q: assertAndReserve(userId, bytes) [lockForUpdate]
    alt Vượt 100 MB
        Q-->>U: ValidationException (HTTP 302 + lỗi tiếng Việt)
    else Hợp lệ
        DS->>DS: Lưu tệp private disk + doc_versions (SHA-256)
        DS->>J: Dispatch RenderText (DOCX XXE / PDF FlateDecode)
        J-->>AI: Trích văn bản sạch cho AI phân loại/metadata
    end
```

## 10. Mô tả cơ sở dữ liệu
Các bảng tiền tố `doc_`: `doc_folders`, `doc_documents`, `doc_versions`, `doc_permissions`, `doc_share_links`, `doc_favorites`, `doc_metadata_schemas`, `doc_metadata_values`, `doc_audit_logs`, `doc_ai_jobs`, `doc_ai_suggestions`, cùng 3 bảng mới Giai đoạn 4 (`doc_user_quotas`, `doc_tags`, `doc_document_tag`).
- Migration `2026_12_31_000003_documents_tags_quota_and_share_password.php` đã chạy sạch trên live DB (`30.59ms`) và PASS rollback `up → down → up` (`FK=0`).

## 11. Danh sách API / Route chính (`/modules/documents`)
- **Workspace & Lọc:** `GET /` (`folder`, `scope`, `q`, `doc_type`, `ext`, `tag`, `date_from`, `date_to`, `creator`, `sort`, `in_content`, `layout`).
- **Tệp & Thư mục:** `POST /upload`, `GET /versions/{id}`, `POST /copy`, `POST /move`, `POST /bulk`, `POST /favorite`, `POST /update`, `POST /current`, `POST /archive`, `POST /trash`, `POST /restore`, `POST /purge`, `POST /retention`.
- **Thư mục mở rộng:** `POST /folders`, `POST /folders/{id}/update`, `POST /folders/{id}/trash`, `POST /folders/{id}/restore`, `POST /folders/access`.
- **Tags:** `POST /tags`, `POST /tags/detach`.
- **Chia sẻ & Link:** `POST /access`, `POST /share-links`, `POST /share-links/{id}/revoke`, `GET /s/{token}`, **`POST /s/{token}/unlock`**, `GET /share/{token}`.
- **AI & Metadata:** `POST /metadata`, `POST /ai/run`, `POST /ai/suggestions/{id}/decide`, `GET /ai/{id}`, **`GET /ai/{id}/status`**, `POST /ai/{id}`, `POST /ai/{id}/review`.

## 12. Phân quyền (Authorization)
- Hợp đồng xuất cho Discuss: `DocumentAccessContract` (chỉ 4 phương thức đọc).
- Chia sẻ trực tiếp kiểm soát 4 quyền (`view`, `download`, `upload`, `share`) kèm preset `viewer`/`editor` và ngày hết hạn.
- Bulk actions kiểm tra ACL **từng tài liệu** ở backend; tài liệu của người khác tự động bị bỏ qua.
- Link chia sẻ lưu **chỉ `SHA-256(token)`** và **`Hash::make(password)`**; hiển thị URL gốc đúng 1 lần qua flash session.

## 13. Mô tả thuật toán AI (`DOC-AI-01`, `DOC-AI-02`)
- **`DOC-AI-01` v2.0:** Phân loại 7 lớp (`invoice`, `purchase_order`, `contract`, `meeting_minutes`, `hr_policy`, `technical_spec`, `unknown`) dùng feature-group dropout `35%`, chuẩn hóa viết tắt văn phòng, TF-IDF đa seed + temperature calibration (`ECE = 0.0533`, coverage `89.45%`). Ablation bỏ layout đạt `0.9738` chứng minh mô hình học ngữ nghĩa nội dung thay vì khuôn dạng.
- **`DOC-AI-02` v2.0:** Trích xuất trường metadata có cấu trúc kèm vị trí dòng nguồn; mở rộng từ đồng nghĩa không dấu & regex mã tài liệu tổng quát; không bịa giá trị (`FP on missing = 0`).

## 14. Quy trình huấn luyện
- Chia tập hoàn toàn rời mẫu (template-disjoint split): `DOC-AI-01` (`3,255` docs, `skeleton_overlap = 0/201 = 0.0%`); `DOC-AI-02` (`skeleton_overlap = 0/179 = 0.0%`).
- Đã chuẩn bị `AI/Documents/ingest_real_data.py` và CSV template gán nhãn 2 người (tính Cohen's Kappa, chặn PII).

## 15. Kết quả đánh giá AI thực tế (`ai-audit-after.json`)
- **`DOC-AI-01` v2.0:** Test Macro-F1 **`0.9404`** (baseline TF-IDF `0.9233`), **blind OOD Macro-F1 tăng `0.1087 → 1.0000` (42/42)**, size `2,318.2 KB`, cold latency p50 `144.3 ms`.
- **`DOC-AI-02` v2.0:** Test Field F1 **`0.9958`** (unseen `v16–v20`: `0.9936`), **blind OOD recall tăng `69.23% (9/13) → 92.31% (12/13)`**, `FP on missing = 0`, size `43.9 KB`, cold latency p50 `128.7 ms`.
- Tích hợp offline: **`64/64 PASS`** (`11` file Python, `0` import mạng).

## 16. Hướng dẫn cài đặt
Xem `reports/final-upgrade/INSTALLATION_GUIDE.md`.

## 17. Hướng dẫn sử dụng
1. Đăng nhập tài khoản có quyền `access Documents`.
2. Tạo thư mục ở thanh bên trái, mở panel tải lên để kéo-thả 1 hoặc nhiều tệp (theo dõi thanh Quota dung lượng ngay bên dưới cây thư mục).
3. Dùng **Bộ lọc nâng cao** (`ext`, `tag`, ngày, người tạo, sắp xếp, tìm trong nội dung) hoặc chuyển đổi **List / Grid View** và **Sáng / Tối**.
4. Tick chọn nhiều tài liệu để thực hiện **Thao tác hàng loạt** (đảo yêu thích, di chuyển, thùng rác/khôi phục).
5. Mở chi tiết tài liệu để dùng 6 tab Inspector: **AI Phân loại** (kèm sửa nhãn), **AI Metadata**, **Chia sẻ** (link mật khẩu), **Phiên bản** (diff), **Quản lý** (gắn tag tự do, retention hold), **Nhật ký**.

## 18. Kết quả kiểm thử
- Bộ PHP Documents + Core: `documents_core` PASS 138, `documents_extended` PASS 155, `documents_phase14_features` PASS 29, `documents_final_upgrade` PASS 59, `ai_demo` PASS 102, `check` PASS 66, `sync` OK.
- Bộ Python AI Documents: **64/64 PASS**.
- E2E Chrome CDP 5 viewports (`360/390/768/1366/1920`) × `sv.documents.01`/`sv.documents.02`: xem `reports/final-upgrade/TEST_REPORT.md`.

## 19. Hạn chế
- Chưa có Tesseract OCR cục bộ cho PDF scan thuần ảnh (`BLK-03 🔒 BLOCKED`).
- `DocumentsController.php:302` cần đổi `value_json LIKE ?` sang `CAST(value_json AS TEXT) LIKE ?` trước khi dùng PostgreSQL làm CSDL chính.
- `DATA-01` chưa có corpus tài liệu doanh nghiệp thực tế ≥500 mẫu (`BLK-01 🔒 BLOCKED`).

## 20. Hướng phát triển
- Bổ sung Tesseract OCR tiếng Việt cục bộ (`vie+eng`) và pipeline RAG hỏi đáp tài liệu có trích dẫn nguồn chỉ trong phạm vi ACL của người đọc.
- Hỗ trợ chuyển đổi CSDL production sang PostgreSQL 16 (`deploy/docker/`) và tối ưu hóa tìm kiếm full-text (`tsvector` / FTS5).
- Hoàn thiện thu thập dữ liệu thật ẩn danh qua `ingest_real_data.py` để tái đánh giá v3.
