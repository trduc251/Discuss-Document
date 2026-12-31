"""Fair baselines for DSC-AI-01: Lead/Last Extractive & Unfine-tuned LexRank/Keyword Heuristic."""

from __future__ import annotations

import math
import re
from collections import Counter
from typing import Dict, List

from common.text_utils import content_tokens, strip_accents


def predict_lead_last_baseline(thread: Dict[str, object]) -> List[Dict[str, object]]:
    msgs = thread.get("messages") or []
    n = len(msgs)
    preds = []
    for i, m in enumerate(msgs):
        if i == 0:
            lbl, conf = "context", 0.55
        elif i == n - 1:
            lbl, conf = "decision", 0.50
        else:
            lbl, conf = "noise", 0.45
        preds.append({"label": lbl, "confidence": conf})
    return preds


def predict_lexrank_tfidf_baseline(thread: Dict[str, object]) -> List[Dict[str, object]]:
    msgs = thread.get("messages") or []
    if not msgs:
        return []
    toks_list = [content_tokens(str(m.get("body", ""))) for m in msgs]
    df = Counter()
    for toks in toks_list:
        for t in set(toks):
            df[t] += 1
    n = len(msgs)
    vecs = []
    for toks in toks_list:
        tf = Counter(toks)
        v = {t: (1.0 + math.log(c)) * (1.0 + math.log((n + 1.0) / (df[t] + 1.0))) for t, c in tf.items()}
        norm = math.sqrt(sum(x * x for x in v.values())) or 1.0
        vecs.append({t: w / norm for t, w in v.items()})

    sim_scores = []
    for i in range(n):
        s = 0.0
        for j in range(n):
            if i == j:
                continue
            for t, w in vecs[i].items():
                if t in vecs[j]:
                    s += w * vecs[j][t]
        sim_scores.append(s)

    preds = []
    for i, m in enumerate(msgs):
        norm = strip_accents(str(m.get("body", "")).lower())
        if len(toks_list[i]) <= 2:
            lbl, conf = "noise", 0.60
        elif "?" in norm or re.search(r"\b(chua|con cho|can xac nhan)\b", norm):
            lbl, conf = "disagreement", 0.62
        elif re.search(r"\b(chot|thong nhat|quyet dinh|da duyet|ket luan)\b", norm):
            lbl, conf = "decision", 0.65
        elif sim_scores[i] > 0.35:
            lbl, conf = "context", 0.55
        else:
            lbl, conf = "context", 0.45
        preds.append({"label": lbl, "confidence": conf})
    return preds
