# AI_EVALUATION.md — Đánh giá chuyên sâu cả 4 mô hình AI Offline (Phase 16)

- **Script kiểm toán (chỉ đọc, không sửa tập test hay trọng số):** [evaluate_phase16_audit.py](file:///C:/workspace/ERP-Local/Discuss-Document/AI/evaluate_phase16_audit.py)
- **Dữ liệu kết quả đầy đủ:** `phase16-ai-audit.json`
- **Nguyên tắc:** 100% offline, Python thuần, không gọi API ngoài/dịch vụ trả phí, xác thực checkpoint bằng SHA-256 trước mỗi lần suy luận.

---

## 1. Bảng tổng hợp 4 mô hình (Synthetic Test vs Unseen Natural OOD)

| Mô hình | Chức năng | Nguồn dữ liệu | Trùng skeleton train∩test | Synthetic Test Metric | **Unseen Natural OOD** | Cold Subprocess p50 | Live UI E2E |
| --- | --- | --- | :---: | :---: | :---: | :---: | :---: |
| **`DOC-AI-01`** | Phân loại tài liệu (7 lớp) + gợi ý thư mục | **100% tổng hợp** (`doc_ai_01/dataset.py`, template có cấu trúc) | `13.8%` | `Macro-F1 = 1.0000` | **`Macro-F1 = 0.1087`, `Acc = 19.05%`** *(abstain về `unknown` 34/36 doc tự do)* | `117.1 ms` | ✅ Queue Worker `1228ms` |
| **`DOC-AI-02`** | Trích xuất Metadata theo schema (Invoice, Contract, Minutes) | **100% tổng hợp** (15 layout seen + 5 unseen, `doc_ai_02/dataset.py`) | `0.56%` (`1/180`) | **`F1 = 0.9476`** | **`Recall = 69.23% (9/13 trường chính)`** | `91.3 ms` | ✅ Queue Worker `1228ms` |
| **`DSC-AI-01`** | Tóm tắt kênh/thread & phân loại câu thoại (5 lớp) | **100% tổng hợp** (`dsc_ai_01/dataset.py`, thread nhóm) | `73.48%` (`205/279`) | `Macro-F1 = 0.9570` | **`Macro-F1 = 0.9222`, `Acc = 92.00%`** | `104.0 ms` | ✅ `/ai/{id}` `2516ms` |
| **`DSC-AI-02`** | Trích xuất Hành động, Owner, Due Date, Status (5 lớp) | **100% tổng hợp** (`dsc_ai_02/dataset.py`, thread nhóm) | `57.76%` (`134/232`) | `Macro-F1 = 0.9003` | **`Macro-F1 = 0.9492`, `Acc = 95.00%`** | `100.6 ms` | ✅ `/ai/{id}` `2516ms` |

---

## 2. Nguồn dữ liệu & phân biệt Synthetic vs Real

**Tuyên bố trung thực:** Cả 4 mô hình hiện tại **chưa được huấn luyện trên dữ liệu nghiệp vụ doanh nghiệp thực tế**; toàn bộ train/val/test đều đến từ bộ sinh dữ liệu tổng hợp (`dataset.py`) có kiểm soát:

- `DOC-AI-01`: `vocab_size = 4,240`; phân bố lớp train cân bằng (`invoice: 292`, `purchase_order: 256`, `contract: 256`, `meeting_minutes: 261`, `hr_policy: 217`, `technical_spec: 216`, còn lại `unknown`).
- `DOC-AI-02`: `train = 345`, `test = 180` (có **5 layout biến thể chưa từng thấy** `v16–v20` giữ riêng cho test). Trùng khớp text chính xác = **`0`**, trùng không dấu = **`0`**, trùng skeleton = **`1/180 (0.56%)`**.
- `DSC-AI-01`: `train = 2,050 tin`, `test = 480 tin`, **`group_id_overlap = 0`** (không rò rỉ cùng thread), nhưng có **`205` tin trùng exact/template** giữa train và test (do `NOISE_TPL` và các câu ngắn lặp lại từ pool mẫu).
- `DSC-AI-02`: `train = 1,115 tin`, `test = 280 tin`, **`group_id_overlap = 0`**, trùng template **`134/232 (57.76%)`** (chủ yếu câu mẫu cố định).

---

## 3. Chẩn đoán đặc biệt: Vì sao `DOC-AI-01` đạt `Macro-F1 = 1.0000`?

**Kết luận thực nghiệm:** Đây là hiện tượng **overfitting vào định dạng & từ vựng template tổng hợp**, KHÔNG phải khả năng hiểu ngôn ngữ tổng quát như người.

Bằng chứng đo được:
1. **Ablation test (bỏ title/filename/layout, thậm chí bỏ 2 dòng tiêu đề đầu):** Độ chính xác trên tập test tổng hợp vẫn giữ nguyên **`1.0000` / `Macro-F1 = 1.0000`** vì phần thân mỗi lớp dùng pool từ khóa & cấu trúc tách biệt hoàn toàn.
2. **Trọng số đặc trưng cao nhất của lớp `invoice`:** `hd:hoa` (`0.6425`), `hd:lap` (`0.6031`), `bw:mem` (`0.5075`), `bw:dich` (`0.4723`), `hd:don` (`0.4648`) — mô hình bám rất chặt vào token tiêu đề & bigram template.
3. **Sụp đổ khi gặp văn bản tự do mới (OOD 42 mẫu: 6 mẫu/lớp gồm tiếng Việt có dấu, không dấu, lỗi chính tả, biên mờ):**
   - `standard`: `14.29%` · `unaccented`: `21.43%` · `typo`: `28.57%` · `ambiguous`: `14.29%`.
   - **Ma trận nhầm lẫn (OOD Confusion Matrix — `DOC-AI-01`):**

| True \ Pred | invoice | purchase_order | contract | meeting_minutes | hr_policy | technical_spec | unknown |
| --- | :---: | :---: | :---: | :---: | :---: | :---: | :---: |
| **invoice** | **2** | 0 | 0 | 0 | 0 | 0 | 4 |
| **purchase_order** | 0 | **0** | 0 | 0 | 0 | 0 | 6 |
| **contract** | 0 | 0 | **0** | 0 | 0 | 0 | 6 |
| **meeting_minutes** | 0 | 0 | 0 | **0** | 0 | 0 | 6 |
| **hr_policy** | 0 | 0 | 0 | 0 | **0** | 0 | 6 |
| **technical_spec** | 0 | 0 | 0 | 0 | 0 | **0** | 6 |
| **unknown** | 0 | 0 | 0 | 0 | 0 | 0 | **6** |

**Điểm tích cực về mặt an toàn (Safe Abstention):** Mô hình KHÔNG đoán bừa sai lớp nghiệp vụ (`0` ca false-cross-class sang thư mục khác); khi thiếu cấu trúc template quen thuộc, nó chủ động trả về `unknown` để **con người quyết định** (đúng triết lý Human-in-the-loop của đồ án). Tuy nhiên với tài liệu tự do, hệ thống cần bổ sung dữ liệu thật & embedding ngữ nghĩa nhẹ (hoặc TF-IDF đa miền có augmentation văn bản tự do) để tăng recall.

---

## 4. Khả năng chống lỗi tiếng Việt (có dấu, không dấu, lỗi chính tả) & độ trễ

- **Có dấu / không dấu / typo:** Nhờ `strip_accents()` và character n-grams trong `common/text_utils.py`, **`DSC-AI-01`** (`OOD Acc = 92%`) và **`DSC-AI-02`** (`OOD Acc = 95%`) giữ độ chính xác rất tốt với câu chat thực tế, không dấu và lỗi chính tả nhẹ (`da duyet`, `chua chot duoc`, `ok minh lo kiêm thu`).
- **`DOC-AI-02`** giữ `F1 = 0.9476` trên test có 5 layout biến thể chưa từng thấy (`v16–v20`) và trích xuất được `9/13` trường khóa trên văn bản OOD thực tế không theo mẫu cố định (có `0` trường rò rỉ trên các văn bản thiếu trường? Xem chi tiết trong `phase16-ai-audit.json`).
- **Độ trễ:** Cold subprocess Python p50 chỉ **`91–117 ms`** cho cả 4 model; end-to-end trên giao diện web thực tế:
  - Documents Queue Worker (`DOC-AI-01` + `DOC-AI-02`): **`1,228 ms`**.
  - Discuss Sync (`DSC-AI-01` + `DSC-AI-02`): **`2,516 ms`**.

## 5. Hướng cải tiến tiếp theo (không làm giả điểm số)
1. Thu thập & gán nhãn ẩn danh tối thiểu 500–1.000 tài liệu thực tế dạng prose tự do cho `DOC-AI-01` để thay dần tập synthetic.
2. Loại bỏ câu template lặp khỏi test split của `DSC-AI-01/02` (template-disjoint split) khi đánh giá v2 để phản ánh sát hơn nữa thực tế.
3. Chạy dịch vụ Python inference thường trú (warm daemon) thay vì fork subprocess nếu cần giảm cold overhead ~100ms xuống <5ms.
