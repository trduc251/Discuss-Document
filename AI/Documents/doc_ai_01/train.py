"""Train self-learned Hierarchical Regularized Softmax Classifier for DOC-AI-01."""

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
    t_counts = Counter(title_toks)
    b_counts = Counter(body_toks)

    for tok, c in t_counts.items():
        feats[f"tw:{tok}"] = min(2.0, 1.0 + math.log1p(c)) * 1.4
    for tok, c in b_counts.items():
        feats[f"bw:{tok}"] = min(2.0, 1.0 + math.log1p(c))

    # Accent-preserving tokens disambiguate Vietnamese homographs (e.g. họp/hợp, bản/bán, chủ/chưa)
    for tok, c in Counter(TOKEN_RE.findall(normalize_text(title))).items():
        feats[f"atw:{tok}"] = min(2.0, 1.0 + math.log1p(c)) * 1.2
    for tok, c in Counter(TOKEN_RE.findall(normalize_text(text))).items():
        feats[f"abw:{tok}"] = min(2.0, 1.0 + math.log1p(c)) * 0.9

    # Word bigrams for invoice-vs-PO disambiguation
    for i in range(len(body_toks) - 1):
        bg = f"bg:{body_toks[i]}_{body_toks[i+1]}"
        feats[bg] = feats.get(bg, 0.0) + 0.65

    if use_char_ngrams:
        sample = title + " " + text[:500]
        for g in char_ngrams(sample, n=3, max_items=110):
            feats[g] = 0.50
        for g in char_ngrams(sample, n=4, max_items=90):
            feats[g] = 0.40

    # Leading-line features keep primary document headers dominant over trailing appendices.
    lead_lines = [ln.strip() for ln in text.replace("\r\n", "\n").split("\n") if ln.strip()][:3]
    for tok, c in Counter(word_tokens(" ".join(lead_lines))).items():
        feats[f"hd:{tok}"] = min(2.0, 1.0 + math.log1p(c)) * 1.5

    if use_layout:
        for k, v in extract_layout_features(text, title, filename).items():
            if v != 0.0:
                feats[k] = v

    # L2-normalize sparse vector so short structured docs are never drowned by class bias / length skew.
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
    epochs: int = 14,
    lr: float = 0.25,
    l2: float = 2e-4,
    seed: int = 42,
    use_char_ngrams: bool = True,
    use_layout: bool = True,
    calibrate: bool = True,
) -> Dict[str, object]:
    rng = random.Random(seed)
    c_to_idx = {c: i for i, c in enumerate(classes)}
    k_cls = len(classes)

    # Pre-featurize and build bounded vocabulary (min_df >= 2)
    train_feats = [featurize(r, use_char_ngrams=use_char_ngrams, use_layout=use_layout) for r in train_records]
    df: Counter[str] = Counter()
    for f in train_feats:
        for key in f:
            df[key] += 1
    vocab = sorted(key for key, cnt in df.items() if cnt >= 2 or key.startswith("lay:"))
    f_to_idx = {key: i for i, key in enumerate(vocab)}
    n_feat = len(vocab)

    # Sparse indexed representations
    indexed_train: List[Tuple[List[Tuple[int, float]], int]] = []
    for f, rec in zip(train_feats, train_records):
        vec = [(f_to_idx[k], v) for k, v in f.items() if k in f_to_idx]
        indexed_train.append((vec, c_to_idx[str(rec["label"])]))

    # Weights stored as list of dicts? No, dense rows per class are fast in pure Python (~3k-5k dims * 7 classes).
    weights = [[0.0] * n_feat for _ in range(k_cls)]
    bias = [0.0] * k_cls

    history = []
    order = list(range(len(indexed_train)))
    for epoch in range(1, epochs + 1):
        rng.shuffle(order)
        cur_lr = lr / (1.0 + 0.12 * (epoch - 1))
        total_loss = 0.0
        for idx in order:
            vec, y = indexed_train[idx]
            logits = [bias[c] + sum(weights[c][fi] * fv for fi, fv in vec) for c in range(k_cls)]
            probs = softmax(logits)
            total_loss += -math.log(max(1e-12, probs[y]))
            for c in range(k_cls):
                grad = probs[c] - (1.0 if c == y else 0.0)
                w_row = weights[c]
                for fi, fv in vec:
                    w_row[fi] -= cur_lr * (grad * fv + l2 * w_row[fi])
                bias[c] -= cur_lr * grad

        avg_loss = total_loss / max(1, len(indexed_train))
        history.append({"epoch": epoch, "train_loss": round(avg_loss, 4), "lr": round(cur_lr, 4)})

    # Temperature calibration on validation set (simple grid search minimizing NLL)
    val_feats = [featurize(r, use_char_ngrams=use_char_ngrams, use_layout=use_layout) for r in val_records]
    best_temp = 1.0
    if calibrate and val_records:
        best_nll = float("inf")
        val_logits = []
        for f in val_feats:
            vec = [(f_to_idx[k], v) for k, v in f.items() if k in f_to_idx]
            val_logits.append([bias[c] + sum(weights[c][fi] * fv for fi, fv in vec) for c in range(k_cls)])
        for temp in [0.6, 0.8, 1.0, 1.25, 1.5, 1.8, 2.2]:
            nll = 0.0
            for lg, rec in zip(val_logits, val_records):
                probs = softmax([x / temp for x in lg])
                nll += -math.log(max(1e-12, probs[c_to_idx[str(rec["label"])]]))
            nll /= len(val_records)
            if nll < best_nll:
                best_nll = nll
                best_temp = temp

    # Sparse serialization keeps checkpoint compact
    sparse_weights: Dict[str, Dict[str, float]] = {}
    for ci, cls in enumerate(classes):
        row = weights[ci]
        sparse_weights[cls] = {
            vocab[fi]: round(val, 5)
            for fi, val in enumerate(row)
            if abs(val) >= 0.005
        }

    # Tune abstention threshold on val set optimizing Macro-F1
    val_true = [str(r["label"]) for r in val_records]
    sparse_bias = {classes[i]: round(bias[i], 5) for i in range(k_cls)}
    val_raw = [predict_with_dict(f, sparse_weights, sparse_bias, classes, best_temp) for f in val_feats]
    abstain_threshold = 0.40
    val_f1 = -1.0
    if calibrate and val_records:
        for cand_th in [0.30, 0.35, 0.40, 0.45, 0.50, 0.55]:
            preds = [p if c >= cand_th else "unknown" for p, c, _ in val_raw]
            sc_f1, _ = macro_f1(val_true, preds, classes)
            if sc_f1 > val_f1:
                val_f1 = sc_f1
                abstain_threshold = cand_th
    else:
        preds = [p if c >= abstain_threshold else "unknown" for p, c, _ in val_raw]
        val_f1, _ = macro_f1(val_true, preds, classes)

    checkpoint = {
        "model_version": "doc-ai-01-hier-softmax-v1.0",
        "classes": list(classes),
        "use_char_ngrams": use_char_ngrams,
        "use_layout": use_layout,
        "temperature": best_temp,
        "abstain_threshold": abstain_threshold,
        "bias": {classes[i]: round(bias[i], 5) for i in range(k_cls)},
        "weights": sparse_weights,
        "vocab_size": n_feat,
        "train_config": {"epochs": epochs, "lr": lr, "l2": l2, "seed": seed},
        "train_history": history,
        "val_macro_f1": val_f1,
    }
    return checkpoint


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
    ckpt = train_softmax_model(train_records, val_records)
    CKPT_DIR.mkdir(parents=True, exist_ok=True)
    ckpt_path = CKPT_DIR / "checkpoint.json"
    write_json(ckpt_path, ckpt)
    digest = sha256_file(ckpt_path)
    (CKPT_DIR / "checkpoint.sha256").write_text(digest + "\n", encoding="utf-8")
    ARTIFACTS_DIR.mkdir(parents=True, exist_ok=True)
    (ARTIFACTS_DIR / "checkpoint.sha256").write_text(digest + "\n", encoding="utf-8")
    print(f"DOC-AI-01 trained: vocab={ckpt['vocab_size']} val_macro_f1={ckpt['val_macro_f1']} temp={ckpt['temperature']} sha256={digest[:16]}...")


if __name__ == "__main__":
    main()
