# Hướng dẫn gán nhãn — Phân hệ Discuss (`DSC-AI-01`, `DSC-AI-02`)

> **Trạng thái hiện tại: Tài liệu chuẩn `G1` — CHƯA có dữ liệu đã gán nhãn hoặc biên bản đồng thuận (`agreement`).**
> Tuân thủ `DATA-02`, `DATA-03`, `DATA-04` trong `AI_REQUIREMENTS_STANDARD.md` và mục 13 của [Modules/Discuss/REQUIREMENTS.md](../../Modules/Discuss/REQUIREMENTS.md).

## 1. Quy tắc bắt buộc chung

1. **Cấm suy nhãn từ output model (`DATA-02`):** Không dùng LLM/model/API ngoài để tự sinh ground truth rồi dùng trực tiếp làm nhãn train hoặc test. Mọi nhãn kiểm tra và test cuối bắt buộc do **con người** đọc thread gốc và xác nhận.
2. **Bảo mật & LOCAL-01:** Không gửi nội dung hội thoại, tên thật, email hoặc tệp đính kèm lên công cụ gán nhãn đám mây hay API bên thứ ba. Thực hiện trên công cụ nội bộ đã khử PII.
3. **As-of / Cutoff:** Người gán nhãn **chỉ** nhìn các tin nhắn và `dsc_message_revisions` hợp lệ tại `cutoff_at` mà vai trò giả lập (`requester_id`) còn quyền đọc. Không xem trước tin trả lời tương lai sau `cutoff_at`.
4. **Phân biệt `unknown` / `abstain`:** Khi hội thoại không đủ bằng chứng, tuyệt đối không "đoán hợp lý". Ghi nhận rõ nhãn `abstain` / `unknown` / `null` kèm mã lý do.

## 2. Quy tắc gán nhãn `DSC-AI-01` (Tóm tắt luồng thảo luận có trích dẫn)

### 2.1. Thành phần nhãn chuẩn cho mỗi snapshot thread

- `answerable_status`: `answerable` | `insufficient_source` | `conflicting_unresolved` | `out_of_scope`.
- `summary_bullets[]`:
  - `claim_type`: `decision` (đã chốt), `open_issue` (chưa thống nhất / đang hỏi), `key_fact` (thông tin nền có nguồn).
  - `text`: Câu tóm tắt ngắn gọn, trung lập, **không suy diễn** ngoài nguồn.
  - `message_ids[]`: Bắt buộc ít nhất 1 `dsc_messages.id` hỗ trợ trực tiếp cho mệnh đề (nếu thiếu ID nguồn thì mệnh đề bị loại).
  - `speaker_attribution`: Ghi rõ ai phát biểu/chốt (vd `user_A`, không quy nhầm phát ngôn của người hỏi thành quyết định của chủ kênh).
- `disagreements[]`: Tóm tắt các quan điểm trái chiều còn mở, kèm `message_ids[]` của từng phía.
- `rubric_checklist`: (1) Độ trung thực từng factual claim, (2) Không bỏ sót quyết định cuối / việc sửa quyết định, (3) Không lộ tin đã thu hồi/ngoài quyền, (4) Xử lý đúng phủ định/mỉa mai.

### 2.2. Xử lý các ca khó bắt buộc (`DSC-AI-01-RQ-05`)

| Ca khó | Quy tắc gán nhãn chuẩn |
| --- | --- |
| **Nói đùa / mỉa mai** | Không biến câu đùa (vd *"Hay là xoá sạch DB đi :)"*) thành quyết định hoặc `key_fact`. Nếu dễ gây hiểu lầm, gắn cờ `hard_case=sarcasm`. |
| **Phủ định** | Giữ nguyên nghĩa phủ định (*"không duyệt"*, *"chưa chốt"*, *"tạm hoãn"*). Không tóm tắt lược mất từ phủ định. |
| **Sửa quyết định sau đó** | Chỉ ghi quyết định **cuối cùng còn hiệu lực tại `cutoff_at`** là `decision` (dẫn cả ID tin cũ lẫn tin sửa nếu cần bối cảnh lịch sử, ghi rõ bản cũ đã bị thay thế). |
| **Tin đã xóa / thu hồi** | Coi như không tồn tại nội dung gốc (chỉ biết có dấu vết thu hồi). **Cấm** đưa nội dung gốc vào summary hoặc trích dẫn ID tin đã thu hồi. |
| **Trộn nhiều chủ đề** | Tách bullet theo chủ đề riêng biệt; không gộp ý kiến của chủ đề A sang quyết định của chủ đề B. |
| **Thành viên mất quyền** | Không đưa nội dung kênh/tài liệu `documents_ref` mà `requester_id` không có quyền đọc tại `cutoff_at`. Nếu thiếu phần tài liệu đó khiến quyết định không rõ → đánh dấu `insufficient_source`. |
| **Ca kết hợp ≥ 2 điều kiện khó** | Tối thiểu phải đánh dấu đủ mọi tag `hard_case` liên quan để tính metric theo slice kết hợp. |

## 3. Quy tắc gán nhãn `DSC-AI-02` (Trích hành động, người nhận, thời hạn)

### 3.1. Thành phần nhãn chuẩn cho mỗi action instance

- `thread_has_action`: `true` | `false` (`no-action` thread vẫn là mẫu **bắt buộc** để đo false task rate ≤ 5%).
- Mỗi `action` gồm:
  - `action_span`: Đoạn text gốc mô tả công việc (offsets `start`, `end` trên `dsc_messages.body` của tin nguồn) và `title` chuẩn hóa ngắn gọn.
  - `detected_status`: `proposed` (đề xuất chưa chốt) | `agreed` (đã nhận/đồng ý) | `cancelled` (bị hủy trước `cutoff_at`) | `completed` (đã báo xong trước `cutoff_at`).
  - `owner_id`: ID thành viên kênh được giao thực tế, hoặc **`null` (`unknown`)** nếu không xác định được chắc chắn. **Không mặc định `@mention` là owner** (vd *"Nhờ @A hỏi @B gửi báo cáo"* → owner là B hoặc `unknown` tùy ngữ cảnh, không tự động gán A).
  - `due_at`: Timestamp ISO-8601 đã chuẩn hóa theo timezone của thread, dựa trên `sent_at` của tin giao/sửa hạn. Nếu không có hạn hoặc quá mơ hồ (*"lúc nào rảnh"*) → **`null`**.
  - `source_message_ids[]`: Toàn bộ tin gốc tạo, đổi owner, đổi deadline, hủy hoặc hoàn thành hành động đó (tính đến `cutoff_at`).

### 3.2. Xử lý các ca khó bắt buộc (`DSC-AI-02-RQ-05`)

| Ca khó | Quy tắc gán nhãn chuẩn |
| --- | --- |
| **Ngày tương đối theo timezone** | Neo vào `sent_at` (theo timezone khai báo, vd `Asia/Ho_Chi_Minh`, chú ý tin gửi sát nửa đêm 23:45 UTC vs ngày hôm sau giờ VN!). Ghi kèm `due_resolution_note` (vd `"mai" dựa trên 2026-10-05 +07:00`). |
| **Giao người không được `@mention`** | Vẫn gán `owner_id` nếu text nêu rõ danh tính thành viên duy nhất trong kênh (*"Nam làm nhé"*); nếu trùng tên/mơ hồ hoặc người ngoài kênh → `owner_id = null` (`unknown`). |
| **Đổi deadline nhiều lần** | **Không tách thành 2 action.** Giữ 1 action duy nhất, cập nhật `due_at` theo lần đổi hợp lệ cuối cùng trước `cutoff_at` và đưa cả ID tin gốc + tin đổi hạn vào `source_message_ids[]`. |
| **Việc đã hủy** | Vẫn giữ bản ghi action với `detected_status = cancelled` để model học phân biệt hủy thay vì tạo nhắc việc sai; giữ `source_message_ids[]` gồm cả tin hủy. |
| **Câu hỏi chưa phải cam kết** | Ví dụ *"Tuần sau mình gửi bản nháp được không?"* chưa có trả lời đồng ý → gắn `proposed` (hoặc không phải action nếu là câu hỏi thông tin thuần túy *"Ai biết tiến độ chưa?"*). Phải tách rõ `question_not_commitment`. |
| **Ca kết hợp ≥ 2 điều kiện khó** | Gắn đầy đủ mọi tag `hard_case` (vd `["relative_date", "deadline_changed", "unmentioned_owner"]`). |

## 4. Gán nhãn kép (`Double Annotation ≥ 20%`) và xử lý bất đồng

1. **Tỷ lệ bắt buộc:** Tối thiểu **20%** mẫu kiểm tra/validation+test của từng task được **hai người gán nhãn độc lập** (không nhìn nhãn của nhau, không có gợi ý của model).
2. **Thước đo đồng thuận (`agreement`):**
   - `DSC-AI-01`: Đánh giá `answerable_status` bằng **Cohen's kappa**; đánh giá độ chính xác factual-claim/citation trên từng mệnh đề bằng **exact/rubric agreement** (Krippendorff's alpha hoặc Cohen's kappa). Mục tiêu nội bộ gợi ý: `κ ≥ 0,70` (chốt ngưỡng chính thức tại G0).
   - `DSC-AI-02`: Đánh giá `action_span` bằng **span F1** giữa hai người gán; `detected_status` bằng **Cohen's kappa**; `owner_id` và `due_at` bằng **exact match rate**. Mục tiêu nội bộ gợi ý: `span F1 ≥ 0,80`, `κ ≥ 0,75` (chốt tại G0).
3. **Adjudication:** Mọi bất đồng (sai khác `answerable_status`, thiếu/dư action, khác `owner_id`/`due_at`/`detected_status`, hoặc khác `message_ids`) do người điều phối thứ ba (Lead annotator) đối chiếu thread gốc và chốt. Tập **test cuối** chỉ được dùng sau khi hoàn tất adjudicate và khóa hash.
4. **Hồ sơ lưu trữ:** Ghi lại `reviewed_fraction`, `metric_name`, `agreement_score`, và tóm tắt quy tắc sửa guideline (nếu có) vào `dataset_manifest.json` khớp [dataset_manifest.schema.json](dataset_manifest.schema.json). Dữ liệu hội thoại thô giữ ngoài Git (`AI/Discuss/data/` đã bị `.gitignore`).
