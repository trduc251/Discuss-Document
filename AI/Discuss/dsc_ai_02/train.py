"""Train Regularized Softmax Structured Action-Status Classifier for DSC-AI-02."""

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
    parse_vi_due_at,
    read_json,
    sha256_file,
    softmax,
    strip_accents,
    tokenize,
    write_json,
)
from dsc_ai_02.dataset import ART_DIR, DATA_DIR, STATUS_CLASSES  # noqa: E402

CKPT_DIR = ROOT / "checkpoints" / "dsc_ai_02"
MODEL_VERSION = "dsc-ai-02-structured-action-v2.0"

CANCEL_CUES = ("hủy", "huy", "không cần", "khong can", "bỏ qua", "bo qua", "rút lại", "rut lai", "dừng kế hoạch", "dung ke hoach", "dừng việc", "dung viec", "khỏi làm", "khoi lam", "không làm", "khong lam")
DONE_CUES = ("đã hoàn thành", "da hoan thanh", "hoàn tất", "hoan tat", "xong phần", "xong phan", "xong rồi", "xong roi", "từ sáng nay rồi", "xử lý dứt điểm", "xu ly dut diem", "đẩy xong", "day xong", "đã gửi kết quả", "da gui ket qua")
SELF_COMMIT_CUES = ("mình sẽ", "minh se", "tôi sẽ", "toi se", "tôi nhận", "toi nhan", "mình nhận", "minh nhan", "em chốt nhận", "em chot nhan", "mình lo", "minh lo", "ôm luôn", "om luon", "giao qua mình", "mình xử lý", "chịu trách nhiệm", "chiu trach nhiem", "phụ trách", "phu trach")
PROPOSE_CUES = ("nhờ nhóm", "nho nhom", "nhờ team", "nho team", "phiền cả nhà", "mong team", "đề xuất", "de xuat", "cần ", "can ", "xem giúp", "xem giup", "dời hạn", "doi han", "làm giúp", "lam giup")
NEGATIVE_NO_ACTION_CUES = ("không nhận", "khong nhan", "từ chối", "tu choi", "làm gì", "lam gi", "chưa chắc", "chua chac", "đùa thôi", "dua thoi", "haha", ":))", "cảm ơn", "cam on", "thời tiết", "thoi tiet", "trời mát", "troi mat")


def featurize_action_msg(
    msg: Dict[str, object],
    prior_had_action: bool = False,
    use_polarity: bool = True,
    use_reply_state: bool = True,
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
    for cg in char_ngrams(body, 3, 4, limit=60):
        feats[f"c:{cg}"] = feats.get(f"c:{cg}", 0.0) + 0.1

    if use_polarity:
        if any(c in low or c in norm for c in CANCEL_CUES):
            feats["p:cancel"] = 3.0
        if any(c in low or c in norm for c in DONE_CUES):
            feats["p:done"] = 3.0
        if any(c in low or c in norm for c in SELF_COMMIT_CUES):
            feats["p:self_commit"] = 2.6
        if any(c in low or c in norm for c in PROPOSE_CUES):
            feats["p:propose"] = 2.4
        if any(c in low or c in norm for c in NEGATIVE_NO_ACTION_CUES):
            feats["p:no_action"] = 3.0
        if "?" in body:
            feats["p:question"] = 2.8
        if parse_vi_due_at(body, str(msg.get("sent_at") or "")) is not None:
            feats["p:has_due_date"] = 1.4

    if use_reply_state:
        is_reply = bool(msg.get("is_reply") or msg.get("reply_to_id"))
        feats["r:is_reply"] = 1.0 if is_reply else -0.4
        feats["r:prior_action"] = 1.2 if prior_had_action else -0.4
        feats["r:has_mention"] = 0.8 if msg.get("mention_ids") else 0.0

    return l2_normalize(feats)


def predict_action_status(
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


def flatten_threads(threads: List[Dict[str, object]], use_polarity: bool, use_reply_state: bool):
    xs, ys = [], []
    for th in threads:
        prior_action = False
        for m in th.get("messages") or []:
            xs.append(featurize_action_msg(m, prior_action, use_polarity, use_reply_state))
            lbl = str(m["label"])
            ys.append(lbl)
            if lbl in ("proposed", "agreed"):
                prior_action = True
    return xs, ys


def fit_softmax(train_x, train_y, classes, epochs: int = 18, lr: float = 0.65, l2: float = 1e-4, seed: int = 20261231):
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

    clean_weights = {c: {f: round(w, 5) for f, w in wc.items() if abs(w) > 1e-3} for c, wc in weights.items()}
    clean_bias = {c: round(b, 5) for c, b in bias.items()}
    return clean_weights, clean_bias


def calibrate_temperature(val_x, val_y, weights, bias, classes) -> float:
    best_t, best_nll = 1.0, 1e9
    for t in [0.4, 0.6, 0.8, 1.0, 1.25, 1.5, 2.0]:
        nll = 0.0
        for feats, gold in zip(val_x, val_y):
            _, _, probs = predict_action_status(feats, weights, bias, classes, temperature=t)
            nll -= math.log(max(1e-6, probs.get(gold, 1e-6)))
        if nll < best_nll:
            best_nll, best_t = nll, t
    return best_t


def train_and_save(use_polarity: bool = True, use_reply_state: bool = True, save: bool = True):
    train_threads = read_json(DATA_DIR / "train.json")
    val_threads = read_json(DATA_DIR / "val.json")
    tr_x, tr_y = flatten_threads(train_threads, use_polarity, use_reply_state)
    va_x, va_y = flatten_threads(val_threads, use_polarity, use_reply_state)

    weights, bias = fit_softmax(tr_x, tr_y, STATUS_CLASSES)
    temp = calibrate_temperature(va_x, va_y, weights, bias, STATUS_CLASSES)
    preds = [predict_action_status(x, weights, bias, STATUS_CLASSES, temp)[0] for x in va_x]
    val_f1 = macro_f1(va_y, preds, STATUS_CLASSES)

    ckpt = {
        "model_version": MODEL_VERSION,
        "classes": STATUS_CLASSES,
        "use_polarity": use_polarity,
        "use_reply_state": use_reply_state,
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
        print(f"DSC-AI-02 trained: vocab={ckpt['vocab_size']} val_macro_f1={val_f1} temp={temp} sha256={digest[:16]}...")
    return ckpt


if __name__ == "__main__":
    train_and_save()
