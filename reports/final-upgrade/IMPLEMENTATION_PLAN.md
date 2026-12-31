# IMPLEMENTATION_PLAN.md — Kế hoạch nâng cấp toàn diện Discuss & Documents

- **Nhánh thực hiện:** `upgrade/final-completion` (tạo từ `integration/fullstack-upgrade @ 795b5a9`)
- **Repository chính thức:** `C:\workspace\ERP-Local\Discuss-Document`
- **Runtime:** `C:\workspace\ERP-Local\PrivateCore\Runtime`
- **Phạm vi bảo vệ:** Không chỉnh sửa ERP.Core dùng chung (`app/`, `composer.json`, `config/`), không chạm bản `Downloads`, không xóa dữ liệu live `database.sqlite`, không chạy `migrate:fresh` / `db:wipe` / `git reset --hard` / `git push`.

## Ma trận ưu tiên (P0 → P3)

| Mức | Hạng mục | Phân hệ | Trạng thái đầu vào | Mục tiêu |
| :---: | --- | --- | --- | --- |
| **P0** | Khôi phục `localhost:8080` + Queue Worker, kiểm tra DB/log | Chung | `DOWN` (BUG-01) | HTTP 200 `/login`, worker sạch |
| **P1** | Bổ sung Rate Limiting (`throttle:`) cho Documents | Documents | `0` route (BUG-04) | Upload/Download/AI/Share/Mutate trả HTTP 429 |
| **P1** | Loại bỏ UTF-8 BOM trong `Runtime/.env` sau khi sao lưu | Runtime | `BOM=True` (BUG-07) | `BOM=False`, config không đổi |
| **P1** | Sao lưu SQLite, đề xuất dọn rác QA, tạo `database.demo.sqlite` sạch | Chung | 15 kênh QA, 3 doc QA (BUG-06) | Không mất dữ liệu live, có DB demo riêng |
| **P1** | Cải thiện polling thông minh `ai.blade.php` | Documents | Full-page reload mỗi 2s (BUG-05) | Polling `/status` JSON, reload 1 lần khi xong |
| **P1** | Cải thiện tổng quát hóa `DOC-AI-01` & `DOC-AI-02` | AI/Documents | `DOC-AI-01` OOD F1 = `0.1087` (BUG-02) | Template-disjoint, OOD F1 ≥ 0.75 (target) |
| **P1** | Template-disjoint split & nâng cấp `DSC-AI-01` & `DSC-AI-02` | AI/Discuss | Skeleton overlap `73.5%`/`57.8%` (BUG-03) | Skeleton overlap ≤ 5%, F1 ≥ 0.85 |
| **P1** | Pipeline nhập dữ liệu thực tế & hướng dẫn 2 annotator (`DATA-01..03`) | AI | Thiếu corpus doanh nghiệp thật | Script validate/PII/Kappa + template CSV + BLOCKED rõ ràng |
| **P2** | Chuyển tiếp tin nhắn (Forward) có kiểm ACL & tệp đính kèm | Discuss | Chưa có | Endpoint + UI modal + audit |
| **P2** | Xóa mềm & khôi phục kênh (Owner-only, giữ audit) | Discuss | Chỉ có Archive | Endpoint + UI xác nhận + khôi phục |
| **P2** | Gợi ý trả lời offline theo ngữ cảnh hội thoại | Discuss | Chưa có | Endpoint + reply chips trên composer |
| **P2** | Reverb Presence channel & đề xuất tích hợp ERP.Core | Discuss | Chưa cài Reverb (BUG-08) | `channels.php` + proposal doc + fallback polling |
| **P2** | Hạn mức dung lượng (`doc_user_quotas`) & thanh dung lượng | Documents | Chưa có | Quota transaction lock + đồng bộ copy/purge |
| **P2** | Tag tự do (`doc_tags`, `doc_document_tag`) & lọc nâng cao | Documents | Chỉ có `doc_type_code` | Tag CRUD, lọc ext/date/creator/tag/sort/content |
| **P2** | Share link có mật khẩu + bộ đếm truy cập | Documents | Chưa có | Hash mật khẩu, unlock route throttled, access_count |
| **P2** | Multi-select Bulk Actions thuần HTML5 (0 `<script>`) | Documents | Chưa có | Favorite/Move/Trash/Restore hàng loạt |
| **P2** | Cải thiện trích xuất PDF `/FlateDecode` + hook OCR cục bộ | Documents | Chỉ regex `Tj` đơn giản (BUG-11) | Giải nén an toàn có giới hạn 2 MB, fallback `needs_ocr` |
| **P2** | Sửa giao diện List View mobile `360px`/`390px` | Documents | Metadata wrap 5 dòng (BUG-12) | Layout gọn, `overflowX=false` |
| **P2** | Ghi đè nhãn/thư mục AI đề xuất (Human-in-the-loop) | Documents | Chưa có | Override có audit lưu `ai_suggested` vs `user_override` |
| **P2** | Rà soát bảo mật & database + load test cô lập 10→100 CCU | Chung | Chưa đo sau nâng cấp | `SECURITY_REPORT.md` + `PERFORMANCE_REPORT.md` |
| **P2** | Bộ cấu hình Docker Compose production (`deploy/docker/`) | DevOps | Chưa có file chuẩn hóa | Dockerfile, compose.yaml, Nginx TLS, backup/restore |
| **P3** | Bộ tài liệu bảo vệ đồ án tiếng Việt + 40+ câu phản biện | Tài liệu | Chưa tách luận văn đầy đủ | Thesis docs + demo scripts 7–10 phút + Q&A |

## Phân vai & sở hữu tệp
- **AI/ML Engineer:** `AI/**`
- **Discuss Developer:** `Modules/Discuss/**`, `tests/discuss_final_upgrade.php`, `tests/js/discuss-upgrade.test.mjs`
- **Documents Developer:** `Modules/Documents/**`, `tests/documents_final_upgrade.php`
- **DevOps & Performance:** `deploy/docker/**`, `tools/load_test_isolated.py`
- **QA & Auditor:** `tests/**`, `reports/final-upgrade/**` (chỉ đọc mã nguồn khi kiểm toán lại)

## Kế hoạch Rollback
- **Mã nguồn:** `git checkout integration/fullstack-upgrade` (giữ nguyên tại commit `795b5a9`).
- **Cấu hình `.env`:** Khôi phục từ `C:\workspace\ERP-Local\backup-final-upgrade-20261231\env.bak`.
- **Database:** Khôi phục từ `C:\workspace\ERP-Local\backup-final-upgrade-20261231\database.sqlite` (đã verify `integrity=ok`, `fk=0`).
- **AI Checkpoints:** Lưu bản v1 ngoài Git tại `C:\workspace\ERP-Local\backup-final-upgrade-20261231\ai-checkpoints-v1\{Documents,Discuss}\`.
