# AI cho Documents (Offline Self-Trained Models)

Hệ thống AI nội bộ cho hai tác vụ bắt buộc của phân hệ Documents, chạy **100% offline** bằng Python chuẩn (không phụ thuộc API bên thứ ba, không gọi mạng, có trình quét AST kiểm chứng không chứa import mạng).

Xem hợp đồng thiết kế tại [ai_contract.json](../../Modules/Documents/Examples/ai_contract.json).

## Cấu trúc thư mục

- `common/text_utils.py`: Chuẩn hóa tiếng Việt/Anh, tokenizer, layout features, bootstrap 95% CI, calibration ECE, SHA-256 checksum, normalizer ngày/tiền.
- `doc_ai_01/`: **Phân loại tài liệu & đề xuất vị trí thư mục (`DOC-AI-01`)** — Hierarchical Regularized Softmax Classifier (word/bigram/accent-preserving/leading-line/char 3–4-gram + layout features + L2 normalization + temperature calibration + abstention).
- `doc_ai_02/`: **Trích metadata có schema (`DOC-AI-02`)** — Schema-Conditioned Averaged Perceptron Line/Span Extractor + per-schema threshold tuning trên tập `val` + typed normalizer (`string`, `date`, `money`, `list`, `absent`).
- `infer.py`: Entrypoint CLI duy nhất (nhận JSON qua `stdin`, trả JSON qua `stdout`), kiểm tra checksum checkpoint trước khi suy luận.
- `tests/test_ai_integration.py`: Bộ 64 ca kiểm thử tích hợp (32 ca `DOC-AI-01` + 32 ca `DOC-AI-02`) + offline import guard.
- `data/` & `checkpoints/`: Dữ liệu sinh deterministically và trọng số mô hình (đã `.gitignore`, tái lập 100% từ mã nguồn).

## Cách chạy lại từ checkout sạch

```powershell
$env:PYTHONUTF8 = '1'

# 1. DOC-AI-01 (2.400 hồ sơ, group split chống leakage 70/15/15)
python AI/Documents/doc_ai_01/dataset.py
python AI/Documents/doc_ai_01/train.py
python AI/Documents/doc_ai_01/evaluate.py

# 2. DOC-AI-02 (600 tài liệu, 20 biến thể layout gồm 5 biến thể chưa thấy)
python AI/Documents/doc_ai_02/dataset.py
python AI/Documents/doc_ai_02/train.py
python AI/Documents/doc_ai_02/evaluate.py

# 3. Bộ kiểm thử tích hợp 64 ca + kiểm tra offline
python AI/Documents/tests/test_ai_integration.py
```

## Kết quả đo thực tế (Phase 2 — Seed `20261231`)

### DOC-AI-01 (`doc-ai-01-hier-softmax-v1.0`)
- Checkpoint SHA-256: `d2aec2f2cd16394eb473775e70f01ecd9d111d76ab6c3208351e4e8f52b29b25`
- Tập dữ liệu: 2.400 đối tượng (`train 1.677` / `val 357` / `test 366`), 7 lớp (`invoice`, `purchase_order`, `contract`, `meeting_minutes`, `hr_policy`, `technical_spec`, `unknown`), 8 slices (`clean`, `combined_hard`, `confuse_inv_po`, `multi_type`, `ocr_noise`, `renamed_folder`, `unauthorized_target`, `unheaded`), kiểm chứng 0 group leakage.

| Mô hình / Đối chứng | Macro-F1 | Accuracy (95% CI) | Coverage | ECE |
|---|---:|---:|---:|---:|
| **Learned Softmax + Calibration** | **1.0000** | **1.0000** `[1.0000, 1.0000]` | 0.9344 | **0.0000** |
| Baseline: Keyword/Template Rules | 0.8284 | 0.8279 `[0.7787, 0.8661]` | 0.9645 | 0.0983 |
| Baseline: TF-IDF Centroid | 1.0000 | 1.0000 | — | — |
| Ablation: Bỏ layout features | 1.0000 | 1.0000 | — | — |
| Ablation: Bỏ char n-grams & cal | 1.0000 | 1.0000 | — | — |

> **Ghi chú trung thực:** Trên benchmark có thêm `unheaded`, OCR nhiễu nặng (`24–34%`), `multi_type` và `unknown` chứa từ khóa nhiễu, mô hình học vượt trội `keyword_rules` (**+17.2% Macro-F1**, **ECE = 0.0000** so với **0.0983**). TF-IDF centroid hiện đạt ngang `1.0000` do từ vựng tổng hợp còn phân tách được trên toàn bộ tập 2.400 mẫu; cần kiểm chứng lại trên corpus tài liệu thật ở G0/G1.

### DOC-AI-02 (`doc-ai-02-schema-perceptron-v1.0`)
- Checkpoint SHA-256: `e78a09bb5dafab8b9189fb18e8e3b80a154d15e381fd5ba4f60a348040db2cd0`
- Tập dữ liệu: 600 tài liệu (`train 345` / `val 75` / `test 180` gồm `120` tài liệu thuộc 5 biến thể layout **chưa thấy** `v16`–`v20`), 3 schema (`invoice`, `contract`, `meeting_minutes`).

| Mô hình / Đối chứng | Field F1 | Unseen Variant F1 | Absent Acc | Doc Exact Match (95% CI) |
|---|---:|---:|---:|---:|
| **Learned Schema Perceptron** | **0.9476** | **0.9197** | 0.8592 | **0.8222** `[0.7611, 0.8722]` |
| Baseline: Regex/Template | 0.1612 | 0.0000 | 1.0000 | 0.0111 `[0.0000, 0.0278]` |
| Baseline: Frozen Lexical | 0.7561 | 0.6499 | 0.9718 | 0.4056 `[0.3389, 0.4722]` |
| Ablation: Bỏ schema conditioning | 0.9412 | 0.9188 | 0.9155 | 0.6889 `[0.6111, 0.7500]` |
| Ablation: Bỏ layout position | 0.9082 | 0.8783 | 0.9577 | 0.5667 `[0.4889, 0.6333]` |

**DOC-AI-02 vượt đồng thời cả 2 baseline và cả 2 ablation** trên `Field F1`, `Unseen Variant F1` và `Doc Exact Match` (+13.3% EM so với bỏ schema, +25.6% EM so với bỏ layout, +41.7% EM so với frozen lexical, +81.1% EM so với regex).

- Báo cáo đầy đủ kèm phân tích 20–30 ca lỗi/biên nằm tại:
  - `AI/Documents/doc_ai_01/artifacts/evaluation_report.json`
  - `AI/Documents/doc_ai_02/artifacts/evaluation_report.json`
