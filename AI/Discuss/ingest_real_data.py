"""Offline real-data validation, PII check, 2-annotator agreement & thread-grouped split for Discuss AI.

Zero external network imports (pure Python stdlib).
Usage:
  python AI/Discuss/ingest_real_data.py --task DSC-AI-01 --input path/to/labeled.csv --out-dir AI/Discuss/data/real_dsc_ai_01
"""

from __future__ import annotations

import argparse
import csv
import hashlib
import json
import random
import re
from collections import Counter, defaultdict
from pathlib import Path
from typing import Dict, List

ALLOWED = {
    "DSC-AI-01": {"decision", "disagreement", "revision", "context", "noise"},
    "DSC-AI-02": {"none", "proposed", "agreed", "cancelled", "completed"},
}
EMAIL_RE = re.compile(r"[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}")
PHONE_RE = re.compile(r"\b(?:\+84|0)(?:3|5|7|8|9)\d{8}\b")
CCCD_RE = re.compile(r"\b\d{12}\b")


def cohens_kappa(y1: List[str], y2: List[str]) -> float:
    n = len(y1)
    if n == 0:
        return 0.0
    po = sum(1 for a, b in zip(y1, y2) if a == b) / n
    c1, c2 = Counter(y1), Counter(y2)
    pe = sum((c1[k] / n) * (c2[k] / n) for k in set(c1) | set(c2))
    return 1.0 if abs(1.0 - pe) < 1e-9 else round((po - pe) / (1.0 - pe), 4)


def detect_pii(text: str) -> List[str]:
    hits = []
    if EMAIL_RE.search(text):
        hits.append("email")
    if PHONE_RE.search(text):
        hits.append("phone_vn")
    if CCCD_RE.search(text):
        hits.append("possible_cccd_12d")
    return hits


def ingest(task: str, input_csv: Path, out_dir: Path, seed: int = 20261231) -> Dict[str, object]:
    classes = ALLOWED[task]
    threads: Dict[str, List[Dict[str, object]]] = defaultdict(list)
    a1, a2 = [], []
    pii_rows = 0
    invalid = 0

    with input_csv.open("r", encoding="utf-8-sig", newline="") as f:
        reader = csv.DictReader(f)
        for idx, r in enumerate(reader, start=1):
            tid = (r.get("thread_id") or f"th_{idx}").strip()
            body = (r.get("body") or "").strip()
            lbl1 = (r.get("annotator_1_label") or r.get("label") or "").strip()
            lbl2 = (r.get("annotator_2_label") or "").strip()
            final = (r.get("adjudicated_label") or lbl1).strip()
            if not body or final not in classes:
                invalid += 1
                continue
            if lbl1 in classes and lbl2 in classes:
                a1.append(lbl1)
                a2.append(lbl2)
            pii = detect_pii(body)
            if pii:
                pii_rows += 1
            threads[tid].append({
                "id": int(r.get("message_id") or idx),
                "author_id": int(r.get("author_id") or 1),
                "body": body,
                "sent_at": (r.get("sent_at") or "").strip(),
                "reply_to_id": int(r["reply_to_id"]) if (r.get("reply_to_id") or "").strip().isdigit() else None,
                "label": final,
                "pii_warnings": pii,
            })

    tids = sorted(threads.keys())
    rng = random.Random(seed)
    rng.shuffle(tids)
    n_tr = int(len(tids) * 0.70)
    n_va = int(len(tids) * 0.15)
    splits_map = {
        "train": tids[:n_tr],
        "val": tids[n_tr : n_tr + n_va],
        "test": tids[n_tr + n_va :],
    }

    out_dir.mkdir(parents=True, exist_ok=True)
    split_hashes = {}
    for sp, ids in splits_map.items():
        data = [{"thread_id": tid, "group_id": tid, "slice": "real_enterprise", "messages": threads[tid]} for tid in ids]
        p = out_dir / f"{sp}.json"
        p.write_text(json.dumps(data, ensure_ascii=False, indent=2), encoding="utf-8")
        split_hashes[sp] = {"threads": len(ids), "messages": sum(len(x["messages"]) for x in data), "sha256": hashlib.sha256(p.read_bytes()).hexdigest()}

    manifest = {
        "task_code": task,
        "source_file": str(input_csv.name),
        "total_threads": len(tids),
        "invalid_rows_skipped": invalid,
        "pii_warning_rows": pii_rows,
        "double_annotated_messages": len(a1),
        "cohens_kappa": cohens_kappa(a1, a2) if a1 else None,
        "splits": split_hashes,
        "data_01_ready": len(tids) >= 500 and pii_rows == 0 and (bool(a1) and cohens_kappa(a1, a2) >= 0.75),
    }
    (out_dir / "manifest.json").write_text(json.dumps(manifest, ensure_ascii=False, indent=2), encoding="utf-8")
    return manifest


def main() -> None:
    parser = argparse.ArgumentParser(description="Validate & split real anonymized Discuss AI data.")
    parser.add_argument("--task", required=True, choices=["DSC-AI-01", "DSC-AI-02"])
    parser.add_argument("--input", required=True, type=Path)
    parser.add_argument("--out-dir", required=True, type=Path)
    parser.add_argument("--seed", type=int, default=20261231)
    args = parser.parse_args()
    print(json.dumps(ingest(args.task, args.input, args.out_dir, args.seed), ensure_ascii=False, indent=2))


if __name__ == "__main__":
    main()
