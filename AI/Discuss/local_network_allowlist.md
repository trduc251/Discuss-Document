# Danh sách cho phép mạng nội bộ & Checklist Offline — Discuss (`LOCAL-01..03`)

> **Trạng thái hiện tại: `CHƯA ĐẠT` — chưa có runtime model server nội bộ, firewall deny-egress hay bằng chứng kiểm thử offline (`LOCAL-03`).**
> Tài liệu này thiết lập yêu cầu bắt buộc cho `DSC-AI-01` và `DSC-AI-02` theo mục 7 của `AI_REQUIREMENTS_STANDARD.md`.

## 1. Ranh giới cấm tuyệt đối (`LOCAL-01`)

Trong mọi luồng thu thập/gán nhãn, huấn luyện, đánh giá và suy luận của `DSC-AI-01` và `DSC-AI-02`, **cấm tuyệt đối**:

- Gọi API model thương mại bên ngoài (OpenAI, Anthropic, Gemini, Cohere, Groq, Hugging Face Inference API, v.v.).
- Proxy trung gian đến nhà cung cấp cloud, **cloud fallback** khi model nội bộ timeout/OOM/down.
- Remote model judge (dùng API ngoài chấm factual grounding hoặc action F1).
- Gửi nội dung tin nhắn, tên người dùng, tệp đính kèm hoặc prompt qua telemetry/Sentry/analytics.
- Web search hoặc tải weight/tokenizer/dependency âm thầm trong lúc runtime đang chạy (mọi artifact được tải ở **bước chuẩn bị có kiểm soát**, kiểm tra license + SHA-256 trước khi khóa mạng).

## 2. Registry Endpoint nội bộ được phép (`LOCAL-02` — điền khi triển khai)

| Service nội bộ | Giao thức / Host / Port dự kiến | Chủ vận hành | Image / Model SHA-256 | Mục đích | Trạng thái xác minh |
| --- | --- | --- | --- | --- | --- |
| ERP.Core Laravel Web & Queue Worker | `http://laravel-app:8000` (nội bộ Docker/máy cục bộ) | Nhóm ERP.Core / SV | `<chưa có>` | Nhận job `dsc_ai_jobs`, kiểm tra quyền `ChannelAccessService`, đọc `dsc_messages` | Chưa khóa mạng |
| Model Inference Server (Ollama / vLLM / Python internal server) | `http://127.0.0.1:11434` hoặc `http://discuss-ai-server:8080` | Nhóm Discuss | `<chưa có>` | Chạy suy luận checkpoint tự huấn luyện `DSC-AI-01` & `DSC-AI-02` | Chưa triển khai |
| Database / Queue store nội bộ | `<DB host:port nội bộ>` | Nhóm ERP.Core / SV | `<chưa có>` | Lưu `dsc_ai_jobs`, `dsc_ai_action_drafts`, `dsc_audit_logs` | Chưa xác minh Docker |
| Vector store nội bộ (chỉ nếu protocol cần) | `http://qdrant:6333` (tùy chọn) | `<chưa chốt>` | `<chưa có>` | Chỉ dùng nếu thiết kế G0 phê duyệt | Chưa dùng |

> **Lưu ý (`LOCAL-01`):** "Không có API key" hoặc IP thuộc dải private (`10.x`, `172.16.x`, `192.168.x`) **không** tự chứng minh endpoint do nhóm vận hành. Mọi endpoint phải ghi rõ chủ vận hành và checksum.

## 3. Kiểm soát kỹ thuật bắt buộc cho Discuss (`LOCAL-02`)

- [ ] **Allowlist URL cố định ở server:** Chỉ cho phép service/port nội bộ trong danh sách trên; validate scheme/host/port và **chặn HTTP redirect** ra ngoài allowlist. Không mở ô nhập URL model tùy ý trên giao diện settings.
- [ ] **Deny-egress ở tầng mạng:** Firewall / Docker `internal: true` chặn toàn bộ DNS, IPv4, IPv6 và proxy ra Internet trong container worker, train và evaluate; chỉ mở thông giữa service nội bộ đã khai báo.
- [ ] **Tắt cloud mode & telemetry:** Thiết lập biến môi trường offline (vd `OLLAMA_NO_CLOUD=1`, `HF_HUB_OFFLINE=1`, `TRANSFORMERS_OFFLINE=1`, tắt telemetry/remote code `trust_remote_code=False`). Các cờ này **chỉ là lớp bổ sung**, không thay firewall/allowlist.
- [ ] **Chống rò rỉ dữ liệu qua nội dung tin nhắn:** Discuss không tự fetch link preview từ URL ngoài trong `dsc_messages.body`; không render `<img>` từ URL ngoài hay tracking pixel trong giao diện; không gửi nội dung `documents_ref` hoặc `local_upload` ra ngoài. Coi nội dung tin nhắn và prompt là **dữ liệu không tin cậy**, không phải lệnh thực thi.
- [ ] **Chống rò rỉ qua log/metrics:** Không ghi toàn văn `dsc_messages.body`, prompt, token hay bí mật ứng dụng vào log/exception trace/metrics; chỉ ghi `job_id`, `input_snapshot_hash`, `model_version`, mã lỗi và latency.

## 4. Checklist bằng chứng nghiệm thu offline (`LOCAL-03`)

- [ ] **Bài kiểm 1 — Chạy đầy đủ khi ngắt Internet:** Khởi động runtime ở chế độ deny-egress với model/artifact đã chuẩn bị sẵn; chạy end-to-end `snapshot → queue → DSC-AI-01/02 inference → verify/validate → đề xuất có citation → người duyệt xác nhận/từ chối`.
- [ ] **Bài kiểm 2 — Thử tấn công cấu hình/redirect:** Cấu hình endpoint vendor, domain giả, IP công cộng, và endpoint nội bộ trả HTTP `302` redirect sang URL ngoài: tất cả đều bị chặn **trước khi gửi payload**.
- [ ] **Bài kiểm 3 — Timeout / Retry / Error:** Ngắt model server hoặc ép timeout/OOM: job chuyển `failed` có mã theo dõi, **không phát sinh cloud fallback**, luồng nhắn tin/kênh gốc của Discuss vẫn hoạt động bình thường.
- [ ] **Bài kiểm 4 — Hồ sơ kiểm chứng thực:** Nộp cấu hình Docker network/firewall/allowlist, danh sách endpoint thực, dependency audit (không chứa SDK cloud vendor đang gọi ở runtime) và **network trace / firewall deny logs**. HTTP fake trong unit test **không đủ** đạt `LOCAL-03`.
- [ ] **Bài kiểm 5 — Rà soát log/metrics:** Xác nhận log không chứa prompt, nội dung hội thoại, PII hoặc secret ngoài phạm vi cho phép.
