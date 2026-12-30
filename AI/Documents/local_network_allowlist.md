# Danh sách cho phép mạng nội bộ & Checklist Offline — Documents (`LOCAL-01..03`)

> **Trạng thái hiện tại: `CHƯA ĐẠT` — chưa có runtime model server nội bộ, firewall deny-egress hay bằng chứng kiểm thử offline (`LOCAL-03`).**
> Tài liệu này thiết lập yêu cầu bắt buộc cho `DOC-AI-01` và `DOC-AI-02` theo mục 7 của `AI_REQUIREMENTS_STANDARD.md`.

## 1. Ranh giới cấm tuyệt đối (`LOCAL-01`)

Trong mọi luồng parse/OCR, gán nhãn, huấn luyện, đánh giá và suy luận của `DOC-AI-01` và `DOC-AI-02`, **cấm tuyệt đối**:

- Gọi API model/document-AI/OCR bên ngoài (OpenAI, Anthropic, Gemini, Google Document AI, Azure AI Document Intelligence, AWS Textract, OCR.space, Hugging Face Inference API, v.v.).
- Proxy trung gian đến vendor, **cloud fallback** khi model nội bộ hoặc parser cục bộ lỗi/timeout/OOM.
- Remote model judge chấm chất lượng phân loại hoặc trích xuất metadata.
- Gửi nội dung tài liệu, tên file, metadata, hoặc prompt qua telemetry/callback/webhook bên ngoài.
- Tải trọng số, tokenizer, bộ font/OCR language pack âm thầm lúc runtime đang chạy (phải chuẩn bị sẵn trong bước build có kiểm soát kèm license + SHA-256).

## 2. Registry Endpoint nội bộ được phép (`LOCAL-02` — điền khi triển khai)

| Service nội bộ | Giao thức / Host / Port dự kiến | Chủ vận hành | Image / Model SHA-256 | Mục đích | Trạng thái xác minh |
| --- | --- | --- | --- | --- | --- |
| ERP.Core Laravel Web & Queue Worker | `http://laravel-app:8000` (nội bộ Docker/máy cục bộ) | Nhóm ERP.Core / SV | `<chưa có>` | Nhận job `doc_ai_jobs`, chạy `RenderText`, kiểm tra `DocumentAccessService` | Chưa khóa mạng |
| Model Inference Server (Ollama / vLLM / Python internal server) | `http://127.0.0.1:11434` hoặc `http://documents-ai-server:8081` | Nhóm Documents | `<chưa có>` | Chạy suy luận checkpoint tự huấn luyện `DOC-AI-01` & `DOC-AI-02` | Chưa triển khai |
| Local Parser / OCR Worker (khi bổ sung PDF/OCR sau G0) | `http://documents-ocr-local:8082` (tùy chọn) | Nhóm Documents | `<chưa có — hiện chưa có OCR binary>` | Parse PDF/OCR cục bộ hoàn toàn offline | Chưa triển khai |
| Database / Queue store nội bộ | `<DB host:port nội bộ>` | Nhóm ERP.Core / SV | `<chưa có>` | Lưu `doc_ai_jobs`, `doc_ai_suggestions`, `doc_metadata_*`, `doc_audit_logs` | Chưa xác minh Docker |

> **Lưu ý (`LOCAL-01`):** "Không có API key" hoặc IP thuộc dải private (`10.x`, `172.16.x`, `192.168.x`) **không** tự chứng minh endpoint thuộc nhóm. Mọi endpoint phải có chủ vận hành và checksum.

## 3. Kiểm soát kỹ thuật bắt buộc cho Documents (`LOCAL-02`)

- [ ] **Allowlist URL cố định ở server:** Chỉ gọi service/port nội bộ trong bảng trên; validate scheme/host/port và **chặn HTTP redirect** ra ngoài allowlist. Không mở ô nhập URL model/OCR tùy ý trên giao diện settings.
- [ ] **Deny-egress ở tầng mạng:** Firewall / Docker `internal: true` chặn toàn bộ DNS, IPv4, IPv6 và proxy ra Internet trong container worker, parser, train và evaluate.
- [ ] **Tắt cloud mode & telemetry:** Thiết lập biến môi trường offline (`OLLAMA_NO_CLOUD=1`, `HF_HUB_OFFLINE=1`, `TRANSFORMERS_OFFLINE=1`, `trust_remote_code=False`). Các cờ này không thay thế firewall/allowlist.
- [ ] **Chống egress qua nội dung tài liệu (`LOCAL-02`):**
  - **Markdown:** `SafeMarkdownRenderer` phải chặn ảnh URL ngoài (`http://`, `https://`, `data:`, `javascript:`) để ngăn tracking pixel và rò rỉ IP/referrers; không tự fetch link preview.
  - **DOCX:** Tải XML với `LIBXML_NONET`, không bật DTD/external entity expansion (chặn XXE/SSRF qua file `.docx`), từ chối `.docm` và chặn zip bomb (≤ 5 MB đọc stream thực).
  - **Share link / callback:** Không cho phép người dùng gắn webhook/callback ra ngoài khi tài liệu được xem hoặc trích xuất xong.
  - Coi nội dung tài liệu và prompt là **dữ liệu không tin cậy** (phòng prompt injection bên trong văn bản tài liệu).
- [ ] **Chống rò rỉ qua log/metrics:** Không ghi toàn văn tài liệu, OCR text, giá trị metadata nhạy cảm, share-link token gốc hoặc prompt vào log/metrics; chỉ ghi `job_id`, `document_id`, `version_id`, `input_snapshot_hash`, `model_version`, mã lỗi và latency.

## 4. Checklist bằng chứng nghiệm thu offline (`LOCAL-03`)

- [ ] **Bài kiểm 1 — Chạy đầy đủ khi ngắt Internet:** Khởi động runtime ở chế độ deny-egress với model/artifact đã chuẩn bị sẵn; chạy end-to-end `upload/parse → queue → DOC-AI-01/02 inference → validator/schema check → đề xuất kèm span nguồn → người duyệt xác nhận/từ chối`.
- [ ] **Bài kiểm 2 — Thử tấn công cấu hình/redirect & tài liệu độc hại:**
  - Endpoint vendor, domain giả, IP công cộng, và HTTP `302` redirect nội bộ → ngoài đều bị chặn **trước khi gửi dữ liệu**.
  - Tài liệu `.md` có `<img src="https://...">` / `![x](https://...)` và file `.docx` có external entity DTD đều **không** phát sinh kết nối ra ngoài.
- [ ] **Bài kiểm 3 — Timeout / Retry / Error:** Ngắt model server hoặc ép timeout/OOM: job chuyển `failed` có mã theo dõi, **không phát sinh cloud fallback**, nghiệp vụ tải/xem/chia sẻ/quản lý phiên bản gốc của Documents vẫn hoạt động bình thường.
- [ ] **Bài kiểm 4 — Hồ sơ kiểm chứng thực:** Nộp cấu hình Docker network/firewall/allowlist, danh sách endpoint thực, dependency audit và **network trace / firewall deny logs**. HTTP fake trong unit test **không đủ** đạt `LOCAL-03`.
- [ ] **Bài kiểm 5 — Rà soát log/metrics:** Xác nhận log không chứa nội dung tài liệu, share-link token plaintext, prompt, PII hoặc secret.
