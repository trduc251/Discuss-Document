"""Two baselines for DOC-AI-01: Keyword/Template Rules & TF-IDF Cosine Centroid."""

from __future__ import annotations

import math
from collections import Counter, defaultdict
from typing import Dict, List, Sequence, Tuple

from common.text_utils import strip_accents, word_tokens


RULES: Dict[str, List[str]] = {
    "invoice": ["hoa don", "gtgt", "vat", "ma so thue", "mst", "inv-", "han thanh toan"],
    "purchase_order": ["don dat hang", "purchase order", "po-", "giao hang", "dat mua"],
    "contract": ["hop dong", "ben a", "ben b", "phu luc", "chu ky", "dieu 1"],
    "meeting_minutes": ["bien ban", "cuoc hop", "chu tri", "thu ky", "nguoi tham du"],
    "hr_policy": ["quy che", "nhan su", "nghi phep", "noi quy", "ky luat lao dong"],
    "technical_spec": ["dac ta", "api", "endpoint", "database", "docker", "kien truc"],
}


def predict_keyword_rules(record: Dict[str, object]) -> Tuple[str, float]:
    raw = strip_accents((str(record.get("title", "")) + " " + str(record.get("text", ""))).lower())
    scores: Dict[str, int] = {}
    for cls, kws in RULES.items():
        scores[cls] = sum(1 for kw in kws if kw in raw)
    best_cls = max(scores, key=lambda k: scores[k])
    best_score = scores[best_cls]
    if best_score == 0:
        return "unknown", 0.35
    total = sum(scores.values()) or 1
    conf = min(0.95, 0.45 + 0.5 * (best_score / max(1, total)))
    return best_cls, round(conf, 4)


class TfidfCentroidBaseline:
    def __init__(self) -> None:
        self.idf: Dict[str, float] = {}
        self.centroids: Dict[str, Dict[str, float]] = {}
        self.norms: Dict[str, float] = {}

    def fit(self, train_records: Sequence[Dict[str, object]]) -> None:
        df: Counter[str] = Counter()
        per_class_docs: Dict[str, List[Counter[str]]] = defaultdict(list)
        for rec in train_records:
            toks = word_tokens(str(rec["title"]) + " " + str(rec["text"]))
            tf = Counter(toks)
            for tok in tf:
                df[tok] += 1
            per_class_docs[str(rec["label"])].append(tf)

        n = len(train_records)
        self.idf = {tok: math.log((n + 1) / (c + 1)) + 1.0 for tok, c in df.items()}

        for cls, docs in per_class_docs.items():
            vec: Counter[str] = Counter()
            for tf in docs:
                for tok, count in tf.items():
                    vec[tok] += count * self.idf.get(tok, 1.0)
            norm = math.sqrt(sum(v * v for v in vec.values())) or 1.0
            self.centroids[cls] = dict(vec)
            self.norms[cls] = norm

    def predict(self, record: Dict[str, object]) -> Tuple[str, float]:
        toks = word_tokens(str(record["title"]) + " " + str(record["text"]))
        tf = Counter(toks)
        doc_vec = {t: c * self.idf.get(t, 0.0) for t, c in tf.items() if t in self.idf}
        doc_norm = math.sqrt(sum(v * v for v in doc_vec.values())) or 1.0

        best_cls = "unknown"
        best_sim = -1.0
        for cls, cvec in self.centroids.items():
            dot = sum(val * cvec.get(tok, 0.0) for tok, val in doc_vec.items())
            sim = dot / (doc_norm * self.norms[cls])
            if sim > best_sim:
                best_sim = sim
                best_cls = cls
        conf = max(0.0, min(1.0, (best_sim + 0.1) / 0.85))
        return best_cls, round(conf, 4)
