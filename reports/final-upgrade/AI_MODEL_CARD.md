# AI_MODEL_CARD.md — Thẻ mô hình cho 4 AI Offline (Discuss & Documents)

| Thuộc tính | `DOC-AI-01` | `DOC-AI-02` | `DSC-AI-01` | `DSC-AI-02` |
| --- | --- | --- | --- | --- |
| **Phiên bản** | `doc-ai-01-hier-softmax-v2.0` | `doc-ai-02-schema-perceptron-v1.0` (data v2) | `dsc-ai-01-softmax-salience-v2.0` | `dsc-ai-02-structured-action-v2.0` |
| **Mục đích** | Phân loại tài liệu (7 lớp) & gợi ý thư mục có quyền | Trích xuất metadata theo schema (Invoice/Contract/Minutes) | Tóm tắt kênh/thread & phân loại câu thoại (5 lớp) | Trích hành động, người nhận, hạn chót & trạng thái (5 lớp) |
| **Thuật toán** | Regularized Softmax + char 3/4-grams + Feature-group dropout 35% + temp calibration | Schema-Conditioned Averaged Perceptron + value-shape cues | Regularized Softmax + chat abbrev normalization + discourse cues | Regularized Softmax + commitment/polarity cues + VN due-date parser |
| **Runtime** | Python 3.15 stdlib, 100% offline | Python 3.15 stdlib, 100% offline | Python 3.15 stdlib, 100% offline | Python 3.15 stdlib, 100% offline |
| **Độ trễ cold p50** | `144.3 ms` | `128.7 ms` | `116.1 ms` | `112.7 ms` |
| **Kích thước file** | `2,318.2 KB` | `43.9 KB` | `435.8 KB` | `282.7 KB` |
| **SHA-256** | `a59d32d80e1a3279...` | `84481c72b1351311...` | `84070b9135a7eae1...` | `c9b12bd1b4965ad5...` |
| **Cơ chế an toàn** | Abstain `conf < 0.25`; Human-in-the-loop duyệt & ghi đè nhãn/thư mục | Không bịa trường thiếu (`absent`), không ghi đè bản gốc | Chỉ đọc tin nhắn còn quyền & chưa thu hồi | Không tự giao việc; câu hỏi/phủ định không thành task |
| **Giới hạn** | Synthetic v2 (`DATA-01` BLOCKED); `multi_type` accuracy `75.6%` | Chỉ 3 schema mặc định; chưa OCR PDF scan | Chưa hiểu ẩn dụ sâu / ngữ cảnh rất dài | Chưa suy luận chéo nhiều kênh |
| **Đạo đức & riêng tư** | `0` import mạng, không gửi tài liệu ra ngoài, không chứa PII trong checkpoint | `0` import mạng, lưu trích dẫn dòng nguồn nội bộ | `0` import mạng, tôn trọng ACL thành viên | `0` import mạng, giữ bằng chứng tin nhắn |
