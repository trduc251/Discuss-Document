# DEMO_DATA_CLEANUP_PROPOSAL.md — Đề xuất vệ sinh dữ liệu QA (KHÔNG tự ý xóa DB live)

- **Bản sao lưu nóng SQLite:** `C:\workspace\ERP-Local\backup-final-upgrade-20261231\database.sqlite` (`integrity=ok`, `fk=0`, `users=48`, `jobs=0`, `failed_jobs=0`).
- **Database demo sạch đã tạo riêng:** `C:\workspace\ERP-Local\PrivateCore\Runtime\database\database.demo.sqlite` (`integrity=ok`, `fk=0`, `users=48`, đã loại bỏ 15 kênh QA + 3 doc QA + 2 folder QA, **không tác động DB live**).

## 1. Dữ liệu người dùng GIỮ NGUYÊN (không đề xuất xóa)
| Bảng | ID | Tên / Mô tả | Trạng thái | Ghi chú |
| --- | :---: | --- | :---: | --- |
| `dsc_channels` | 1 | `lap trinh wed` | `active` | Kênh người dùng (private) |
| `dsc_channels` | 2 | `123` | `active` | Kênh người dùng (private) |
| `dsc_channels` | 3 | `sfs` | `active` | Kênh người dùng (public) |
| `dsc_channels` | 6 | `SV Thảo luận 01 · SV Thảo luận 02` | `active` | DM 1-1 |
| `users` | 1..48 | 48 tài khoản ERP/sinh viên | `active` | Giữ nguyên 100% |

## 2. Dữ liệu kiểm thử QA ĐỀ XUẤT DỌN (chỉ xóa trên DB live khi người dùng xác nhận)
- **`dsc_channels` (15 kênh trùng lặp):**
  - Active: IDs `4, 7, 9, 11, 13, 15` (`QA Public P13`), IDs `5, 8, 10, 12, 14, 16` (`QA Private P13`)
  - Archived: ID `17` (`QA Public P13`), ID `18` (`QA Private P13`), ID `19` (`QA Perf P17`)
- **`doc_folders` (2 thư mục QA):**
  - ID `1` (`QA P14 Workspace`, owner `11`)
  - ID `2` (`QA P14 Viewer Box`, owner `12`)
- **`doc_documents` (3 tài liệu QA):**
  - ID `1` (`qa-hop-dong`, owner `11`)
  - ID `2` (`qa-plain`, owner `11`)
  - ID `3` (`qa-hop-dong (Bản sao)`, owner `12`)

## 3. Cách sử dụng database demo sạch (tùy chọn, không làm hỏng DB live)
Khi demo, bạn có thể tạm sao lưu `database.sqlite` hoặc cấu hình môi trường riêng trỏ `DB_DATABASE` vào `database/database.demo.sqlite`. Để khôi phục DB live bất cứ lúc nào: sao chép lại từ `C:\workspace\ERP-Local\backup-final-upgrade-20261231\database.sqlite`.
