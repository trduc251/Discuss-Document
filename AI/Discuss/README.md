# AI cho Discuss

[Chạy bản mẫu cục bộ](../../README.md#chạy-thử-ai-cục-bộ) để kiểm tra hai tác vụ Discuss bằng LexRank và quy tắc tiếng Việt. Kết quả mẫu chỉ dùng để minh họa luồng nghiệp vụ.

> **Trạng thái: `CHƯA ĐẠT / chưa có dữ liệu & model huấn luyện thật` (`G0: chưa chốt`, `G1–G4: chưa đạt`).**
> Thư mục này mới chứa **bộ chuẩn kỹ thuật G0/G1/G2** để triển khai hai tác vụ theo `AI_REQUIREMENTS_STANDARD.md` (v2.0) và mục 13 của [Modules/Discuss/REQUIREMENTS.md](../../Modules/Discuss/REQUIREMENTS.md). Chưa có dataset đã duyệt, chưa có mã huấn luyện, chưa có checkpoint hay kết quả đo.

| Tác vụ | Mã yêu cầu | Mô tả | Hợp đồng mẫu |
| --- | --- | --- | --- |
| `DSC-AI-01` | `DSC-FR-06` / `DSC-MF-06` / `DSC-AC-06` | Tóm tắt luồng thảo luận có trích dẫn tin nhắn (Grounded generation) | [ai_contract.json](../../Modules/Discuss/Examples/ai_contract.json) |
| `DSC-AI-02` | `DSC-FR-07` / `DSC-MF-07` / `DSC-AC-07` | Trích hành động, người nhận và thời hạn từ hội thoại (Action extraction) | [ai_contract.json](../../Modules/Discuss/Examples/ai_contract.json) |

## Bộ chuẩn kỹ thuật G0 / G1 / G2

- [experiment_protocol.md](experiment_protocol.md) — Khóa thiết kế thực nghiệm (`EXP-01..04`), cutoff/as-of, quy mô sàn `DATA-04`, group split, 2 baseline, 2 ablation, ngưỡng ban đầu, bootstrap CI, ≥ 20 lỗi/task và 30 ca tích hợp `SYS-05` (`G0: chưa chốt`).
- [dataset_manifest.schema.json](dataset_manifest.schema.json) — JSON Schema draft-07 cho dataset manifest, consent/license, PII attestation, split hashes, SHA-256 checksum, phân bố nhãn và loại trừ mẫu (`DATA-01..04`).
- [labeling_guide.md](labeling_guide.md) — Hướng dẫn gán nhãn cho `DSC-AI-01` và `DSC-AI-02`, các ca khó bắt buộc (nói đùa, phủ định, sửa quyết định, tin xóa/thu hồi, ngày tương đối, đổi deadline, hủy, câu hỏi), double annotation ≥ 20% + agreement và lệnh cấm suy nhãn từ output model.
- [model_card_template.md](model_card_template.md) — Khung model card (`model_version`, `checkpoint_sha256`, phần đóng băng vs phần tự học, slice metrics, bootstrap CI, hạn chế và rollback — chưa có số liệu thật).
- [local_network_allowlist.md](local_network_allowlist.md) — Checklist `LOCAL-01..03`: endpoint nội bộ, deny-egress, chặn link preview/tracking pixel, cấm fallback API ngoài và bằng chứng kiểm thử offline.

## Quy ước lưu trữ

- Giữ dữ liệu hội thoại (`AI/Discuss/data/`) và trọng số/checkpoint (`AI/Discuss/checkpoints/`, `*.pt`, `*.pth`, `*.onnx`, `*.safetensors`, `*.pkl`, `*.joblib`) **ngoài Git** (đã khai báo trong `.gitignore`).
- Không đưa PII, nội dung khách hàng hoặc kết quả giả lên repo. Mọi kết quả chỉ được ghi sau khi qua đúng cổng G1/G2 và có lệnh tái lập từ checkout sạch.
