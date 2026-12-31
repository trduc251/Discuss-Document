"""DOC-AI-02 Dataset generator (>= 600 docs, 20 layout variants, 5 strictly unseen test variants)."""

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

DATA_DIR = ROOT / "data" / "doc_ai_02"
ARTIFACTS_DIR = Path(__file__).resolve().parent / "artifacts"

SCHEMAS = {
    "invoice": [
        {"key": "invoice_number", "type": "string", "required": True},
        {"key": "issue_date", "type": "date", "required": True},
        {"key": "vendor_name", "type": "string", "required": True},
        {"key": "total_amount", "type": "money", "required": True},
        {"key": "tax_code", "type": "string", "required": False},
        {"key": "line_items", "type": "list", "required": False},
    ],
    "contract": [
        {"key": "contract_number", "type": "string", "required": True},
        {"key": "effective_date", "type": "date", "required": True},
        {"key": "expiry_date", "type": "date", "required": False},
        {"key": "contract_value", "type": "money", "required": True},
        {"key": "signatories", "type": "list", "required": True},
    ],
    "meeting_minutes": [
        {"key": "minutes_code", "type": "string", "required": True},
        {"key": "meeting_date", "type": "date", "required": True},
        {"key": "chairperson", "type": "string", "required": True},
        {"key": "department", "type": "string", "required": False},
        {"key": "attendees", "type": "list", "required": False},
        {"key": "decisions", "type": "list", "required": False},
    ],
}

# 20 distinct layout variants: 15 seen (train/val/test), 5 strictly UNSEEN held out for test only!
SEEN_VARIANTS = [f"v{i:02d}" for i in range(1, 16)]
UNSEEN_VARIANTS = [f"v{i:02d}" for i in range(16, 21)]

VARIANT_LABELS = {
    # invoice variants (label text synonyms)
    "invoice": {
        "invoice_number": ["Số hóa đơn", "Mã HĐ", "Invoice No", "Số chứng từ HĐ", "Ref No", "Mã chứng từ", "So hoa don"],
        "issue_date": ["Ngày lập", "Ngày phát hành", "Issue Date", "Ngày xuất HĐ", "Date", "Ngày xuất", "Ngay lap"],
        "vendor_name": ["Nhà cung cấp", "Đơn vị bán", "Vendor", "Bên bán hàng", "Seller", "Đơn vị cung cấp", "Nha cung cap"],
        "total_amount": ["Tổng tiền", "Tổng thanh toán", "Total Amount", "Thành tiền sau thuế", "Grand Total", "Tổng cộng thanh toán", "Tong tien sau thue"],
        "tax_code": ["Mã số thuế", "MST", "Tax ID", "VAT Code", "MST bên bán", "Ma so thue"],
    },
    "contract": {
        "contract_number": ["Số hợp đồng", "Mã hợp đồng", "Contract No", "Agreement ID", "Số hiệu HĐ", "So hop dong", "Mã HĐKT"],
        "effective_date": ["Ngày hiệu lực", "Có hiệu lực từ", "Effective Date", "Ngày ký áp dụng", "Start Date", "Ngày ký", "Ngay hieu luc"],
        "expiry_date": ["Ngày hết hạn", "Kết thúc vào", "Expiry Date", "Hạn hợp đồng", "End Date", "Ngay het han"],
        "contract_value": ["Giá trị hợp đồng", "Tổng giá trị", "Contract Value", "Mức phí cam kết", "Total Fee", "Gia tri hop dong"],
        "signatories": ["Bên A", "Bên B", "Đại diện ký", "Signatory", "Người ký xác nhận", "Ben A", "Ben B"],
    },
    "meeting_minutes": {
        "minutes_code": ["Mã biên bản", "Số biên bản", "Minutes ID", "Ref Code", "Số BB", "Ma bien ban"],
        "meeting_date": ["Ngày họp", "Thời gian họp", "Meeting Date", "Date of Meeting", "Ngày diễn ra", "Ngay hop"],
        "chairperson": ["Chủ trì", "Người chủ trì", "Chair", "Chủ tọa", "Moderator", "Chu tri"],
        "department": ["Phòng ban", "Đơn vị", "Department", "Bộ phận", "Team", "Phong ban"],
        "attendees": ["Người tham dự", "Thành phần tham dự", "Attendees", "Danh sách họp", "Participants", "Thanh phan tham du"],
        "decisions": ["Kết luận", "Quyết định", "Decisions", "Nội dung chốt", "Thống nhất", "Ket luan"],
    },
}

VENDORS = ["Sao Việt", "Minh Khang", "An Phú", "Đại Nam", "Hoàng Long", "Tân Phát", "Alpha Tech"]
PEOPLE = ["Nguyễn An", "Trần Bình", "Lê Chi", "Phạm Dung", "Hoàng Minh", "Vũ Lan", "Đỗ Quân", "Bùi Hạnh"]
DEPTS = ["Kỹ thuật", "Tài chính", "Nhân sự", "Mua sắm", "Vận hành", "Pháp chế"]
ITEMS = ["Gói Cloud ERP", "Bảo trì server", "Thiết bị mạng", "Đào tạo người dùng", "License AI nội bộ"]


def format_date(day: int, month: int, year: int, variant_num: int, ambiguous: bool) -> Tuple[str, str]:
    iso = f"{year:04d}-{month:02d}-{day:02d}"
    if ambiguous:
        # e.g. 05/08/2026
        return f"{day:02d}/{month:02d}/{year}", iso
    if variant_num % 4 == 0:
        return iso, iso
    if variant_num % 4 == 1:
        return f"{day:02d}-{month:02d}-{year}", iso
    if variant_num % 4 == 2:
        return f"{day:02d}.{month:02d}.{year}", iso
    return f"{day:02d}/{month:02d}/{year}", iso


def build_label(schema: str, field_key: str, variant_num: int, unseen: bool) -> str:
    choices = VARIANT_LABELS[schema][field_key]
    if unseen:
        # Held-out label wording never used in training
        base = choices[(variant_num - 1) % min(5, len(choices))]
        return f"[{base}]" if variant_num % 2 == 0 else f"» {base} (khai báo)"
    # Rotate across all seen synonyms (excluding held-out bracket/chevron wrappers)
    return choices[(variant_num - 1) % len(choices)]


def build_record(schema: str, variant: str, idx: int, rng: random.Random, hard_case: str | None = None) -> Dict[str, object]:
    vnum = int(variant[1:])
    unseen = variant in UNSEEN_VARIANTS
    sep = " => " if (unseen and vnum % 2 == 1) else (": " if vnum % 3 != 0 else " = ")

    day = rng.randint(1, 12) if hard_case == "ambiguous_date" else rng.randint(13, 28)
    month = rng.randint(1, 12)
    year = rng.choice([2025, 2026])
    d_disp, d_iso = format_date(day, month, year, vnum, hard_case == "ambiguous_date")

    lines: List[str] = []
    line_labels: List[str] = []
    gold_fields: Dict[str, object] = {}

    if schema == "invoice":
        inv_prefix = rng.choice([f"INV-{year}-{2000 + idx}", f"INV-{200 + (idx % 799)}", f"HD-{1000 + idx}"])
        inv_no = inv_prefix
        vendor = f"Công ty {rng.choice(VENDORS)}"
        amount_num = rng.randint(5, 250) * 1_000_000
        amount_disp = f"{amount_num:,}".replace(",", ".") + " VND"
        tax_code = f"03{rng.randint(10000000, 99999999)}"
        has_tax = hard_case != "missing_field" and rng.random() > 0.20

        lines.append("# HÓA ĐƠN GIÁ TRỊ GIA TĂNG")
        line_labels.append("O")

        lbl_no = build_label(schema, "invoice_number", vnum, unseen)
        lines.append(f"{lbl_no}{sep}{inv_no}")
        line_labels.append("invoice_number")
        gold_fields["invoice_number"] = {"value": inv_no, "type": "string", "line": len(lines)}

        lbl_dt = build_label(schema, "issue_date", vnum, unseen)
        lines.append(f"{lbl_dt}{sep}{d_disp}")
        line_labels.append("issue_date")
        gold_fields["issue_date"] = {"value": d_iso, "type": "date", "line": len(lines)}

        lbl_v = build_label(schema, "vendor_name", vnum, unseen)
        lines.append(f"{lbl_v}{sep}{vendor}")
        line_labels.append("vendor_name")
        gold_fields["vendor_name"] = {"value": vendor, "type": "string", "line": len(lines)}

        if has_tax:
            lbl_t = build_label(schema, "tax_code", vnum, unseen)
            lines.append(f"{lbl_t}{sep}{tax_code}")
            line_labels.append("tax_code")
            gold_fields["tax_code"] = {"value": tax_code, "type": "string", "line": len(lines)}
        else:
            gold_fields["tax_code"] = {"value": None, "type": "absent", "line": None}

        if hard_case in ("repeating_table", "combined_hard") or rng.random() > 0.35:
            items_picked = rng.sample(ITEMS, k=rng.randint(2, 3))
            item_lines = []
            for it in items_picked:
                row_txt = f"| {it} | {rng.randint(1,5)} | {rng.randint(1,10)}.000.000 VND |"
                lines.append(row_txt)
                line_labels.append("line_items")
                item_lines.append(it)
            gold_fields["line_items"] = {"value": item_lines, "type": "list", "line": len(lines) - len(items_picked) + 1}
        else:
            gold_fields["line_items"] = {"value": None, "type": "absent", "line": None}

        lbl_amt = build_label(schema, "total_amount", vnum, unseen)
        if hard_case in ("broken_formula", "combined_hard"):
            lines.append(f"Ghi chú parser: #REF! công thức dòng phụ bị lỗi khi chuyển định dạng.")
            line_labels.append("O")
        lines.append(f"{lbl_amt}{sep}{amount_disp}")
        line_labels.append("total_amount")
        gold_fields["total_amount"] = {"value": {"amount": amount_num, "currency": "VND"}, "type": "money", "line": len(lines)}

    elif schema == "contract":
        c_no = rng.choice([f"HD-{year}-{3000 + idx}", f"HDKT-{year}-{10 + (idx % 89)}", f"AG-{100 + (idx % 899)}"])
        val_num = rng.randint(20, 900) * 1_000_000
        val_disp = f"{val_num:,}".replace(",", ".") + " VND"
        s1, s2, s3 = rng.sample(PEOPLE, 3)
        has_exp = hard_case != "missing_field" and rng.random() > 0.25

        lines.append("# HỢP ĐỒNG CUNG CẤP DỊCH VỤ")
        line_labels.append("O")

        lines.append(f"{build_label(schema, 'contract_number', vnum, unseen)}{sep}{c_no}")
        line_labels.append("contract_number")
        gold_fields["contract_number"] = {"value": c_no, "type": "string", "line": len(lines)}

        lines.append(f"{build_label(schema, 'effective_date', vnum, unseen)}{sep}{d_disp}")
        line_labels.append("effective_date")
        gold_fields["effective_date"] = {"value": d_iso, "type": "date", "line": len(lines)}

        if has_exp:
            e_disp, e_iso = format_date(min(28, day + 1), month, year + 1, vnum, False)
            lines.append(f"{build_label(schema, 'expiry_date', vnum, unseen)}{sep}{e_disp}")
            line_labels.append("expiry_date")
            gold_fields["expiry_date"] = {"value": e_iso, "type": "date", "line": len(lines)}
        else:
            gold_fields["expiry_date"] = {"value": None, "type": "absent", "line": None}

        lines.append(f"{build_label(schema, 'contract_value', vnum, unseen)}{sep}{val_disp}")
        line_labels.append("contract_value")
        gold_fields["contract_value"] = {"value": {"amount": val_num, "currency": "VND"}, "type": "money", "line": len(lines)}

        sigs = [s1, s2] + ([s3] if hard_case in ("multi_signatory", "combined_hard") else [])
        start_sig = len(lines) + 1
        for sg in sigs:
            lines.append(f"{build_label(schema, 'signatories', vnum, unseen)}{sep}{sg}")
            line_labels.append("signatories")
        gold_fields["signatories"] = {"value": sigs, "type": "list", "line": start_sig}

    else:  # meeting_minutes
        m_code = rng.choice([f"BB-{year}-{4000 + idx}", f"BB-{10 + (idx % 89)}"])
        chair, a1, a2 = rng.sample(PEOPLE, 3)
        dept = rng.choice(DEPTS)
        has_dept = hard_case != "missing_field" and rng.random() > 0.25

        lines.append("# BIÊN BẢN CUỘC HỌP NỘI BỘ")
        line_labels.append("O")

        lines.append(f"{build_label(schema, 'minutes_code', vnum, unseen)}{sep}{m_code}")
        line_labels.append("minutes_code")
        gold_fields["minutes_code"] = {"value": m_code, "type": "string", "line": len(lines)}

        lines.append(f"{build_label(schema, 'meeting_date', vnum, unseen)}{sep}{d_disp}")
        line_labels.append("meeting_date")
        gold_fields["meeting_date"] = {"value": d_iso, "type": "date", "line": len(lines)}

        lines.append(f"{build_label(schema, 'chairperson', vnum, unseen)}{sep}{chair}")
        line_labels.append("chairperson")
        gold_fields["chairperson"] = {"value": chair, "type": "string", "line": len(lines)}

        if has_dept:
            lines.append(f"{build_label(schema, 'department', vnum, unseen)}{sep}{dept}")
            line_labels.append("department")
            gold_fields["department"] = {"value": dept, "type": "string", "line": len(lines)}
        else:
            gold_fields["department"] = {"value": None, "type": "absent", "line": None}

        attendees = [chair, a1, a2]
        lines.append(f"{build_label(schema, 'attendees', vnum, unseen)}{sep}" + ", ".join(attendees))
        line_labels.append("attendees")
        gold_fields["attendees"] = {"value": attendees, "type": "list", "line": len(lines)}

        decs = ["Hoàn thiện schema dữ liệu", "Bàn giao kiểm thử trước thứ 6"]
        start_d = len(lines) + 1
        for dc in decs:
            lines.append(f"{build_label(schema, 'decisions', vnum, unseen)}{sep}{dc}")
            line_labels.append("decisions")
        gold_fields["decisions"] = {"value": decs, "type": "list", "line": start_d}

    # Add decoy narrative lines
    lines.append("Lưu ý: Nội dung được lưu trữ nội bộ ERP.Core, không thay thế bản gốc.")
    line_labels.append("O")

    return {
        "id": f"doc2_{idx:05d}",
        "group_id": f"grp2_{schema}_{idx:05d}",
        "schema_code": schema,
        "layout_variant": variant,
        "is_unseen_variant": unseen,
        "hard_case": hard_case or "clean",
        "text": "\n".join(lines),
        "lines": lines,
        "line_labels": line_labels,
        "gold_fields": gold_fields,
    }


def generate_dataset(seed: int = 20261231) -> Tuple[List[Dict[str, object]], Dict[str, object]]:
    rng = random.Random(seed)
    records: List[Dict[str, object]] = []
    idx = 0
    schema_list = list(SCHEMAS.keys())
    hard_pool = ["clean", "clean", "ambiguous_date", "multi_signatory", "repeating_table", "missing_field", "broken_formula", "combined_hard"]

    # 15 seen variants: 32 docs each = 480 docs (split into train=345, val=75, test_seen=60)
    seen_records: List[Dict[str, object]] = []
    for v in SEEN_VARIANTS:
        for _ in range(32):
            sc = schema_list[idx % len(schema_list)]
            hc = rng.choice(hard_pool)
            seen_records.append(build_record(sc, v, idx, rng, None if hc == "clean" else hc))
            idx += 1

    rng.shuffle(seen_records)
    for i, rec in enumerate(seen_records):
        if i < 345:
            rec["split"] = "train"
        elif i < 420:
            rec["split"] = "val"
        else:
            rec["split"] = "test"
    records.extend(seen_records)

    # 5 strictly unseen variants: 24 docs each = 120 docs (ALL test only!)
    for v in UNSEEN_VARIANTS:
        for _ in range(24):
            sc = schema_list[idx % len(schema_list)]
            hc = rng.choice(hard_pool)
            rec = build_record(sc, v, idx, rng, None if hc == "clean" else hc)
            rec["split"] = "test"
            records.append(rec)
            idx += 1

    DATA_DIR.mkdir(parents=True, exist_ok=True)
    for split in ("train", "val", "test"):
        subset = [r for r in records if r["split"] == split]
        (DATA_DIR / f"{split}.jsonl").write_text("\n".join(json.dumps(r, ensure_ascii=False) for r in subset), encoding="utf-8")

    # Verify unseen variants never appear in train/val
    train_val_variants = {r["layout_variant"] for r in records if r["split"] in ("train", "val")}
    assert not (train_val_variants & set(UNSEEN_VARIANTS)), "Unseen variant leakage detected!"

    split_hashes = {}
    for split in ("train", "val", "test"):
        ids = sorted(str(r["id"]) for r in records if r["split"] == split)
        split_hashes[split] = {"count": len(ids), "sha256": sha256_text("\n".join(ids))}

    manifest = {
        "task": "DOC-AI-02",
        "seed": seed,
        "total_records": len(records),
        "schemas": list(SCHEMAS.keys()),
        "total_layout_variants": len(SEEN_VARIANTS) + len(UNSEEN_VARIANTS),
        "seen_variants": SEEN_VARIANTS,
        "unseen_test_variants": UNSEEN_VARIANTS,
        "unseen_test_count": sum(1 for r in records if r["is_unseen_variant"]),
        "unseen_leakage_checked": True,
        "splits": split_hashes,
    }
    write_json(ARTIFACTS_DIR / "manifest.json", manifest)
    write_json(ARTIFACTS_DIR / "split_hashes.json", split_hashes)
    return records, manifest


if __name__ == "__main__":
    _, mf = generate_dataset()
    print(f"DOC-AI-02 dataset ready: {mf['total_records']} docs, {mf['total_layout_variants']} variants, {mf['unseen_test_count']} unseen test -> {DATA_DIR}")
