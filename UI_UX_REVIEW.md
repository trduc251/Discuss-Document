# UI_UX_REVIEW.md — Đánh giá & nâng cấp UI/UX (Phase 15)

## 1. Phương pháp đánh giá

- Chụp **12 ảnh BEFORE** bằng Chrome Headless CDP ở 4 kích thước chuẩn: `1920x1080`, `1366x768`, `768x1024`, `390x844`.
- Nhờ subagent `BEFORE Screenshot UI/UX Critic` (đóng vai Senior UI/UX Designer) phê bình độc lập từng màn hình.
- Thực hiện nâng cấp trực tiếp trên source code (giữ nghiêm ngặt ràng buộc: **Documents 0 `<script>`, 0 `<svg>`, đúng allowlist `{!! !!}`**; **Discuss 0 `innerHTML`/DOM sink nguy hiểm**).
- Chụp **12 ảnh AFTER** ở cùng 4 kích thước + Grid View + Dark Mode + Preview, rà soát qua 2 vòng review độc lập cho đến khi đạt `PASS`.

## 2. Những lỗi BEFORE đã phát hiện và khắc phục triệt để

### Discuss (lấy cảm hứng từ Discord / Slack / Microsoft Teams)

| Vấn đề BEFORE | Giải pháp AFTER | Trạng thái xác minh |
| --- | --- | --- |
| Tab panel phải (`Thông tin / Thành viên / Tệp / Thông báo / Luồng`) bị chật & sát mép phải ở `1366x768`, xuất hiện thanh cuộn ngang khi thêm tab `Ghim` | Đổi `.dsc-tabs` sang **lưới 3×2 đều nhau** (đồng bộ với Documents inspector) | **PASS** (1920/1366 dark & light, 0 clipping, 0 scrollbar) |
| Chưa có nút thu gọn sidebar trên desktop/tablet | Thêm nút `[◧]` (`#dsc-collapse-sidebar`, lưu `localStorage`) + drawer mượt trên mobile | **PASS** |
| Composer `390x844` rớt nút `Gửi tin ↗` lệch góc trái | Đồng nhất nhóm tool buttons `.dsc-tool-btn` + nút `Gửi tin ↗` full-width rõ ràng trên mobile | **PASS** |
| Màn `1920x1080` kéo dãn composer/tin nhắn quá rộng (~1200px+) | Cân bằng độ rộng đọc `max-width: 1040px` cho `.dsc-scroll > *` và `.dsc-composer` | **PASS** |
| Tương phản thấp ở `Lưu trữ kênh`, `Gửi tin ↗`, text phụ; checkbox `Tự làm mới` thô | Chuẩn hóa tokens Light/Dark WCAG, `accent-color: var(--accent)`, border mờ cho nút nguy hiểm | **PASS** |
| Thiếu chỉ báo Online/Offline, cảm xúc, ghim | Thêm chấm xanh/xám presence, chip emoji + popover 8 emoji an toàn (`el()`/`textContent`), badge & tab `Ghim` | **PASS** |
| Header `#` bị mờ & lặp `▸ + Tạo kênh nhanh` | Icon `#` vector-sharp bằng CSS gradient + bỏ dấu `+` thừa | **PASS** |

### Documents (lấy cảm hứng từ Google Drive / Notion / Dropbox — 100% HTML5 + CSS thuần)

| Vấn đề BEFORE | Giải pháp AFTER | Trạng thái xác minh |
| --- | --- | --- |
| Placeholder ô tìm kiếm bị cắt mid-word (`Tìm theo tên, mã, tên tệ`) kể cả ở `1920x1080` | `flex: 1 1 220px; min-width: 190px` + placeholder ngắn gọn `Tìm tên, mã, tệp...` | **PASS** (đủ chữ trên cả 4 kích thước) |
| `1920x1080` topbar trải 100% không thẳng mép card grid | Bọc `.topbar-inner` trong `max-width: 1620px; margin: 0 auto` thẳng hàng `.layout` | **PASS** |
| Form `Tạo thư mục` mở sẵn chiếm hết sidebar & đẩy tài liệu xuống dưới fold ở tablet/mobile | Mặc định đóng `<details>` `Tạo thư mục mới` + **mặc định ẩn sidebar trên `<=820px`** (mở lại bằng `[◧]`) | **PASS** (tài liệu hiện ngay above the fold ở `768x1024` & `390x844`) |
| Thanh nav `390x844` bị cắt `Bài m...` và mất nút Tối/Đăng xuất | Chuyển `.nav` sang `flex-wrap: wrap` ở `<=820px`, hiển thị đầy đủ mọi liên kết & nút | **PASS** |
| Lộ mã kỹ thuật `DOC-MF-01` & badge `7 luồng + 2 AI` gây nhiễu | Gỡ khỏi tiêu đề sidebar & topbar | **PASS** |
| Chưa có Grid View, Dark Mode, Starred/Recent, Context menu, Dropzone | Bổ sung 100% bằng HTML5 + CSS thuần (`#doc-sidebar-toggle:checked`, `#doc-theme-toggle:checked`, `.doc-grid`, `.doc-dropzone`, `<details class="doc-ctx">`) | **PASS** (`scripts=0, svgs=0`) |
| Glyph `Tất cả tài liệu` trông như chấm nhỏ & card Grid wrap lộn xộn | Đổi sang `◈` sắc nét, pill loại file gọn (`TXT`/`MD`/`PDF`/`DOCX`), `-webkit-line-clamp: 2` cho metadata | **PASS** |

## 3. Kiểm chứng Overflow & Ràng buộc ở 4 kích thước

| Màn hình | 1920×1080 | 1366×768 | 768×1024 | 390×844 | `<script>` | `<svg>` |
| --- | :---: | :---: | :---: | :---: | :---: | :---: |
| Discuss (Dark/Light) | `ovf=false` | `ovf=false` | `ovf=false` | `ovf=false` | `2` (module hợp lệ, 0 DOM sink) | `0` |
| Documents (List) | `ovf=false` | `ovf=false` | `ovf=false` | `ovf=false` | **`0`** | **`0`** |
| Documents (Grid) | — | `ovf=false` | — | — | **`0`** | **`0`** |

## 4. Điểm lưu ý nhỏ còn tồn tại (non-blocking)
- Trên `documents-list-390x844.png`, phần metadata dòng List bị gói thành vài dòng ngắn cạnh cụm badge hành động bên phải (vẫn đọc tốt, không tràn ngang). Chế độ Grid View trên mobile hiển thị thoáng hơn.
- Trong tab AI inspector (`inspector_panel.blade.php`), vẫn giữ nhãn kỹ thuật `DOC-AI-01 · Mô hình nội bộ tự huấn luyện (offline)` để phục vụ minh bạch học thuật khi bảo vệ đồ án.
