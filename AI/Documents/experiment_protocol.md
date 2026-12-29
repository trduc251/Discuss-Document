# Protocol thực nghiệm AI — Phân hệ Documents (`DOC-AI-01`, `DOC-AI-02`)

> **Trạng thái hiện tại: `CHƯA ĐẠT / chưa có dữ liệu & model huấn luyện thật` · `G0: chưa chốt` · `G1–G4: chưa đạt`.**
> Tài liệu này khóa khung thực nghiệm theo `EXP-01..04`, `DATA-01..04`, `SYS-01..05`, `LOCAL-01..03` trong `AI_REQUIREMENTS_STANDARD.md` (v2.0, rà soát 15/12/2026) và mục 13 của [Modules/Documents/REQUIREMENTS.md](../../Modules/Documents/REQUIREMENTS.md). Không có dataset thật, checkpoint, kết quả đo hay phê duyệt G0 nào trong repo này.

## 1. Phạm vi và ánh xạ thực thể ERP.Core

| Task | Mã yêu cầu | Loại task theo chuẩn | Tham khảo hành vi | Bảng ERP.Core liên quan |
| --- | --- | --- | --- | --- |
| `DOC-AI-01` | `DOC-FR-06` / `DOC-MF-06` / `DOC-AC-06` | Classification (Phân loại phân cấp + `unknown`) | `ODOO-SORT` (chuyển thể vào cây thư mục & ACL của ERP.Core) | `doc_folders`, `doc_documents`, `doc_versions`, `doc_permissions`, `doc_ai_jobs`, `doc_ai_suggestions`, `doc_audit_logs` |
| `DOC-AI-02` | `DOC-FR-07` / `DOC-MF-07` / `DOC-AC-07` | Extraction / Schema (Trích metadata có cấu trúc theo ≥ 3 schema) | `SAP-DOC` (chuyển thể vào `doc_metadata_schemas` / `doc_metadata_values`) | `doc_documents`, `doc_versions`, `doc_metadata_schemas`, `doc_metadata_values`, `doc_ai_jobs`, `doc_ai_suggestions`, `doc_audit_logs` |

Hai tác vụ có **target, nhãn, loss, split, baseline, ablation và báo cáo riêng**. Nếu cùng dùng một kho tài liệu nguồn, bắt buộc khai báo `shared_with_task_id` trong manifest và **không cộng trùng mẫu** để che thiếu dữ liệu (`DATA-04`).

## 2. Đặc tả Input / Output và Cutoff / As-of

### 2.1. `DOC-AI-01` — Phân loại tài liệu và đề xuất vị trí trong cây thư mục

- **Câu hỏi nghiệp vụ:** Từ nội dung văn bản/layout đã trích của một phiên bản tài liệu (`doc_versions`), taxonomy loại tài liệu (`doc_type_code`) và cây thư mục mà người yêu cầu được phép quản lý tại `cutoff_at`, đề xuất loại tài liệu và danh sách thư mục đích phù hợp (hoặc `unknown`/abstain khi thiếu căn cứ hoặc không có thư mục đích hợp lệ).
- **Đơn vị dự đoán:** Một cặp `(document_id, version_id, taxonomy_version, folder_tree_snapshot_at, requester_id)`.
- **Input hợp lệ tại `cutoff_at`:**
  - Nội dung đã parse/render của `doc_versions` (`.txt`, `.md`, `.docx`; PDF/OCR chỉ bổ sung sau khi triển khai parser cục bộ), kèm `parser_version`, `sha256` và cờ cảnh báo chất lượng text (vd cảnh báo `cần đối chiếu/OCR`).
  - Danh sách nhãn `taxonomy` đã chốt ở G0 và cây `doc_folders` ở trạng thái `active` mà `requester_id` có quyền đích hợp lệ tại `cutoff_at`.
- **Cấm dùng làm input (`DATA-03`):** Tên thư mục hiện tại của chính tài liệu (nếu tài liệu đã từng được phân loại thủ công), đường dẫn lưu trữ nội bộ có gợi ý nhãn, `doc_type_code` đã gán tay sau đó, `doc_metadata_values` có `status = confirmed` được nhập sau `cutoff_at`, hoặc thông tin tên/cây thư mục mà `requester_id` không có quyền thấy (`DOC-AC-04`).
- **Output (`doc_ai_jobs.output_payload` + `doc_ai_suggestions`):**
  - `predicted_doc_type` (hoặc `unknown`), `suggested_folder_candidates[]`: `{ folder_id, score, eligible_acl }`.
  - `confidence` (đã hiệu chuẩn), `source_spans[]`: `{ page?, line_start, line_end, quote }`, `unknown_reason` (nếu `abstained`).
  - Truy vết: `input_snapshot_hash`, `model_version`, `checkpoint_sha256`, `schema_version`, `taxonomy_version`.
- **Ranh giới nghiệp vụ (`DOC-AI-01-RQ-08`):** Chỉ tạo đề nghị di chuyển kèm preview và kiểm tra quyền đích; **không** tự di chuyển file, **không** tự chia sẻ và **không** tự thay đổi `doc_permissions` / `inherit_acl`. Nếu move thực tế mở rộng tập quyền, vẫn bắt buộc người có quyền xác nhận (`confirm_acl=1`).

### 2.2. `DOC-AI-02` — Trích metadata có schema theo loại tài liệu

- **Câu hỏi nghiệp vụ:** Từ một `doc_versions` đã parse cùng `schema_id` / `schema_version` (tối thiểu **3 schema** đã duyệt trong `doc_metadata_schemas`, gồm trường bắt buộc, trường lặp/bảng dòng và trường có thể thiếu), trích JSON các trường có kiểu (`string|number|date|boolean|list`) kèm bằng chứng vị trí nguồn (`source_page`, `source_line_start`, `source_line_end`), hoặc trả `null`/cảnh báo khi không có bằng chứng.
- **Đơn vị dự đoán:** Một cặp `(document_id, version_id, schema_id, schema_version)`.
- **Input hợp lệ tại `cutoff_at`:**
  - Bản văn bản/token/page offsets đã parse của `doc_versions` (`storage_status = stored`, `render_status = ready` hoặc có cảnh báo được gắn rõ), định nghĩa `fields_json` của `doc_metadata_schemas` có `is_active = true`.
- **Cấm dùng làm input (`DATA-03`):** Giá trị `doc_metadata_values` đã xác nhận (`status = confirmed`) của cùng phiên bản hoặc phiên bản mới hơn; bản chỉnh tay trên `doc_ai_suggestions.decision_status`; tài liệu trùng `sha256` đã xuất hiện ở split train.
- **Output (`doc_ai_jobs.output_payload` + `doc_ai_suggestions` + nháp `doc_metadata_values`):**
  - `fields[]`: `{ field_key, value_type, value_json|null, is_absent, source_page|null, source_line_start|null, source_line_end|null, span_text|null, confidence }`.
  - `schema_validation_errors[]`, `independent_validator_checks[]` (định dạng ngày/số, tiền tệ, tổng tiền nếu schema có).
  - Truy vết: `input_snapshot_hash`, `model_version`, `checkpoint_sha256`, `schema_version`, `parser_version`.
- **Ranh giới nghiệp vụ (`DOC-AI-02-RQ-08`):** Lưu metadata nháp (`status = draft`) gắn đúng `version_id` và `ai_suggestion_id`; không thay đổi file gốc; không suy diễn giá trị cho trường vắng mặt. Chỉ chủ sở hữu xác nhận mới chuyển `status = confirmed`.

## 3. Quy mô sàn dữ liệu và chiến lược chia tập (`DATA-03`, `DATA-04`)

| Tiêu chí | `DOC-AI-01` (Classification) | `DOC-AI-02` (Extraction / Schema) |
| --- | --- | --- |
| Quy mô sàn tổng (`DATA-04`) | **≥ 2.000** tài liệu độc lập; đa lớp: **≥ 100** tài liệu/lớp nghiệp vụ; nếu nhị phân hiếm: **≥ 100** positive tổng | **≥ 500** tài liệu/record độc lập phủ **≥ 20** layout/schema/context variants và **≥ 3** schema nghiệp vụ |
| Tập test tối thiểu | **≥ 30** tài liệu test cho **mỗi lớp nghiệp vụ** (và ≥ 30 positive test cho nhị phân hiếm); gồm `unknown`/OOD, nhóm mới, nhãn hiếm, dữ liệu thiếu | **≥ 100** tài liệu test độc lập, trong đó **≥ 5 biến thể layout/schema chưa thấy** khi train |
| Tỷ lệ split mặc định (`DATA-03`) | Train **70%** / Validation **15%** / Test **15%** (ngoại lệ phải duyệt ở G0 trước train) | Train **70%** / Validation **15%** / Test **15%** (giữ riêng holdout biến thể chưa thấy) |
| Khóa group chống rò rỉ | Group theo **tài liệu gốc** (`document_family_id`) và **`sha256` nội dung** (nhiều bản version, bản đổi tên cùng file hash, bản dịch/paraphrase **phải ở cùng split**) | Group theo **tài liệu gốc + `template_layout_id`** và `sha256` nội dung; chia tập **trước** augment hoặc tạo biến thể OCR/nhiễu |
| Split thời gian | Holdout các kỳ/năm cuối nếu có thay đổi taxonomy/mẫu chứng từ theo thời gian | Holdout các mẫu biểu mới ban hành sau cùng để kiểm tra tổng quát hóa layout |
| Khử trùng trước chia tập | Đối chiếu SHA-256 nhị phân + hash văn bản sau chuẩn hóa (loại trùng tuyệt đối/gần trùng trước khi split); chia trước khi fit TF-IDF/vocab/normalizer | Tương tự; cấm fit tokenizer/vocabulary/schema stats trên tập test |
| Dữ liệu tổng hợp (`DATA-01`) | Chỉ bổ sung train/stress test/fixture; **cấm** dùng tập test toàn dữ liệu tự sinh theo rule | Chỉ bổ sung train/stress test/fixture; **cấm** dùng tập test toàn dữ liệu tự sinh theo rule |
| Tình trạng hiện tại | **CHƯA CÓ** (0 tài liệu thật được thu thập/phê duyệt) | **CHƯA CÓ** (0 tài liệu thật được thu thập/phê duyệt) |

## 4. Phương pháp đề xuất, Baseline công bằng (`EXP-02`) và Ablation (`EXP-03`)

### 4.1. `DOC-AI-01` — Phân loại & đề xuất thư mục

- **Phương pháp tự học dự kiến (chưa huấn luyện):** Fine-tune **hierarchical classifier** (encoder tiếng Việt/đa ngôn ngữ có giấy phép phù hợp hoặc LoRA adapter trên backbone nội bộ) dự đoán đồng thời `doc_type_code` và nhánh `folder_id`, kết hợp ngưỡng reject/temperature scaling cho lớp `unknown` và lọc ACL thư mục đích ở bước hậu xử lý xác định.
- **Tối thiểu 2 Baseline công bằng (cùng split, cùng văn bản đã parse):**
  1. **Rule/Template baseline:** Bộ từ khóa/regex tiêu đề & tên trường theo từng loại tài liệu + bảng ánh xạ cứng sang thư mục.
  2. **Statistical baseline:** **TF-IDF + LinearSVC / LogisticRegression** (chỉ fit TF-IDF trên train split; có calibrated probability để so công bằng ECE/Brier).
- **Tối thiểu 2 Ablation có lý do (`EXP-03`):**
  1. **Bỏ cấu trúc phân cấp** (phân loại phẳng không ràng buộc quan hệ `doc_type → folder`) để chứng minh hierarchical objective cải thiện độ chính xác thư mục đích.
  2. **Bỏ feature layout/tiêu đề (hoặc đóng băng encoder / bỏ ngưỡng reject `unknown`)** để chứng minh phần tự học và reject calibration giảm nhầm lẫn giữa các loại gần nhau (vd hóa đơn vs đơn mua).

### 4.2. `DOC-AI-02` — Trích metadata có schema

- **Phương pháp tự học dự kiến (chưa huấn luyện):** Fine-tune **span/layout extractor** (hoặc **schema-conditioned LoRA decoder** trên backbone nội bộ) nhận văn bản + page/line offsets + định nghĩa schema, xuất JSON có kiểu kèm vị trí nguồn, kết hợp validator xác định độc lập (kiểm tra kiểu, định dạng ngày, tiền tệ, tổng tiền).
- **Tối thiểu 2 Baseline công bằng (cùng split, cùng schema, cùng parser output):**
  1. **Rule baseline:** Regex/template theo nhãn trường (chỉ dùng quy tắc thiết kế từ train split).
  2. **Frozen backbone baseline:** Model nền chưa fine-tune được cung cấp cùng schema JSON và text đã parse (chạy nội bộ).
- **Tối thiểu 2 Ablation có lý do (`EXP-03`):**
  1. **Bỏ thông tin page/line/layout offsets** (chỉ đưa text phẳng mất xuống dòng/bảng) để đo tác động lên bảng lặp và căn dòng.
  2. **Bỏ fine-tune adapter (hoặc bỏ schema conditioning / bỏ negative examples trường vắng mặt)** để chứng minh phần tự học giảm hallucination ở trường không tồn tại.

## 5. Metric, Ngưỡng ban đầu (`EXP-04`, mục 5 chuẩn AI) và Bootstrap CI

> Các ngưỡng dưới đây là **ngưỡng đề bài ban đầu** từ `AI_REQUIREMENTS_STANDARD.md` mục 5, **chưa có kết quả đo**. Chỉ được điều chỉnh tại cổng G0 bằng văn bản phê duyệt trước khi huấn luyện; cấm hạ sau khi mở test.

### 5.1. `DOC-AI-01` — Classification

| Chỉ số | Ngưỡng ban đầu | Ghi chú bắt buộc |
| --- | --- | --- |
| Macro-F1 (các lớp nghiệp vụ + `unknown`) | **≥ 0,75** | Không thay bằng accuracy trên lớp đa số |
| Recall từng lớp nghiệp vụ | **≥ 0,60** | Báo cáo riêng từng `doc_type_code` và số mẫu mỗi lớp |
| ECE (khi công bố xác suất hiệu chuẩn) | **≤ 0,10** | Ghi rõ số bin & chiến lược binning từ trước evaluate |
| Cải thiện so với baseline mạnh nhất đã khóa | **≥ 5 điểm %** (metric 0–1) | Báo cáo CI 95% của hiệu số |
| Metric phụ bắt buộc | PR-AUC cho lớp hiếm, Brier score, coverage khi abstain, folder top-1/top-3 accuracy (trên tập thư mục hợp quyền), confusion matrix đầy đủ | Báo cáo riêng các cặp dễ nhầm (vd hóa đơn vs đơn mua) |

### 5.2. `DOC-AI-02` — Extraction & Structured Schema

| Chỉ số | Ngưỡng ban đầu | Ghi chú bắt buộc |
| --- | --- | --- |
| Macro field/span F1 | **≥ 0,85** | Báo cáo theo từng schema (≥ 3 schema) và từng trường (bắt buộc / lặp / thiếu) |
| Bảng nhiều dòng — Cell F1 | **≥ 0,75** | Kèm **row alignment accuracy** |
| JSON/schema parse & type-check thành công | **≥ 98%** | Validator độc lập (định dạng ngày/số, currency, tổng tiền báo cáo riêng) |
| Semantic F1 (khi đánh giá structured schema) | **≥ 0,85** | Tỷ lệ từ chối dữ liệu nguy hiểm qua compiler/validator: **100%** trên bộ ca bảo mật bắt buộc |
| Cải thiện so với baseline mạnh nhất đã khóa | **≥ 5 điểm %** (metric 0–1) | Báo cáo CI 95% của hiệu số |
| Metric phụ bắt buộc | False-extraction rate trên trường vắng mặt (`absent`), provenance span accuracy, calibration/ECE (nếu có score), unseen-layout slice F1 | Phân tách rõ tài liệu sạch vs scan/cảnh báo `OCR` |

### 5.3. Khoảng tin cậy, Seed và Phân tích lỗi

- **Seeds:** Tối thiểu **3 seeds** cố định cho mỗi cấu hình có ngẫu nhiên (báo cáo mean ± std và min/max).
- **Bootstrap CI 95%:** Lấy mẫu lại theo **đơn vị độc lập (`document_family_id`)**, `B = 1.000`–`2.000` lần. Nếu CI hai mô hình chồng lấn không tuyên bố chắc chắn mô hình mới tốt hơn.
- **Confusion matrix / Error distribution:** `DOC-AI-01` nộp confusion matrix đầy đủ giữa các loại + `unknown`; `DOC-AI-02` nộp phân bố lỗi theo loại (thiếu trường, trích sai dòng bảng lặp, nhầm định dạng ngày mơ hồ, bịa giá trị trường không tồn tại, lỗi parser mất công thức).
- **Phân tích lỗi thực (`EXP-04`):** Danh sách **≥ 20 lỗi thực cho mỗi chức năng** (20 cho `DOC-AI-01`, 20 cho `DOC-AI-02`) gồm: `input_id`, `prediction`, `ground_truth`, `slice`, `hypothesis_cause`, `impact_scope`, `mitigation`. Tách riêng lỗi phát triển với tập test cuối.

## 6. Ca khó bắt buộc và kết hợp đa điều kiện (`DOC-AI-01-RQ-05`, `DOC-AI-02-RQ-05`)

- **`DOC-AI-01`:** (1) File chứa nhiều loại tài liệu ghép chung; (2) Scan lỗi / text ít ký tự có cảnh báo `OCR`; (3) Thư mục đổi tên/cấu trúc; (4) Dễ nhầm hóa đơn – đơn mua (PO); (5) Người yêu cầu không có quyền thư mục đích (`eligible_acl = false`). Bắt buộc có ca kết hợp **≥ 2 điều kiện khó cùng lúc** (vd: file scan lỗi có nội dung ghép hóa đơn + đơn mua và user mất quyền thư mục đích).
- **`DOC-AI-02`:** (1) Ngày mơ hồ (`03/04/2026` dd/mm vs mm/dd); (2) Nhiều bên ký / nhiều pháp nhân; (3) Bảng lặp nhiều dòng/trang; (4) Trường không tồn tại (`absent`); (5) Parser làm mất công thức hoặc cấu trúc bảng. Bắt buộc có ca kết hợp **≥ 2 điều kiện khó cùng lúc** (vd: bảng lặp qua nhiều dòng + thiếu trường bắt buộc + ngày mơ hồ).

## 7. Ngân sách phần cứng, Vận hành (`SYS-04`) và Ma trận 30 ca tích hợp (`SYS-05`)

- **Ngân sách phần cứng & latency:** `<chưa chốt tại G0 — ghi rõ GPU/VRAM/RAM/CPU, p50/p95 queue wait, p50/p95 inference, model size, throughput khi duyệt G0>`.
- **Vòng đời dự đoán (`SYS-01`):** `requested → queued → running → proposed / abstained / failed → accepted / rejected / expired`. Kiểm tra quyền tại lúc tạo job, lúc worker chạy và trước khi trả/áp kết quả (`SYS-02`).
- **Tối thiểu 30 ca kiểm tra tích hợp cho MỖI chức năng (`SYS-05`):** Phủ đủ 10 nhóm: (1) happy path, (2) thiếu dữ liệu / file rỗng, (3) OOD/cold-start / layout chưa thấy, (4) mâu thuẫn nội dung, (5) confidence thấp/abstain, (6) không có quyền / IDOR / không có quyền thư mục đích, (7) nguồn đổi `current_version_id` / bị `archived`/`trashed` làm đề nghị `expired`, (8) retry trùng `idempotency_key` & chấp nhận đồng thời, (9) model down / timeout / worker restart / OOM, (10) người dùng từ chối kèm lý do override + các ca khó riêng ở mục 6.
- **Lưu ý bảo mật:** File độc hại (Markdown XSS, ảnh ngoài tracking pixel, DOCX zip bomb/XXE/`.docm`) phải bị chặn từ bước parser trước khi vào pipeline AI.

## 8. Không gian tuning & Khóa định danh trước chạy (`EXP-01`)

| Hạng mục | `DOC-AI-01` | `DOC-AI-02` |
| --- | --- | --- |
| Backbone & phiên bản | `<chưa chốt ở G0>` | `<chưa chốt ở G0>` |
| License backbone | `<chưa xác minh>` | `<chưa xác minh>` |
| Danh sách lớp / taxonomy (hoặc ≥ 3 schema) | `<chưa chốt ở G0>` | `<chưa chốt ở G0>` |
| Tuning space (LR, LoRA/epoch, class weights, reject threshold, binning ECE) | `<chưa chốt ở G0>` | `<chưa chốt ở G0>` |
| Dataset manifest SHA-256 | `<chưa có — điền ở G1>` | `<chưa có — điền ở G1>` |
| Split hashes (train/val/test) | `<chưa có — điền ở G1>` | `<chưa có — điền ở G1>` |
| Seeds (≥ 3) | `<chưa chốt — vd 42, 123, 2026>` | `<chưa chốt — vd 42, 123, 2026>` |
| Ngân sách thời gian / GPU-hours | `<chưa chốt ở G0>` | `<chưa chốt ở G0>` |
| Người review & duyệt G0 | `<chưa phân công / chưa duyệt>` | `<chưa phân công / chưa duyệt>` |

## 9. Cổng nghiệm thu G0–G4 (trạng thái hiện tại)

| Cổng | Trạng thái | Điều kiện để mở cổng kế tiếp |
| --- | --- | --- |
| `G0 — Chốt bài toán` | **Chưa chốt** | Chốt taxonomy/folder ACL, retention/xóa, ai duyệt `doc_metadata_schemas.approved_by`, ≥ 3 schema trích xuất, tính khả thi dữ liệu, protocol & hardware budget. |
| `G1 — Dữ liệu` | **Chưa đạt** | Hoàn thành manifest khớp [dataset_manifest.schema.json](dataset_manifest.schema.json), [labeling_guide.md](labeling_guide.md), split hashes, dedup SHA-256, leakage audit và agreement ≥ 20% double annotation. |
| `G2 — Model` | **Chưa đạt** | Code train/infer/eval chạy lại bằng lệnh, checkpoints + SHA-256 ngoài Git, 2 baseline, 2 ablation, metrics + slices + bootstrap CI + ≥ 20 phân tích lỗi/task. |
| `G3 — Tích hợp` | **Chưa đạt** | API/UI/queue nối `doc_ai_jobs`, `doc_ai_suggestions`, `doc_metadata_values`, 30 ca tích hợp/task, quyền/version/idempotency/model-down. |
| `G4 — Nghiệm thu` | **Chưa đạt** | Demo E2E 7 flows từ checkout sạch, rollback checkpoint, bằng chứng [local_network_allowlist.md](local_network_allowlist.md) offline. |
