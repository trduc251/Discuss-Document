# AI_TRAINING_REPORT.md — Báo cáo huấn luyện cả 4 mô hình AI Offline (v2)

- **Môi trường huấn luyện:** Python `3.15` thuần (chỉ stdlib — `0` thư viện mạng, `0` API ngoài, chạy 100% cục bộ).
- **Random seeds:** Cố định để tái lập (`DOC-AI-01`: 3 seeds `[42, 1337, 20261231]`; các mô hình còn lại: `seed=42` / `20261231`).
- **Rollback backups:** Toàn bộ checkpoint v1 được lưu ngoài Git tại `C:\workspace\ERP-Local\backup-final-upgrade-20261231\ai-checkpoints-v1\{Documents,Discuss}\`.

## 1. Cải tiến kỹ thuật theo từng mô hình

### `DOC-AI-01` (`doc-ai-01-hier-softmax-v2.0`)
- **Nguyên nhân lỗi v1:** `train` chỉ chứa tài liệu Markdown/KV cho 6 lớp ERP và prose tự do cho `unknown`, dẫn đến model dựa vào đặc trưng format (`hd:*`, `lay:*`) và abstain 34/36 tài liệu tự do (`OOD F1=0.1087`).
- **Cải tiến v2:**
  - Dataset `v2-template-disjoint-multistyle` (3,255 docs, 6 phong cách × 7 lớp, `skeleton_overlap=0`).
  - Chuẩn hóa viết tắt văn phòng Việt Nam (`ABBREV_MAP`: `hd/gtgt/mst/vnd/cty/po/nv/ns/bb/db/sl`).
  - Char 3/4-grams mở rộng lên `1,500` ký tự thân bài (thay vì `500`), bổ sung bigram title+body.
  - **Feature-group dropout 35%** khi huấn luyện: ngẫu nhiên ẩn toàn bộ `tw:/atw:/hd:/lay:` để ép model học ngữ nghĩa thân bài.
  - Giảm trọng số các đặc trưng layout giòn; huấn luyện **3 seeds** và chọn mô hình tốt nhất trên `val` (`temp=0.6`, `abstain_threshold=0.25`).
- **Phát hiện ablation giá trị:** Trên tập test đa phong cách rời template, bỏ layout (`ab_no_layout=0.9738`) còn cao hơn giữ layout nhẹ (`0.9404`), khẳng định layout không phải tín hiệu tổng quát tốt nhất khi gặp văn bản tự do.
- **Kích thước & SHA-256:** `2,318.2 KB` · `a59d32d80e1a3279...`

### `DOC-AI-02` (`doc-ai-02-schema-perceptron-v1.0` retrained on v2 data)
- **Cải tiến v2:** Mở rộng từ đồng nghĩa khóa tiếng Việt không dấu/thông dụng (`Mã chứng từ`, `Ngày xuất`, `Đơn vị cung cấp`, `Tổng cộng thanh toán`, `Ngày ký`) và regex tổng quát dạng mã chứng từ (`\b[A-Z]{2,5}-(?:\d{4}-)?\d{2,6}\b`), vẫn giữ 5 biến thể `v16–v20` hoàn toàn ngoài tập train.
- **Kích thước & SHA-256:** `43.9 KB` · `84481c72b1351311...`

### `DSC-AI-01` (`dsc-ai-01-softmax-salience-v2.0`)
- **Cải tiến v2:** Tách toàn bộ template pool `train/val/test` rời nhau (`skeleton_overlap = 0/83`), bổ sung `normalize_chat_abbrevs()` (`ko/k→khong`, `dc/dk→duoc`, `mk/mik→minh`, `mn→moi nguoi`, `ae→anh em`, v.v.) và mở rộng cues tiếng Việt tự nhiên/không dấu.
- **Kích thước & SHA-256:** `435.8 KB` · `84070b9135a7eae1...`

### `DSC-AI-02` (`dsc-ai-02-structured-action-v2.0`)
- **Cải tiến v2:** Tách rời hoàn toàn template pool gồm cả `NO_ACTION_TPL` (`skeleton_overlap = 0/114`), tích hợp `normalize_chat_abbrevs()`, mở rộng `SELF_COMMIT_CUES`, `CANCEL_CUES`, `DONE_CUES`, `PROPOSE_CUES` cho hội thoại tự nhiên không dấu.
- **Kích thước & SHA-256:** `282.7 KB` · `c9b12bd1b4965ad5...`

## 2. Lệnh tái lập (Reproducible Commands)
```powershell
python AI/Documents/doc_ai_01/dataset.py; python AI/Documents/doc_ai_01/train.py; python AI/Documents/doc_ai_01/evaluate.py
python AI/Documents/doc_ai_02/dataset.py; python AI/Documents/doc_ai_02/train.py; python AI/Documents/doc_ai_02/evaluate.py
python AI/Discuss/dsc_ai_01/dataset.py; python AI/Discuss/dsc_ai_01/train.py; python AI/Discuss/dsc_ai_01/evaluate.py
python AI/Discuss/dsc_ai_02/dataset.py; python AI/Discuss/dsc_ai_02/train.py; python AI/Discuss/dsc_ai_02/evaluate.py
python AI/Documents/tests/test_ai_integration.py
python AI/Discuss/tests/test_ai_integration.py
python AI/evaluate_phase16_audit.py reports/final-upgrade/ai-audit-after.json
```
