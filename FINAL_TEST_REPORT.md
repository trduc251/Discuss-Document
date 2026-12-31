# FINAL_TEST_REPORT.md — Báo cáo kiểm thử tổng hợp (Phase 12–18)

## 1. Tổng kết kiểm thử tự động (0 lỗi)

### A. PHP Suites (21/21 PASS — nghiêm ngặt: exit=0, 0 chuỗi `FAIL`, kết thúc bằng `^PASS`)
| Bộ kiểm thử | Kết quả |
| --- | --- |
| `tests/check.php` | **PASS 66** |
| `tests/hardening.php` | **PASS 51** |
| `tests/documents_core.php` | **PASS 138** |
| `tests/documents_extended.php` | **PASS 155** |
| `tests/documents_phase14_features.php` *(mới Phase 14)* | **PASS 29** |
| `tests/ai_demo.php` | **PASS 102** |
| `tests/discuss_core.php` | **PASS 152** |
| `tests/discuss_extended.php` | **PASS 124** |
| `tests/discuss_mf01_channels.php` | **PASS 53** |
| `tests/discuss_mf02_messaging.php` | **PASS 39** |
| `tests/discuss_mf02_revisions.php` | **PASS 31** |
| `tests/discuss_mf03_attachments.php` | **PASS 25** |
| `tests/discuss_mf04_mentions_notifications.php` | **PASS 32** |
| `tests/discuss_mf05_search.php` | **PASS 35** |
| `tests/discuss_security.php` | **PASS 25** |
| `tests/discuss_delivery.php` | **PASS 62** |
| `tests/discuss_ai_threads.php` | **PASS 59** |
| `tests/discuss_ai_model.php` | **PASS 26** |
| `tests/discuss_phase13_features.php` *(mới Phase 13)* | **PASS 89** (`formatCollection`: 1=5, 50=5 <= 6) |
| `Modules/Documents/Tests/run_documents_tests.php` | **PASS 30** |
| `Modules/Documents/Tests/DocumentsFeatureTest.php` | **PASS 42** |

### B. JavaScript & Python AI & Static Audits
- **JS Unit Tests (`node --test tests/js/*.test.mjs`):** **16/16 PASS** (`0 fail`).
- **Python AI Tests:** `AI/Documents/tests/test_ai_integration.py`: **64/64 PASS** (10 `.py` files, 0 network imports) · `AI/Discuss/tests/test_ai_integration.py`: **64/64 PASS** (0 network imports).
- **Static Security & Boundary Audits:**
  - `DOM_SINKS` (`Modules/Discuss/Resources`): **`[]`** (0 vi phạm)
  - `BOUNDARY_DSC` / `BOUNDARY_DOC`: **`[]` / `[]`** (độc lập tuyệt đối)
  - `DOC_WS_UNESCAPED`: **`['$renderedCompare', '$renderedPreview']`** (chính xác 100%)
  - `DOC_PARTIALS_UNESCAPED`: **`[]`** (0 vi phạm)

## 2. Kiểm thử Migration (Dry-run `up → down → up` trên clone SQLite trước khi chạy DB thật)
| Migration | Clone `up` | Clone `down` | Clone `re-up` | Live Runtime DB |
| --- | :---: | :---: | :---: | :---: |
| `2026_12_31_000003_discuss_presence_reactions_pins.php` | 0 (`51.66ms`) | 0 (`79.18ms`) | 0 (`80.81ms`) | **0 (`50.01ms`)** |
| `2026_12_31_000002_documents_favorites_and_indexes.php` | 0 (`15.60ms`) | 0 (`10.86ms`) | 0 (`14.14ms`) | **0 (`15.83ms`)** |

## 3. Kiểm thử thực tế trên trình duyệt Chrome Headless CDP (2 tài khoản đồng thời)

### A. Discuss E2E (`phase13-discuss-e2e.mjs` — **16/16 PASS, 0 console/JS errors**)
1. Đăng nhập 2 tài khoản độc lập (`sv.discuss.01`, `sv.discuss.02`) — PASS
2. Tạo kênh công khai — PASS
3. Khám phá & tham gia kênh công khai — PASS
4. Kênh riêng tư, mời thành viên & cấp quyền Moderator — PASS
5. Mở/tạo Direct Message (DM) — PASS
6. Trạng thái Online/Offline (heartbeat) — PASS (`2 active members online`)
7. Gửi & nhận tin realtime không reload — PASS (**`1806 ms`**)
8. Typing indicator realtime — PASS
9. Thả emoji reaction `🔥` & đồng bộ realtime — PASS *(phát hiện & sửa lỗi thật trong `discuss-transport.js`!)*
10. Ghim tin nhắn & đồng bộ badge `pinned_count=1` realtime — PASS
11. Reply, `@mention`, thông báo (`items[]`) & đánh dấu đã đọc — PASS
12. Sửa tin, lịch sử phiên bản & thu hồi — PASS
13. Upload ảnh PNG & xem thumbnail inline — PASS
14. Tìm kiếm tin nhắn có phân đoạn highlight — PASS
15. Chuyển quyền sở hữu kênh (`u1 -> u2`) — PASS
16. Trang AI Discuss (kênh & demo) — PASS

### B. Documents E2E (`phase14-documents-e2e.mjs` — **13/13 PASS, 0 console/JS errors**)
1. Đăng nhập 2 tài khoản độc lập (`sv.documents.01`, `sv.documents.02`) — PASS
2. Tạo thư mục — PASS
3. Upload nhiều tệp (`files[]`) qua dropzone HTML5 thuần — PASS (`2 docs`)
4. Chế độ Grid & List (**`scripts=0, svgs=0`**) — PASS
5. Xem trước Markdown an toàn & TXT `<pre>` trần — PASS
6. Yêu thích (`scope=starred`) & Gần đây (`scope=recent`) — PASS
7. Tìm kiếm & lọc — PASS
8. Chia sẻ mẫu `Viewer` & ẩn Nhật ký kiểm toán chủ sở hữu — PASS
9. Sao chép tài liệu (bản riêng không kế thừa ACL) — PASS
10. Upload phiên bản V2 & lịch sử phiên bản (`versions=2`) — PASS
11. Chạy AI `DOC-AI-01` & `DOC-AI-02` qua Queue Worker — PASS (**`1228 ms`**)
12. Thu hồi quyền chia sẻ tức thời — PASS (**HTTP 404** ngay lập tức)
13. Thùng rác & Khôi phục — PASS

### C. Lỗi thực tế phát hiện & đã sửa trong Phase 12–15
1. **`discuss-transport.js` bỏ qua `since` khi có `revision_cursor`:** khiến phản ứng cảm xúc & ghim không đồng bộ live sang phiên thứ 2 → sửa `else if (sinceTime)` thành `if (sinceTime)`.
2. **`DiscussController::__construct` thiếu injection `SyncService $sync`:** gây 500 trên `GET /modules/discuss` → đã bổ sung dependency injection.
3. **`DocumentService::copyDocument` sai tên cột `render_message`/`note`:** sửa thành `render_error`/`change_note` khớp schema `doc_versions`.
4. **Lỗi UI/UX trên 4 kích thước (Phase 15):** khắc phục tràn tab panel phải Discuss (đổi sang lưới 3×2), thêm `[◧]` thu gọn sidebar desktop cho cả 2 module, sửa clip nav mobile `390x844` và gập sidebar mặc định trên `<=820px` của Documents.
