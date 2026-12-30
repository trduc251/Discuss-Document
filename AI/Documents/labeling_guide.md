# Hướng dẫn gán nhãn — Phân hệ Documents (`DOC-AI-01`, `DOC-AI-02`)

> **Trạng thái hiện tại: Tài liệu chuẩn `G1` — CHƯA có dữ liệu đã gán nhãn hoặc biên bản đồng thuận (`agreement`).**
> Tuân thủ `DATA-02`, `DATA-03`, `DATA-04` trong `AI_REQUIREMENTS_STANDARD.md` và mục 13 của [Modules/Documents/REQUIREMENTS.md](../../Modules/Documents/REQUIREMENTS.md).

## 1. Quy tắc bắt buộc chung

1. **Cấm suy nhãn từ output model (`DATA-02`):** Không dùng API ngoài, model thương mại hay output mô hình chưa kiểm tra để sinh ground truth. Mọi nhãn kiểm tra và test cuối bắt buộc do **con người** đọc trực tiếp bản file gốc/bản parse và xác nhận.
2. **Không OCR/gán nhãn qua dịch vụ ngoài (`LOCAL-01`):** Mọi bước đọc text, xem ảnh scan và gán nhãn chạy trên công cụ nội bộ. Không đưa file khách hàng hoặc PII lên Git hay dịch vụ ngoài.
3. **Chống lộ đáp án từ vị trí cũ:** Khi gán nhãn `DOC-AI-01`, ẩn đường dẫn lưu trữ và `doc_type_code` hiện có của tài liệu để tránh thiên lệch sao chép. Với `DOC-AI-02`, ẩn `doc_metadata_values` đã nhập trước đó.
4. **Nguyên tắc `unknown` / `absent`:** Nếu không tìm thấy đủ bằng chứng trên tài liệu, gán `unknown` (`DOC-AI-01`) hoặc `is_absent = true`, `value_json = null` (`DOC-AI-02`). Tuyệt đối không đoán từ tên file hay kiến thức bên ngoài.

## 2. Quy tắc gán nhãn `DOC-AI-01` (Phân loại & đề xuất thư mục)

### 2.1. Thành phần nhãn chuẩn

- `doc_type_code`: Một mã trong bảng `taxonomy` được chốt tại G0 (tối thiểu phân biệt rõ các cặp dễ nhầm như `invoice` vs `purchase_order`, `contract` vs `appendix`, `policy` vs `template`), hoặc **`unknown`** nếu tài liệu ngoài taxonomy / không đọc được.
- `target_folder_id`: Thư mục đích phù hợp nhất trong snapshot cây `doc_folders` được người quản trị xác nhận (kèm `eligible_acl` đối với vai trò người yêu cầu). Nếu người yêu cầu không có quyền ghi/quản lý thư mục đích phù hợp → gắn cờ `no_target_acl` và không ép chọn thư mục ngoài quyền.
- `source_spans[]`: Tối thiểu 1 bằng chứng (`source_page`, `source_line_start`, `source_line_end`, đoạn text trích ngắn) lý giải vì sao gán `doc_type_code`.
- `secondary_types[]`: Ghi các loại tài liệu phụ nếu file ghép nhiều chứng từ.

### 2.2. Xử lý các ca khó bắt buộc (`DOC-AI-01-RQ-05`)

| Ca khó | Quy tắc gán nhãn chuẩn |
| --- | --- |
| **File chứa nhiều loại tài liệu** | Gắn tag `hard_case=mixed_types`; xác định loại chính theo mục đích pháp lý/nghiệp vụ ở trang đầu hoặc phần quyết định, đồng thời liệt kê đầy đủ `secondary_types[]`. Nếu không có loại chiếm ưu thế rõ → `unknown`. |
| **Scan lỗi / ít chữ / cảnh báo OCR** | Gắn tag `hard_case=bad_scan_ocr`. Nếu con người vẫn nhận diện được từ bản gốc thì gán loại thật nhưng tách slice khi báo cáo; nếu không đọc đủ căn cứ → `unknown`. |
| **Thư mục đổi tên / tái cấu trúc** | Nhãn `doc_type_code` phải bất biến theo nội dung; ghi `taxonomy_version` và snapshot cây `doc_folders` tại thời điểm gán. |
| **Nhầm hóa đơn (`invoice`) – đơn mua (`purchase_order`)** | Đối chiếu dấu hiệu nghiệp vụ (số hóa đơn, MST người bán, ngày phát hành/đến hạn thanh toán, điều khoản VAT vs số PO, yêu cầu đặt hàng chưa giao). Gắn tag `hard_case=invoice_vs_po` để theo dõi confusion matrix riêng. |
| **Không có quyền thư mục đích** | Vẫn gán `doc_type_code` đúng nội dung; ở trường đích đặt `eligible_acl=false` / `abstain_reason=no_target_permission` và tag `hard_case=no_target_acl`. |
| **Ca kết hợp ≥ 2 điều kiện khó** | Gắn đầy đủ mọi tag liên quan (vd `["mixed_types", "bad_scan_ocr", "no_target_acl"]`). |

## 3. Quy tắc gán nhãn `DOC-AI-02` (Trích metadata có schema)

### 3.1. Yêu cầu schema & thành phần nhãn chuẩn

- Phải bao phủ tối thiểu **3 schema** đã duyệt trong `doc_metadata_schemas` (vd: hóa đơn/đề nghị thanh toán, hợp đồng/phụ lục, biên bản/quy trình nội bộ — danh sách cuối chốt ở G0). Mỗi schema gồm:
  - Trường bắt buộc (`required: true`),
  - Trường lặp / bảng nhiều dòng (`list` / `line_items`),
  - Trường tùy chọn có thể vắng mặt (`required: false`).
- Với mỗi `(version_id, schema_id, field_key)`:
  - `value_type`: `string` | `number` | `date` | `boolean` | `list` (khớp `doc_metadata_schemas.fields_json`).
  - `value_json`: Giá trị đã chuẩn hóa (ngày ISO-8601 `YYYY-MM-DD`, số không kèm dấu phân cách nghìn mơ hồ, tiền tệ tách rõ mã ISO `VND`/`USD` nếu schema yêu cầu), hoặc `null` khi vắng mặt.
  - `is_absent`: `true` nếu trường thực sự không xuất hiện trên tài liệu (khác với `parser_dropped` khi bản parse mất text/công thức nhưng bản gốc có!).
  - `source_page`, `source_line_start`, `source_line_end` và `raw_span_text`: Bắt buộc có nếu `is_absent = false`.

### 3.2. Xử lý các ca khó bắt buộc (`DOC-AI-02-RQ-05`)

| Ca khó | Quy tắc gán nhãn chuẩn |
| --- | --- |
| **Ngày mơ hồ (`03/04/2026`)** | Đối chiếu locale tài liệu, tiêu đề cột hoặc các mốc ngày khác trong cùng file. Nếu **không thể** phân biệt chắc chắn `dd/mm` vs `mm/dd` → gắn `ambiguous_date`, giữ nguyên `raw_span_text` và gán cờ `needs_review` thay vì tự đoán ngầm. |
| **Nhiều bên ký / nhiều pháp nhân** | Gán rõ từng vai trò theo schema (Bên A / Bên B / Người bán / Người mua / Người ký đại diện), không gộp nhầm tên bên nhận với bên phát hành. Gắn tag `hard_case=multi_signer`. |
| **Bảng lặp nhiều dòng / nhiều trang** | Bảo toàn thứ tự từng dòng (`row_index`) và liên kết từng ô (`description`, `qty`, `unit_price`, `amount`) vào đúng dòng để tính `cell F1` và `row alignment accuracy`. Không trộn dòng tổng cộng vào dòng mặt hàng. |
| **Trường không tồn tại (`absent`)** | Bắt buộc gán `is_absent = true`, `value_json = null`. **Không** điền `""`, `0`, hoặc `"N/A"` giả làm giá trị thực. |
| **Parser làm mất công thức / cấu trúc bảng** | So sánh bản gốc (DOCX/PDF) với bản văn bản `RenderText`. Nếu mất nội dung/công thức (vd ô Excel nhúng hoặc formula), gắn cờ `hard_case=lost_formula` và ghi `parser_gap_note` thay vì đánh đồng với `is_absent`. |
| **Ca kết hợp ≥ 2 điều kiện khó** | Gắn đầy đủ mọi tag (vd `["repeating_table", "absent_field", "ambiguous_date"]`). |

## 4. Gán nhãn kép (`Double Annotation ≥ 20%`) và xử lý bất đồng

1. **Tỷ lệ bắt buộc:** Tối thiểu **20%** tập kiểm tra/validation+test của từng task được **hai người gán nhãn độc lập** (không xem nhãn nhau, không có gợi ý model).
2. **Thước đo đồng thuận (`agreement`):**
   - `DOC-AI-01`: **Cohen's kappa** cho `doc_type_code` (gồm `unknown`) và exact match cho `target_folder_id`. Mục tiêu nội bộ gợi ý: `κ ≥ 0,75` (chốt tại G0).
   - `DOC-AI-02`: **Span F1** cho vị trí nguồn + **exact match / normalized equality** cho `value_json` và `is_absent` (đo riêng bảng lặp). Mục tiêu nội bộ gợi ý: `span F1 ≥ 0,85`, `value exact match ≥ 0,85` (chốt tại G0).
3. **Adjudication:** Người điều phối thứ ba rà soát toàn bộ trường hợp bất đồng so với file gốc, ghi lại biên bản giải quyết và cập nhật hướng dẫn (nếu phát hiện luật mơ hồ) **trước khi** khóa hash tập test cuối.
4. **Lưu trữ:** Ghi `reviewed_fraction`, `metric_name`, `agreement_score` vào manifest khớp [dataset_manifest.schema.json](dataset_manifest.schema.json). File gốc & nhãn thô nằm ngoài Git (`AI/Documents/data/` đã bị `.gitignore`).
