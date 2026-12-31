# TASK_CHECKLIST.md — Bảng theo dõi tiến độ thực hiện

- [x] **Giai đoạn 0:** Kiểm tra Git/Runtime/DB/versions/env BOM, tạo nhánh `upgrade/final-completion`, chạy baseline checks, lập báo cáo kế hoạch
- [x] **Giai đoạn 1:** Sửa lỗi P0/P1 (Rate Limiting Documents 16/46 routes, xóa BOM `.env`, backup + `database.demo.sqlite`, cải thiện polling JSON `ai.blade.php`, smoke test `localhost:8080` HTTP 200 + worker)
- [x] **Giai đoạn 2:** Nâng cấp toàn diện AI (template-disjoint `DOC-AI-01`, `DOC-AI-02`, `DSC-AI-01`, `DSC-AI-02` với `0.0%` skeleton overlap; `DOC-AI-01` blind OOD `0.1087 → 1.0000`; `DOC-AI-02` OOD recall `69.23% → 92.31%`; override UI; real-data ingestion kit; 5 tài liệu AI)
- [x] **Giai đoạn 3:** Hoàn thiện Discuss (Forward tin nhắn, Soft Delete/Restore kênh, Reply Suggestions offline, Reverb Presence prep + proposal, UI/UX — commit `3ae387b`)
- [x] **Giai đoạn 4:** Hoàn thiện Documents (Quota dung lượng, Tag tự do, lọc nâng cao, Share Link password + access count, Bulk Actions thuần HTML5, PDF FlateDecode + OCR hook, sửa mobile 360px/390px)
- [x] **Giai đoạn 5:** Rà soát bảo mật & database (`up -> down -> up`, XSS/SQLi/boundary/secrets, `SECURITY_REPORT.md`)
- [ ] **Giai đoạn 6:** Kiểm tra hiệu năng O(1) SQL + load test cô lập 10→25→50→100 CCU (`PERFORMANCE_REPORT.md`)
- [ ] **Giai đoạn 7:** Bộ cấu hình Docker Compose production (`deploy/docker/`, `DEPLOYMENT_REPORT.md`)
- [ ] **Giai đoạn 8:** Kiểm thử toàn diện (PHP suites + new suites + JS + Python AI + Chrome CDP 5 viewports & 4 tài khoản, `TEST_REPORT.md`)
- [ ] **Giai đoạn 9:** Bộ tài liệu bảo vệ tiếng Việt (Thesis docs Discuss/Documents, Demo scripts, Q&A 20+/module, Installation & Troubleshooting)
- [ ] **Giai đoạn 10:** Kiểm toán lại độc lập + hoàn thiện 11 báo cáo cuối cùng + khởi động/kiểm chứng `localhost:8080`
