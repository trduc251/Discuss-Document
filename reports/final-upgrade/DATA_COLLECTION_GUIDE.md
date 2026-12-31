# DATA_COLLECTION_GUIDE.md — Hướng dẫn thu thập & gán nhãn dữ liệu thực tế (2 Annotator độc lập)

Tài liệu này giúp nhóm hoàn tất cổng **`DATA-01`..`DATA-03`** theo chuẩn `AI_REQUIREMENTS_STANDARD.md` khi có nguồn dữ liệu hợp pháp.

## 1. Quy tắc bảo mật & đạo đức bắt buộc
1. **Chỉ dùng dữ liệu được phép** (tài liệu giả lập nội bộ của nhóm, dữ liệu doanh nghiệp có văn bản đồng ý, hoặc dataset công khai như SROIE/CORD/CUAD/AMI theo đúng giấy phép).
2. **Ẩn danh PII trước khi nhập file CSV:** thay tên thật, email, số điện thoại (`09xxxxxxxx`), CCCD (12 số), số tài khoản ngân hàng bằng placeholder (`[TEN]`, `[EMAIL]`, `[SDT]`).
3. **Không commit dữ liệu cá nhân hoặc nội dung nhạy cảm** lên Git.

## 2. Biểu mẫu thu thập
- **Documents (`DOC-AI-01`):** `AI/Documents/templates/doc_labeling_template.csv`
  - Cột: `id,group_id,title,filename,text,annotator_1_label,annotator_2_label,adjudicated_label,source,license`
  - Nhãn hợp lệ: `invoice`, `purchase_order`, `contract`, `meeting_minutes`, `hr_policy`, `technical_spec`, `unknown`.
- **Discuss (`DSC-AI-01` / `DSC-AI-02`):** `AI/Discuss/templates/dsc_labeling_template.csv`
  - Cột: `thread_id,message_id,author_id,reply_to_id,sent_at,body,annotator_1_label,annotator_2_label,adjudicated_label,source,license`
  - Nhãn `DSC-AI-01`: `decision`, `disagreement`, `revision`, `context`, `noise`.
  - Nhãn `DSC-AI-02`: `none`, `proposed`, `agreed`, `cancelled`, `completed`.

## 3. Quy trình 2 người đánh giá độc lập (Double Annotation)
1. Annotator 1 và Annotator 2 gán nhãn **độc lập** (không xem nhãn của nhau) trên tối thiểu **20%** dữ liệu (khuyến nghị 100% tập test).
2. Dùng `adjudicated_label` để thống nhất các dòng bất đồng (người thứ 3/Leader phân xử nếu cần).
3. Chạy pipeline kiểm tra PII, trùng lặp và hệ số đồng thuận **Cohen's Kappa** (mục tiêu `>= 0.75`):

```powershell
# Documents
python AI/Documents/ingest_real_data.py --input path/to/real_docs.csv --out-dir AI/Documents/data/real_doc_ai_01

# Discuss
python AI/Discuss/ingest_real_data.py --task DSC-AI-01 --input path/to/real_dsc01.csv --out-dir AI/Discuss/data/real_dsc_ai_01
python AI/Discuss/ingest_real_data.py --task DSC-AI-02 --input path/to/real_dsc02.csv --out-dir AI/Discuss/data/real_dsc_ai_02
```

4. Kiểm tra `manifest.json`: chỉ đánh dấu `DATA-01` đạt khi `data_01_ready == true` (`>= 500` mẫu/thread, `pii_warning_rows == 0`, `cohens_kappa >= 0.75`).
