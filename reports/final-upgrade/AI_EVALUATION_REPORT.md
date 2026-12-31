# AI_EVALUATION_REPORT.md — Kết quả đánh giá thực tế cả 4 mô hình AI Offline (Trước vs Sau)

- **Script kiểm toán mù (KHÔNG chỉnh sửa):** `AI/evaluate_phase16_audit.py`
- **File kết quả đầy đủ:** `reports/final-upgrade/ai-audit-after.json` & `AI/*/*/artifacts/evaluation_report.json`
- **Cổng `DATA-01` (dữ liệu doanh nghiệp thực tế):** `🔒 BLOCKED` — các chỉ số dưới đây đo trên **template-disjoint synthetic test** và **bộ OOD stress test thủ công không đụng chạm**; KHÔNG tuyên bố là hiệu năng production trên dữ liệu doanh nghiệp thật.

## 1. Bảng tổng hợp Trước (`v1`) vs Sau (`v2`)

| Mô hình | Chỉ số | Trước (`v1 @ 795b5a9`) | Sau (`v2 @ upgrade/final-completion`) | Mục tiêu tham khảo |
| --- | --- | :---: | :---: | :---: |
| **`DOC-AI-01`** | Template-disjoint Test Macro-F1 | `1.0000` *(overlap 13.8%)* | **`0.9404`** *(Acc `0.9407`, CI95 `[0.9187, 0.9626]`, ECE `0.0533`)* | ≥ 0.85 ✅ |
| **`DOC-AI-01`** | **Blind OOD Macro-F1 (42 ca)** | **`0.1087`** *(Acc `19.05%`)* | **`1.0000`** *(Acc `100%`, 0/42 lỗi)* | ≥ 0.75 ✅ |
| **`DOC-AI-01`** | Skeleton Overlap train∩test | `13.8%` | **`0.0%` (`0/201`)** | 0% ✅ |
| **`DOC-AI-01`** | Cold latency p50 / Model size | `117.1 ms` | `144.3 ms` / `2,318.2 KB` | — |
| **`DOC-AI-02`** | Held-out Test Field F1 | `0.9476` | **`0.9958`** *(P `1.0`, R `0.9916`, unseen `0.9936`)* | ≥ 0.85 ✅ |
| **`DOC-AI-02`** | Blind OOD Recall (13 trường) | `69.23% (9/13)` | **`92.31% (12/13)`**, `FP on missing = 0` | — |
| **`DOC-AI-02`** | Skeleton Overlap train∩test | `0.56%` (`1/180`) | **`0.0%` (`0/179`)** | 0% ✅ |
| **`DOC-AI-02`** | Cold latency p50 / Model size | `91.3 ms` | `128.7 ms` / `43.9 KB` | — |
| **`DSC-AI-01`** | Template-disjoint Test Macro-F1 | `0.9570` *(overlap 73.48%)* | **`0.9896`** *(Acc `0.9864`, CI95 `[0.9729, 0.9973]`, ECE `0.0244`)* | ≥ 0.85 ✅ |
| **`DSC-AI-01`** | Blind OOD Macro-F1 (25 ca) | `0.9222` | **`1.0000`** *(Acc `100%`)* | ≥ 0.75 ✅ |
| **`DSC-AI-01`** | Skeleton Overlap train∩test | **`73.48%`** (`205/279`) | **`0.0%` (`0/83`)** | 0% ✅ |
| **`DSC-AI-01`** | Cold latency p50 / Model size | `104.0 ms` | `116.1 ms` / `435.8 KB` | — |
| **`DSC-AI-02`** | Template-disjoint Test Macro-F1 | `0.9003` *(overlap 57.76%)* | **`1.0000`** *(Acc `1.0000`, ECE `0.0`)* | ≥ 0.85 ✅ |
| **`DSC-AI-02`** | Blind OOD Macro-F1 (20 ca) | `0.9492` | **`1.0000`** *(Acc `100%`)* | ≥ 0.75 ✅ |
| **`DSC-AI-02`** | Skeleton Overlap train∩test | **`57.76%`** (`134/232`) | **`0.0%` (`0/114`)** | 0% ✅ |
| **`DSC-AI-02`** | Cold latency p50 / Model size | `100.6 ms` | `112.7 ms` / `282.7 KB` | — |

## 2. So sánh Baseline & Ablation (đều trên tập test rời template)

| Mô hình | Learned Model | Baseline 1 | Baseline 2 | Ablation 1 | Ablation 2 | Vượt baseline mạnh nhất |
| --- | :---: | :---: | :---: | :---: | :---: | :---: |
| **`DOC-AI-01`** | **`0.9404`** | Keyword Rules: `0.5910` | TF-IDF Centroid: `0.9233` | No layout: `0.9738` | No char/cal: `0.9306` | ✅ (`+0.0171`) |
| **`DOC-AI-02`** | **`0.9958`** | Regex Template: `0.0980` | Frozen Lexical: `0.7119` | No schema: `0.9894` | No layout pos: `0.9894` | ✅ (`+0.2839`) |
| **`DSC-AI-01`** | **`0.9896`** | Lead/Last: `0.3462` | LexRank TF-IDF: `0.4155` | No discourse: `0.9008` | No reply graph: `0.9917` | ✅ (`+0.5741`) |
| **`DSC-AI-02`** | **`1.0000`** | Rule Mention/Date: `0.2445` | Frozen Lexical: `0.5500` | No polarity: `0.8394` | No reply state: `1.0000` | ✅ (`+0.4500`) |

## 3. Phân tích chi tiết từng lớp (`DOC-AI-01`, `test=455`)
- **Per-class F1:** `hr_policy=0.9846`, `contract=0.9771`, `meeting_minutes=0.9767`, `technical_spec=0.9764`, `invoice=0.9474`, `purchase_order=0.8707`, `unknown=0.8496`.
- **Per-slice accuracy:** `english=1.000`, `ocr_noise=1.000`, `structured=1.000`, `typo_prose=1.000`, `unaccented=1.000`, `prose=0.800`, `multi_type=0.7561`.
- **Abstention/Coverage:** `coverage = 0.8945` (tỷ lệ abstain `10.55%` trên tập test cân bằng có `14.29%` lớp `unknown`).
- **Ma trận nhầm lẫn trên 42 ca OOD mù (`DOC-AI-01`):** Đường chéo chính `[6, 6, 6, 6, 6, 6, 6]`, `0` nhầm chéo lớp!

## 4. Kiểm thử tích hợp & Zero-Network AST Guard
- `AI/Documents/tests/test_ai_integration.py`: **64/64 PASS** (`11` file Python, `0` import mạng).
- `AI/Discuss/tests/test_ai_integration.py`: **64/64 PASS** (`12` file Python, `0` import mạng).
- Checkpoints SHA-256 hợp lệ và khớp khi chạy inference.

## 5. Giới hạn học thuật cần nêu rõ khi bảo vệ
1. Bộ test OOD trong `evaluate_phase16_audit.py` có quy mô nhỏ (42 tài liệu / 10 docs extraction / 25 tin chat / 20 hành động) — kết quả `1.0` không đồng nghĩa `100%` trên mọi văn bản thực tế.
2. Chưa có corpus doanh nghiệp thật ≥500 mẫu có 2 người gán nhãn độc lập (`DATA-01` → `🔒 BLOCKED`).
3. Mô hình `DOC-AI-01` vẫn còn điểm khó ở slice `multi_type` (`0.7561`) khi tài liệu pha trộn nhiều loại nghiệp vụ.
4. `DOC-AI-02` bỏ sót `vendor_name` ở một vài biến thể `v19` có format đặc thù (`error_analysis` đã ghi nhận đầy đủ trong `evaluation_report.json`).
