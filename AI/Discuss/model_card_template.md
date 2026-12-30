# Model Card Template — Phân hệ Discuss (`DSC-AI-01` / `DSC-AI-02`)

> **Trạng thái hiện tại: `CHƯA ĐẠT / chưa có dữ liệu & model huấn luyện thật`.**
> Bản mẫu này **chưa chứa bất kỳ checkpoint, kết quả đo hay dữ liệu huấn luyện nào**. Sao chép thành `AI_MODEL_CARD_DSC_AI_01.md` và `AI_MODEL_CARD_DSC_AI_02.md` khi đạt G2 (không điền số giả).

## 1. Thông tin định danh & Kiểm soát phiên bản

| Trường | Giá trị |
| --- | --- |
| Task ID / Mã yêu cầu | `<DSC-AI-01 hoặc DSC-AI-02>` / `<DSC-FR-06/07 · DSC-MF-06/07 · DSC-AC-06/07>` |
| Model Version (`dsc_ai_jobs.model_version`) | `<chưa có — điền sau G2>` |
| Checkpoint SHA-256 (`dsc_ai_jobs.checkpoint_sha256`) | `<chưa có — 64 hex lowercase, lưu file ngoài Git>` |
| Schema Version (`dsc_ai_jobs.schema_version`) | `<v1>` |
| Trạng thái cổng | `G0: chưa chốt` · `G1: chưa đạt` · `G2: chưa đạt` · `G3: chưa đạt` · `G4: chưa đạt` |
| Chủ sở hữu / Người duyệt | `<chưa phân công>` |
| Ngày cập nhật | `<YYYY-MM-DD>` |

## 2. Mục đích sử dụng & Giới hạn ranh giới

- **Được phép dùng cho:** Đề xuất nháp trong nội bộ ERP.Core (`proposed` / `abstained`) dưới quyền kiểm tra server và có người duyệt xác nhận (`accepted` / `rejected`).
- **Không được phép dùng cho:** Tự động tạo/giao task, tự phát thông báo sang kênh khác, tự sửa/xóa tin nhắn, đánh giá KPI/kỷ luật nhân viên, hoặc gửi dữ liệu sang API bên thứ ba (`LOCAL-01`).
- **Bảng ERP.Core ghi nhận:** `dsc_ai_jobs` (và `dsc_ai_action_drafts` với `DSC-AI-02`).

## 3. Backbone kế thừa vs Phần tự huấn luyện (`EXP-01`, mục 2 chuẩn AI)

| Hạng mục | Chi tiết |
| --- | --- |
| Backbone nền (tên, phiên bản, nguồn tải lúc chuẩn bị) | `<chưa chọn>` |
| Giấy phép backbone | `<chưa xác minh>` |
| Checksum backbone gốc (SHA-256) | `<chưa có>` |
| Phần **đóng băng** (frozen parameters) | `<chưa có>` |
| Phần **tự huấn luyện / fine-tune** (LoRA rank, target modules, relation/status head, tokenizer bổ sung) | `<chưa có>` |
| Tổng số tham số / Số tham số học (`trainable_params`, `%`) | `<chưa có>` |
| Hàm mất mát (objective/loss) & negative sampling | `<chưa có>` |
| Lệnh tái lập train/eval/serve từ checkout sạch | `<chưa có>` |
| Seeds (≥ 3 seeds cố định) | `<chưa có>` |

## 4. Dữ liệu huấn luyện & Đánh giá (`DATA-01..04`)

- **Dataset manifest:** `<đường dẫn ngoài Git + SHA-256>`
- **Split hashes (train / val / test):** `<chưa có>`
- **Quy mô mẫu thực tế vs sàn (`DATA-04`):** `<chưa có — sàn: 500 cặp/100 test cho DSC-AI-01; 500 thread/1.000 action/100 test cho DSC-AI-02>`
- **Tỷ lệ double annotation & agreement:** `<chưa có — yêu cầu ≥ 20%>`
- **Tỷ lệ dữ liệu tổng hợp (nếu có):** `<chưa có — cấm dùng làm toàn bộ test>`

## 5. Kết quả thực nghiệm, Baseline, Ablation & Slice Metrics (`EXP-02..04`)

> **Không điền số ước lượng.** Chỉ ghi kết quả đo thực tế trên tập test đã khóa sau khi hoàn tất G1 và chạy đủ 3 seeds.

| Mô hình / Ablation | Metric chính (mean ± std, CI 95%) | Metric phụ | Ghi chú công bằng |
| --- | --- | --- | --- |
| Baseline 1 (Rule / Extractive) | `<chưa có>` | `<chưa có>` | Cùng split & cutoff |
| Baseline 2 (Frozen backbone) | `<chưa có>` | `<chưa có>` | Cùng split & cutoff |
| Model đề xuất (full) | `<chưa có>` | `<chưa có>` | |
| Ablation 1 (`<mô tả>`) | `<chưa có>` | `<chưa có>` | |
| Ablation 2 (`<mô tả>`) | `<chưa có>` | `<chưa có>` | |

### Slice Metrics bắt buộc

- **DSC-AI-01 slices:** `answerable`, `insufficient_source`, `conflicting`, `sarcasm`, `negation`, `decision_changed`, `deleted_msg`, `multi_topic`, `lost_access`, `combined_hard_cases`.
- **DSC-AI-02 slices:** `no_action_threads`, `relative_date`, `unmentioned_owner`, `deadline_changed`, `cancelled`, `completed`, `question_not_commitment`, `combined_hard_cases`.
- **Calibration / Uncertainty:** `<ECE (kèm binning), Brier score, coverage vs abstain curve — chưa có>`
- **Bootstrap 95% CI:** `<phương pháp block/thread bootstrap, B, CI hiệu số so baseline — chưa có>`
- **Báo cáo ≥ 20 lỗi thực:** `<liên kết file phân tích lỗi — chưa có>`

## 6. Vận hành nội bộ, Rủi ro & Rollback (`SYS-04`, `LOCAL-01..03`)

- **Cấu hình đo đạc thực:** `<GPU/VRAM/RAM/CPU, p50/p95 queue wait, p50/p95 inference, 1 vs 5 job đồng thời — chưa có>`
- **Bằng chứng offline (`LOCAL-03`):** `<liên kết network trace / deny logs — chưa có>`
- **Hạn chế đã biết:** `<vd tiếng lóng nội bộ, mỉa mai tinh vi, thread quá dài vượt cửa sổ context, timezone chưa khai báo, tin nhắn chỉ chứa ảnh/tệp chưa parse — cập nhật sau error analysis>`
- **Phát hiện drift & rollback:** Theo dõi tỷ lệ `abstained`, `rejected` (kèm override reason), thay đổi phân bố độ dài thread; quy trình rollback về `checkpoint_sha256` trước hoặc tắt job AI (không làm gián đoạn nhắn tin/kênh gốc của Discuss).
