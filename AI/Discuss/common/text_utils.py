"""Shared offline Vietnamese/English NLP utilities for Discuss AI (DSC-AI-01 & DSC-AI-02).

Pure Python standard library — zero network calls, zero third-party dependencies.
"""

from __future__ import annotations

import hashlib
import json
import math
import random
import re
import unicodedata
from datetime import datetime, timedelta, timezone
from pathlib import Path
from typing import Dict, Iterable, List, Optional, Sequence, Tuple

VN_TZ = timezone(timedelta(hours=7))

STOPWORDS = frozenset({
    "la", "va", "cac", "co", "da", "de", "cua", "thi", "cho", "voi",
    "minh", "ban", "nhe", "a", "oi", "di", "na", "nha", "the", "this",
    "that", "is", "are", "and", "or", "in", "on", "to", "for", "of",
})

CHAT_ABBREV = {
    "ko": "khong", "k": "khong", "hok": "khong", "hong": "khong",
    "dc": "duoc", "dk": "duoc", "đc": "duoc",
    "mk": "minh", "mik": "minh", "m": "minh",
    "mn": "moi nguoi", "mng": "moi nguoi", "ae": "anh em",
    "ntn": "nhu the nao", "j": "gi", "r": "roi", "okie": "ok",
    "oke": "ok", "tks": "cam on", "thx": "cam on", "dl": "deadline",
}


def normalize_chat_abbrevs(text: str) -> str:
    norm = strip_accents(normalize_text(text))
    toks = re.findall(r"[\w]+|[?!.:)]+", norm)
    expanded = [CHAT_ABBREV.get(t, t) for t in toks]
    return " ".join(expanded)

WEEKDAY_MAP = {
    "thu hai": 0, "thu 2": 0, "t2": 0,
    "thu ba": 1, "thu 3": 1, "t3": 1,
    "thu tu": 2, "thu 4": 2, "t4": 2,
    "thu nam": 3, "thu 5": 3, "t5": 3,
    "thu sau": 4, "thu 6": 4, "t6": 4,
    "thu bay": 5, "thu 7": 5, "t7": 5,
    "chu nhat": 6, "cn": 6,
}


def strip_accents(text: str) -> str:
    text = text.replace("đ", "d").replace("Đ", "D")
    nfkd = unicodedata.normalize("NFKD", text)
    return "".join(ch for ch in nfkd if not unicodedata.combining(ch))


def normalize_text(text: str) -> str:
    return re.sub(r"\s+", " ", (text or "").strip().lower())


def tokenize(text: str, keep_accents: bool = False) -> List[str]:
    norm = normalize_text(text)
    if not keep_accents:
        norm = strip_accents(norm)
    return [tok for tok in re.findall(r"[\w]+", norm) if tok]


def content_tokens(text: str) -> List[str]:
    return [t for t in tokenize(text, keep_accents=False) if t not in STOPWORDS and len(t) > 1]


def bigrams(tokens: Sequence[str]) -> List[str]:
    return [f"{tokens[i]}_{tokens[i + 1]}" for i in range(len(tokens) - 1)]


def char_ngrams(text: str, low: int = 3, high: int = 4, limit: int = 120) -> List[str]:
    clean = re.sub(r"\s+", " ", strip_accents(normalize_text(text)))
    grams: List[str] = []
    for n in range(low, high + 1):
        if len(clean) < n:
            continue
        for i in range(0, min(len(clean) - n + 1, limit)):
            grams.append(clean[i : i + n])
    return grams[:limit]


def sha256_text(text: str) -> str:
    return hashlib.sha256(text.encode("utf-8")).hexdigest()


def sha256_file(path: Path) -> str:
    h = hashlib.sha256()
    with path.open("rb") as f:
        while True:
            chunk = f.read(65536)
            if not chunk:
                break
            h.update(chunk)
    return h.hexdigest()


def write_json(path: Path, data: object) -> None:
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_text(json.dumps(data, ensure_ascii=False, indent=2), encoding="utf-8")


def read_json(path: Path):
    return json.loads(path.read_text(encoding="utf-8"))


def l2_normalize(feats: Dict[str, float]) -> Dict[str, float]:
    norm_sq = sum(v * v for v in feats.values())
    if norm_sq <= 1e-12:
        return dict(feats)
    inv = 1.0 / math.sqrt(norm_sq)
    return {k: v * inv for k, v in feats.items()}


def softmax(logits: Sequence[float], temperature: float = 1.0) -> List[float]:
    t = max(0.05, float(temperature))
    scaled = [x / t for x in logits]
    m = max(scaled)
    exps = [math.exp(x - m) for x in scaled]
    s = sum(exps) or 1.0
    return [e / s for e in exps]


def macro_f1(y_true: Sequence[str], y_pred: Sequence[str], labels: Sequence[str]) -> float:
    scores = []
    for lbl in labels:
        tp = sum(1 for a, b in zip(y_true, y_pred) if a == lbl and b == lbl)
        fp = sum(1 for a, b in zip(y_true, y_pred) if a != lbl and b == lbl)
        fn = sum(1 for a, b in zip(y_true, y_pred) if a == lbl and b != lbl)
        denom = 2 * tp + fp + fn
        scores.append((2.0 * tp / denom) if denom > 0 else 0.0)
    return round(sum(scores) / max(1, len(scores)), 4)


def per_class_f1(y_true: Sequence[str], y_pred: Sequence[str], labels: Sequence[str]) -> Dict[str, float]:
    out: Dict[str, float] = {}
    for lbl in labels:
        tp = sum(1 for a, b in zip(y_true, y_pred) if a == lbl and b == lbl)
        fp = sum(1 for a, b in zip(y_true, y_pred) if a != lbl and b == lbl)
        fn = sum(1 for a, b in zip(y_true, y_pred) if a == lbl and b != lbl)
        denom = 2 * tp + fp + fn
        out[lbl] = round((2.0 * tp / denom) if denom > 0 else 0.0, 4)
    return out


def compute_ece(probs: Sequence[float], corrects: Sequence[int], bins: int = 10) -> float:
    n = len(probs)
    if n == 0:
        return 0.0
    ece = 0.0
    for b in range(bins):
        lo = b / bins
        hi = (b + 1) / bins
        idxs = [i for i, p in enumerate(probs) if (lo <= p < hi) or (b == bins - 1 and p == 1.0)]
        if not idxs:
            continue
        avg_p = sum(probs[i] for i in idxs) / len(idxs)
        avg_c = sum(corrects[i] for i in idxs) / len(idxs)
        ece += (len(idxs) / n) * abs(avg_p - avg_c)
    return round(ece, 4)


def bootstrap_ci(values: Sequence[float], n_boot: int = 400, seed: int = 20261231) -> Tuple[float, float]:
    if not values:
        return (0.0, 0.0)
    rng = random.Random(seed)
    n = len(values)
    means = []
    for _ in range(n_boot):
        sample = [values[rng.randrange(n)] for _ in range(n)]
        means.append(sum(sample) / n)
    means.sort()
    lo = means[int(0.025 * (n_boot - 1))]
    hi = means[int(0.975 * (n_boot - 1))]
    return (round(lo, 4), round(hi, 4))


def parse_reference_dt(raw: Optional[str]) -> datetime:
    if raw:
        try:
            iso = raw.replace("Z", "+00:00")
            dt = datetime.fromisoformat(iso)
            return dt.astimezone(VN_TZ) if dt.tzinfo else dt.replace(tzinfo=VN_TZ)
        except ValueError:
            pass
    return datetime.now(VN_TZ)


def extract_time_of_day(norm_text: str) -> Tuple[int, int]:
    m = re.search(r"\b(\d{1,2})\s*(?:h|:|gio)\s*(\d{1,2})?\s*(sang|chieu|toi|trua)?\b", norm_text)
    if not m:
        return (17, 0)
    hour = int(m.group(1))
    minute = int(m.group(2) or 0)
    period = m.group(3) or ""
    if period in ("chieu", "toi") and hour < 12:
        hour += 12
    elif period == "sang" and hour == 12:
        hour = 0
    hour = max(0, min(23, hour))
    minute = max(0, min(59, minute))
    return (hour, minute)


def parse_vi_due_at(text: str, sent_at: Optional[str] = None) -> Optional[str]:
    """Normalize Vietnamese relative/absolute deadlines to Asia/Ho_Chi_Minh ISO-like string."""
    ref = parse_reference_dt(sent_at)
    norm = strip_accents(normalize_text(text))
    hour, minute = extract_time_of_day(norm)

    # Absolute dd/mm/yyyy or dd/mm
    m_abs = re.search(r"\b(\d{1,2})[/-](\d{1,2})(?:[/-](\d{4}))?\b", norm)
    if m_abs:
        day = int(m_abs.group(1))
        month = int(m_abs.group(2))
        year = int(m_abs.group(3) or ref.year)
        try:
            dt = datetime(year, month, day, hour, minute, 0, tzinfo=VN_TZ)
            return dt.strftime("%Y-%m-%d %H:%M:00")
        except ValueError:
            return None

    if "ngay mai" in norm or re.search(r"\bmai\b", norm):
        dt = (ref + timedelta(days=1)).replace(hour=hour, minute=minute, second=0, microsecond=0)
        return dt.strftime("%Y-%m-%d %H:%M:00")

    if "hom nay" in norm or "cuoi ngay" in norm or re.search(r"\bchieu nay\b|\bsang nay\b|\btoi nay\b", norm):
        dt = ref.replace(hour=hour, minute=minute, second=0, microsecond=0)
        return dt.strftime("%Y-%m-%d %H:%M:00")

    if "ngay kia" in norm or "mot" in norm and "ngay" in norm:
        dt = (ref + timedelta(days=2)).replace(hour=hour, minute=minute, second=0, microsecond=0)
        return dt.strftime("%Y-%m-%d %H:%M:00")

    if "tuan sau" in norm or "tuan toi" in norm:
        dt = (ref + timedelta(days=7)).replace(hour=hour, minute=minute, second=0, microsecond=0)
        return dt.strftime("%Y-%m-%d %H:%M:00")

    for phrase, target_wd in WEEKDAY_MAP.items():
        if re.search(rf"\b{re.escape(phrase)}\b", norm):
            delta = (target_wd - ref.weekday()) % 7
            if delta == 0:
                delta = 7
            dt = (ref + timedelta(days=delta)).replace(hour=hour, minute=minute, second=0, microsecond=0)
            return dt.strftime("%Y-%m-%d %H:%M:00")

    return None


def split_groups(groups: Iterable[str], seed: int = 20261231) -> Tuple[set, set, set]:
    unique = sorted(set(groups))
    rng = random.Random(seed)
    rng.shuffle(unique)
    n = len(unique)
    n_train = int(0.70 * n)
    n_val = int(0.15 * n)
    return set(unique[:n_train]), set(unique[n_train : n_train + n_val]), set(unique[n_train + n_val :])
