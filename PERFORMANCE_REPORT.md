# PERFORMANCE_REPORT.md — Hiệu năng, Realtime, SQL/N+1 & Load Test (Phase 17)

## 1. Kiểm tra Laravel Reverb & kiến trúc Realtime thực tế

| Hạng mục | Trạng thái thực tế (đã kiểm chứng trên source & `composer.json`) |
| --- | --- |
| `laravel/reverb` trong `PrivateCore\Runtime\composer.json` | **Chưa cài đặt** (`composer.json` chỉ có `php`, `laravel/framework`, `laravel/sanctum`, `nwidart/laravel-modules`, `spatie/laravel-permission`). |
| `config/broadcasting.php` | **Chưa tồn tại** trong ERP.Core Runtime. |
| Cơ chế realtime đang chạy thực tế | **Adaptive Polling** (`DISCUSS_REALTIME_DRIVER=polling`, `SyncController::sync` + `discuss-transport.js`, chu kỳ `2500ms → 15000ms` backoff khi nhàn rỗi). |
| Mức độ sẵn sàng cho Reverb WebSocket | Đã triển khai 5 Broadcast Event chỉ gửi tín hiệu (`MessageCreated`, `MessageUpdated`, `ChannelUpdated`, `MembershipChanged`, `NotificationCreated`) và `Modules/Discuss/Routes/channels.php`; chuyển sang Reverb chỉ cần cài gói & đổi `.env`. |

## 2. Kết quả đo Realtime 2 phiên & tự kết nối lại (Chrome Headless CDP)

Nguồn dữ liệu: `phase17-realtime-perf.json` (hai phiên đăng nhập độc lập `sv.discuss.01` & `sv.discuss.02`, không reload trang).

- **Độ trễ gửi → hiển thị (3 lượt thử):** **`2140 ms`**, **`2264 ms`**, **`2388 ms`** (trung bình **`2264 ms`**, sát ngưỡng poll cơ sở `2500 ms`).
- **Phản ứng emoji (`🔥`), ghim tin nhắn (`pinned_count=1`) & typing indicator:** đều đồng bộ live không cần F5 sau khi sửa lỗi `discuss-transport.js` (luôn gửi kèm `since` trong chế độ `revision_cursor`).
- **Mất mạng & tự kết nối lại (Offline 3s+ trong khi phiên 1 gửi 3 tin mới):**
  - Tin hiển thị khi đang offline: **`false`**
  - Tự kết nối lại & backfill đủ 3/3 tin: **`true`**
  - Số lần xuất hiện từng tin trên DOM (kiểm tra trùng lặp): **`[1, 1, 1]`** (0 trùng lặp!)
  - Thời gian phục hồi sau khi có mạng lại: **`1431 ms`**

## 3. Tốc độ tải trang thực tế trên trình duyệt (Chrome Navigation Timing, 1366×768)

| Màn hình | TTFB | DOMContentLoaded | Load | Overflow ngang | `<script>` | `<svg>` |
| --- | :---: | :---: | :---: | :---: | :---: | :---: |
| `/modules/discuss` | `384 ms` | `2266 ms` | `2269 ms` | `false` | `2` | `0` |
| `/modules/documents` (List) | `385 ms` | `505 ms` | `524 ms` | `false` | `0` | `0` |
| `/modules/documents?layout=grid` | `431 ms` | `447 ms` | `455 ms` | `false` | `0` | `0` |

## 4. Kiểm tra truy vấn SQL, N+1 & phân trang dữ liệu lớn (Isolated Clone DB)

Chạy trên bản sao cô lập `loadtest.sqlite` đã seed **500 tin nhắn Discuss** và **200 tài liệu Documents** (không chạm DB thật):

| Endpoint / Hàm | Số câu SQL | SQL time | Tổng thời gian | Nhận xét |
| --- | :---: | :---: | :---: | --- |
| `MessageService::formatCollection(1 msg)` | **`7`** | `2.11 ms` | `11.96 ms` | O(1) — chuẩn |
| `MessageService::formatCollection(50 msgs)` | **`7`** | `2.46 ms` | `16.73 ms` | **0 N+1** (không tăng theo N!) |
| `MessageService::formatCollection(200 msgs)` | **`7`** | `3.63 ms` | `57.88 ms` | **0 N+1** (tăng 200× dữ liệu, vẫn đúng 7 SQL!) |
| Discuss `GET /api/state` | `13` | `6.68 ms` | `86.80 ms` | Hằng số theo batch |
| Discuss `GET /api/channels/{id}/messages?limit=40` | `12` | `4.18 ms` | `50.29 ms` | Phân trang cursor nhanh |
| Discuss `GET /api/channels/{id}/sync?after_id=0` | `19` | `5.68 ms` | `29.90 ms` | Nhẹ, phù hợp polling |
| Discuss `GET /modules/discuss?channel={id}` | `34` | `11.02 ms` | `68.47 ms` | SSR đầy đủ |
| Documents `GET /modules/documents` (List, p1/200) | `50` | `12.57 ms` | `59.96 ms` | 30 item/trang |
| Documents `GET /modules/documents?layout=grid` | `48` | `13.76 ms` | `51.51 ms` | Không phát sinh query thừa |
| Documents `GET /modules/documents?page=5` | `48` | `13.37 ms` | `48.37 ms` | Hằng số giữa trang 1 và trang 5 |
| Documents `GET /modules/documents?q=tai+lieu+150` | `41` | `9.63 ms` | `30.65 ms` | Tìm kiếm SQLite nhanh |

*(Ghi chú: trong test unit `discuss_delivery.php` và `discuss_phase13_features.php` không có overhead cache cold ban đầu, `formatCollection` đạt `1=5, 50=5 <= 6` câu SQL.)*

## 5. Load Test cô lập trên Localhost (`10 → 25 → 50 → 100` concurrent users)

- **Môi trường:** Server cô lập port `127.0.0.1:8089` chạy bằng **`PHP built-in single-process server` trên Windows** kết nối bản sao `loadtest.sqlite` (mỗi virtual user gửi 2 request, timeout client `15s`).
- **Ngưỡng dừng an toàn:** CPU > 85% hoặc RAM > 85%.

| Concurrency (VUs) | Total Reqs | HTTP 2xx OK | Throughput | p50 | p95 | CPU | RAM |
| :---: | :---: | :---: | :---: | :---: | :---: | :---: | :---: |
| **`10`** | `20` | **`20 / 20` (100%)** | `3.4 req/s` | `2724 ms` | `3168 ms` | `31.8%` | `69.6%` |
| **`25`** | `50` | **`50 / 50` (100%)** | `3.2 req/s` | `7395 ms` | `8119 ms` | `29.9%` | `70.1%` |
| **`50`** | `100` | `42 / 100` (58 timeout 15s) | `3.3 req/s` | `15003 ms` | `15016 ms` | `38.7%` | `71.8%` |
| **`100`** | `200` | `23 / 200` (177 timeout 15s) | `6.6 req/s`* | `15010 ms` | `15046 ms` | `36.6%` | `70.4%` |

*\*Ở mức 100 VUs, con số 6.6 req/s phản ánh tốc độ xả timeout/error chứ không phải thành công thực (`23/200` 2xx).*

**Phân tích điểm nghẽn (Bottleneck Analysis):**
- CPU chỉ dao động `30–39%` và RAM ổn định `~70%`, chứng tỏ **nút thắt KHÔNG phải phần cứng hay SQL**, mà là **mô hình đơn luồng tuần tự (FIFO) của PHP built-in server trên Windows** (`~300 ms/req` do Laravel boot không bật OPcache preload/Octane).
- **Khuyến nghị Production:** Triển khai sau **Nginx + PHP-FPM (pm.max_children >= 32)** hoặc **Laravel Octane**, kết hợp **OPcache**, **PostgreSQL/MySQL**, **Redis** (cache/session/queue), và **Laravel Reverb** cho kết nối WebSocket quy mô lớn.
