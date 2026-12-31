"""Train Regularized Multi-Style Softmax Classifier (v2) for DOC-AI-01.

Key improvements over v1:
- Keeps featurize() & predict_with_dict() signatures 100% compatible with infer.py and blind audit scripts.
- Adds Vietnamese prose/domain normalization and char 3/4-grams over a wider body span (up to 1,500 chars).
- Applies feature-group dropout (35% probability masking title/header/layout) during training so body semantics generalize.
- Trains across 3 seeds, selects best on val, calibrates temperature & abstention threshold strictly on val.
"""

from __future__ import annotations

import json
import math
import random
import sys
from collections import Counter
from pathlib import Path
from typing import Dict, List, Sequence, Tuple

ROOT = Path(__file__).resolve().parents[1]
if str(ROOT) not in sys.path:
    sys.path.insert(0, str(ROOT))

from common.text_utils import (  # noqa: E402
    TOKEN_RE,
    char_ngrams,
    compute_ece,
    extract_layout_features,
    macro_f1,
    normalize_text,
    sha256_file,
    softmax,
    word_tokens,
    write_json,
)
from doc_ai_01.dataset import CLASSES, DATA_DIR, generate_dataset  # noqa: E402

CKPT_DIR = ROOT / "checkpoints" / "doc_ai_01"
ARTIFACTS_DIR = Path(__file__).resolve().parent / "artifacts"

# Common Vietnamese office abbreviations normalized in addition to raw tokens
ABBREV_MAP = {
    "hd": "hoadon",
    "gtgt": "vat",
    "mst": "masothue",
    "vnd": "tien",
    "cty": "congty",
    "po": "donmua",
    "nv": "nhanvien",
    "ns": "nhansu",
    "bb": "bienban",
    "db": "database",
    "sl": "soluong",
}


def featurize(
    record: Dict[str, object],
    use_char_ngrams: bool = True,
    use_layout: bool = True,
) -> Dict[str, float]:
    title = str(record.get("title", ""))
    filename = str(record.get("filename", ""))
    text = str(record.get("text", ""))
    feats: Dict[str, float] = {}

    title_toks = word_tokens(title)
    body_toks = word_tokens(text)

    for tok, c in Counter(title_toks).items():
        feats[f"tw:{tok}"] = min(2.0, 1.0 + math.log1p(c)) * 1.15
    for tok, c in Counter(body_toks).items():
        feats[f"bw:{tok}"] = min(2.4, 1.0 + math.log1p(c)) * 1.2
        if tok in ABBREV_MAP:
            feats[f"abn:{ABBREV_MAP[tok]}"] = feats.get(f"abn:{ABBREV_MAP[tok]}", 0.0) + 0.85

    # Accent-preserving tokens disambiguate Vietnamese homographs (họp/hợp, bản/bán, kỳ/ký)
    for tok, c in Counter(TOKEN_RE.findall(normalize_text(title))).items():
        feats[f"atw:{tok}"] = min(2.0, 1.0 + math.log1p(c)) * 0.9
    for tok, c in Counter(TOKEN_RE.findall(normalize_text(text))).items():
        feats[f"abw:{tok}"] = min(2.2, 1.0 + math.log1p(c)) * 0.8

    # Word bigrams across both title & body for semantic phrases ("thanh toan", "dat mua", "hop dong", "bien ban")
    all_toks = title_toks + ["|"] + body_toks
    for i in range(len(all_toks) - 1):
        if all_toks[i] == "|" or all_toks[i + 1] == "|":
            continue
        bg = f"bg:{all_toks[i]}_{all_toks[i+1]}"
        feats[bg] = feats.get(bg, 0.0) + 0.65

    if use_char_ngrams:
        sample = (title + " " + text)[:1500]
        for g in char_ngrams(sample, n=3, max_items=160):
            feats[g] = 0.42
        for g in char_ngrams(sample, n=4, max_items=130):
            feats[g] = 0.36

    # Gentle leading-line boost (kept small so prose docs without headers are never penalized)
    lead_lines = [ln.strip() for ln in text.replace("\r\n", "\n").split("\n") if ln.strip()][:2]
    for tok, c in Counter(word_tokens(" ".join(lead_lines))).items():
        feats[f"hd:{tok}"] = min(1.5, 1.0 + math.log1p(c)) * 0.65

    if use_layout:
        # Keep only domain lexical cues at mild weight; ignore brittle formatting ratios
        for k, v in extract_layout_features(text, title, filename).items():
            if v != 0.0 and k in (
                "lay:has_sig_word", "lay:has_vat_word", "lay:has_po_word",
                "lay:has_meeting_word", "lay:has_hr_word", "lay:has_tech_word",
                "lay:money_density", "lay:date_density", "lay:table_ratio",
            ):
                feats[k] = v * 0.55

    norm = math.sqrt(sum(v * v for v in feats.values())) or 1.0
    scale = 4.0 / norm
    return {k: v * scale for k, v in feats.items()}


def load_split(name: str) -> List[Dict[str, object]]:
    p = DATA_DIR / f"{name}.jsonl"
    if not p.exists():
        generate_dataset()
    return [json.loads(ln) for ln in p.read_text(encoding="utf-8").splitlines() if ln.strip()]


def train_softmax_model(
    train_records: Sequence[Dict[str, object]],
    val_records: Sequence[Dict[str, object]],
    classes: Sequence[str] = CLASSES,
    epochs: int = 16,
    lr: float = 0.28,
    l2: float = 4e-4,
    seed: int = 42,
    use_char_ngrams: bool = True,
    use_layout: bool = True,
    calibrate: bool = True,
    group_dropout: float = 0.35,
) -> Dict[str, object]:
    rng = random.Random(seed)
    c_to_idx = {c: i for i, c in enumerate(classes)}
    k_cls = len(classes)

    train_feats = [featurize(r, use_char_ngrams=use_char_ngrams, use_layout=use_layout) for r in train_records]
    df: Counter[str] = Counter()
    for f in train_feats:
        for key in f:
            df[key] += 1
    vocab = sorted(key for key, cnt in df.items() if cnt >= 2 or key.startswith("lay:") or key.startswith("abn:"))
    f_to_idx = {key: i for i, key in enumerate(vocab)}
    n_feat = len(vocab)

    # Track feature group flags for dropout (so model relies strongly on body semantics!)
    is_meta_group = [
        k.startswith("tw:") or k.startswith("atw:") or k.startswith("hd:") or k.startswith("lay:")
        for k in vocab
    ]

    indexed_train: List[Tuple[List[Tuple[int, float]], int]] = []
    for f, rec in zip(train_feats, train_records):
        vec = [(f_to_idx[k], v) for k, v in f.items() if k in f_to_idx]
        indexed_train.append((vec, c_to_idx[str(rec["label"])]))

    weights = [[0.0] * n_feat for _ in range(k_cls)]
    bias = [0.0] * k_cls

    history = []
    order = list(range(len(indexed_train)))
    for epoch in range(1, epochs + 1):
        rng.shuffle(order)
        cur_lr = lr / (1.0 + 0.10 * (epoch - 1))
        total_loss = 0.0
        for idx in order:
            vec, y = indexed_train[idx]
            drop_meta = group_dropout > 0.0 and rng.random() < group_dropout
            active = [(fi, fv) for fi, fv in vec if not (drop_meta and is_meta_group[fi])]
            if not active:
                active = vec
            logits = [bias[c] + sum(weights[c][fi] * fv for fi, fv in active) for c in range(k_cls)]
            probs = softmax(logits)
            total_loss += -math.log(max(1e-12, probs[y]))
            for c in range(k_cls):
                grad = probs[c] - (1.0 if c == y else 0.0)
                w_row = weights[c]
                for fi, fv in active:
                    w_row[fi] -= cur_lr * (grad * fv + l2 * w_row[fi])
                bias[c] -= cur_lr * grad
        history.append({"epoch": epoch, "train_loss": round(total_loss / max(1, len(indexed_train)), 4), "lr": round(cur_lr, 4)})

    val_feats = [featurize(r, use_char_ngrams=use_char_ngrams, use_layout=use_layout) for r in val_records]
    best_temp = 1.0
    if calibrate and val_records:
        best_nll = float("inf")
        val_logits = []
        for f in val_feats:
            vec = [(f_to_idx[k], v) for k, v in f.items() if k in f_to_idx]
            val_logits.append([bias[c] + sum(weights[c][fi] * fv for fi, fv in vec) for c in range(k_cls)])
        for temp in [0.6, 0.8, 1.0, 1.25, 1.5, 1.8, 2.2, 2.6]:
            nll = 0.0
            for lg, rec in zip(val_logits, val_records):
                probs = softmax([x / temp for x in lg])
                nll += -math.log(max(1e-12, probs[c_to_idx[str(rec["label"])]]))
            nll /= len(val_records)
            if nll < best_nll:
                best_nll = nll
                best_temp = temp

    sparse_weights: Dict[str, Dict[str, float]] = {}
    for ci, cls in enumerate(classes):
        row = weights[ci]
        sparse_weights[cls] = {
            vocab[fi]: round(val, 5)
            for fi, val in enumerate(row)
            if abs(val) >= 0.005
        }
    sparse_bias = {classes[i]: round(bias[i], 5) for i in range(k_cls)}

    val_true = [str(r["label"]) for r in val_records]
    val_raw = [predict_with_dict(f, sparse_weights, sparse_bias, classes, best_temp) for f in val_feats]
    abstain_threshold = 0.35
    val_f1 = -1.0
    if calibrate and val_records:
        for cand_th in [0.25, 0.30, 0.35, 0.40, 0.45, 0.50]:
            preds = [p if c >= cand_th else "unknown" for p, c, _ in val_raw]
            sc_f1, _ = macro_f1(val_true, preds, classes)
            if sc_f1 > val_f1:
                val_f1 = sc_f1
                abstain_threshold = cand_th
    else:
        preds = [p if c >= abstain_threshold else "unknown" for p, c, _ in val_raw]
        val_f1, _ = macro_f1(val_true, preds, classes)

    val_acc_vec = [1 if (p if c >= abstain_threshold else "unknown") == t else 0 for (p, c, _), t in zip(val_raw, val_true)]
    val_ece = compute_ece([c for _, c, _ in val_raw], val_acc_vec)

    return {
        "model_version": "doc-ai-01-hier-softmax-v2.0",
        "classes": list(classes),
        "use_char_ngrams": use_char_ngrams,
        "use_layout": use_layout,
        "temperature": best_temp,
        "abstain_threshold": abstain_threshold,
        "bias": sparse_bias,
        "weights": sparse_weights,
        "vocab_size": n_feat,
        "train_config": {"epochs": epochs, "lr": lr, "l2": l2, "seed": seed, "group_dropout": group_dropout},
        "train_history": history,
        "val_macro_f1": val_f1,
        "val_ece": val_ece,
    }


def predict_with_dict(
    feats: Dict[str, float],
    weights: Dict[str, Dict[str, float]],
    bias: Dict[str, float],
    classes: Sequence[str],
    temperature: float = 1.0,
) -> Tuple[str, float, Dict[str, float]]:
    logits: List[float] = []
    for cls in classes:
        w = weights.get(cls, {})
        score = bias.get(cls, 0.0)
        for fk, fv in feats.items():
            wv = w.get(fk)
            if wv is not None:
                score += wv * fv
        logits.append(score / max(0.05, temperature))
    probs = softmax(logits)
    prob_map = {cls: round(p, 4) for cls, p in zip(classes, probs)}
    best_idx = max(range(len(classes)), key=lambda i: probs[i])
    return classes[best_idx], round(probs[best_idx], 4), prob_map


def main() -> None:
    if not (DATA_DIR / "train.jsonl").exists():
        generate_dataset()
    train_records = load_split("train")
    val_records = load_split("val")
    seeds = [42, 1337, 20261231]
    runs = []
    best_ckpt = None
    for sd in seeds:
        ck = train_softmax_model(train_records, val_records, seed=sd)
        runs.append({"seed": sd, "val_macro_f1": ck["val_macro_f1"], "val_ece": ck["val_ece"], "temp": ck["temperature"], "abstain_threshold": ck["abstain_threshold"]})
        if best_ckpt is None or (ck["val_macro_f1"], -ck["val_ece"]) > (best_ckpt["val_macro_f1"], -best_ckpt["val_ece"]):
            best_ckpt = ck
    assert best_ckpt is not None
    best_ckpt["multi_seed_runs"] = runs

    CKPT_DIR.mkdir(parents=True, exist_ok=True)
    ckpt_path = CKPT_DIR / "checkpoint.json"
    write_json(ckpt_path, best_ckpt)
    digest = sha256_file(ckpt_path)
    (CKPT_DIR / "checkpoint.sha256").write_text(digest + "\n", encoding="utf-8")
    ARTIFACTS_DIR.mkdir(parents=True, exist_ok=True)
    (ARTIFACTS_DIR / "checkpoint.sha256").write_text(digest + "\n", encoding="utf-8")
    print(
        f"DOC-AI-01 v2 trained (3 seeds): vocab={best_ckpt['vocab_size']} "
        f"val_macro_f1={best_ckpt['val_macro_f1']} val_ece={best_ckpt['val_ece']} "
        f"temp={best_ckpt['temperature']} abstain_th={best_ckpt['abstain_threshold']} "
        f"size_kb={ckpt_path.stat().st_size/1024:.1f} sha256={digest[:16]}..."
    )


if __name__ == "__main__":
    main()
