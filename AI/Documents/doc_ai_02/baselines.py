"""Two baselines for DOC-AI-02: Pure Regex/Template & Frozen Lexical Similarity."""

from __future__ import annotations

import re
from typing import Dict, List, Tuple

from common.text_utils import parse_money, parse_vi_date, strip_accents
from doc_ai_02.dataset import SCHEMAS


STRICT_REGEX: Dict[str, List[str]] = {
    "invoice_number": [r"^số hóa đơn:\s*(.+)$"],
    "issue_date": [r"^ngày lập:\s*(.+)$"],
    "vendor_name": [r"^nhà cung cấp:\s*(.+)$"],
    "total_amount": [r"^tổng tiền:\s*(.+)$"],
    "tax_code": [r"^mã số thuế:\s*(.+)$"],
    "contract_number": [r"^số hợp đồng:\s*(.+)$"],
    "effective_date": [r"^ngày hiệu lực:\s*(.+)$"],
    "expiry_date": [r"^ngày hết hạn:\s*(.+)$"],
    "contract_value": [r"^giá trị hợp đồng:\s*(.+)$"],
    "minutes_code": [r"^mã biên bản:\s*(.+)$"],
    "meeting_date": [r"^ngày họp:\s*(.+)$"],
    "chairperson": [r"^chủ trì:\s*(.+)$"],
    "department": [r"^phòng ban:\s*(.+)$"],
}


def normalize_field_value(raw: str, ftype: str) -> object:
    s = raw.strip()
    if ftype == "date":
        return parse_vi_date(s) or s
    if ftype == "money":
        return parse_money(s) or {"amount": 0, "currency": "VND"}
    if ftype == "list":
        return [part.strip() for part in re.split(r"[,;]", s) if part.strip()]
    return s


def predict_regex_baseline(text: str, schema_code: str) -> Dict[str, Dict[str, object]]:
    lines = text.replace("\r\n", "\n").split("\n")
    out: Dict[str, Dict[str, object]] = {}
    for spec in SCHEMAS.get(schema_code, []):
        fkey, ftype = spec["key"], spec["type"]
        found = None
        src_line = None
        for idx, ln in enumerate(lines, start=1):
            for pat in STRICT_REGEX.get(fkey, []):
                m = re.match(pat, ln.strip(), re.IGNORECASE)
                if m:
                    found = normalize_field_value(m.group(1), ftype)
                    src_line = idx
                    break
            if found is not None:
                break
        if found is None:
            out[fkey] = {"value": None, "type": "absent", "line": None, "confidence": 0.45}
        else:
            out[fkey] = {"value": found, "type": ftype, "line": src_line, "confidence": 0.72}
    return out


FROZEN_KEYWORDS: Dict[str, List[str]] = {
    "invoice_number": ["hoa don", "inv", "invoice"],
    "issue_date": ["ngay", "date", "lap"],
    "vendor_name": ["nha cung cap", "vendor", "ban"],
    "total_amount": ["tong", "tien", "amount", "total"],
    "tax_code": ["mst", "thue", "tax"],
    "line_items": ["|"],
    "contract_number": ["hop dong", "contract"],
    "effective_date": ["hieu luc", "effective"],
    "expiry_date": ["het han", "expiry"],
    "contract_value": ["gia tri", "value"],
    "signatories": ["ben a", "ben b", "ky"],
    "minutes_code": ["bien ban", "minutes"],
    "meeting_date": ["ngay hop", "meeting"],
    "chairperson": ["chu tri", "chair"],
    "department": ["phong ban", "department"],
    "attendees": ["tham du", "attendees"],
    "decisions": ["ket luan", "quyet dinh"],
}


def predict_frozen_lexical_baseline(text: str, schema_code: str) -> Dict[str, Dict[str, object]]:
    lines = text.replace("\r\n", "\n").split("\n")
    out: Dict[str, Dict[str, object]] = {}
    for spec in SCHEMAS.get(schema_code, []):
        fkey, ftype = spec["key"], spec["type"]
        kws = FROZEN_KEYWORDS.get(fkey, [])
        vals = []
        src_line = None
        for idx, ln in enumerate(lines, start=1):
            stripped = ln.strip()
            if not stripped or stripped.startswith("#"):
                continue
            key_part = stripped.split(":", 1)[0] if ":" in stripped else stripped.split("=", 1)[0]
            norm_key = strip_accents(key_part.lower())
            if any(kw in norm_key for kw in kws):
                val_part = stripped.split(":", 1)[1].strip() if ":" in stripped else (stripped.split("=", 1)[1].strip() if "=" in stripped else stripped)
                if src_line is None:
                    src_line = idx
                vals.append(val_part)
                if ftype != "list":
                    break
        if not vals:
            out[fkey] = {"value": None, "type": "absent", "line": None, "confidence": 0.40}
        elif ftype == "list":
            parsed: List[str] = []
            for v in vals:
                if v.startswith("|"):
                    parts = [p.strip() for p in v.strip("|").split("|") if p.strip()]
                    if parts:
                        parsed.append(parts[0])
                else:
                    parsed.extend([p.strip() for p in re.split(r"[,;]", v) if p.strip()])
            out[fkey] = {"value": parsed, "type": "list", "line": src_line, "confidence": 0.62}
        else:
            out[fkey] = {"value": normalize_field_value(vals[0], ftype), "type": ftype, "line": src_line, "confidence": 0.65}
    return out
