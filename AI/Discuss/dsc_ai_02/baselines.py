"""Fair baselines for DSC-AI-02: Rule Mention/Date Parser & Frozen Lexical Heuristic."""

from __future__ import annotations

import re
from typing import Dict, List

from common.text_utils import parse_vi_due_at, strip_accents


def predict_rule_mention_date_baseline(thread: Dict[str, object]) -> List[Dict[str, object]]:
    preds = []
    for m in thread.get("messages") or []:
        body = str(m.get("body", ""))
        norm = strip_accents(body.lower())
        due = parse_vi_due_at(body, str(m.get("sent_at") or ""))
        has_mention = bool(m.get("mention_ids"))
        if due or has_mention:
            preds.append({"label": "proposed", "confidence": 0.60})
        elif "huy" in norm:
            preds.append({"label": "cancelled", "confidence": 0.65})
        else:
            preds.append({"label": "none", "confidence": 0.55})
    return preds


def predict_frozen_lexical_baseline(thread: Dict[str, object]) -> List[Dict[str, object]]:
    preds = []
    for m in thread.get("messages") or []:
        body = str(m.get("body", ""))
        norm = strip_accents(body.lower())
        if re.search(r"\b(huy|bo qua|dung ke hoach)\b", norm):
            preds.append({"label": "cancelled", "confidence": 0.68})
        elif re.search(r"\b(da hoan thanh|xong)\b", norm):
            preds.append({"label": "completed", "confidence": 0.66})
        elif re.search(r"\b(minh se|toi nhan|em chot nhan|minh nhan)\b", norm) and "?" not in body:
            preds.append({"label": "agreed", "confidence": 0.70})
        elif re.search(r"\b(nho nhom|de xuat|can |doi han)\b", norm):
            preds.append({"label": "proposed", "confidence": 0.62})
        else:
            preds.append({"label": "none", "confidence": 0.58})
    return preds
