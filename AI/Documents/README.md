# AI cho Documents

[Chạy bản mẫu cục bộ](../../README.md#chạy-thử-ai-cục-bộ) để kiểm tra hai tác vụ Documents bằng từ khóa và mẫu trường tiếng Việt. Kết quả mẫu chỉ dùng để minh họa luồng nghiệp vụ.

> **Trạng thái: `CHƯA ĐẠT / chưa có dữ liệu & model huấn luyện thật` (`G0: chưa chốt`, `G1–G4: chưa đạt`).**
> Thư mục này mới chứa **bộ chuẩn kỹ thuật G0/G1/G2** để triển khai hai tác vụ theo `AI_REQUIREMENTS_STANDARD.md` (v2.0) và mục 13 của [Modules/Documents/REQUIREMENTS.md](../../Modules/Documents/REQUIREMENTS.md). Chưa có dataset đã duyệt, chưa có mã huấn luyện, chưa có checkpoint hay kết quả đo.

| Tác vụ | Mã yêu cầu | Mô tả | Hợp đồng mẫu |
| --- | --- | --- | --- |
| `DOC-AI-01` | `DOC-FR-06` / `DOC-MF-06` / `DOC-AC-06` | Phân loại tài liệu và đề xuất vị trí trong cây thư mục (Classification + `unknown`) | [ai_contract.json](../../Modules/Documents/Examples/ai_contract.json) |
| `DOC-AI-02` | `DOC-FR-07` / `DOC-MF-07` / `DOC-AC-07` | Trích metadata có schema theo loại tài liệu (Extraction / ≥ 3 schema) | [ai_contract.json](../../Modules/Documents/Examples/ai_contract.json) |

## Bộ chuẩn kỹ thuật G0 / G1 / G2

- [experiment_protocol.md](experiment_protocol.md) — Khóa thiết kế thực nghiệm (`EXP-01..04`), cutoff/as-of, quy mô sàn `DATA-04`, group/SHA-256/unseen-layout split, 2 baseline, 2 ablation, ngưỡng ban đầu, bootstrap CI, ≥ 20 lỗi/task và 30 ca tích hợp `SYS-05` (`G0: chưa chốt`).
- [dataset_manifest.schema.json](dataset_manifest.schema.json) — JSON Schema draft-07 cho dataset manifest, consent/license, PII attestation, taxonomy/schema codes, split hashes, SHA-256 checksum, phân bố nhãn và loại trừ mẫu (`DATA-01..04`).
- [labeling_guide.md](labeling_guide.md) — Hướng dẫn gán nhãn cho `DOC-AI-01` và `DOC-AI-02`, các ca khó bắt buộc (file nhiều loại, scan lỗi, đổi tên thư mục, hóa đơn vs đơn mua, không có quyền thư mục đích, ngày mơ hồ, nhiều bên ký, bảng lặp, trường thiếu, mất công thức), double annotation ≥ 20% + agreement và lệnh cấm suy nhãn từ output model.
- [model_card_template.md](model_card_template.md) — Khung model card (`model_version`, `checkpoint_sha256`, phần đóng băng vs phần tự học, slice metrics, bootstrap CI, hạn chế và rollback — chưa có số liệu thật).
- [local_network_allowlist.md](local_network_allowlist.md) — Checklist `LOCAL-01..03`: endpoint nội bộ, deny-egress, chặn ảnh ngoài Markdown & XXE DOCX, cấm OCR/API ngoài và bằng chứng kiểm thử offline.

## Quy ước lưu trữ

- Giữ dữ liệu tài liệu (`AI/Documents/data/`) và trọng số/checkpoint (`AI/Documents/checkpoints/`, `*.pt`, `*.pth`, `*.onnx`, `*.safetensors`, `*.pkl`, `*.joblib`) **ngoài Git** (đã khai báo trong `.gitignore`).
- Không đưa PII, file khách hàng hoặc kết quả giả lên repo. Mọi kết quả chỉ được ghi sau khi qua đúng cổng G1/G2 và có lệnh tái lập từ checkout sạch.
