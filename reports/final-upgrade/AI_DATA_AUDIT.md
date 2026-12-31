# AI_DATA_AUDIT.md — Kiểm toán chất lượng dữ liệu AI (v1 → v2)

- **Ngày thực hiện:** 2026-12-31
- **Trạng thái cổng `DATA-01` (dữ liệu doanh nghiệp thực tế):** `🔒 BLOCKED` (chưa có kho tài liệu/hội thoại doanh nghiệp thật đã ẩn danh & gán nhãn 2 reviewer độc lập).
- **Nguyên tắc trung thực:** Toàn bộ dữ liệu `train/val/test` hiện tại là **dữ liệu tổng hợp có kiểm soát (synthetic)** dùng để kiểm chứng kiến trúc, khả năng chống rò rỉ và độ bền đa phong cách; **KHÔNG gọi dữ liệu tổng hợp là dữ liệu thực tế**.

## 1. So sánh độ trùng lặp & rò rỉ (Data Leakage Audit)

| Mô hình | Chỉ số | Trước (`v1`) | Sau (`v2`) | Kết quả |
| --- | --- | :---: | :---: | :---: |
| **`DOC-AI-01`** | `template_skeleton_overlap` | `13.8%` | **`0 / 201 (0.0%)`** | ✅ Zero leakage |
| **`DOC-AI-01`** | `exact / normalized / unaccented / group_id overlap` | `0` | **`0 / 0 / 0 / 0`** | ✅ Zero leakage |
| **`DOC-AI-02`** | `template_skeleton_overlap` | `0.56%` (`1/180`) | **`0 / 179 (0.0%)`** | ✅ Zero leakage |
| **`DSC-AI-01`** | `template_skeleton_overlap` | `73.48%` (`205/279`) | **`0 / 83 (0.0%)`** | ✅ Giảm từ 73.48% → 0% |
| **`DSC-AI-02`** | `template_skeleton_overlap` | `57.76%` (`134/232`) | **`0 / 114 (0.0%)`** | ✅ Giảm từ 57.76% → 0% |

## 2. Phân bố lớp & kích thước dataset v2

- **`DOC-AI-01` (`3,255` tài liệu độc lập, 7 lớp cân bằng hoàn toàn):**
  - `train`: `2,380` (`340 × 7`), `val`: `420` (`60 × 7`), `test`: `455` (`65 × 7`)
  - 6 phong cách viết cho **mọi** lớp ERP: `structured`, `prose`, `unaccented`, `english`, `typo_prose`/`ocr_noise`, `multi_type` + nhóm `unknown` gồm cả văn bản có cấu trúc ngoài ERP (menu, shopping list, lịch tập).
  - Kiểm định pool rời nhau: `VENDORS_POOL`, `DEPTS_POOL`, `PEOPLE_POOL`, `ITEMS_POOL`, `SYSTEMS_POOL`, `TEMPLATES` đều tách riêng `train / val / test`.
- **`DOC-AI-02` (`600` tài liệu, 20 layout variants):**
  - `train`: `345`, `val`: `75`, `test`: `180` (gồm **120** bản thuộc 5 layout chưa từng thấy `v16–v20`).
- **`DSC-AI-01` (`720` thread):**
  - `train`: `504` (`1,734` tin), `val`: `107`, `test`: `109` (`369` tin). Pool `TOPICS`, `NAMES`, `DECISION_TPL`, `DISAGREE_TPL`, `REVISION_TPL`, `CONTEXT_TPL`, `NOISE_TPL` tách rời hoàn toàn giữa `train/val/test`.
- **`DSC-AI-02` (`720` thread, `1,775` instance):**
  - `train`: `504` (`1,229` tin), `val`: `107`, `test`: `109` (`274` tin). Toàn bộ template (gồm cả `NO_ACTION_TPL`) tách rời hoàn toàn.

## 3. Dataset công khai có giấy phép phù hợp (đề xuất khi mở rộng `DATA-01`)

| Dataset | Miền dữ liệu | Quy mô | Giấy phép | Phạm vi sử dụng & hạn chế |
| --- | --- | --- | --- | --- |
| **SROIE** | Hóa đơn/biên lai scan (EN) | ~1,000 ảnh | **CC BY 4.0** | KIE/OCR hóa đơn; tiếng Anh (cần bổ sung dữ liệu Việt). |
| **CORD** | Hóa đơn/biên lai bán lẻ | >11,000 ảnh | **CC BY 4.0** | Trích xuất dòng hàng/line-items; tiếng Indonesia/EN. |
| **CUAD** | Hợp đồng thương mại (SEC) | 510 hợp đồng, >13k nhãn | **CC BY 4.0** | Phân loại/trích điều khoản hợp đồng pháp lý tiếng Anh. |
| **RVL-CDIP** | Phân loại tài liệu đa lớp | 400,000 ảnh | Research/Archive | Nghiên cứu phân loại hóa đơn/form/memo; cần kiểm tra điều khoản nếu dùng thương mại. |
| **AMI Meeting Corpus** | Biên bản & transcript họp | ~100 giờ | **CC BY 4.0** | Tóm tắt cuộc họp & action items; tiếng Anh. |
| **DialogSum** | Tóm tắt hội thoại đời thường | 13,460 hội thoại | **CC BY-NC-SA 4.0** | **Chỉ phi thương mại** (phù hợp đồ án nghiên cứu). |
| **QMSum** | Tóm tắt họp theo truy vấn | Đa miền | **MIT** | Tôn trọng thêm điều khoản nguồn gốc AMI/ICSI. |

*Lưu ý: Nhóm KHÔNG tự ý thu thập dữ liệu cá nhân (PII) hay dữ liệu nội bộ để huấn luyện khi chưa có sự cho phép.*

## 4. Pipeline nhập dữ liệu thực tế đã chuẩn bị
- `AI/Documents/ingest_real_data.py` + `AI/Documents/templates/doc_labeling_template.csv`
- `AI/Discuss/ingest_real_data.py` + `AI/Discuss/templates/dsc_labeling_template.csv`
- Tự động: kiểm tra nhãn hợp lệ, phát hiện PII (email, SĐT Việt Nam, dãy 12 số dạng CCCD), tính đồng thuận **Cohen's Kappa** giữa 2 annotator, loại trùng trước khi group split `70/15/15`, và xuất `manifest.json` kèm mã băm SHA-256.
