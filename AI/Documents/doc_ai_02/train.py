"""Train Schema-Conditioned Averaged Perceptron Line/Span Extractor for DOC-AI-02."""

from __future__ import annotations

import json
import random
import re
import sys
from collections import defaultdict
from pathlib import Path
from typing import Dict, List, Sequence, Tuple

ROOT = Path(__file__).resolve().parents[1]
if str(ROOT) not in sys.path:
    sys.path.insert(0, str(ROOT))

from common.text_utils import (  # noqa: E402
    DATE_RE,
    ISO_DATE_RE,
    MONEY_RE,
    parse_money,
    parse_vi_date,
    sha256_file,
    softmax,
    strip_accents,
    word_tokens,
    write_json,
)
from doc_ai_02.dataset import DATA_DIR, SCHEMAS, generate_dataset  # noqa: E402

CKPT_DIR = ROOT / "checkpoints" / "doc_ai_02"
ARTIFACTS_DIR = Path(__file__).resolve().parent / "artifacts"

ALL_LABELS = sorted({"O"} | {f["key"] for fields in SCHEMAS.values() for f in fields})


def split_key_value(line: str) -> Tuple[str, str, str]:
    s = line.strip()
    if s.startswith("|") and s.count("|") >= 2:
        return "", s, "|"
    for sep in ("=>", ":", "="):
        if sep in s:
            left, right = s.split(sep, 1)
            return left.strip(), right.strip(), sep
    return "", s, ""


def line_features(
    line: str,
    schema_code: str,
    line_idx: int,
    total_lines: int,
    use_schema_cond: bool = True,
    use_layout_pos: bool = True,
) -> Dict[str, float]:
    feats: Dict[str, float] = {"bias": 1.0}
    left, right, sep = split_key_value(line)
    norm_left = strip_accents(left.lower())
    norm_left_clean = re.sub(r"[\[\]»()]+", " ", norm_left)
    norm_left_clean = re.sub(r"\s+", " ", norm_left_clean).strip()

    left_toks = word_tokens(norm_left_clean)
    prefix = f"sc:{schema_code}:" if use_schema_cond else ""
    for t in left_toks:
        if use_schema_cond:
            feats[f"{prefix}lk:{t}"] = 2.0
        else:
            feats[f"lk:{t}"] = 1.4
    for i in range(len(left_toks) - 1):
        if use_schema_cond:
            feats[f"{prefix}lbg:{left_toks[i]}_{left_toks[i+1]}"] = 2.4
        else:
            feats[f"lbg:{left_toks[i]}_{left_toks[i+1]}"] = 1.6

    # Character trigrams on cleaned key (robust to unseen synonyms/wrappers)
    k_flat = norm_left_clean.replace(" ", "_")
    for i in range(len(k_flat) - 2):
        feats[f"{prefix}lc3:{k_flat[i:i+3]}"] = 0.55

    # Value-side shape cues (generalized across document code formats & unseen label wordings!)
    if re.search(r"\b[A-Z]{2,5}-(?:\d{4}-)?\d{2,6}\b", right):
        feats[f"{prefix}vp:doc_code"] = 2.0
    if re.search(r"\b(?:INV|HD)-(?:\d{4}-)?\d+\b", right):
        feats[f"{prefix}vp:inv_code"] = 1.6
    if re.search(r"\b(?:HD|HDKT|AG|CT)-(?:\d{4}-)?\d+\b", right):
        feats[f"{prefix}vp:hd_code"] = 1.6
    if re.search(r"\b(?:BB|MM)-(?:\d{4}-)?\d+\b", right):
        feats[f"{prefix}vp:bb_code"] = 1.8
    if re.search(r"^0\d{9}$", right.replace(" ", "")):
        feats[f"{prefix}vp:tax_code"] = 2.4
    if DATE_RE.search(right) or ISO_DATE_RE.search(right):
        feats[f"{prefix}vp:is_date"] = 1.8
    if MONEY_RE.search(right):
        feats[f"{prefix}vp:is_money"] = 1.8
    if sep == "|":
        feats[f"{prefix}vp:is_table_row"] = 2.5
    if line.strip().startswith("#"):
        feats["vp:is_heading"] = 2.2
    if "," in right and len(right.split(",")) >= 2 and not MONEY_RE.search(right):
        feats[f"{prefix}vp:comma_list"] = 1.3
    if re.search(r"luu y|parser|#ref!|khong thay the ban goc|noi bo erp\.core", strip_accents(line.lower())):
        feats["vp:is_note"] = 3.2
    if re.search(r"\b(cong ty|cty)\b", strip_accents(right.lower())):
        feats[f"{prefix}vp:is_company"] = 1.6

    if use_layout_pos:
        rel = line_idx / max(1, total_lines - 1)
        bucket = "top" if rel < 0.3 else ("mid" if rel < 0.7 else "bot")
        feats[f"{prefix}pos:{bucket}"] = 0.7
        if sep in ("=>", ":", "="):
            feats["has_kv_sep"] = 0.9

    return feats


def load_split(name: str) -> List[Dict[str, object]]:
    p = DATA_DIR / f"{name}.jsonl"
    if not p.exists():
        generate_dataset()
    return [json.loads(ln) for ln in p.read_text(encoding="utf-8").splitlines() if ln.strip()]


def train_perceptron(
    train_records: Sequence[Dict[str, object]],
    epochs: int = 8,
    seed: int = 42,
    use_schema_cond: bool = True,
    use_layout_pos: bool = True,
) -> Dict[str, object]:
    rng = random.Random(seed)
    examples = []
    for rec in train_records:
        sc = str(rec["schema_code"])
        lines = list(rec["lines"])
        labels = list(rec["line_labels"])
        total = len(lines)
        for idx, (ln, lbl) in enumerate(zip(lines, labels)):
            feats = line_features(ln, sc, idx, total, use_schema_cond=use_schema_cond, use_layout_pos=use_layout_pos)
            examples.append((feats, sc, str(lbl)))

    weights: Dict[str, Dict[str, float]] = {lbl: defaultdict(float) for lbl in ALL_LABELS}
    totals: Dict[str, Dict[str, float]] = {lbl: defaultdict(float) for lbl in ALL_LABELS}
    step = 1
    history = []

    for epoch in range(1, epochs + 1):
        rng.shuffle(examples)
        mistakes = 0
        for feats, sc, gold in examples:
            allowed = ["O"] + [f["key"] for f in SCHEMAS[sc]]
            best_lbl = allowed[0]
            best_score = -1e18
            for cand in allowed:
                w = weights[cand]
                score = sum(w.get(fk, 0.0) * fv for fk, fv in feats.items())
                if score > best_score:
                    best_score = score
                    best_lbl = cand
            if best_lbl != gold:
                mistakes += 1
                for fk, fv in feats.items():
                    weights[gold][fk] += fv
                    weights[best_lbl][fk] -= fv
                    totals[gold][fk] += step * fv
                    totals[best_lbl][fk] -= step * fv
            step += 1
        acc = 1.0 - (mistakes / max(1, len(examples)))
        history.append({"epoch": epoch, "train_line_acc": round(acc, 4), "mistakes": mistakes})

    # Compute averaged weights and serialize compactly
    avg_weights: Dict[str, Dict[str, float]] = {}
    for lbl in ALL_LABELS:
        row: Dict[str, float] = {}
        for fk, wv in weights[lbl].items():
            aw = wv - (totals[lbl].get(fk, 0.0) / max(1, step))
            if abs(aw) >= 0.01:
                row[fk] = round(aw, 5)
        avg_weights[lbl] = row

    return {
        "model_version": "doc-ai-02-schema-perceptron-v1.0",
        "labels": ALL_LABELS,
        "use_schema_cond": use_schema_cond,
        "use_layout_pos": use_layout_pos,
        "weights": avg_weights,
        "train_config": {"epochs": epochs, "seed": seed},
        "train_history": history,
    }


def extract_with_model(
    text: str,
    schema_code: str,
    ckpt: Dict[str, object],
    min_conf_override: float | None = None,
) -> Tuple[Dict[str, Dict[str, object]], List[Dict[str, object]]]:
    lines = text.replace("\r\n", "\n").split("\n")
    schema_fields = SCHEMAS.get(schema_code, [])
    if not schema_fields:
        return {}, [{"error": f"Unknown schema_code '{schema_code}'"}]

    allowed = ["O"] + [f["key"] for f in schema_fields]
    weights = ckpt["weights"]
    use_sc = bool(ckpt["use_schema_cond"])
    use_pos = bool(ckpt["use_layout_pos"])
    min_conf = min_conf_override if min_conf_override is not None else float(
        (ckpt.get("schema_thresholds") or {}).get(schema_code, ckpt.get("min_conf", 0.45))
    )

    collected: Dict[str, List[Tuple[int, str, float, str]]] = defaultdict(list)
    total = len(lines)
    for idx, ln in enumerate(lines):
        if not ln.strip():
            continue
        feats = line_features(ln, schema_code, idx, total, use_schema_cond=use_sc, use_layout_pos=use_pos)
        scores = []
        for cand in allowed:
            w = weights.get(cand, {})
            scores.append(sum(w.get(fk, 0.0) * fv for fk, fv in feats.items()))
        probs = softmax([s / 1.5 for s in scores])
        best_i = max(range(len(allowed)), key=lambda i: probs[i])
        pred_lbl = allowed[best_i]
        conf = round(probs[best_i], 4)
        if pred_lbl != "O" and conf >= min_conf:
            _, right, sep = split_key_value(ln)
            collected[pred_lbl].append((idx + 1, right, conf, sep))

    out: Dict[str, Dict[str, object]] = {}
    schema_errors: List[Dict[str, object]] = []
    for spec in schema_fields:
        fkey, ftype, req = spec["key"], spec["type"], spec["required"]
        hits = collected.get(fkey, [])
        if not hits:
            out[fkey] = {"value": None, "type": "absent", "line": None, "confidence": 0.85}
            if req:
                schema_errors.append({"field": fkey, "code": "missing_required_field"})
            continue

        avg_conf = round(sum(h[2] for h in hits) / len(hits), 4)
        first_line = hits[0][0]
        if ftype == "list":
            items: List[str] = []
            for _, right, _, sep in hits:
                if sep == "|":
                    parts = [p.strip() for p in right.strip("|").split("|") if p.strip()]
                    if parts:
                        items.append(parts[0])
                elif "," in right and len(hits) == 1:
                    items.extend([p.strip() for p in right.split(",") if p.strip()])
                else:
                    items.append(right.strip())
            out[fkey] = {"value": items, "type": "list", "line": first_line, "confidence": avg_conf}
        elif ftype == "date":
            best = max(hits, key=lambda h: h[2])
            parsed = parse_vi_date(best[1])
            if parsed is None:
                out[fkey] = {"value": None, "type": "absent", "line": best[0], "confidence": 0.30}
                schema_errors.append({"field": fkey, "code": "invalid_date_format"})
            else:
                out[fkey] = {"value": parsed, "type": "date", "line": best[0], "confidence": best[2]}
        elif ftype == "money":
            best = max(hits, key=lambda h: h[2])
            parsed = parse_money(best[1])
            if parsed is None:
                out[fkey] = {"value": None, "type": "absent", "line": best[0], "confidence": 0.30}
                schema_errors.append({"field": fkey, "code": "invalid_money_format"})
            else:
                out[fkey] = {"value": parsed, "type": "money", "line": best[0], "confidence": best[2]}
        else:
            best = max(hits, key=lambda h: h[2])
            out[fkey] = {"value": best[1].strip(), "type": "string", "line": best[0], "confidence": best[2]}

    return out, schema_errors


def tune_schema_thresholds(ckpt: Dict[str, object], val_records: Sequence[Dict[str, object]]) -> Dict[str, float]:
    thresholds: Dict[str, float] = {}
    for sc in SCHEMAS:
        sub = [r for r in val_records if r["schema_code"] == sc]
        if not sub:
            thresholds[sc] = 0.45
            continue
        best_th = 0.45
        best_score = -1.0
        for th in [0.35, 0.45, 0.55, 0.65, 0.72, 0.80]:
            tp = fp = fn = abs_ok = abs_tot = 0
            for r in sub:
                pred, _ = extract_with_model(str(r["text"]), sc, ckpt, min_conf_override=th)
                gold = r["gold_fields"]
                for fkey, g_entry in gold.items():
                    p_entry = pred.get(fkey, {"value": None, "type": "absent"})
                    if g_entry["type"] == "absent":
                        abs_tot += 1
                        if p_entry.get("type") == "absent" or p_entry.get("value") is None:
                            abs_ok += 1
                        else:
                            fp += 1
                    else:
                        if g_entry.get("value") == p_entry.get("value"):
                            tp += 1
                        elif p_entry.get("type") == "absent" or p_entry.get("value") is None:
                            fn += 1
                        else:
                            fp += 1
                            fn += 1
            prec = tp / max(1, tp + fp)
            rec = tp / max(1, tp + fn)
            f1 = 2 * prec * rec / max(1e-9, prec + rec)
            abs_acc = abs_ok / max(1, abs_tot)
            score = f1 + 0.15 * abs_acc
            if score > best_score:
                best_score = score
                best_th = th
        thresholds[sc] = best_th
    return thresholds


def main() -> None:
    if not (DATA_DIR / "train.jsonl").exists():
        generate_dataset()
    train_records = load_split("train")
    val_records = load_split("val")
    ckpt = train_perceptron(train_records)
    ckpt["schema_thresholds"] = tune_schema_thresholds(ckpt, val_records)
    CKPT_DIR.mkdir(parents=True, exist_ok=True)
    ckpt_path = CKPT_DIR / "checkpoint.json"
    write_json(ckpt_path, ckpt)
    digest = sha256_file(ckpt_path)
    (CKPT_DIR / "checkpoint.sha256").write_text(digest + "\n", encoding="utf-8")
    ARTIFACTS_DIR.mkdir(parents=True, exist_ok=True)
    (ARTIFACTS_DIR / "checkpoint.sha256").write_text(digest + "\n", encoding="utf-8")
    last_acc = ckpt["train_history"][-1]["train_line_acc"]
    print(f"DOC-AI-02 trained: final_line_acc={last_acc} thresholds={ckpt['schema_thresholds']} sha256={digest[:16]}...")


if __name__ == "__main__":
    main()
