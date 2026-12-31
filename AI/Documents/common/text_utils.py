"""Shared offline utilities for Documents AI (pure Python stdlib, zero network)."""

from __future__ import annotations

import hashlib
import json
import math
import random
import re
import unicodedata
from pathlib import Path
from typing import Dict, Iterable, List, Sequence, Tuple


TOKEN_RE = re.compile(r"[0-9a-zA-ZÀ-ỹĐđ_/-]+", re.UNICODE)
DATE_RE = re.compile(r"\b(\d{1,2})[./-](\d{1,2})[./-](\d{2,4})\b")
ISO_DATE_RE = re.compile(r"\b(\d{4})-(\d{2})-(\d{2})\b")
MONEY_RE = re.compile(
    r"(?:\b\d{1,3}(?:[.,]\d{3})+(?:[.,]\d{1,2})?\s*(?:vnd|vnđ|đ|usd|\$)?\b|\b\d+(?:[.,]\d+)?\s*(?:triệu|tr|tỷ|vnd|vnđ|đ|usd)\b)",
    re.IGNORECASE,
)


def strip_accents(text: str) -> str:
    text = text.replace("đ", "d").replace("Đ", "D")
    nfkd = unicodedata.normalize("NFKD", text)
    return "".join(ch for ch in nfkd if not unicodedata.combining(ch))


def normalize_text(text: str) -> str:
    lowered = text.lower().strip()
    lowered = re.sub(r"\s+", " ", lowered)
    return lowered


def word_tokens(text: str) -> List[str]:
    norm = normalize_text(text)
    toks = TOKEN_RE.findall(norm)
    folded = [strip_accents(t) for t in toks]
    return folded


def char_ngrams(text: str, n: int = 3, max_items: int = 180) -> List[str]:
    clean = strip_accents(normalize_text(text))
    clean = re.sub(r"[^a-z0-9 ]+", " ", clean)
    clean = re.sub(r"\s+", " ", clean).strip()
    if len(clean) < n:
        return []
    out: List[str] = []
    seen = set()
    for i in range(len(clean) - n + 1):
        g = clean[i : i + n]
        if g.strip() == "":
            continue
        if g not in seen:
            seen.add(g)
            out.append(f"c{n}:{g}")
            if len(out) >= max_items:
                break
    return out


def extract_layout_features(text: str, title: str = "", filename: str = "") -> Dict[str, float]:
    lines = [ln for ln in text.replace("\r\n", "\n").split("\n")]
    non_empty = [ln.strip() for ln in lines if ln.strip()]
    total_chars = max(1, len(text))
    line_count = len(non_empty)
    heading_count = sum(1 for ln in non_empty if ln.startswith("#") or (ln.isupper() and len(ln) > 4))
    table_rows = sum(1 for ln in non_empty if ln.count("|") >= 2 or "\t" in ln)
    bullet_rows = sum(1 for ln in non_empty if re.match(r"^[-*•\d]+[.)]?\s+", ln))
    date_hits = len(DATE_RE.findall(text)) + len(ISO_DATE_RE.findall(text))
    money_hits = len(MONEY_RE.findall(text))
    colon_rows = sum(1 for ln in non_empty if ":" in ln)
    digit_ratio = sum(1 for ch in text if ch.isdigit()) / total_chars
    noise_chars = sum(1 for ch in text if ch in "~`^\\§¤")
    ocr_noise_ratio = noise_chars / total_chars
    ext = Path(filename).suffix.lower().lstrip(".") if filename else ""

    return {
        "lay:line_count_norm": min(line_count / 30.0, 2.0),
        "lay:heading_ratio": min(heading_count / max(1, line_count), 1.0),
        "lay:table_ratio": min(table_rows / max(1, line_count), 1.0),
        "lay:bullet_ratio": min(bullet_rows / max(1, line_count), 1.0),
        "lay:date_density": min(date_hits / max(1, line_count), 2.0),
        "lay:money_density": min(money_hits / max(1, line_count), 2.0),
        "lay:colon_ratio": min(colon_rows / max(1, line_count), 1.0),
        "lay:digit_ratio": min(digit_ratio * 4.0, 2.0),
        "lay:ocr_noise_ratio": min(ocr_noise_ratio * 10.0, 2.0),
        "lay:has_title_code": 1.0 if re.search(r"[A-Z]{2,}-\d+", title) else 0.0,
        "lay:is_md": 1.0 if ext in ("md", "markdown") else 0.0,
        "lay:is_pdf": 1.0 if ext == "pdf" else 0.0,
        "lay:has_sig_word": 1.0 if re.search(r"(ky ten|dai dien|chu ky|ben a|ben b|signed)", strip_accents(text.lower())) else 0.0,
        "lay:has_vat_word": 1.0 if re.search(r"(vat|gtgt|hoa don|ma so thue|mst)", strip_accents(text.lower())) else 0.0,
        "lay:has_po_word": 1.0 if re.search(r"(don dat hang|purchase order|\bpo\b|ngay giao|giao hang)", strip_accents(text.lower())) else 0.0,
        "lay:has_meeting_word": 1.0 if re.search(r"(bien ban|chu tri|thu ky|tham du|cuoc hop)", strip_accents(text.lower())) else 0.0,
        "lay:has_hr_word": 1.0 if re.search(r"(nhan su|nghi phep|noi quy|quy che|luong thuong)", strip_accents(text.lower())) else 0.0,
        "lay:has_tech_word": 1.0 if re.search(r"(api|endpoint|kien truc|database|server|deployment|spec)", strip_accents(text.lower())) else 0.0,
        "lay:short_doc": 1.0 if len(text.strip()) < 90 else 0.0,
    }


def sha256_bytes(data: bytes) -> str:
    return hashlib.sha256(data).hexdigest()


def sha256_file(path: Path) -> str:
    h = hashlib.sha256()
    with path.open("rb") as f:
        for chunk in iter(lambda: f.read(65536), b""):
            h.update(chunk)
    return h.hexdigest()


def sha256_text(text: str) -> str:
    return sha256_bytes(text.encode("utf-8"))


def write_json(path: Path, data: object) -> None:
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_text(json.dumps(data, ensure_ascii=False, indent=2), encoding="utf-8")


def read_json(path: Path) -> object:
    return json.loads(path.read_text(encoding="utf-8"))


def softmax(logits: Sequence[float]) -> List[float]:
    if not logits:
        return []
    m = max(logits)
    exps = [math.exp(max(-50.0, min(50.0, x - m))) for x in logits]
    s = sum(exps) or 1.0
    return [e / s for e in exps]


def bootstrap_ci(
    values: Sequence[float],
    n_bootstrap: int = 300,
    seed: int = 42,
    alpha: float = 0.05,
) -> Dict[str, float]:
    if not values:
        return {"mean": 0.0, "lower": 0.0, "upper": 0.0}
    rng = random.Random(seed)
    n = len(values)
    mean = sum(values) / n
    if n == 1:
        return {"mean": round(mean, 4), "lower": round(mean, 4), "upper": round(mean, 4)}
    samples = []
    for _ in range(n_bootstrap):
        total = 0.0
        for _ in range(n):
            total += values[rng.randrange(n)]
        samples.append(total / n)
    samples.sort()
    lo_idx = max(0, int((alpha / 2.0) * len(samples)))
    hi_idx = min(len(samples) - 1, int((1.0 - alpha / 2.0) * len(samples)))
    return {
        "mean": round(mean, 4),
        "lower": round(samples[lo_idx], 4),
        "upper": round(samples[hi_idx], 4),
    }


def compute_ece(confidences: Sequence[float], correctness: Sequence[int], n_bins: int = 10) -> float:
    if not confidences:
        return 0.0
    total = len(confidences)
    ece = 0.0
    for b in range(n_bins):
        lo = b / n_bins
        hi = (b + 1) / n_bins
        idxs = [i for i, c in enumerate(confidences) if (lo <= c < hi) or (b == n_bins - 1 and c == 1.0)]
        if not idxs:
            continue
        avg_conf = sum(confidences[i] for i in idxs) / len(idxs)
        avg_acc = sum(correctness[i] for i in idxs) / len(idxs)
        ece += (len(idxs) / total) * abs(avg_acc - avg_conf)
    return round(ece, 4)


def macro_f1(y_true: Sequence[str], y_pred: Sequence[str], labels: Iterable[str]) -> Tuple[float, Dict[str, Dict[str, float]]]:
    per_class: Dict[str, Dict[str, float]] = {}
    f1s: List[float] = []
    for lbl in labels:
        tp = sum(1 for t, p in zip(y_true, y_pred) if t == lbl and p == lbl)
        fp = sum(1 for t, p in zip(y_true, y_pred) if t != lbl and p == lbl)
        fn = sum(1 for t, p in zip(y_true, y_pred) if t == lbl and p != lbl)
        prec = tp / (tp + fp) if (tp + fp) > 0 else 0.0
        rec = tp / (tp + fn) if (tp + fn) > 0 else 0.0
        f1 = (2 * prec * rec / (prec + rec)) if (prec + rec) > 0 else 0.0
        per_class[lbl] = {
            "precision": round(prec, 4),
            "recall": round(rec, 4),
            "f1": round(f1, 4),
            "support": tp + fn,
        }
        f1s.append(f1)
    macro = sum(f1s) / len(f1s) if f1s else 0.0
    return round(macro, 4), per_class


def parse_vi_date(raw: str) -> str | None:
    s = raw.strip()
    m_iso = ISO_DATE_RE.search(s)
    if m_iso:
        y, mo, d = int(m_iso.group(1)), int(m_iso.group(2)), int(m_iso.group(3))
        if 1 <= mo <= 12 and 1 <= d <= 31:
            return f"{y:04d}-{mo:02d}-{d:02d}"
    m = DATE_RE.search(s)
    if m:
        p1, p2, y = int(m.group(1)), int(m.group(2)), int(m.group(3))
        if y < 100:
            y += 2000
        # Vietnamese default DD/MM/YYYY; disambiguate when p1 <= 12 and p2 > 12.
        if p1 > 12 and 1 <= p2 <= 12:
            d, mo = p1, p2
        elif p2 > 12 and 1 <= p1 <= 12:
            d, mo = p2, p1
        else:
            d, mo = p1, p2
        if 1 <= mo <= 12 and 1 <= d <= 31:
            return f"{y:04d}-{mo:02d}-{d:02d}"
    return None


def parse_money(raw: str) -> Dict[str, object] | None:
    s = raw.strip()
    lower = s.lower()
    currency = "USD" if ("usd" in lower or "$" in lower) else "VND"
    m_unit = re.search(r"(\d+(?:[.,]\d+)?)\s*(tỷ|ty|triệu|trieu|tr)\b", lower)
    if m_unit:
        val = float(m_unit.group(1).replace(",", "."))
        mult = 1_000_000_000 if m_unit.group(2) in ("tỷ", "ty") else 1_000_000
        return {"amount": int(round(val * mult)), "currency": currency}
    digits = re.sub(r"[^0-9]", "", s)
    if not digits:
        return None
    return {"amount": int(digits), "currency": currency}
