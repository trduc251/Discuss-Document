"""DOC-AI-01 Dataset generator (2,400 independent docs, realistic ambiguity, leak-free group split)."""

from __future__ import annotations

import json
import random
import sys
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

VENDORS = ["Sao Việt", "Minh Khang", "Đại Nam", "An Phú", "Hoàng Long", "Tân Phát", "Alpha Tech", "Nam Việt"]
DEPARTMENTS = ["Kỹ thuật", "Tài chính", "Nhân sự", "Mua sắm", "Vận hành", "Pháp chế", "Kinh doanh"]
PEOPLE = ["Nguyễn An", "Trần Bình", "Lê Chi", "Phạm Dung", "Hoàng Minh", "Vũ Lan", "Đỗ Quân", "Bùi Hạnh"]
SYSTEMS = ["ERP.Core", "Documents", "Inventory", "Invoicing", "Auth Gateway", "Analytics Pipeline", "Payment Hub"]


def apply_ocr_noise(text: str, rng: random.Random, severity: float = 0.16) -> str:
    swaps = {
        "a": "@",
        "e": "3",
        "o": "0",
        "i": "1",
        "l": "|",
        "s": "5",
        "ô": "o~",
        "ă": "a^",
        "ư": "u*",
        "đ": "d-",
        "n": "rn" if rng.random() < 0.25 else "n",
    }
    out = []
    for ch in text:
        low = ch.lower()
        if low in swaps and rng.random() < severity:
            out.append(swaps[low])
        elif ch == " " and rng.random() < severity * 0.25:
            out.append("  ")
        else:
            out.append(ch)
    return "".join(out)


def build_doc(label: str, rng: random.Random, idx: int, hard_case: str | None = None) -> Dict[str, object]:
    vendor = rng.choice(VENDORS)
    dept = rng.choice(DEPARTMENTS)
    p1, p2 = rng.sample(PEOPLE, 2)
    sys_name = rng.choice(SYSTEMS)
    day = rng.randint(1, 28)
    month = rng.randint(1, 12)
    year = rng.choice([2025, 2026])
    date_str = f"{day:02d}/{month:02d}/{year}"
    amount = rng.randint(5, 450) * 1_000_000
    amount_str = f"{amount:,}".replace(",", ".") + " VND"
    code_num = 1000 + idx
    unheaded = hard_case == "unheaded" or (label != "unknown" and rng.random() < 0.18)

    if label == "invoice":
        title = rng.choice([
            f"Hóa đơn GTGT {vendor} #{code_num}",
            f"Invoice VAT INV-{code_num}",
            f"Chứng từ thanh toán {vendor} {code_num}",
            f"Phiếu đề nghị ghi nhận công nợ {code_num}",
        ])
        filename = f"hd-{code_num}.md" if not unheaded else f"doc-{code_num}.txt"
        lines = [] if unheaded else [f"# {rng.choice(['HÓA ĐƠN GIÁ TRỊ GIA TĂNG', 'TAX INVOICE / HÓA ĐƠN', 'CHỨNG TỪ KẾ TOÁN'])}"]
        lines.extend([
            f"Số chứng từ: INV-{year}-{code_num}" if unheaded else f"Số hóa đơn: INV-{year}-{code_num}",
            f"Ngày lập: {date_str}",
            f"Đơn vị bán / Nhà cung cấp: Công ty {vendor}",
            f"Mã số thuế: 03{rng.randint(10000000, 99999999)}",
            "| Hạng mục | SL | Đơn giá | Thành tiền |",
            "|---|---|---|---|",
            f"| Dịch vụ phần mềm {sys_name} | 1 | {amount_str} | {amount_str} |",
            f"Thuế suất GTGT: {rng.choice([8, 10])}%",
            f"Tổng tiền thanh toán: {amount_str}",
            f"Hạn thanh toán: {(day % 25) + 1:02d}/{month:02d}/{year}",
        ])
        if hard_case in ("confuse_inv_po", "combined_hard"):
            lines.append(f"Đối chiếu đơn đặt hàng (PO) và lịch giao hàng tại kho {dept}: PO-{year}-{code_num - 7}.")
            lines.append("Ghi chú đặt mua cũ đã hoàn tất giao hàng, nay hạch toán công nợ phải trả.")
    elif label == "purchase_order":
        title = rng.choice([
            f"Đơn đặt hàng PO-{code_num}",
            f"Purchase Order {vendor} #{code_num}",
            f"Yêu cầu cung ứng vật tư {code_num}",
            f"Phiếu duyệt mua {vendor} {code_num}",
        ])
        filename = f"po-{code_num}.md" if not unheaded else f"req-{code_num}.txt"
        lines = [] if unheaded else [f"# {rng.choice(['ĐƠN ĐẶT HÀNG', 'PURCHASE ORDER (PO)', 'PHIẾU ĐẶT MUA HÀNG'])}"]
        lines.extend([
            f"Mã phiếu: PO-{year}-{code_num}" if unheaded else f"Mã đơn mua (PO): PO-{year}-{code_num}",
            f"Ngày đặt hàng: {date_str}",
            f"Nhà cung cấp nhận đơn: {vendor}",
            f"Người phê duyệt mua sắm: {p1}",
            f"Địa điểm giao hàng: Kho {dept} số {rng.randint(1, 4)}",
            f"Ngày giao hàng dự kiến: {(day % 24) + 3:02d}/{month:02d}/{year}",
            "| Mã hàng | Tên vật tư | Số lượng | Đơn giá dự kiến |",
            "|---|---|---|---|",
            f"| SKU-{rng.randint(100,999)} | Thiết bị {sys_name} | {rng.randint(2,15)} | {amount_str} |",
            "Điều khoản giao hàng: Incoterms / giao tại kho bên mua",
        ])
        if hard_case in ("confuse_inv_po", "combined_hard"):
            lines.append("Lưu ý thanh toán: yêu cầu nhà cung cấp xuất hóa đơn GTGT kèm MST sau khi giao.")
            lines.append(f"Giá trị tạm tính (chưa có thuế VAT / chưa xuất hóa đơn): {amount_str}")
    elif label == "contract":
        title = rng.choice([
            f"Hợp đồng dịch vụ {vendor} #{code_num}",
            f"Phụ lục thỏa thuận {vendor} {code_num}",
            f"Service Agreement {vendor}",
            f"Văn bản cam kết pháp lý {code_num}",
        ])
        filename = f"hdong-{code_num}.md" if not unheaded else f"legal-{code_num}.txt"
        lines = [] if unheaded else [f"# {rng.choice(['HỢP ĐỒNG CUNG CẤP DỊCH VỤ', 'HỢP ĐỒNG NGUYÊN TẮC', 'SERVICE CONTRACT AGREEMENT'])}"]
        lines.extend([
            f"Số tham chiếu: HD-{year}-{code_num}" if unheaded else f"Số hợp đồng: HD-{year}-{code_num}",
            f"Ngày hiệu lực: {date_str}",
            f"Bên A (Bên thuê): Công ty ERP.Core — Đại diện: {p1}",
            f"Bên B (Bên cung cấp): Công ty {vendor} — Đại diện: {p2}",
            f"Điều 1. Phạm vi công việc: Triển khai phân hệ {sys_name}.",
            f"Điều 2. Giá trị thỏa thuận: {amount_str}",
            "Điều 3. Quyền và nghĩa vụ các bên, phạt vi phạm và bảo mật thông tin.",
            "Chữ ký đại diện Bên A | Chữ ký đại diện Bên B",
        ])
    elif label == "meeting_minutes":
        title = rng.choice([
            f"Biên bản họp {dept} {date_str}",
            f"Meeting Minutes {sys_name} #{code_num}",
            f"Ghi chép trao đổi tuần {code_num}",
            f"Tổng hợp buổi rà soát {dept}",
        ])
        filename = f"bb-{code_num}.md" if not unheaded else f"sync-{code_num}.txt"
        lines = [] if unheaded else [f"# {rng.choice(['BIÊN BẢN CUỘC HỌP', 'MEETING MINUTES', 'BIÊN BẢN THẢO LUẬN NỘI BỘ'])}"]
        lines.extend([
            f"Mã ghi chép: BB-{year}-{code_num}" if unheaded else f"Mã biên bản: BB-{year}-{code_num}",
            f"Ngày họp: {date_str}",
            f"Phòng ban: {dept}",
            f"Chủ trì cuộc họp: {p1}",
            f"Thư ký ghi chép: {p2}",
            f"Người tham dự: {p1}, {p2}, nhóm {dept}",
            "1. Nội dung trao đổi: Rà soát tiến độ và tồn đọng của tuần.",
            f"2. Kết luận / Quyết định: Thống nhất kế hoạch phát hành {sys_name}.",
            "3. Hành động tiếp theo: Cập nhật backlog trước thứ 6.",
        ])
    elif label == "hr_policy":
        title = rng.choice([
            f"Quy chế nhân sự số {code_num}",
            f"Chính sách nghỉ phép và phúc lợi {year}",
            f"Nội quy lao động bản {code_num}",
            f"Hướng dẫn chế độ làm việc {year}",
        ])
        filename = f"ns-{code_num}.md" if not unheaded else f"policy-{code_num}.txt"
        lines = [] if unheaded else [f"# {rng.choice(['QUY CHẾ NHÂN SỰ', 'CHÍNH SÁCH NGHỈ PHÉP NĂM', 'NỘI QUY LAO ĐỘNG'])}"]
        lines.extend([
            f"Mã văn bản: QC-NS-{code_num}",
            f"Ngày áp dụng: {date_str}",
            "Đối tượng áp dụng: Toàn thể cán bộ nhân viên chính thức và thử việc.",
            "1. Chế độ nghỉ phép, nghỉ ốm và chấm công đúng giờ.",
            "2. Quy định thưởng hiệu suất, phụ cấp và bảo hiểm xã hội.",
            "3. Kỷ luật lao động và quy trình xử lý vi phạm nội quy.",
            f"Phòng ban ban hành: Phòng Nhân sự (Người duyệt: {p1})",
        ])
    elif label == "technical_spec":
        title = rng.choice([
            f"Đặc tả kỹ thuật {sys_name} v{rng.randint(1,4)}",
            f"Architecture Spec {sys_name} #{code_num}",
            f"API Design Document {code_num}",
            f"Tài liệu thiết kế hệ thống {sys_name}",
        ])
        filename = f"spec-{code_num}.md" if not unheaded else f"design-{code_num}.txt"
        lines = [] if unheaded else [f"# {rng.choice(['ĐẶC TẢ KỸ THUẬT', 'TECHNICAL SPECIFICATION', 'KIẾN TRÚC HỆ THỐNG'])}"]
        lines.extend([
            f"Hệ thống: {sys_name}",
            f"Mã tài liệu: TECH-{code_num}",
            f"Ngày cập nhật: {date_str}",
            "## 1. Kiến trúc tổng thể",
            "Server xử lý bất đồng bộ qua queue worker, database PostgreSQL có index tối ưu.",
            "## 2. API Endpoint & Schema",
            "`POST /api/v1/items` — Payload JSON, kiểm tra JWT auth và rate limit.",
            "## 3. Triển khai & Vận hành",
            "Docker container nội bộ, zero external API calls, logging tập trung và backup định kỳ.",
        ])
    else:  # unknown (includes tricky drafts containing stray ERP keywords without real structure!)
        title = rng.choice([
            f"Ghi chú tạm {code_num}",
            f"Nháp chưa rõ loại {code_num}",
            f"Tài liệu rời {code_num}",
            f"Lưu tạm {dept}",
        ])
        filename = f"note-{code_num}.txt"
        tricky_pool = [
            [f"Ghi nhanh sáng {date_str}: gọi lại cho {p1} trao đổi thêm.", "Chưa có tiêu đề rõ ràng."],
            [f"Nhớ hỏi phòng tài chính về hóa đơn và đơn đặt hàng PO của {vendor} tuần sau.", "Chỉ là nháp cá nhân, chưa đính kèm chứng từ."],
            [f"Cần xem lại hợp đồng cũ với {p2} nhưng chưa tìm thấy bản chính.", "Tệp tạm lưu nháp."],
            [f"Hôm nay {p1} nhắc cập nhật quy chế nghỉ phép và sửa API endpoint trong sprint tới.", "Chưa phân loại."],
            [f"--- scan trang 1 ---", ".... .... /// ???", f"còn thiếu trang 2 ({code_num})"],
            [f"Mọi người xem qua thông báo nội bộ về quy trình mới và phản hồi qua email trước thứ sáu."],
            [f"Đang soạn dở tài liệu tham khảo cho {sys_name} và cần nhóm {dept} bổ sung số liệu."],
            [f"Nhắc việc tuần tới với {p2}: rà soát chi phí mua sắm, tiến độ kỹ thuật và lịch trực nhân sự."],
        ]
        lines = rng.choice(tricky_pool)

    text = "\n".join(lines)

    # Hard case transformations
    if hard_case == "ocr_noise":
        text = apply_ocr_noise(text, rng, severity=rng.uniform(0.24, 0.34))
    elif hard_case == "multi_type":
        other = rng.choice([c for c in CLASSES if c not in (label, "unknown")])
        snippet = str(build_doc(other, rng, idx + 5000, None)["text"]).splitlines()
        excerpt = "\n".join(snippet[: min(6, len(snippet))])
        text = text + "\n\n---\nPhụ lục tham khảo:\n" + excerpt
    elif hard_case == "combined_hard":
        # Two+ hard conditions at once: uniform secondary class excerpt + heavy OCR noise.
        other = rng.choice([c for c in CLASSES if c not in (label, "unknown")])
        snippet = str(build_doc(other, rng, idx + 9000, None)["text"]).splitlines()
        excerpt = "\n".join(snippet[: min(5, len(snippet))])
        text = apply_ocr_noise(text + "\n---\nPhụ lục tham khảo:\n" + excerpt, rng, severity=rng.uniform(0.22, 0.30))

    folder_info = FOLDER_TAXONOMY[label]
    alias = rng.choice(folder_info["aliases"])
    if hard_case == "renamed_folder":
        alias = f"Lưu trữ mới - {alias} (Đổi tên)"

    unauthorized = hard_case == "unauthorized_target"

    return {
        "id": f"doc1_{idx:05d}",
        "group_id": f"grp_{label}_{idx // 3:04d}",
        "title": title,
        "filename": filename,
        "text": text,
        "label": label,
        "target_folder_key": folder_info["folder_key"],
        "target_folder_name": alias,
        "hard_case": hard_case or "clean",
        "unauthorized_target": unauthorized,
    }


def generate_dataset(total: int = 2400, seed: int = 20261231) -> Tuple[List[Dict[str, object]], Dict[str, object]]:
    rng = random.Random(seed)
    counts = {
        "invoice": 400,
        "purchase_order": 400,
        "contract": 370,
        "meeting_minutes": 370,
        "hr_policy": 300,
        "technical_spec": 300,
        "unknown": 260,
    }
    records: List[Dict[str, object]] = []
    idx = 0
    for lbl, cnt in counts.items():
        for _ in range(cnt):
            r = rng.random()
            hard: str | None = None
            if lbl != "unknown":
                if lbl in ("invoice", "purchase_order") and r < 0.20:
                    hard = "confuse_inv_po"
                elif r < 0.38:
                    hard = "ocr_noise"
                elif r < 0.52:
                    hard = "multi_type"
                elif r < 0.60:
                    hard = "unheaded"
                elif r < 0.68:
                    hard = "renamed_folder"
                elif r < 0.74:
                    hard = "unauthorized_target"
                elif r < 0.84:
                    hard = "combined_hard"
            else:
                if r < 0.28:
                    hard = "ocr_noise"
            records.append(build_doc(lbl, rng, idx, hard))
            idx += 1

    # Leak-free group split (70% train / 15% val / 15% test)
    groups = sorted({str(rec["group_id"]) for rec in records})
    rng.shuffle(groups)
    n_train = int(len(groups) * 0.70)
    n_val = int(len(groups) * 0.15)
    train_groups = set(groups[:n_train])
    val_groups = set(groups[n_train : n_train + n_val])

    for rec in records:
        gid = str(rec["group_id"])
        if gid in train_groups:
            rec["split"] = "train"
        elif gid in val_groups:
            rec["split"] = "val"
        else:
            rec["split"] = "test"

    DATA_DIR.mkdir(parents=True, exist_ok=True)
    for split in ("train", "val", "test"):
        subset = [r for r in records if r["split"] == split]
        out_path = DATA_DIR / f"{split}.jsonl"
        out_path.write_text("\n".join(json.dumps(r, ensure_ascii=False) for r in subset), encoding="utf-8")

    split_hashes = {}
    for split in ("train", "val", "test"):
        ids = sorted(str(r["id"]) for r in records if r["split"] == split)
        split_hashes[split] = {
            "count": len(ids),
            "sha256": sha256_text("\n".join(ids)),
        }

    # Verify zero group leakage across splits
    g_train = {r["group_id"] for r in records if r["split"] == "train"}
    g_val = {r["group_id"] for r in records if r["split"] == "val"}
    g_test = {r["group_id"] for r in records if r["split"] == "test"}
    assert not (g_train & g_val) and not (g_train & g_test) and not (g_val & g_test), "Group leakage detected!"

    manifest = {
        "task": "DOC-AI-01",
        "seed": seed,
        "total_records": len(records),
        "classes": CLASSES,
        "class_distribution": counts,
        "group_leakage_checked": True,
        "splits": split_hashes,
        "hard_cases": sorted({str(r["hard_case"]) for r in records}),
    }
    write_json(ARTIFACTS_DIR / "manifest.json", manifest)
    write_json(ARTIFACTS_DIR / "split_hashes.json", split_hashes)
    return records, manifest


if __name__ == "__main__":
    _, mf = generate_dataset()
    print(f"DOC-AI-01 dataset ready: {mf['total_records']} records -> {DATA_DIR}")
