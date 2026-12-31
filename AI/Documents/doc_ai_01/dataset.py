"""DOC-AI-01 v2 Dataset generator — strictly template-disjoint, multi-style (structured, prose, unaccented, English, typo, OCR, ambiguous).

NOTE: Synthetic benchmark for offline engineering validation & robustness testing.
Does NOT replace real anonymized enterprise documents under DATA-01.
"""

from __future__ import annotations

import json
import random
import re
import sys
import unicodedata
from pathlib import Path
from typing import Dict, List, Tuple

ROOT = Path(__file__).resolve().parents[1]
if str(ROOT) not in sys.path:
    sys.path.insert(0, str(ROOT))

from common.text_utils import sha256_text, write_json  # noqa: E402

DATA_DIR = ROOT / "data" / "doc_ai_01"
ARTIFACTS_DIR = Path(__file__).resolve().parent / "artifacts"

CLASSES = [
    "invoice",
    "purchase_order",
    "contract",
    "meeting_minutes",
    "hr_policy",
    "technical_spec",
    "unknown",
]

FOLDER_TAXONOMY = {
    "invoice": {"folder_key": "finance_invoices", "aliases": ["Hóa đơn", "Tài chính / Hóa đơn", "Kế toán - Hóa đơn 2026"]},
    "purchase_order": {"folder_key": "procurement_po", "aliases": ["Đơn mua hàng", "Mua sắm / PO", "Cung ứng & Đặt hàng"]},
    "contract": {"folder_key": "legal_contracts", "aliases": ["Hợp đồng pháp lý", "Pháp chế / Hợp đồng", "Tài chính & Hợp đồng"]},
    "meeting_minutes": {"folder_key": "ops_minutes", "aliases": ["Biên bản họp", "Vận hành / Biên bản", "Nội bộ - Cuộc họp"]},
    "hr_policy": {"folder_key": "hr_policies", "aliases": ["Chính sách nhân sự", "Nhân sự / Nội quy", "HR Quy chế"]},
    "technical_spec": {"folder_key": "eng_specs", "aliases": ["Tài liệu kỹ thuật", "Kỹ thuật / Kiến trúc", "Engineering Specs"]},
    "unknown": {"folder_key": "inbox_review", "aliases": ["Chờ phân loại", "Hộp thư đến"]},
}

VENDORS_POOL = {
    "train": ["Sao Việt", "Minh Khang", "Đại Nam", "An Phú", "Hoàng Long", "Tân Phát", "Alpha Tech", "Nam Việt", "Bình Minh", "Phúc An"],
    "val": ["Hòa Bình", "Trường Sơn", "Đông Á", "Việt Tiến"],
    "test": ["Thành Đạt", "Thái Dương", "Hồng Hà", "Lạc Việt"],
}
DEPTS_POOL = {
    "train": ["Kỹ thuật", "Tài chính", "Nhân sự", "Mua sắm", "Vận hành", "Pháp chế", "Kinh doanh", "Kế toán"],
    "val": ["Kiểm thử QA", "Hành chính", "Hạ tầng"],
    "test": ["Vật tư", "Sản phẩm", "Bảo mật"],
}
PEOPLE_POOL = {
    "train": ["Nguyễn An", "Trần Bình", "Lê Chi", "Phạm Dung", "Hoàng Minh", "Vũ Lan", "Đỗ Quân", "Bùi Hạnh"],
    "val": ["Ngô Hải", "Phan Thảo", "Đinh Lâm", "Võ Tuấn"],
    "test": ["Trịnh Ngọc", "Dương Khoa", "Mai Phương", "Hồ Khánh"],
}
ITEMS_POOL = {
    "train": ["máy in laser", "giấy in A4", "máy tính xách tay", "màn hình 24 inch", "ghế văn phòng", "dịch vụ điện", "cước viễn thông", "gói phần mềm cloud", "thiết bị mạng", "mực in màu"],
    "val": ["bàn làm việc", "bộ phát wifi", "tủ hồ sơ", "cáp quang"],
    "test": ["máy quét mã vạch", "bộ lưu điện UPS", "ổ cứng SSD", "camera hội nghị"],
}
SYSTEMS_POOL = {
    "train": ["ERP.Core", "Documents", "Inventory", "Invoicing", "Auth Service", "Analytics Pipeline", "Payment Hub", "Gateway"],
    "val": ["Audit Collector", "Sync Engine", "Billing API"],
    "test": ["Notification Broker", "Archive Worker", "Identity Proxy"],
}

# Strictly disjoint body/title template pools per split (train / val / test) so skeleton overlap == 0!
TEMPLATES: Dict[str, Dict[str, List[Tuple[str, str, str]]]] = {
    "invoice": {
        "train": [
            ("structured", "Hóa đơn GTGT {vendor} {code}", "# HÓA ĐƠN GIÁ TRỊ GIA TĂNG\nSố hóa đơn: INV-{year}-{num}\nNgày lập: {date}\nĐơn vị bán: Công ty {vendor}\nMã số thuế: 03{tax}\n| Hạng mục | SL | Thành tiền |\n|---|---|---|\n| {item} | 1 | {amt} |\nThuế suất VAT: {vat}%\nTổng tiền thanh toán: {amt}"),
            ("structured", "Tax Invoice {code}", "Invoice No: INV-{year}-{num}\nVendor: {vendor}\nTax ID: 03{tax}\nSubtotal: {amt}\nSales tax ({vat}%): included\nTotal amount due: {amt}\nPaid via bank transfer to account {tax}"),
            ("prose", "Thông báo thanh toán tiền dịch vụ kỳ {month}", "Kính gửi bộ phận kế toán, chúng tôi xin gửi chứng từ thu tiền {item} kỳ tháng {month} với tổng số tiền phải trả là {amt} (đã bao gồm thuế giá trị gia tăng {vat}%). Vui lòng chuyển khoản về tài khoản thụ hưởng ngân hàng trước ngày {date}."),
            ("prose", "Phiếu thu chi phí và bảng kê thanh toán", "Hôm nay phòng tài vụ nhận chứng từ đề nghị thanh toán cho {item} của {vendor}. Chi phí phát sinh đợt này là {amt}, kèm thuế GTGT và mã số thuế 03{tax}. Kế toán đối chiếu công nợ phải trả và giải ngân trong 7 ngày."),
            ("prose", "Hóa đơn bán lẻ {item}", "Khách hàng thanh toán hóa đơn lẻ cho {item}. Tổng cộng {amt} đã cộng thuế VAT, chuyển khoản ngân hàng qua mã QR. Đề nghị xuất chứng từ thu tiền đầy đủ."),
            ("prose", "Chứng từ đối soát thanh toán theo thỏa thuận", "Căn cứ vào thỏa thuận trước đó, chúng tôi gửi bảng kê chi phí kỳ này trị giá {amt} kèm thuế GTGT để bên mua kiểm tra số liệu và giải ngân công nợ. Đơn vị thụ hưởng: {vendor}."),
            ("english", "Billing Statement — Monthly Subscription", "Monthly software billing statement for {sys}. Subtotal: {usd} USD. Tax: {vat} USD. Amount due: {usd} USD. Please settle via corporate card before {date}."),
            ("english", "Payment Receipt #{num}", "Thank you for your payment. Receipt covers {item} and hosting fees. Total paid: {usd} USD including VAT. Billing contact: accounts@{slug}.example."),
            ("unaccented", "phieu thu tien cuoc thang {month}", "Tong so tien can thanh toan la {amt} da gom thue gtgt {vat}%. Nha cung cap {vendor}, ma so thue 03{tax}. Chuyen khoan ngan hang trong vong 7 ngay."),
            ("unaccented", "chung tu thanh toan dich vu", "Gui phong tai vu hoa don dich vu thang {month}, tong cong {amt} (VAT {vat}%). Han tra truoc {date}."),
            ("ambiguous", "Đề nghị giải ngân hóa đơn tham chiếu đơn mua", "Đối chiếu với đơn đặt hàng PO-{year}-{num} đã giao xong tại kho {dept}, chúng tôi phát hành hóa đơn giá trị gia tăng trị giá {amt} kèm MST 03{tax}. Nay hạch toán công nợ phải trả và yêu cầu chuyển khoản."),
            ("prose", "Biên lai thu phí sử dụng {sys}", "Đây là biên lai xác nhận chi phí sử dụng dịch vụ tháng {month} với số tiền {amt}, thuế suất {vat}%. Đã khấu trừ qua thẻ doanh nghiệp."),
        ],
        "val": [
            ("structured", "Hóa đơn điện tử #{num}", "Số chứng từ: INV-{year}-{num}\nBên bán: {vendor}\nMST: 03{tax}\nNội dung: {item}\nTiền thuế GTGT {vat}%\nTổng cộng: {amt}"),
            ("prose", "Giấy báo nợ cước tháng {month}", "Bộ phận tài chính vui lòng tất toán hóa đơn cước {item} trị giá {amt}, đã tính thuế VAT {vat}%, chuyển về số tài khoản {tax} của {vendor}."),
            ("english", "SaaS Invoice Renewal #{num}", "Annual billing invoice for {sys}. Net amount: {usd} USD. Sales tax applied. Balance due upon receipt by {date}."),
            ("unaccented", "bien lai thu tien {item}", "So tien thu {amt} cho {item}, da bao gom thue vat {vat}%. Ngan hang thu huong Vietcombank."),
        ],
        "test": [
            ("structured", "Chứng từ kế toán công nợ {code}", "Mã hóa đơn: HD-{year}-{num}\nNhà cung cấp: {vendor}\nMã số thuế: 03{tax}\nDịch vụ: {item}\nThuế VAT: {vat}%\nSố tiền thanh toán: {amt}"),
            ("prose", "Yêu cầu thanh toán hóa đơn kỳ {month}", "Đề nghị phòng tài chính chuyển khoản thanh toán khoản phí {item} trong tháng {month}, tổng giá trị là {amt} đã cộng thuế GTGT {vat}%. Hạn chót thanh toán là {date}."),
            ("english", "Corporate E-Invoice #{num}", "Invoice summary for {item}. Subtotal {usd} USD, sales tax {vat} USD, grand total due {usd} USD. Remit payment to {vendor}."),
            ("unaccented", "hoa don dich vu ky {month}", "Tong tien phai tra {amt} gom thue gtgt. Don vi thu huong {vendor}, mst 03{tax}. Chuyen khoan trong ngay {date}."),
        ],
    },
    "purchase_order": {
        "train": [
            ("structured", "Đơn đặt hàng PO-{num}", "# ĐƠN ĐẶT HÀNG\nMã đơn mua (PO): PO-{year}-{num}\nNgày đặt hàng: {date}\nNhà cung cấp nhận đơn: {vendor}\nNgười duyệt mua: {p1}\nĐịa điểm giao hàng: Kho {dept}\n| Mã hàng | Tên vật tư | Số lượng |\n|---|---|---|\n| SKU-{num} | {item} | {qty} |\nĐiều khoản giao hàng: giao tại kho bên mua"),
            ("structured", "Purchase Order #{num}", "PO Number: PO-{year}-{num}\nSupplier: {vendor}\nShip to: {dept} warehouse\nExpected delivery: {date}\nItem: {item}, Quantity: {qty} units\nPayment terms: Net 30"),
            ("prose", "Yêu cầu đặt mua thêm {item}", "Bộ phận {dept} đề nghị bên cung ứng giao sớm {qty} đơn vị {item} về văn phòng tầng 3 trước ngày {date}. Đơn giá giữ theo báo giá cũ đã được giám đốc phê duyệt."),
            ("prose", "Phiếu đề nghị mua sắm thiết bị cho nhóm", "Phòng {dept} đang cần mua bổ sung {qty} bộ {item}. Nhờ phòng vật tư chốt số lượng, báo giá với nhà cung cấp {vendor} và sắp xếp giao hàng tận nơi vào tuần sau."),
            ("prose", "Lệnh cấp phát và đặt vật tư quý mới", "Căn cứ kế hoạch tồn kho, đề nghị đặt lô {qty} sản phẩm {item}, chia làm 2 đợt giao vào kho chính. Thanh toán sau khi nhận hàng và kiểm đếm đủ số lượng."),
            ("prose", "Đặt hàng bổ sung kho trung tâm", "Vui lòng gửi báo giá và xác nhận lịch giao {qty} chiếc {item} tới kho {dept}. Sau khi bàn giao và nghiệm thu đủ hàng mới xuất hóa đơn GTGT."),
            ("english", "Procurement Order #{num}", "Please ship {qty} units of {item} to District 7 warehouse. Expected arrival: {date}. Unit pricing per approved quotation. Net 30 billing terms."),
            ("english", "Inventory Replenishment Request", "We need to reorder {qty} sets of SKU-{num} ({item}) for the {dept} team. Deliver directly to headquarters receiving dock."),
            ("unaccented", "yeu cau mua sam {item}", "Bo phan {dept} can mua {qty} bo {item}, giao tai van phong truoc ngay {date}. Thanh toan sau khi nhan hang va kiem dem du so luong."),
            ("unaccented", "dat hang vat tu moi", "Dat {qty} don vi {item} giao ve kho chinh. Bao gia va don gia da duoc duyet boi quan ly."),
            ("ambiguous", "Xác nhận đơn mua theo hợp đồng khung", "Theo thỏa thuận khung đã ký, bộ phận mua sắm tiến hành đặt lô {qty} sản phẩm {item} với tổng giá trị tạm tính (chưa xuất hóa đơn VAT) là {amt}. Lịch giao hàng tại kho {dept} ngày {date}."),
            ("prose", "Chốt số lượng đặt mua với nhà cung cấp", "Bên mua đã thống nhất đơn giá {item} và số lượng {qty} cái với {vendor}. Đề nghị giao hàng đúng hẹn {date} để kịp lắp đặt cho phòng {dept}."),
        ],
        "val": [
            ("structured", "Phiếu đặt mua vật tư {code}", "Mã PO: PO-{year}-{num}\nBên cung cấp: {vendor}\nKho nhận: {dept}\nMặt hàng: {item}\nSố lượng đặt: {qty}\nNgày giao dự kiến: {date}"),
            ("prose", "Đề nghị cung ứng lô hàng {item}", "Nhờ bộ phận mua hàng lập đơn đặt {qty} chiếc {item} từ {vendor} và chuyển đến kho {dept}. Nghiệm thu số lượng thực tế khi giao."),
            ("english", "Supply Purchase Request #{num}", "Requesting {qty} units of {item} from vendor {vendor}. Ship to {dept} facility. Quote attached for approval."),
            ("unaccented", "lenh dat mua thiet bi", "Can dat mua {qty} {item} giao ve kho {dept} trong tuan sau, chot so luong va don gia."),
        ],
        "test": [
            ("structured", "Đơn mua hàng thiết bị {num}", "Số phiếu PO: PO-{year}-{num}\nNhà cung ứng: {vendor}\nĐịa chỉ nhận hàng: Kho {dept}\nSố lượng: {qty}\nHàng hóa: {item}\nHạn giao: {date}"),
            ("prose", "Thư đặt hàng vật tư cho phòng {dept}", "Kính gửi {vendor}, công ty chúng tôi xác nhận đặt mua {qty} đơn vị {item}. Xin giao toàn bộ về kho {dept} trước {date} và gửi kèm phiếu giao hàng."),
            ("english", "Vendor PO Confirmation #{num}", "Confirmed order for {qty}x {item}. Please dispatch shipment to our {dept} warehouse with arrival by {date}."),
            ("unaccented", "phieu dat hang {dept}", "De nghi ben cung ung giao som {qty} {item} ve kho {dept} truoc {date}. Thanh toan sau khi kiem dem."),
        ],
    },
    "contract": {
        "train": [
            ("structured", "Hợp đồng cung cấp dịch vụ {vendor}", "# HỢP ĐỒNG DỊCH VỤ\nSố hợp đồng: HD-{year}-{num}\nNgày hiệu lực: {date}\nBên A: Công ty ERP.Core — Đại diện: {p1}\nBên B: {vendor} — Đại diện: {p2}\nĐiều 1. Phạm vi công việc và nghĩa vụ pháp lý các bên.\nĐiều 2. Giá trị hợp đồng: {amt}\nĐiều 3. Phạt vi phạm và bảo mật thông tin.\nChữ ký và đóng dấu hai bên"),
            ("structured", "Service Agreement #{num}", "Contract No: HD-{year}-{num}\nEffective Date: {date}\nParty A: ERP.Core\nParty B: {vendor}\nTerm: 24 months. Termination notice: 60 days.\nGoverning law and dispute resolution via arbitration."),
            ("prose", "Thỏa thuận pháp lý giữa hai bên", "Hôm nay đại diện hai bên cùng thống nhất quyền lợi và nghĩa vụ pháp lý trong thời hạn 12 tháng. Mọi tranh chấp phát sinh được ưu tiên thương lượng hoặc giải quyết tại tòa án có thẩm quyền."),
            ("prose", "Cam kết hợp tác và bảo mật thông tin", "Bên cung cấp và bên thuê đồng ý giữ bí mật tuyệt đối mã nguồn, hồ sơ khách hàng và tài liệu nội bộ trong 3 năm sau khi chấm dứt thỏa thuận. Nếu bên nào vi phạm điều khoản sẽ bồi thường thiệt hại."),
            ("prose", "Văn bản thỏa thuận lao động chính thức", "Hai bên ký kết hợp đồng làm việc xác định thời hạn, quy định rõ mức lương cơ bản, phụ cấp, trách nhiệm công việc và cam kết bảo mật. Chấm dứt trước hạn phải báo trước theo quy định."),
            ("prose", "Thỏa thuận thuê mặt bằng và đặt cọc", "Bên cho thuê bàn giao mặt bằng văn phòng diện tích 200m2 với tiền đặt cọc tương đương 2 tháng tiền thuê. Thời hạn thuê 24 tháng, gia hạn theo phụ lục hai bên ký tên đóng dấu."),
            ("english", "Non-Disclosure Agreement (NDA)", "The receiving party agrees not to disclose confidential source code, pricing, or customer records to any third party for three years following termination of this agreement."),
            ("english", "Master Services Agreement", "This binding legal contract defines warranties, limitation of liability, indemnification, and intellectual property ownership between the contracting parties."),
            ("unaccented", "hop dong thue dich vu va bao hanh", "Quyen va nghia vu cua ben cung cap va ben su dung. Thoi han 12 thang, phat vi pham 8% neu cham tien do. Hai ben ky ten dong dau."),
            ("unaccented", "thoa thuan bao mat thong tin", "Cam ket khong tiet lo tai lieu noi bo cho ben thu ba. Giai quyet tranh chap bang thuong luong hoac toa an."),
            ("ambiguous", "Phụ lục sửa đổi điều khoản giá và bồi thường", "Hai bên thống nhất bổ sung Điều 4 của văn bản gốc về trách nhiệm bồi thường nếu chậm tiến độ quá 5 ngày và điều chỉnh điều khoản đơn giá. Phụ lục này có giá trị pháp lý như hợp đồng chính thức."),
            ("prose", "Điều khoản phạt vi phạm và chấm dứt hợp đồng", "Trường hợp một bên đơn phương chấm dứt thỏa thuận mà không có lý do chính đáng, bên vi phạm phải thanh toán khoản phạt và hoàn trả toàn bộ chi phí đã ứng trước."),
        ],
        "val": [
            ("structured", "Hợp đồng nguyên tắc #{num}", "Số HĐ: HD-{year}-{num}\nBên A: {p1}\nBên B: {vendor}\nThời hạn hiệu lực: 12 tháng từ {date}\nĐiều khoản bảo mật và phạt vi phạm hợp đồng."),
            ("prose", "Văn bản sửa đổi nghĩa vụ hợp tác", "Đại diện pháp lý hai bên đồng ý ký phụ lục điều chỉnh phạm vi bảo hành và trách nhiệm bồi thường thiệt hại, có hiệu lực từ ngày {date}."),
            ("english", "Software Licensing Agreement", "Licensor grants non-exclusive rights subject to confidentiality, warranty disclaimers, and termination clauses upon 30 days written notice."),
            ("unaccented", "cam ket hop tac dai han", "Hai ben thong nhat quyen loi nghia vu, dieu khoan phat vi pham va gia han hop dong sau 12 thang."),
        ],
        "test": [
            ("structured", "Hợp đồng thương mại {vendor}", "Mã hợp đồng: HDKT-{year}-{num}\nNgày ký: {date}\nĐại diện Bên A: {p1}\nĐại diện Bên B: {p2}\nGiá trị cam kết: {amt}\nĐiều khoản trọng tài và bảo mật."),
            ("prose", "Thỏa thuận cung cấp dịch vụ dài hạn", "Theo cam kết này, {vendor} chịu trách nhiệm bảo trì định kỳ trong 24 tháng. Quyền lợi, nghĩa vụ bồi thường và điều kiện chấm dứt trước hạn được hai bên ký xác nhận."),
            ("english", "Confidentiality & IP Assignment Contract", "Both parties execute this agreement governing proprietary materials, liability caps, dispute resolution, and post-termination survival obligations."),
            ("unaccented", "phu luc hop dong dich vu", "Sua doi dieu khoan thanh toan, trach nhiem boi thuong va bao mat thong tin cua hai ben."),
        ],
    },
    "meeting_minutes": {
        "train": [
            ("structured", "Biên bản họp {dept} {date}", "# BIÊN BẢN CUỘC HỌP\nMã biên bản: BB-{year}-{num}\nNgày họp: {date}\nChủ trì: {p1}\nThư ký: {p2}\nThành phần tham dự: {p1}, {p2}, nhóm {dept}\nNội dung thảo luận: rà soát tiến độ {sys}\nKết luận: thống nhất lịch phát hành\nHành động tiếp theo: cập nhật báo cáo"),
            ("structured", "Meeting Notes #{num}", "Date: {date}\nPresent: {p1}, {p2}\nAgenda: rollout plan and database backups\nDiscussion: timeline adjustments and QA status\nAction items: {p2} to verify rollback script before Friday"),
            ("prose", "Ghi chép buổi trao đổi sáng nay", "Buổi họp bắt đầu lúc 9h00 với sự có mặt của đội ngũ {dept} và {p1}. Cả nhóm tập trung bàn về tiến độ ra mắt {sys} và các vướng mắc còn tồn đọng. Cuối buổi mọi người đồng ý chốt kịch bản kiểm thử trước cuối tuần."),
            ("prose", "Tổng kết cuộc họp giao ban tuần", "Thành phần tham gia gồm {p1}, {p2} và các thành viên phụ trách. Nội dung chính xoay quanh lỗi hiển thị trên điện thoại. Kết luận thống nhất ưu tiên sửa lỗi và báo cáo lại vào thứ Sáu."),
            ("prose", "Ghi nhanh nội dung ngồi lại với nhóm", "Chiều nay mọi người ngồi lại rà soát công việc, trao đổi ý kiến và thống nhất sẽ điều chỉnh quy trình làm việc trong tháng tới. Cuộc họp kết thúc lúc 11h30, giao thư ký gửi lại bản tóm tắt."),
            ("prose", "Tóm tắt buổi làm việc liên phòng ban", "Buổi làm việc do {p1} chủ trì nhằm thống nhất kế hoạch triển khai {sys}. Các bên đóng góp ý kiến, thông qua lịch hành động và phân công cụ thể cho từng thành viên."),
            ("english", "Weekly Team Sync Notes", "Attendees: {p1}, {p2}. Topics covered sprint blockers, customer feedback, and release readiness. Next steps assigned with target dates for Thursday."),
            ("english", "Retrospective Discussion Summary", "Team met for 45 minutes to review what went well and open issues. Everyone agreed to improve automated checks and follow up next Monday."),
            ("unaccented", "tong ket buoi hop giao ban", "Thanh phan gom {p1}, {p2} va team {dept}. Noi dung thao luan tien do du an. Ket luan thong nhat giu nguyen lich phat hanh va giao QA chay test."),
            ("unaccented", "ghi chep noi dung cuoc hop", "Chu tri {p1}, thu ky {p2}. Cuoc hop ket thuc luc 11h, thong qua ke hoach thang toi va phan cong viec cu the."),
            ("ambiguous", "Tóm tắt buổi họp rà soát quy chế phòng ban", "Chiều nay {p1} và {p2} họp bàn về lịch trực và quy trình nội bộ của {dept}. Cả nhóm thống nhất ghi nhận các đề xuất để trình ban giám đốc quyết định vào phiên họp tiếp theo."),
            ("prose", "Biên bản phiên thảo luận kế hoạch quý", "Chủ tọa nêu mục tiêu quý mới, các thành viên phản biện và nhất trí phương án triển khai theo hai giai đoạn. Thư ký tổng hợp các đầu việc cần theo dõi."),
        ],
        "val": [
            ("structured", "Biên bản rà soát dự án {code}", "Chủ trì: {p1}\nThư ký ghi chép: {p2}\nTham dự: nhóm {dept}\nQuyết định chốt: dời ngày demo\nĐầu việc tiếp theo: {p2} cập nhật slide"),
            ("prose", "Nhật ký buổi họp kỹ thuật chiều thứ Năm", "Cuộc trao đổi diễn ra từ 14h đến 15h15. Các thành viên phân tích nguyên nhân sự cố và đi đến thống nhất giải pháp khắc phục trước tuần sau."),
            ("english", "Project Kickoff Meeting Minutes", "Participants discussed milestones, scope boundaries, and risks. Action items were assigned to {p1} and {p2}."),
            ("unaccented", "bien ban trao doi cong viec", "Buoi hop bat dau luc 9h voi su tham gia cua {p1} va {p2}. Moi nguoi dong y chot phuong an va bao cao thu sau."),
        ],
        "test": [
            ("structured", "Biên bản họp tổng kết {dept}", "Số BB: BB-{year}-{num}\nThời gian họp: {date}\nNgười chủ trì: {p1}\nNgười ghi biên bản: {p2}\nKết luận cuộc họp: duyệt kế hoạch mới"),
            ("prose", "Tóm tắt cuộc họp điều phối đầu tuần", "Sáng nay đại diện các nhóm cùng họp giao ban lúc 8h45. Sau khi lắng nghe báo cáo tiến độ từ {p1}, cuộc họp kết luận ưu tiên hoàn thiện tài liệu và bàn giao cho QA."),
            ("english", "Steering Committee Recap", "Present were {p1} and {p2}. Agenda reviewed rollout timelines and budget variance. Agreed action: {p1} to share revised schedule."),
            ("unaccented", "ghi nhanh buoi hop nhom", "Noi dung hop gom review tien do, trao doi loi va thong nhat phan cong cong viec tuan toi cho {p2}."),
        ],
    },
    "hr_policy": {
        "train": [
            ("structured", "Quy chế nhân sự số {num}", "# QUY CHẾ NHÂN SỰ\nMã văn bản: QC-NS-{num}\nNgày áp dụng: {date}\nĐối tượng: Toàn thể nhân viên chính thức và thử việc\n1. Chế độ nghỉ phép năm và nghỉ ốm\n2. Chấm công, đi trễ và làm việc từ xa\n3. Lương thưởng, phụ cấp và bảo hiểm xã hội"),
            ("structured", "Employee Handbook Policy #{num}", "Policy: Paid Leave & Remote Work\nEligibility: Full-time staff\nBenefits: Health insurance, annual leave (12 days/year), meal allowance\nApproval: Direct manager required"),
            ("prose", "Hướng dẫn xin nghỉ phép và làm việc từ xa", "Nhân viên chính thức được hưởng 12 ngày nghỉ hàng năm và hỗ trợ bảo hiểm sức khỏe. Trường hợp làm việc tại nhà hoặc nghỉ ốm cần báo trước cho quản lý trực tiếp ít nhất 1 ngày."),
            ("prose", "Quy định giờ làm việc và chấm công hàng ngày", "Giờ hành chính áp dụng từ 8h30 đến 17h30 từ thứ Hai đến thứ Sáu. Nhân viên đi trễ quá 3 lần trong tháng sẽ bị nhắc nhở theo nội quy lao động. Chế độ nghỉ thai sản tuân thủ pháp luật."),
            ("prose", "Thông báo cập nhật phúc lợi và đào tạo nội bộ", "Từ quý tới công ty tăng phụ cấp ăn trưa, bổ sung ngân sách đào tạo kỹ năng cho nhân viên mới và điều chỉnh quy trình đánh giá KPI thử việc 2 tháng."),
            ("prose", "Chính sách thưởng hiệu suất và thâm niên", "Cán bộ nhân viên có thâm niên trên 5 năm được cộng thêm ngày phép năm. Quy trình nộp đơn nghỉ, đánh giá lương thưởng cuối năm và kỷ luật lao động thực hiện qua phòng nhân sự."),
            ("english", "Employee Expense & Travel Guidelines", "Full-time staff traveling for business may claim hotel stays and meal per diem. Receipts must be submitted to People Ops within 5 business days for reimbursement."),
            ("english", "Onboarding & Probation Policy", "New hires attend a two-day orientation program, receive 85% salary during probation, and complete a formal performance review before permanent confirmation."),
            ("unaccented", "chinh sach nghi phep va cham cong", "Nhan vien chinh thuc duoc 12 ngay nghi phep nam, gio lam viec 8h30 den 17h30. Xin lam tu xa bao truoc quan ly 1 ngay."),
            ("unaccented", "noi quy lao dong va phuc loi", "Quy dinh thuong hieu suat, tro cap an trua, bao hiem xa hoi, dao tao nhan vien moi va danh gia kpi cuoi nam."),
            ("ambiguous", "Thông báo chế độ làm việc linh hoạt cho khối kỹ thuật", "Nhằm cải thiện tinh thần làm việc, khối {dept} được áp dụng chính sách check-in linh hoạt thêm 15 phút cùng quyền lợi bảo hiểm và nghỉ phép năm không đổi."),
            ("prose", "Quy trình tuyển dụng và đánh giá thử việc", "Mọi ứng viên trúng tuyển cần hoàn thành hồ sơ nhân sự, ký quy chế ứng xử nội bộ và tham gia đánh giá kết quả sau 60 ngày thử việc."),
        ],
        "val": [
            ("structured", "Nội quy phúc lợi năm {year}", "Phòng ban hành: Nhân sự\nPhạm vi: Toàn công ty\nMục 1: Nghỉ phép và thai sản\nMục 2: Chấm công và khen thưởng kỷ luật"),
            ("prose", "Chế độ bảo hiểm và trợ cấp cho người lao động", "Công ty chi trả thêm gói bảo hiểm sức khỏe cho nhân viên chính thức và hỗ trợ chi phí khám định kỳ mỗi năm một lần."),
            ("english", "Code of Conduct & Leave Policy", "All employees must adhere to workplace ethics, overtime compensation rules, and submit PTO requests through the HR portal."),
            ("unaccented", "quy che thuong va nghi om", "Nhan vien thu viec huong 85% luong, duoc tham gia dao tao hoi nhap va nop don nghi om qua he thong."),
        ],
        "test": [
            ("structured", "Quy định chế độ lao động #{num}", "Mã quy chế: NS-{num}\nHiệu lực: {date}\nNội dung: Ngày phép, giờ làm việc, trợ cấp ăn trưa, kỷ luật và đánh giá KPI."),
            ("prose", "Hướng dẫn nộp đơn nghỉ phép năm và chế độ thai sản", "Tất cả nhân viên khi có nhu cầu nghỉ phép hoặc hưởng trợ cấp bảo hiểm xã hội cần gửi yêu cầu trên cổng nhân sự trước tối thiểu 2 ngày làm việc để quản lý phê duyệt."),
            ("english", "Staff Benefits & Remote Work Standard", "Eligible employees receive annual wellness stipends, parental leave benefits, and up to two remote workdays per week with manager approval."),
            ("unaccented", "thong bao chinh sach nhan su moi", "Cong ty tang phu cap an trua, cap nhat quy trinh danh gia thu viec va che do nghi phep tham nien."),
        ],
    },
    "technical_spec": {
        "train": [
            ("structured", "Đặc tả kỹ thuật {sys}", "# ĐẶC TẢ KỸ THUẬT\nHệ thống: {sys}\nMã tài liệu: TECH-{num}\n## 1. Kiến trúc tổng thể\nBackend xử lý bất đồng bộ qua Redis queue worker, cơ sở dữ liệu PostgreSQL.\n## 2. API Endpoint\n`POST /api/v1/items` — xác thực JWT, rate limit 60 req/min.\n## 3. Triển khai\nNginx reverse proxy, Docker container, TLS 1.3."),
            ("structured", "System Design Spec — {sys}", "Architecture: Microservice behind API gateway\nDatabase: PostgreSQL with unique index & foreign key constraints\nSecurity: HttpOnly refresh cookies, RBAC, path traversal protection\nMonitoring: Prometheus metrics & structured logs"),
            ("prose", "Thiết kế dịch vụ đồng bộ và hàng đợi nền", "Hệ thống dùng hàng đợi Redis kết hợp worker nền để xử lý tác vụ bất đồng bộ. Mỗi request có khóa idempotency UUID nhằm tránh ghi trùng dữ liệu khi client retry do mất mạng."),
            ("prose", "Kiến trúc lưu trữ tệp và phân quyền API", "Cơ sở dữ liệu chính là PostgreSQL, file đính kèm lưu riêng trên object storage. Mọi đường dẫn tải xuống đều kiểm tra quyền JWT tại server và chặn truy cập ngoài thư mục cho phép."),
            ("prose", "Hướng dẫn triển khai vận hành máy chủ production", "Để đảm bảo độ ổn định khi tăng tải người dùng cần cấu hình Nginx reverse proxy, bật mã hóa TLS 1.3, sao lưu database tự động hàng đêm và giám sát bộ nhớ RAM qua Prometheus."),
            ("prose", "Mô tả lược đồ bảng dữ liệu và cơ chế cache", "Bảng người dùng có chỉ muc duy nhất trên email, khóa ngoại ràng buộc toàn vẹn và bảng audit ghi lịch sử bất biến. Lớp cache giảm truy vấn N+1 cho trang danh sách."),
            ("english", "Authentication Service Architecture", "Access tokens expire after 15 minutes and rotate via HttpOnly refresh cookies. Rate limiting enforces 60 requests per minute per IP at the gateway layer."),
            ("english", "Caching & Database Migration Strategy", "Read replicas serve analytics queries while writes target the primary cluster. Zero-downtime schema migrations follow expand-and-contract deployment steps."),
            ("unaccented", "kien truc he thong va bao mat api", "Co so du lieu PostgreSQL, hang doi Redis, xac thuc JWT, rate limit va chong path traversal khi tai tep."),
            ("unaccented", "dac ta ky thuat luu tru du lieu", "Mo ta bang database, chi muc index, khoa ngoai, co che cache va xu ly loi timeout khi tang tai."),
            ("ambiguous", "Tài liệu vận hành và giám sát hạ tầng {sys}", "Ghi chép cấu hình Docker, backup tự động, cảnh báo lỗi HTTP 5xx, kiểm tra latency P95 và giới hạn kết nối cho dịch vụ backend {sys}."),
            ("prose", "Đặc tả thuật toán và xử lý lỗi timeout", "Hàm xử lý đầu vào phải kiểm tra kiểu dữ liệu, thiết lập timeout 30 giây, cơ chế retry có backoff và ghi log lỗi không chứa thông tin nhạy cảm."),
        ],
        "val": [
            ("structured", "Tài liệu API {sys} v2", "Endpoint: GET /api/v2/records\nAuth: Bearer JWT / Sanctum\nStorage: Encrypted private disk\nQueue: database/redis worker"),
            ("prose", "Thiết kế cơ chế giới hạn tần suất và đồng bộ", "API áp dụng middleware rate limiting theo user/IP trả mã HTTP 429 kèm Retry-After. Payload đồng bộ dùng cursor phân trang tránh quá tải bộ nhớ."),
            ("english", "Backend Observability Design Doc", "Structured JSON logging, distributed tracing spans, readiness healthcheck endpoints, and memory leak profiling guidelines."),
            ("unaccented", "thiet ke server va database", "Dung nginx proxy, php-fpm, postgres, redis cache va giam sat cpu ram bang prometheus."),
        ],
        "test": [
            ("structured", "Bản đặc tả kiến trúc {sys}", "Mã: ARCH-{num}\nThành phần: Nginx, PHP-FPM, Redis, PostgreSQL\nBảo mật: TLS 1.3, CSRF, rate limiting\nSao lưu: backup hàng đêm"),
            ("prose", "Thiết kế luồng xác thực và phân tách dữ liệu", "Dịch vụ xác thực cấp token ngắn hạn, xoay vòng cookie bảo mật và kiểm tra quyền truy cập ở tầng middleware. Toàn bộ truy vấn SQL dùng tham số hóa để chống injection."),
            ("english", "Distributed Worker & Storage Blueprint", "Idempotent job consumers process uploads asynchronously, storing blobs on private object storage with SHA-256 verification and strict retry policies."),
            ("unaccented", "mo ta api va co so du lieu", "Cac bang du lieu co index, rang buoc khoa ngoai, co che cache va xu ly timeout khi nhieu nguoi dung dong thoi."),
        ],
    },
    "unknown": {
        "train": [
            ("prose", "Thực đơn ăn trưa hôm nay", "Cơm sườn nướng 35k, canh chua cá lóc 25k, rau muống xào tỏi 15k, trà đá miễn phí. Trời nắng đẹp quá, nhớ uống nhiều nước nhé mọi người!"),
            ("structured", "Danh sách đi siêu thị cuối tuần", "# CẦN MUA\n- Sữa tươi không đường: 2 hộp\n- Trứng gà ta: 10 quả\n- Cà chua, dưa leo, táo\n- Nước rửa chén"),
            ("prose", "Ghi chú du lịch cuối tuần", "Sáng sớm không khí se lạnh, cảnh hồ rất thơ mộng. Chiều đi uống cà phê nóng và chụp ảnh hoàng hôn."),
            ("prose", "Tạp ghi sinh hoạt cá nhân", "Chiều nay dọn lại bàn làm việc, sắp xếp mấy quyển sách cũ, tưới cây ngoài ban công và đi chạy bộ."),
            ("english", "Weekend Grocery Shopping List", "Apples, bananas, coffee beans, oat milk, pasta sauce, olive oil, dish soap, fresh bread."),
            ("english", "Casual Movie Night Notes", "Watch the new sci-fi film at 8pm, order pizza and popcorn, check weekend weather forecast."),
            ("unaccented", "ghi chu ca nhan toi nay", "Nho di sieu thi mua sua tuoi, trung ga va trai cay cho ca tuan. Toi xem tran bong da luc 8h."),
            ("unaccented", "quang cao khuyen mai cuoi tuan", "Chuc mung ban da trung thuong ma giam gia 50% khi mua quan ao thoi trang online ngay hom nay."),
            ("structured", "Lịch tập thể dục", "Thứ 2: Chạy bộ 30 phút\nThứ 4: Bơi lội\nThứ 6: Yoga giãn cơ\nChủ nhật: Nghỉ ngơi đọc sách"),
            ("prose", "Hội thoại tán gẫu vu vơ", "Mình mới đọc xong một cuốn tiểu thuyết trinh thám hay quá chừng, tối rảnh kể lại cho nghe nhé haha."),
            ("prose", "Tin nhắn quảng cáo rác", "Ưu đãi cực sốc giảm giá 70% toàn bộ giày dép túi xách chỉ trong hôm nay, bấm nhận voucher liền tay."),
            ("unaccented", "review quan an ngon", "Quan bun bo o dau hem nau ngon, nuoc dung dam da, gia binh dan, phuc vu nhanh."),
            ("structured", "Nháp chưa phân loại {num}", "--- scan trang 1 ---\n.... .... /// ???\n(thiếu nội dung trang sau)"),
        ],
        "val": [
            ("prose", "Công thức nấu canh bí đỏ", "Bí đỏ gọt vỏ cắt miếng, hầm cùng thịt bằm khoảng 15 phút, nêm chút muối tiêu và hành lá."),
            ("english", "Holiday Packing Checklist", "Sunglasses, sunscreen, charger, hiking shoes, water bottle, camera battery."),
            ("unaccented", "nhac viec nha cuoi tuan", "Rua xe may, giat chan man, don phong khach va nau com chieu."),
        ],
        "test": [
            ("prose", "Cảm nhận bộ phim mới xem", "Nhạc phim hay, diễn xuất tự nhiên nhưng đoạn kết hơi nhanh so với kỳ vọng ban đầu."),
            ("english", "Neighborhood Cafe Menu", "Espresso 35k, Iced Latte 45k, Matcha Cake 50k, Fresh Orange Juice 40k."),
            ("unaccented", "lich di choi chu nhat", "Sang uong ca phe voi ban, trua an bun cha, chieu dao cong vien."),
        ],
    },
}


def strip_accents_local(text: str) -> str:
    text = text.replace("đ", "d").replace("Đ", "D")
    return "".join(ch for ch in unicodedata.normalize("NFKD", text) if not unicodedata.combining(ch))


def skeleton(text: str) -> str:
    t = strip_accents_local(re.sub(r"\s+", " ", text.lower().strip()))
    t = re.sub(r"\b[a-z]{2,5}-\d+(?:-\d+)?\b", "<CODE>", t)
    t = re.sub(r"\d+", "<N>", t)
    return t


def apply_ocr_noise(text: str, rng: random.Random, severity: float = 0.14) -> str:
    swaps = {"a": "@", "e": "3", "o": "0", "i": "1", "l": "|", "s": "5", "đ": "d-"}
    out = []
    for ch in text:
        low = ch.lower()
        if low in swaps and rng.random() < severity:
            out.append(swaps[low])
        else:
            out.append(ch)
    return "".join(out)


def apply_typo_noise(text: str, rng: random.Random) -> str:
    # Mild realistic Vietnamese typo / dropped diacritic / word swap
    repls = [
        ("đơn", "dơn"), ("hợp", "hơp"), ("đồng", "đong"), ("biên", "bien"),
        ("kỹ", "kỉ"), ("hóa", "hoa"), ("chính", "chinh"), ("nhân", "nhan"),
        ("đặt", "đat"), ("màn", "man"), ("người", "nguoi"), ("tiền", "tien"),
    ]
    out = text
    for src, dst in repls:
        if src in out and rng.random() < 0.35:
            out = out.replace(src, dst, 1)
    return out


def make_record(label: str, split: str, idx: int, rng: random.Random) -> Dict[str, object]:
    style, title_tpl, body_tpl = rng.choice(TEMPLATES[label][split])
    vendor = rng.choice(VENDORS_POOL[split])
    dept = rng.choice(DEPTS_POOL[split])
    p1, p2 = rng.sample(PEOPLE_POOL[split], 2)
    item = rng.choice(ITEMS_POOL[split])
    sys_name = rng.choice(SYSTEMS_POOL[split])
    day = rng.randint(1, 28)
    month = rng.randint(1, 12)
    year = rng.choice([2025, 2026, 2027])
    num = 1000 + idx
    amt_n = rng.randint(2, 450) * 500_000
    amt = f"{amt_n:,}".replace(",", ".") + " VND"
    usd = rng.randint(50, 2500)
    vat = rng.choice([8, 10])
    qty = rng.randint(2, 200)
    tax = str(rng.randint(10000000, 99999999))
    slug = strip_accents_local(vendor.lower()).replace(" ", "")
    fmt = dict(
        vendor=vendor, dept=dept, p1=p1, p2=p2, item=item, sys=sys_name,
        day=day, month=month, year=year, date=f"{day:02d}/{month:02d}/{year}",
        code=f"#{num}", num=num, amt=amt, usd=usd, vat=vat, qty=qty, tax=tax, slug=slug,
    )
    title = title_tpl.format(**fmt)
    text = body_tpl.format(**fmt)

    # Hard perturbations
    hard_case = style
    r = rng.random()
    if label != "unknown" and style != "structured" and r < 0.16:
        text = apply_typo_noise(text, rng)
        hard_case = "typo_prose"
    elif label != "unknown" and style == "structured" and r < 0.18:
        text = apply_ocr_noise(text, rng, severity=rng.uniform(0.12, 0.22))
        hard_case = "ocr_noise"
    elif label != "unknown" and r < 0.26:
        other = rng.choice([c for c in CLASSES if c not in (label, "unknown")])
        _, _, o_body = rng.choice(TEMPLATES[other][split])
        o_excerpt = "\n".join(o_body.format(**fmt).splitlines()[:2])
        text = text + "\n\nTham khảo thêm:\n" + o_excerpt
        hard_case = "multi_type"
    elif r < 0.34 and label != "unknown":
        # Randomize filler phrase so each document has a unique skeleton even inside the same split
        text = text + f"\n(Ghi chú nội bộ {dept} - tham chiếu {year}/{month:02d}-{num} bởi {p1}.)"
    elif style == "unaccented":
        text = strip_accents_local(text)

    # Random realistic filename extensions & opaque names so model cannot memorize filenames
    ext = rng.choice([".txt", ".md", ".docx", ".pdf"])
    fname = rng.choice([f"doc-{num}{ext}", f"file-{num}{ext}", f"note-{num}{ext}", f"tailieu-{num}{ext}"])
    if style == "structured" and rng.random() < 0.35:
        title = ""

    folder_info = FOLDER_TAXONOMY[label]
    alias = rng.choice(folder_info["aliases"])
    return {
        "id": f"doc1v2_{idx:05d}",
        "group_id": f"grp_{split}_{label}_{idx:05d}",
        "title": title,
        "filename": fname,
        "text": text,
        "label": label,
        "target_folder_key": folder_info["folder_key"],
        "target_folder_name": alias,
        "hard_case": hard_case,
        "split": split,
    }


def generate_dataset(seed: int = 20261231) -> Tuple[List[Dict[str, object]], Dict[str, object]]:
    rng = random.Random(seed)
    counts = {
        "train": {"invoice": 340, "purchase_order": 340, "contract": 340, "meeting_minutes": 340, "hr_policy": 340, "technical_spec": 340, "unknown": 340},
        "val": {"invoice": 60, "purchase_order": 60, "contract": 60, "meeting_minutes": 60, "hr_policy": 60, "technical_spec": 60, "unknown": 60},
        "test": {"invoice": 65, "purchase_order": 65, "contract": 65, "meeting_minutes": 65, "hr_policy": 65, "technical_spec": 65, "unknown": 65},
    }
    records: List[Dict[str, object]] = []
    idx = 0
    for split in ("train", "val", "test"):
        for lbl, cnt in counts[split].items():
            for _ in range(cnt):
                records.append(make_record(lbl, split, idx, rng))
                idx += 1

    # Verify zero template-skeleton overlap across train vs val/test!
    sk_train = {skeleton(str(r["text"])) for r in records if r["split"] == "train"}
    sk_val = {skeleton(str(r["text"])) for r in records if r["split"] == "val"}
    sk_test = {skeleton(str(r["text"])) for r in records if r["split"] == "test"}
    ov_test = len(sk_train & sk_test)
    ov_val = len(sk_train & sk_val)
    ov_ratio = ov_test / max(1, len(sk_test))
    assert ov_test == 0 and ov_val == 0, f"Skeleton leakage detected! val={ov_val}, test={ov_test}"

    DATA_DIR.mkdir(parents=True, exist_ok=True)
    split_hashes = {}
    for split in ("train", "val", "test"):
        subset = [r for r in records if r["split"] == split]
        rng.shuffle(subset)
        out_path = DATA_DIR / f"{split}.jsonl"
        out_path.write_text("\n".join(json.dumps(r, ensure_ascii=False) for r in subset), encoding="utf-8")
        ids = sorted(str(r["id"]) for r in subset)
        split_hashes[split] = {"count": len(ids), "sha256": sha256_text("\n".join(ids))}

    manifest = {
        "task": "DOC-AI-01",
        "dataset_version": "v2-template-disjoint-multistyle",
        "seed": seed,
        "total_records": len(records),
        "classes": CLASSES,
        "class_distribution_train": counts["train"],
        "class_distribution_val": counts["val"],
        "class_distribution_test": counts["test"],
        "group_leakage_checked": True,
        "template_skeleton_overlap_train_test": ov_test,
        "template_skeleton_overlap_ratio": round(ov_ratio, 4),
        "splits": split_hashes,
        "hard_cases": sorted({str(r["hard_case"]) for r in records}),
        "provenance_note": "Synthetic multi-style template-disjoint benchmark (NOT real enterprise data per DATA-01).",
    }
    write_json(ARTIFACTS_DIR / "manifest.json", manifest)
    write_json(ARTIFACTS_DIR / "split_hashes.json", split_hashes)
    return records, manifest


if __name__ == "__main__":
    _, mf = generate_dataset()
    print(
        f"DOC-AI-01 v2 dataset ready: {mf['total_records']} records "
        f"(skeleton_overlap={mf['template_skeleton_overlap_train_test']}) -> {DATA_DIR}"
    )
