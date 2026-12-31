"""Train Regularized Softmax Dialogue Salience & Category Classifier for DSC-AI-01."""

from __future__ import annotations

import math
import random
import re
import sys
from collections import defaultdict
from pathlib import Path
from typing import Dict, List, Tuple

ROOT = Path(__file__).resolve().parents[1]
if str(ROOT) not in sys.path:
    sys.path.insert(0, str(ROOT))

from common.text_utils import (  # noqa: E402
    bigrams,
    char_ngrams,
    l2_normalize,
    macro_f1,
    normalize_chat_abbrevs,
    read_json,
    sha256_file,
    softmax,
    strip_accents,
    tokenize,
    write_json,
)
from dsc_ai_01.dataset import ART_DIR, CLASSES, DATA_DIR  # noqa: E402

CKPT_DIR = ROOT / "checkpoints" / "dsc_ai_01"
MODEL_VERSION = "dsc-ai-01-softmax-salience-v2.0"

JOKE_CUES = (":))", "haha", "đùa", "dua thoi", "cười xỉu", "cuoi xiu", "cà phê", "ca phe", "ăn cơm", "an com", "lag", "cầu nguyện", "cau nguyen", "xem phim", "ngu quen", "banh mi", "tra sua")
NEGATION_CUES = ("chưa đồng ý", "chua dong y", "không đồng ý", "khong dong y", "không chốt", "khong chot", "chưa chốt", "chua chot", "chưa hề", "chua he", "chưa rõ", "chua ro", "đừng", "dung hieu", "phản đối", "phan doi", "chưa thể", "chua the", "chưa ổn", "chua on", "ko dong tinh", "khong dong tinh")
REVISION_CUES = ("đính chính", "dinh chinh", "dời", "doi lich", "doi buoi", "hủy", "huy quyet dinh", "hoãn", "hoan phat hanh", "thay đổi", "thay doi", "rút lại", "rut lai", "sửa lại", "sua lai", "không dùng bản", "khong dung ban", "điều chỉnh", "dieu chinh", "đổi giờ", "doi gio")
DECISION_CUES = ("chốt", "thống nhất", "nhất trí", "quyết định", "đã duyệt", "phê duyệt", "kết luận", "đồng ý dùng", "đóng hạng mục", "chot", "thong nhat", "nhat tri", "phe duyet", "duyet luon")


def featurize_message(
    msg: Dict[str, object],
    use_discourse: bool = True,
    use_graph: bool = True,
) -> Dict[str, float]:
    body = str(msg.get("body", "")).strip()
    low = body.lower()
    norm = normalize_chat_abbrevs(body)
    toks_plain = tokenize(norm, keep_accents=False)
    toks_acc = tokenize(body, keep_accents=True)

    feats: Dict[str, float] = {}
    for t in toks_plain:
        feats[f"w:{t}"] = feats.get(f"w:{t}", 0.0) + 1.0
    for t in toks_acc:
        feats[f"aw:{t}"] = feats.get(f"aw:{t}", 0.0) + 0.8
    for bg in bigrams(toks_plain):
        feats[f"bg:{bg}"] = feats.get(f"bg:{bg}", 0.0) + 0.9
    for cg in char_ngrams(body, 3, 4, limit=80):
        feats[f"c:{cg}"] = feats.get(f"c:{cg}", 0.0) + 0.12

    if use_discourse:
        if any(c in low or c in norm for c in JOKE_CUES):
            feats["d:joke_sarcasm"] = 2.8
        if any(c in low or c in norm for c in NEGATION_CUES):
            feats["d:negation"] = 2.6
        if any(c in low or c in norm for c in REVISION_CUES):
            feats["d:revision"] = 2.5
        if any(c in low or c in norm for c in DECISION_CUES):
            feats["d:decision_cue"] = 1.6
        if "?" in body:
            feats["d:has_question"] = 1.5
        if len(toks_plain) <= 3:
            feats["d:very_short"] = 2.0
        elif len(toks_plain) <= 6:
            feats["d:short"] = 0.9
        if re.search(r"\b\d{1,2}[:h]\d{0,2}\b|\b\d{1,2}/\d{1,2}\b", norm):
            feats["d:has_time_expr"] = 1.0

    if use_graph:
        pos = float(msg.get("position_ratio", 0.5))
        if pos <= 0.05:
            feats["g:first_msg"] = 1.2
        elif pos >= 0.95:
            feats["g:last_msg"] = 0.6
        feats["g:is_reply"] = 1.1 if msg.get("is_reply") or msg.get("reply_to_id") else -0.5

    return l2_normalize(feats)


def predict_message(
    feats: Dict[str, float],
    weights: Dict[str, Dict[str, float]],
    bias: Dict[str, float],
    classes: List[str],
    temperature: float = 1.0,
) -> Tuple[str, float, Dict[str, float]]:
    logits = []
    for cls in classes:
        s = float(bias.get(cls, 0.0))
        wc = weights.get(cls, {})
        for f, v in feats.items():
            if f in wc:
                s += wc[f] * v
        logits.append(s)
    probs_list = softmax(logits, temperature)
    probs = {cls: round(p, 4) for cls, p in zip(classes, probs_list)}
    best_idx = max(range(len(classes)), key=lambda i: probs_list[i])
    return classes[best_idx], round(probs_list[best_idx], 4), probs


def flatten_examples(threads: List[Dict[str, object]], use_discourse: bool, use_graph: bool):
    xs, ys = [], []
    for th in threads:
        for m in th.get("messages") or []:
            xs.append(featurize_message(m, use_discourse=use_discourse, use_graph=use_graph))
            ys.append(str(m["label"]))
    return xs, ys


def fit_softmax(
    train_x: List[Dict[str, float]],
    train_y: List[str],
    classes: List[str],
    epochs: int = 18,
    lr: float = 0.65,
    l2: float = 1e-4,
    seed: int = 20261231,
):
    rng = random.Random(seed)
    weights: Dict[str, Dict[str, float]] = {c: defaultdict(float) for c in classes}
    bias: Dict[str, float] = {c: 0.0 for c in classes}
    idxs = list(range(len(train_x)))

    for ep in range(epochs):
        rng.shuffle(idxs)
        step = lr / (1.0 + 0.08 * ep)
        for i in idxs:
            feats = train_x[i]
            gold = train_y[i]
            logits = [bias[c] + sum(weights[c].get(f, 0.0) * v for f, v in feats.items()) for c in classes]
            probs = softmax(logits, 1.0)
            for c, p in zip(classes, probs):
                grad = p - (1.0 if c == gold else 0.0)
                bias[c] -= step * grad
                wc = weights[c]
                for f, v in feats.items():
                    old = wc.get(f, 0.0)
                    wc[f] = old - step * (grad * v + l2 * old)

    clean_weights = {
        c: {f: round(w, 5) for f, w in wc.items() if abs(w) > 1e-3}
        for c, wc in weights.items()
    }
    clean_bias = {c: round(b, 5) for c, b in bias.items()}
    return clean_weights, clean_bias


def calibrate_temperature(val_x, val_y, weights, bias, classes) -> float:
    best_t, best_nll = 1.0, 1e9
    for t in [0.4, 0.6, 0.8, 1.0, 1.25, 1.5, 2.0]:
        nll = 0.0
        for feats, gold in zip(val_x, val_y):
            _, _, probs = predict_message(feats, weights, bias, classes, temperature=t)
            nll -= math.log(max(1e-6, probs.get(gold, 1e-6)))
        if nll < best_nll:
            best_nll, best_t = nll, t
    return best_t


def train_and_save(
    use_discourse: bool = True,
    use_graph: bool = True,
    save: bool = True,
):
    train_threads = read_json(DATA_DIR / "train.json")
    val_threads = read_json(DATA_DIR / "val.json")
    tr_x, tr_y = flatten_examples(train_threads, use_discourse, use_graph)
    va_x, va_y = flatten_examples(val_threads, use_discourse, use_graph)

    weights, bias = fit_softmax(tr_x, tr_y, CLASSES)
    temp = calibrate_temperature(va_x, va_y, weights, bias, CLASSES)

    preds = [predict_message(x, weights, bias, CLASSES, temp)[0] for x in va_x]
    val_f1 = macro_f1(va_y, preds, CLASSES)

    ckpt = {
        "model_version": MODEL_VERSION,
        "classes": CLASSES,
        "use_discourse": use_discourse,
        "use_graph": use_graph,
        "temperature": temp,
        "abstain_threshold": 0.45,
        "weights": weights,
        "bias": bias,
        "val_macro_f1": val_f1,
        "vocab_size": len({f for wc in weights.values() for f in wc}),
    }

    if save:
        CKPT_DIR.mkdir(parents=True, exist_ok=True)
        ckpt_path = CKPT_DIR / "checkpoint.json"
        write_json(ckpt_path, ckpt)
        digest = sha256_file(ckpt_path)
        (CKPT_DIR / "checkpoint.sha256").write_text(f"{digest}  checkpoint.json\n", encoding="utf-8")
        ART_DIR.mkdir(parents=True, exist_ok=True)
        (ART_DIR / "checkpoint.sha256").write_text(f"{digest}  checkpoint.json\n", encoding="utf-8")
        print(f"DSC-AI-01 trained: vocab={ckpt['vocab_size']} val_macro_f1={val_f1} temp={temp} sha256={digest[:16]}...")
    return ckpt


if __name__ == "__main__":
    train_and_save()
