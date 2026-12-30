# Protocol thực nghiệm AI — Phân hệ Discuss (`DSC-AI-01`, `DSC-AI-02`)

> **Trạng thái hiện tại: `CHƯA ĐẠT / chưa có dữ liệu & model huấn luyện thật` · `G0: chưa chốt` · `G1–G4: chưa đạt`.**
> Tài liệu này khóa khung thực nghiệm theo `EXP-01..04`, `DATA-01..04`, `SYS-01..05`, `LOCAL-01..03` trong `AI_REQUIREMENTS_STANDARD.md` (v2.0, rà soát 15/12/2026) và mục 13 của [Modules/Discuss/REQUIREMENTS.md](../../Modules/Discuss/REQUIREMENTS.md). Không có dataset thật, checkpoint, kết quả đo hay phê duyệt G0 nào trong repo này.

## 1. Phạm vi và ánh xạ thực thể ERP.Core

| Task | Mã yêu cầu | Loại task theo chuẩn | Tham khảo hành vi | Bảng ERP.Core liên quan |
| --- | --- | --- | --- | --- |
| `DSC-AI-01` | `DSC-FR-06` / `DSC-MF-06` / `DSC-AC-06` | Grounded generation (Sinh nội dung có nguồn) | `TEAMS-RECAP` (chuyển thể sang thread văn bản, không cần ghi âm) | `dsc_channels`, `dsc_channel_members`, `dsc_messages`, `dsc_message_revisions`, `dsc_message_attachments`, `dsc_ai_jobs`, `dsc_audit_logs` |
| `DSC-AI-02` | `DSC-FR-07` / `DSC-MF-07` / `DSC-AC-07` | Action extraction (Trích hành động có cấu trúc) | `TEAMS-RECAP` (chuyển thể sang thread văn bản) | `dsc_channels`, `dsc_channel_members`, `dsc_messages`, `dsc_notifications`, `dsc_ai_jobs`, `dsc_ai_action_drafts`, `dsc_audit_logs` |

Hai tác vụ có **target, nhãn, loss, split, baseline, ablation và báo cáo riêng**. Dù dùng chung backbone nội bộ, mỗi tác vụ phải công bố phần tham số học/adapter riêng và **không cộng trùng mẫu** để che thiếu dữ liệu (`DATA-04`).

## 2. Đặc tả Input / Output và Cutoff / As-of

### 2.1. `DSC-AI-01` — Tóm tắt luồng thảo luận có trích dẫn tin nhắn

- **Câu hỏi nghiệp vụ:** Từ một snapshot luồng hội thoại trong kênh mà người yêu cầu đang có quyền đọc, sinh bản tóm tắt các quyết định và vấn đề còn mở/chưa thống nhất kèm `message_ids` bằng chứng, hoặc `abstained` khi thiếu/mâu thuẫn nguồn.
- **Đơn vị dự đoán:** Một cặp `(channel_id, thread_root_id hoặc time_window, cutoff_at, requester_id)`.
- **Input hợp lệ tại `cutoff_at`:**
  - Các dòng `dsc_messages` thuộc phạm vi kênh mà `requester_id` là thành viên `active` tại `cutoff_at`, có `sent_at <= cutoff_at`, **chưa xóa mềm** (`deleted_at IS NULL`) và **không phải `retracted`**.
  - Thông tin `author_id`, `sent_at` (UTC + múi giờ kênh), `reply_to_id`, `edit_version` hợp lệ tại `cutoff_at` (dùng snapshot từ `dsc_message_revisions` nếu tin bị sửa sau `cutoff_at` để mô phỏng đúng as-of).
  - Tham chiếu tệp đính kèm chỉ khi người yêu cầu còn quyền đọc (`local_upload` chưa thu hồi; `documents_ref` được phép qua `DocumentAccessContract::describe()`).
- **Cấm dùng làm input (`DATA-03`):** Tin nhắn gửi sau `cutoff_at`; tin nhắn đã xóa/thu hồi sau `cutoff_at` (đặc biệt bản nội dung gốc đã thu hồi); kênh mà người yêu cầu đã rời/mất quyền; bản sửa tương lai trong `dsc_message_revisions`.
- **Output (`dsc_ai_jobs.output_payload`):**
  - `summary_bullets[]`: `{ text, claim_type: decision|discussion|fact, message_ids[], source_spans[] }`.
  - `disagreements[]` / `open_issues[]`: `{ topic, positions[], message_ids[] }`.
  - `cutoff_at`, `input_snapshot_hash` (SHA-256), `model_version`, `checkpoint_sha256`, `schema_version`, `confidence`, `uncertainty_note`, `abstain_reason` (nếu `status = abstained`).
- **Ngân sách/biên nghiệp vụ (`DSC-AI-01-RQ-08`):** Chỉ hiển thị trong kênh gốc cho thành viên có quyền đọc nguồn; không tự gửi sang kênh khác; không ghi đè nội dung tin nhắn.

### 2.2. `DSC-AI-02` — Trích hành động, người nhận và thời hạn từ hội thoại

- **Câu hỏi nghiệp vụ:** Từ một luồng hội thoại văn bản có timestamp và múi giờ, trích danh sách hành động nháp gồm nội dung hành động, người chịu trách nhiệm (`owner_id` hoặc `unknown`), hạn hoàn thành (`due_at` hoặc `null`), trạng thái cam kết (`proposed|agreed|cancelled|completed`) và bằng chứng `message_ids`.
- **Đơn vị dự đoán:** Một thread/cửa sổ hội thoại `(channel_id, thread_id, cutoff_at, timezone)` chứa 0 hoặc nhiều action instances.
- **Input hợp lệ tại `cutoff_at`:**
  - Chuỗi `dsc_messages` hợp lệ tại `cutoff_at` (không gồm tin xóa/thu hồi hoặc ngoài quyền), danh sách `mention` user IDs thực sự đang thuộc kênh, `sent_at` + múi giờ gốc (vd `Asia/Ho_Chi_Minh`) và danh sách project/người được phép tham chiếu.
  - Chuẩn hóa ngày tương đối ("mai", "thứ Sáu tới", "cuối tuần") **chỉ dựa trên `sent_at` của tin phát sinh/chỉnh sửa cam kết** tại `cutoff_at`, không dùng thời điểm chạy batch.
- **Cấm dùng làm input (`DATA-03`):** Tin nhắn xác nhận hoàn thành/hủy xuất hiện **sau** `cutoff_at`; trạng thái `decision_status` do người dùng chọn trên `dsc_ai_action_drafts` của cùng thread.
- **Output (`dsc_ai_action_drafts` + `dsc_ai_jobs.output_payload`):**
  - Danh sách `{ title, action_span, owner_id|null, owner_status: resolved|unknown, due_at|null, due_resolution_note, detected_status: proposed|agreed|cancelled|completed, source_message_ids[], confidence }`.
  - Metadata truy vết: `cutoff_at`, `input_snapshot_hash`, `model_version`, `checkpoint_sha256`, `schema_version`, `abstain_reason`.
- **Ngân sách/biên nghiệp vụ (`DSC-AI-02-RQ-08`):** Không mặc định người được `@mention` là `owner_id`. Mọi bản nháp bắt buộc có người dùng xác nhận (`accepted`/`rejected` + lý do) trước khi tạo task/nhắc việc.

## 3. Quy mô sàn dữ liệu và chiến lược chia tập (`DATA-03`, `DATA-04`)

| Tiêu chí | `DSC-AI-01` (Grounded generation) | `DSC-AI-02` (Action extraction) |
| --- | --- | --- |
| Quy mô sàn tổng (`DATA-04`) | **≥ 500** cặp input–output đã review bởi con người | **≥ 500** thread và **≥ 1.000** action instances đã gán nhãn |
| Tập test tối thiểu | **≥ 100** input test độc lập; trong đó **≥ 20%** thiếu/mâu thuẫn nguồn hoặc dễ bịa dữ kiện | **≥ 100** thread test độc lập (gồm cả `no-action` threads, đổi owner/deadline và việc đã hủy) |
| Tỷ lệ split mặc định (`DATA-03`) | Train **70%** / Validation **15%** / Test **15%** (khóa trước train; ngoại lệ phải duyệt ở G0) | Train **70%** / Validation **15%** / Test **15%** (khóa trước train; ngoại lệ phải duyệt ở G0) |
| Khóa group chống rò rỉ | Group theo `(channel_id, root_thread_id / conversation_cluster_id)`; các paraphrase, bản cắt ngắn hoặc snapshot khác `cutoff_at` của cùng thread **phải ở cùng split** | Group theo `(channel_id, root_thread_id)`; **không cắt các reply** cùng thread sang hai split khác nhau |
| Split thời gian / rolling-origin | Nếu có chuỗi theo dõi dài: giữ holdout thời gian cuối cùng; áp dụng ≥ 3 rolling-origin folds nếu đo drift theo thời gian | Ưu tiên holdout theo `channel_id` mới + cửa sổ thời gian cuối cùng để kiểm tra tổng quát hóa cách nói và ngày tương đối |
| Khử trùng trước chia tập | Hash chuẩn hóa chuỗi hội thoại + kiểm tra gần trùng (minhash/shingle); chia tập **trước** augmentation, oversampling và học vocabulary/normalizer | Tương tự; chia tập **trước** thay thế tên/ngày tổng hợp (nếu có dùng để bổ sung train) |
| Quy tắc khóa test | Không tune ngưỡng confidence, chọn checkpoint hay sửa prompt/rubric bằng tập test cuối. Chỉ mở test khi cấu hình đã khóa | Không tune ngưỡng phát hiện action/abstain bằng tập test cuối |
| Dữ liệu tổng hợp (`DATA-01`) | Chỉ bổ sung train/stress test/fixture; **cấm** dùng tập test toàn dữ liệu tự sinh theo rule | Chỉ bổ sung train/stress test/fixture; **cấm** dùng tập test toàn dữ liệu tự sinh theo rule |
| Tình trạng hiện tại | **CHƯA CÓ** (0 mẫu thật được thu thập/phê duyệt) | **CHƯA CÓ** (0 mẫu thật được thu thập/phê duyệt) |

## 4. Phương pháp đề xuất, Baseline công bằng (`EXP-02`) và Ablation (`EXP-03`)

### 4.1. `DSC-AI-01` — Tóm tắt có trích dẫn

- **Phương pháp tự học dự kiến (chưa huấn luyện):** Fine-tune backbone mã nguồn mở có giấy phép phù hợp (vd Qwen 2.5 Instruct nội bộ hoặc dialogue summarizer encoder-decoder) bằng **LoRA / adapter** có công bố phần đóng băng, phần học, số tham số học, loss (cross-entropy có trọng số citation/pointer), chunking hội thoại dài + speaker attribution và cơ chế abstain khi độ chắc chắn thấp.
- **Tối thiểu 2 Baseline công bằng (cùng split, cùng snapshot, cùng giới hạn nội bộ):**
  1. **Rule/Extractive baseline:** Lead/last-message extractive summary (ưu tiên câu cuối hoặc câu chứa từ khóa chốt) gắn nguyên `message_id` nguồn.
  2. **Frozen backbone baseline:** Model nền chưa fine-tune (zero-shot/prompt cố định nội bộ, cùng ngân sách token và cùng bộ nguồn tại `cutoff_at`).
- **Tối thiểu 2 Ablation có lý do (`EXP-03`):**
  1. **Bỏ speaker attribution / reply-link structure** (nối phẳng text không có `author_id` và `reply_to_id`) để chứng minh cấu trúc luồng thảo luận có tác dụng.
  2. **Bỏ adapter fine-tuned** (hoặc bỏ thành phần huấn luyện citation grounding / bỏ chunk overlap) để chứng minh phần tự học cải thiện factual grounding và khả năng từ chối.

### 4.2. `DSC-AI-02` — Trích hành động, người nhận và thời hạn

- **Phương pháp tự học dự kiến (chưa huấn luyện):** Fine-tune mô hình **span + relation** hoặc **structured decoder** (LoRA trên backbone nội bộ hoặc encoder-based token/relation classifier) đồng thời dự đoán `action_span`, quan hệ `owner_id`, `due_at` (kết hợp bộ chuẩn hóa ngày xác định theo timezone có kiểm thử riêng) và nhãn `detected_status`.
- **Tối thiểu 2 Baseline công bằng (cùng split, cùng input):**
  1. **Rule baseline:** Parser regex/mention + nhận diện từ khóa giao việc + bộ phân tích ngày tương đối xác định (không học).
  2. **Frozen structured model baseline:** Model nền chưa fine-tune sinh JSON có schema cố định trên cùng ngữ cảnh.
- **Tối thiểu 2 Ablation có lý do (`EXP-03`):**
  1. **Bỏ ngữ cảnh thời gian / chuỗi reply sau đó** (không thấy tin sửa deadline/hủy việc cùng thread trước `cutoff_at`) để đo khả năng xử lý cập nhật/hủy.
  2. **Bỏ fine-tune relation/status head** (hoặc gán cứng `owner = @mention đầu tiên` / bỏ hard-negative `no-action` & câu hỏi) để chứng minh phần học tránh nhầm mention thành giao việc.

## 5. Metric, Ngưỡng ban đầu (`EXP-04`, mục 5 chuẩn AI) và Bootstrap CI

> Các ngưỡng dưới đây là **ngưỡng đề bài ban đầu** từ `AI_REQUIREMENTS_STANDARD.md` mục 5, **chưa có kết quả đo**. Chỉ được điều chỉnh tại cổng G0 bằng văn bản phê duyệt trước khi huấn luyện; cấm hạ sau khi mở test.

### 5.1. `DSC-AI-01` — Grounded generation

| Chỉ số | Ngưỡng ban đầu | Ghi chú bắt buộc |
| --- | --- | --- |
| Tỷ lệ factual claims có nguồn hỗ trợ (trên output được chấp nhận) | **≥ 95%** | Kiểm chứng theo span/message ID bởi người chấm (không dùng model ngoài làm judge) |
| Tỷ lệ từ chối/cảnh báo đúng khi thiếu/mâu thuẫn nguồn | **≥ 90%** | Đo trên slice ≥ 20% ca thiếu/mâu thuẫn nguồn |
| Tỷ lệ input answerable tạo output đủ ý theo rubric đã khóa | **≥ 80%** | Chống gian lận bằng cách từ chối mọi input |
| Cải thiện so với baseline mạnh nhất đã khóa | **≥ 5 điểm %** (metric 0–1) | Báo cáo CI 95% của hiệu số; không chỉ dùng BLEU/ROUGE |
| Metric phụ bắt buộc | Coverage, abstain rate, disagreement recall, calibration/ECE (nếu công bố score), tỷ lệ trích dẫn tin bị cấm | Không dùng một số trung bình che slice hỏng |

### 5.2. `DSC-AI-02` — Action extraction

| Chỉ số | Ngưỡng ban đầu | Ghi chú bắt buộc |
| --- | --- | --- |
| Action span F1 | **≥ 0,80** | Khớp theo rubric đã khóa (strict/relaxed ghi rõ) |
| Owner exact match (trên action có trường owner) | **≥ 0,80** | Báo cáo riêng slice owner **không** được `@mention` và `unknown` |
| Due-date exact match (trên action có trường due) | **≥ 0,80** | Đã chuẩn hóa theo timezone gốc của thread |
| False task rate trên no-action threads | **≤ 5%** | Tránh spam đề nghị hành động giả từ câu hỏi/tán gẫu |
| Cải thiện so với baseline mạnh nhất đã khóa | **≥ 5 điểm %** (metric 0–1) | Báo cáo CI 95% của hiệu số |
| Metric phụ bắt buộc | Status F1 (`proposed|agreed|cancelled|completed`), calibration/ECE (nếu có score), Brier | Báo cáo riêng theo từng slice khó |

### 5.3. Khoảng tin cậy, Seed và Phân tích lỗi

- **Seeds:** Chạy tối thiểu **3 seeds** cố định cho mỗi cấu hình có yếu tố ngẫu nhiên (báo cáo mean ± std và min/max).
- **Bootstrap CI 95%:** Lấy mẫu lại theo **đơn vị độc lập (`thread_id`)**, khuyến nghị `B = 1.000`–`2.000` lần; nếu CI hai mô hình chồng lấn không tuyên bố chắc chắn mô hình mới vượt trội.
- **Confusion matrix / Error distribution:** `DSC-AI-01` báo cáo phân bố loại lỗi (bịa dữ kiện, sai người nói, sai citation ID, bỏ sót phủ định/sửa quyết định, không từ chối khi thiếu nguồn); `DSC-AI-02` báo cáo confusion matrix của `detected_status`, phân bố lỗi owner/date/spurious task.
- **Phân tích lỗi thực (`EXP-04`):** Lập danh sách **≥ 20 lỗi thực cho mỗi chức năng** (tối thiểu 20 cho `DSC-AI-01`, 20 cho `DSC-AI-02`) với cột: `input_id`, `prediction`, `ground_truth`, `slice`, `hypothesis_cause`, `impact_scope`, `mitigation`. Tách riêng tập lỗi dùng khi phát triển với test cuối.

## 6. Ca khó bắt buộc và kết hợp đa điều kiện (`DSC-AI-01-RQ-05`, `DSC-AI-02-RQ-05`)

- **`DSC-AI-01`:** (1) Nói đùa/mỉa mai; (2) Phủ định; (3) Sửa quyết định ở tin sau; (4) Tin đã xóa/thu hồi; (5) Trộn nhiều chủ đề trong một thread; (6) Thành viên mất quyền đọc kênh/file đính kèm. Bắt buộc có ca kiểm thử kết hợp **≥ 2 điều kiện khó cùng lúc** (vd: trộn 2 chủ đề + sửa quyết định sau đó + tin cũ bị thu hồi).
- **`DSC-AI-02`:** (1) Ngày tương đối theo timezone; (2) Giao việc cho người không được `@mention`; (3) Đổi deadline nhiều lần; (4) Việc đã hủy; (5) Câu hỏi/đề nghị chưa phải cam kết. Bắt buộc có ca kết hợp **≥ 2 điều kiện khó cùng lúc** (vd: đổi deadline bằng ngày tương đối + giao người không được mention rồi hủy ở tin sau).

## 7. Ngân sách phần cứng, Vận hành (`SYS-04`) và Ma trận 30 ca tích hợp (`SYS-05`)

- **Ngân sách phần cứng & latency:** `<chưa chốt tại G0 — ghi rõ GPU/VRAM/RAM/CPU, p50/p95 queue wait, p50/p95 inference, model size, throughput khi duyệt G0>`. Không áp mặc định 5 giây cho lượt sinh dài.
- **Vòng đời dự đoán (`SYS-01`):** `requested → queued → running → proposed / abstained / failed → accepted / rejected / expired`. Kiểm tra quyền tại lúc tạo job, lúc worker chạy và trước khi trả/áp kết quả (`SYS-02`).
- **Tối thiểu 30 ca kiểm tra tích hợp cho MỖI chức năng (`SYS-05`):** Phải có dữ liệu test và kết quả mong đợi bao phủ đủ 10 nhóm: (1) happy path, (2) thiếu dữ liệu, (3) OOD/cold-start, (4) mâu thuẫn nội dung, (5) confidence thấp/abstain, (6) không có quyền / IDOR / kênh đã rời, (7) nguồn đổi version / tin bị thu hồi hoặc xóa làm kết quả `expired`, (8) retry trùng `idempotency_key` & chấp nhận đồng thời, (9) model down / timeout / worker restart / OOM, (10) người dùng từ chối kèm lý do override + các ca khó riêng ở mục 6.
- **Phân bổ gợi ý 30 ca/task:** 3 happy + 3 thiếu dữ liệu + 3 OOD/cold-start + 3 mâu thuẫn + 3 abstain + 3 ACL/IDOR + 3 stale/revoked + 3 retry/concurrent + 3 fault/OOM + 3 reject/override (tổng 30; bổ sung thêm ca kết hợp ≥ 2 điều kiện khó).

## 8. Không gian tuning & Khóa định danh trước chạy (`EXP-01`)

| Hạng mục | `DSC-AI-01` | `DSC-AI-02` |
| --- | --- | --- |
| Backbone & phiên bản | `<chưa chốt ở G0>` | `<chưa chốt ở G0>` |
| License backbone | `<chưa xác minh>` | `<chưa xác minh>` |
| Tuning space (LR, LoRA rank, epochs, chunk/max_len, abstain threshold) | `<chưa chốt ở G0>` | `<chưa chốt ở G0>` |
| Dataset manifest SHA-256 | `<chưa có — điền ở G1>` | `<chưa có — điền ở G1>` |
| Split hashes (train/val/test) | `<chưa có — điền ở G1>` | `<chưa có — điền ở G1>` |
| Seeds (≥ 3) | `<chưa chốt — vd 42, 123, 2026>` | `<chưa chốt — vd 42, 123, 2026>` |
| Ngân sách thời gian / GPU-hours | `<chưa chốt ở G0>` | `<chưa chốt ở G0>` |
| Người review & duyệt G0 | `<chưa phân công / chưa duyệt>` | `<chưa phân công / chưa duyệt>` |

## 9. Cổng nghiệm thu G0–G4 (trạng thái hiện tại)

| Cổng | Trạng thái | Điều kiện để mở cổng kế tiếp |
| --- | --- | --- |
| `G0 — Chốt bài toán` | **Chưa chốt** | Chốt policy privacy/retention, quyền sửa/xóa, quy trình chuyển action draft sang task, tính khả thi dữ liệu, protocol và hardware budget bởi Leader/chủ nhiệm. |
| `G1 — Dữ liệu` | **Chưa đạt** | Hoàn thành manifest khớp [dataset_manifest.schema.json](dataset_manifest.schema.json), [labeling_guide.md](labeling_guide.md), split hashes, kiểm tra rò rỉ, phân bố nhãn và agreement ≥ 20% double annotation. |
| `G2 — Model` | **Chưa đạt** | Code train/infer/eval chạy lại bằng lệnh, checkpoints + SHA-256 ngoài Git, 2 baseline, 2 ablation, metrics + slices + bootstrap CI + ≥ 20 phân tích lỗi/task. |
| `G3 — Tích hợp` | **Chưa đạt** | API/UI/queue nối `dsc_ai_jobs` & `dsc_ai_action_drafts`, 30 ca tích hợp/task, kiểm tra quyền/version/idempotency/model-down. |
| `G4 — Nghiệm thu` | **Chưa đạt** | Demo E2E 7 flows từ checkout sạch, rollback checkpoint, bằng chứng [local_network_allowlist.md](local_network_allowlist.md) offline. |
