# PERFORMANCE_REPORT.md — Báo cáo Hiệu năng & Load Test Cô lập (Giai đoạn 6)

- **Ngày thực hiện:** 2026-12-31
- **Nhánh Git:** `upgrade/final-completion` (sau commit `094d116`)
- **Môi trường đo lường:**
  - CPU: `12th Gen Intel(R) Core(TM) i5-12450H` (8 cores / 12 logical processors)
  - RAM: `15.7 GB`
  - OS: `Microsoft Windows 11 Home Single Language`
  - Runtime: PHP `8.4.29 NTS`, Python `3.15.2`, SQLite (bản sao cô lập, không tác động DB live)

---

## 1. Tối ưu truy vấn CSDL — Kiểm chứng O(1) SQL Count

### 1.1. Discuss — Phát hiện & sửa lỗi N+1 thực tế
- **Vị trí phát hiện:** `Modules/Discuss/Services/MessageService.php::formatCollection()` dòng 240.
- **Nguyên nhân:** Khi caller truyền `Collection<Message>` chưa preload quan hệ `attachments`, dòng `$m->attachments->pluck('id')` kích hoạt lazy-load lặp theo từng tin nhắn.
- **Khắc phục tối thiểu:** Thêm `if (method_exists($messages, 'loadMissing')) { $messages->loadMissing('attachments'); }` ngay trước khi gom `$attIds`.

| Số tin nhắn | Trước sửa (queries) | Sau sửa (queries) | Cải thiện |
| :---: | :---: | :---: | :---: |
| 1 | 6 | **6** | — |
| 50 | 55 | **6** | **9.2×** |
| 200 | 205 | **6** | **34.2×** |

- Kiểm thử hồi quy sau sửa: `discuss_delivery.php` (**PASS 62**), `discuss_mf02_messaging.php` (**PASS 39**).

### 1.2. Documents — Eager Loading + Quota
- Đo truy vấn `Document::with(['currentVersion', 'folder', 'tags'])->where('owner_id', $uId)->orderByDesc('updated_at')->paginate(25)` kèm duyệt các quan hệ và `StorageQuotaService::summaryForUser($uId)`.

| Tổng tài liệu | Số bản ghi trang | Số queries | Độ phức tạp |
| :---: | :---: | :---: | :---: |
| 1 | 1 | **7** | O(1) |
| 20 | 20 | **7** | O(1) |
| 50 | 25 | **7** | O(1) |

---

## 2. Kết quả Load Test cô lập (10 / 25 / 50 / 100 CCU)

- **Endpoint:** `GET http://127.0.0.1:8091/login` (HTML thực tế qua Laravel kernel)
- **CSDL:** Hot clone `database.sqlite` tạm (tự xóa sau test; server tạm tự dừng)
- **Server thử nghiệm:** `php -S 127.0.0.1:8091` (PHP built-in server **đơn tiến trình, tuần tự**)

| CCU | Requests | Thời lượng (s) | Throughput (req/s) | P50 (ms) | P95 (ms) | P99 (ms) | Max (ms) | Errors | Error Rate |
| :---: | :---: | :---: | :---: | :---: | :---: | :---: | :---: | :---: | :---: |
| **10** | 20 | 3.704 | 5.40 | 1,868.4 | 1,924.5 | 1,928.9 | 1,928.9 | 0 | **0.0%** |
| **25** | 25 | 4.715 | 5.30 | 2,362.7 | 4,497.0 | 4,701.6 | 4,701.6 | 0 | **0.0%** |
| **50** | 50 | 8.444 | 5.92 | 4,508.8 | 8,070.4 | 8,416.1 | 8,416.1 | 0 | **0.0%** |
| **100** | 100 | 15.066 | 6.64 | 8,130.3 | 14,969.2 | 15,010.1 | 15,024.2 | 5 | **5.0%** |

> **Cảnh báo trung thực (Production vs Dev Server):**
> - Các số trên chỉ phản ánh giới hạn **tuần tự đơn tiến trình của `php -S`** (~5.3–6.6 req/s), dẫn tới xếp hàng tuyến tính khi vượt ~25 CCU và 5 client timeout (15s) ở 100 CCU.
> - **KHÔNG dùng `php -S` để kết luận hiệu năng production.** Mục tiêu tham khảo `100 CCU, P95 < 5s, error < 1%` trên Nginx + PHP 8.4-FPM (OPcache bật) + Redis + PostgreSQL hiện giữ trạng thái **⚪ UNVERIFIED** (đã chuẩn bị sẵn gói `deploy/docker/`).

---

## 3. Hiệu năng AI Offline & Xử lý tệp bộ nhớ thấp

| Mô hình | Cold Subprocess P50 (ms) | Cold Subprocess P95 (ms) | Dung lượng checkpoint |
| --- | :---: | :---: | :---: |
| `DOC-AI-01` v2 | 144.3 | 151.1 | 2,318.2 KB |
| `DOC-AI-02` v2 | 128.7 | 154.9 | 43.9 KB |
| `DSC-AI-01` v2 | 116.1 | 123.5 | 435.8 KB |
| `DSC-AI-02` v2 | 112.7 | 118.9 | 282.7 KB |

*(Nguồn: `reports/final-upgrade/ai-audit-after.json` — Giai đoạn 2.)*

- **Tối ưu bộ nhớ xử lý tệp:** `RenderText.php` dùng `hash_file('sha256', $absPath)` theo stream thay vì đọc toàn bộ tệp vào RAM; giải nén PDF `/FlateDecode` giới hạn cứng `256 KB`/stream & `2 MB` tổng; DOCX giới hạn stream `5 MB` XML (`DocxTextExtractor.php`).
- **Tối ưu Frontend:** Thay auto-reload toàn trang mỗi 2s ở `Modules/Documents/Resources/views/ai.blade.php` bằng JSON polling tiến trình (`2s→3s→5s`) tại `GET /modules/documents/ai/{id}/status`.

---

## 4. Ghi chú phối hợp & Đề xuất Production
- ChatGPT Codex đang phát triển công cụ load test tự động hóa tại `tools/load_test_isolated.py` (Track C3, nhánh `feat/agent02-isolated-checks`).
- Khi triển khai thực tế: bật OPcache (`deploy/docker/php/opcache.ini`), Redis session/cache/queue, PostgreSQL 16 có connection pooling, và chạy lại `k6` hoặc `wrk` tại 100 CCU để nghiệm thu production.
