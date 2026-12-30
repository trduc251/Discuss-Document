# Model Card Template — Phân hệ Documents (`DOC-AI-01` / `DOC-AI-02`)

> **Trạng thái hiện tại: `CHƯA ĐẠT / chưa có dữ liệu & model huấn luyện thật`.**
> Bản mẫu này **chưa chứa bất kỳ checkpoint, kết quả đo hay dữ liệu huấn luyện nào**. Sao chép thành `AI_MODEL_CARD_DOC_AI_01.md` và `AI_MODEL_CARD_DOC_AI_02.md` khi đạt G2 (không điền số giả).

## 1. Thông tin định danh & Kiểm soát phiên bản

| Trường | Giá trị |
| --- | --- |
| Task ID / Mã yêu cầu | `<DOC-AI-01 hoặc DOC-AI-02>` / `<DOC-FR-06/07 · DOC-MF-06/07 · DOC-AC-06/07>` |
| Model Version (`doc_ai_jobs.model_version`) | `<chưa có — điền sau G2>` |
| Checkpoint SHA-256 (`doc_ai_jobs.checkpoint_sha256`) | `<chưa có — 64 hex lowercase, lưu file ngoài Git>` |
| Schema / Taxonomy Version (`doc_ai_jobs.schema_version`) | `<v1>` |
| Parser Version hỗ trợ | `<vd plain-text/markdown/docx v1 — chưa có PDF/OCR binary>` |
| Trạng thái cổng | `G0: chưa chốt` · `G1: chưa đạt` · `G2: chưa đạt` · `G3: chưa đạt` · `G4: chưa đạt` |
| Chủ sở hữu / Người duyệt | `<chưa phân công>` |
| Ngày cập nhật | `<YYYY-MM-DD>` |

## 2. Mục đích sử dụng & Giới hạn ranh giới

- **Được phép dùng cho:** Tạo đề xuất nháp phân loại/thư mục (`doc_ai_suggestions`) hoặc đề xuất metadata có nguồn (`doc_metadata_values.status = draft`) trong nội bộ ERP.Core, chờ người có quyền xác nhận (`accepted` / `rejected`).
- **Không được phép dùng cho:** Tự động di chuyển file, tự thay đổi `doc_permissions` / `inherit_acl`, tự ghi đè file gốc, tự đánh dấu `confirmed` cho metadata, hoặc gửi tài liệu sang OCR/API bên thứ ba (`LOCAL-01`).
- **Bảng ERP.Core ghi nhận:** `doc_ai_jobs`, `doc_ai_suggestions`, và `doc_metadata_values` (chỉ sau khi người dùng chấp nhận).

## 3. Backbone kế thừa vs Phần tự huấn luyện (`EXP-01`, mục 2 chuẩn AI)

| Hạng mục | Chi tiết |
| --- | --- |
| Backbone nền (tên, phiên bản, nguồn tải lúc chuẩn bị) | `<chưa chọn>` |
| Giấy phép backbone | `<chưa xác minh>` |
| Checksum backbone gốc (SHA-256) | `<chưa có>` |
| Phần **đóng băng** (frozen parameters) | `<chưa có>` |
| Phần **tự huấn luyện / fine-tune** (hierarchical head / LoRA rank / span+layout extractor / decoder adapter) | `<chưa có>` |
| Tổng số tham số / Số tham số học (`trainable_params`, `%`) | `<chưa có>` |
| Hàm mất mát (objective/loss) & class weighting / negative sampling | `<chưa có>` |
| Validator xác định đi kèm (parse JSON, ngày, tiền tệ, tổng tiền, lọc ACL đích) | `<chưa có>` |
| Lệnh tái lập train/eval/serve từ checkout sạch | `<chưa có>` |
| Seeds (≥ 3 seeds cố định) | `<chưa có>` |

## 4. Dữ liệu huấn luyện & Đánh giá (`DATA-01..04`)

- **Dataset manifest:** `<đường dẫn ngoài Git + SHA-256>`
- **Split hashes (train / val / test):** `<chưa có>`
- **Quy mô mẫu thực tế vs sàn (`DATA-04`):** `<chưa có — sàn: 2.000 tài liệu/≥ 100 mỗi lớp/≥ 30 test mỗi lớp cho DOC-AI-01; 500 tài liệu/≥ 20 biến thể/100 test gồm ≥ 5 biến thể chưa thấy cho DOC-AI-02>`
- **Số schema `doc_metadata_schemas` đã kiểm chứng (`DOC-AI-02`):** `<chưa có — tối thiểu 3>`
- **Tỷ lệ double annotation & agreement:** `<chưa có — yêu cầu ≥ 20%>`
- **Tỷ lệ dữ liệu tổng hợp (nếu có):** `<chưa có — cấm dùng làm toàn bộ test>`

## 5. Kết quả thực nghiệm, Baseline, Ablation & Slice Metrics (`EXP-02..04`)

> **Không điền số ước lượng.** Chỉ ghi kết quả đo thực tế trên tập test đã khóa sau khi hoàn tất G1 và chạy đủ 3 seeds.

| Mô hình / Ablation | Metric chính (mean ± std, CI 95%) | Metric phụ | Ghi chú công bằng |
| --- | --- | --- | --- |
| Baseline 1 (Rule / Template / Regex) | `<chưa có>` | `<chưa có>` | Cùng split & parser |
| Baseline 2 (TF-IDF hoặc Frozen backbone) | `<chưa có>` | `<chưa có>` | Cùng split & parser |
| Model đề xuất (full) | `<chưa có>` | `<chưa có>` | |
| Ablation 1 (`<mô tả>`) | `<chưa có>` | `<chưa có>` | |
| Ablation 2 (`<mô tả>`) | `<chưa có>` | `<chưa có>` | |

### Slice Metrics bắt buộc

- **DOC-AI-01 slices:** từng `doc_type_code`, `unknown`/OOD, `mixed_types`, `bad_scan_ocr`, `renamed_folder`, `invoice_vs_po`, `no_target_acl`, `combined_hard_cases`.
- **DOC-AI-02 slices:** từng `schema_code`, `seen_layouts` vs `unseen_layouts` (≥ 5 biến thể chưa thấy), `required_fields`, `repeating_table` (`cell F1` + `row alignment`), `absent_field`, `ambiguous_date`, `multi_signer`, `lost_formula`, `combined_hard_cases`.
- **Calibration / Uncertainty:** `<ECE (kèm binning), Brier score, coverage vs abstain curve — chưa có>`
- **Bootstrap 95% CI:** `<phương pháp family bootstrap, B, CI hiệu số so baseline — chưa có>`
- **Báo cáo ≥ 20 lỗi thực:** `<liên kết file phân tích lỗi — chưa có>`

## 6. Vận hành nội bộ, Rủi ro & Rollback (`SYS-04`, `LOCAL-01..03`)

- **Cấu hình đo đạc thực:** `<GPU/VRAM/RAM/CPU, p50/p95 queue wait, p50/p95 inference, 1 vs 5 job đồng thời — chưa có>`
- **Bằng chứng offline (`LOCAL-03`):** `<liên kết network trace / deny logs — chưa có>`
- **Hạn chế đã biết:** `<vd chưa có PDF/OCR binary nên file scan chưa parse được text; DOCX mất công thức/ảnh nhúng; tài liệu ghép nhiều chứng từ; ngày mơ hồ dd/mm vs mm/dd — cập nhật sau error analysis>`
- **Phát hiện drift & rollback:** Theo dõi tỷ lệ `unknown`/`abstained`, tỷ lệ `rejected` theo schema/doc_type, sự xuất hiện biến thể layout mới và tỷ lệ cảnh báo `RenderText`; rollback về `checkpoint_sha256` trước hoặc tắt job AI (không gián đoạn upload/xem/chia sẻ/tải tài liệu gốc của Documents).
