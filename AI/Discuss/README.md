# AI cho Discuss (Offline Self-Trained Models)

Hệ thống AI nội bộ cho hai tác vụ bắt buộc của phân hệ Discuss (`DSC-AI-01` và `DSC-AI-02`), chạy **100% offline** bằng Python chuẩn (0 import mạng, 0 API bên thứ ba).

## Cấu trúc thư mục
- `common/text_utils.py`: Chuẩn hóa tiếng Việt/Anh, tokenizers, chuẩn hóa ngày tương đối theo múi giờ `Asia/Ho_Chi_Minh`, bootstrap 95% CI, calibration ECE, SHA-256.
- `dsc_ai_01/`: **Tóm tắt luồng thảo luận có trích dẫn (`DSC-AI-01`)** — Regularized Softmax Dialogue Salience & Category Classifier (`decision`, `disagreement`, `revision`, `context`, `noise`) + discourse/polarity & reply-graph features + temperature calibration.
- `dsc_ai_02/`: **Trích xuất hành động, người nhận và thời hạn (`DSC-AI-02`)** — Multi-Class Structured Action-Status Classifier (`none`, `proposed`, `agreed`, `cancelled`, `completed`) + reply-thread state tracking + Vietnamese due-date normalizer.
- `infer.py`: Entrypoint JSON stdin → stdout thống nhất, xác minh SHA-256 checkpoint trước suy luận.
- `tests/test_ai_integration.py`: Kiểm tra AST không import mạng + 64 ca tích hợp (`DSC-AI-01`: 32, `DSC-AI-02`: 32).

## Tái tạo dữ liệu, huấn luyện & kiểm thử từ checkout sạch
```powershell
cd AI/Discuss
python dsc_ai_01/dataset.py
python dsc_ai_01/train.py
python dsc_ai_01/evaluate.py
python dsc_ai_02/dataset.py
python dsc_ai_02/train.py
python dsc_ai_02/evaluate.py
python tests/test_ai_integration.py
```

Dữ liệu (`AI/Discuss/data/`) và checkpoint (`AI/Discuss/checkpoints/`) được bỏ qua bởi `.gitignore`; `artifacts/` lưu `manifest.json`, `split_hashes.json`, `checkpoint.sha256`, `evaluation_report.json`.
