"""Offline real-data validation, PII check, 2-annotator agreement & group-split pipeline for Documents AI.

Zero external network imports (pure Python stdlib).
Usage:
  python AI/Documents/ingest_real_data.py --input path/to/labeled.csv --out-dir AI/Documents/data/real_doc_ai_01
"""

from __future__ import annotations

import argparse
import csv
import hashlib
import json
import random
import re
import unicodedata
from collections import Counter
from pathlib import Path
from typing import Dict, List, Tuple

ALLOWED_CLASSES = {
    "invoice",
    "purchase_order",
    "contract",
    "meeting_minutes",
    "hr_policy",
    "technical_spec",
    "unknown",
}

EMAIL_RE = re.compile(r"[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}")
PHONE_RE = re.compile(r"\b(?:\+84|0)(?:3|5|7|8|9)\d{8}\b")
CCCD_RE = re.compile(r"\b\d{12}\b")


def norm_skeleton(text: str) -> str:
    s = text.replace("đ", "d").replace("Đ", "D").lower().strip()
    s = "".join(ch for ch in unicodedata.normalize("NFKD", s) if not unicodedata.combining(ch))
    s = re.sub(r"\s+", " ", s)
    s = re.sub(r"\d+", "<N>", s)
    return s


def cohens_kappa(y1: List[str], y2: List[str]) -> float:
    n = len(y1)
    if n == 0:
        return 0.0
    po = sum(1 for a, b in zip(y1, y2) if a == b) / n
    c1 = Counter(y1)
    c2 = Counter(y2)
    pe = sum((c1[k] / n) * (c2[k] / n) for k in set(c1) | set(c2))
    if abs(1.0 - pe) < 1e-9:
        return 1.0 if po == 1.0 else 0.0
    return round((po - pe) / (1.0 - pe), 4)


def detect_pii(text: str) -> List[str]:
    hits = []
    if EMAIL_RE.search(text):
        hits.append("email")
    if PHONE_RE.search(text):
        hits.append("phone_vn")
    if CCCD_RE.search(text):
        hits.append("possible_cccd_12d")
    return hits


def ingest(input_csv: Path, out_dir: Path, seed: int = 20261231) -> Dict[str, object]:
    rows: List[Dict[str, object]] = []
    pii_flagged = 0
    invalid_rows = 0
    a1, a2 = [], []
    seen_groups = set()

    with input_csv.open("r", encoding="utf-8-sig", newline="") as f:
        reader = csv.DictReader(f)
        for idx, r in enumerate(reader, start=1):
            text = (r.get("text") or "").strip()
            lbl1 = (r.get("annotator_1_label") or r.get("label") or "").strip()
            lbl2 = (r.get("annotator_2_label") or "").strip()
            final_lbl = (r.get("adjudicated_label") or lbl1).strip()
            if not text or final_lbl not in ALLOWED_CLASSES:
                invalid_rows += 1
                continue
            if lbl1 in ALLOWED_CLASSES and lbl2 in ALLOWED_CLASSES:
                a1.append(lbl1)
                a2.append(lbl2)
            pii = detect_pii(text)
            if pii:
                pii_flagged += 1
            skel = norm_skeleton(text[:400])
            gid = (r.get("group_id") or "").strip() or ("sk_" + hashlib.sha1(skel.encode("utf-8")).hexdigest()[:12])
            seen_groups.add(gid)
            rows.append({
                "id": (r.get("id") or f"real_{idx:05d}").strip(),
                "group_id": gid,
                "title": (r.get("title") or "").strip(),
                "filename": (r.get("filename") or f"real_{idx:05d}.txt").strip(),
                "text": text,
                "label": final_lbl,
                "source": (r.get("source") or "user_provided_anonymized").strip(),
                "license": (r.get("license") or "unverified").strip(),
                "pii_warnings": pii,
                "hard_case": "real_enterprise",
            })

    # Deduplicate exact normalized duplicates within same group before splitting
    deduped: List[Dict[str, object]] = []
    seen_hashes = set()
    for r in rows:
        h = hashlib.sha256(norm_skeleton(str(r["text"])).encode("utf-8")).hexdigest()
        if h in seen_hashes:
            continue
        seen_hashes.add(h)
        deduped.append(r)

    # Group-disjoint split (70/15/15)
    groups = sorted({str(r["group_id"]) for r in deduped})
    rng = random.Random(seed)
    rng.shuffle(groups)
    n_tr = int(len(groups) * 0.70)
    n_va = int(len(groups) * 0.15)
    tr_g = set(groups[:n_tr])
    va_g = set(groups[n_tr : n_tr + n_va])

    splits: Dict[str, List[Dict[str, object]]] = {"train": [], "val": [], "test": []}
    for r in deduped:
        gid = str(r["group_id"])
        sp = "train" if gid in tr_g else ("val" if gid in va_g else "test")
        r["split"] = sp
        splits[sp].append(r)

    out_dir.mkdir(parents=True, exist_ok=True)
    split_hashes = {}
    for sp, items in splits.items():
        p = out_dir / f"{sp}.jsonl"
        p.write_text("\n".join(json.dumps(x, ensure_ascii=False) for x in items), encoding="utf-8")
        split_hashes[sp] = {"count": len(items), "sha256": hashlib.sha256(p.read_bytes()).hexdigest()}

    manifest = {
        "task": "DOC-AI-01",
        "source_file": str(input_csv.name),
        "raw_rows_valid": len(rows),
        "invalid_rows_skipped": invalid_rows,
        "deduplicated_rows": len(deduped),
        "unique_groups": len(groups),
        "pii_warning_rows": pii_flagged,
        "double_annotated_count": len(a1),
        "cohens_kappa": cohens_kappa(a1, a2) if a1 else None,
        "class_distribution": dict(Counter(str(r["label"]) for r in deduped)),
        "splits": split_hashes,
        "data_01_ready": len(deduped) >= 500 and pii_flagged == 0 and (bool(a1) and cohens_kappa(a1, a2) >= 0.75),
    }
    (out_dir / "manifest.json").write_text(json.dumps(manifest, ensure_ascii=False, indent=2), encoding="utf-8")
    return manifest


def main() -> None:
    parser = argparse.ArgumentParser(description="Validate & split real anonymized Documents AI data.")
    parser.add_argument("--input", required=True, type=Path, help="Input UTF-8 CSV file")
    parser.add_argument("--out-dir", required=True, type=Path, help="Output directory for JSONL splits")
    parser.add_argument("--seed", type=int, default=20261231)
    args = parser.parse_args()
    mf = ingest(args.input, args.out_dir, args.seed)
    print(json.dumps(mf, ensure_ascii=False, indent=2))


if __name__ == "__main__":
    main()
