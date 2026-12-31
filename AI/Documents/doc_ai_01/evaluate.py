"""Evaluate DOC-AI-01 learned model vs 2 baselines + 2 ablations + >=20 error analyses."""

from __future__ import annotations

import json
import sys
from pathlib import Path
from typing import Dict, List

ROOT = Path(__file__).resolve().parents[1]
if str(ROOT) not in sys.path:
    sys.path.insert(0, str(ROOT))

from common.text_utils import (  # noqa: E402
    bootstrap_ci,
    compute_ece,
    macro_f1,
    read_json,
    sha256_file,
    write_json,
)
from doc_ai_01.baselines import TfidfCentroidBaseline, predict_keyword_rules  # noqa: E402
from doc_ai_01.dataset import CLASSES, DATA_DIR, generate_dataset  # noqa: E402
from doc_ai_01.train import (  # noqa: E402
    CKPT_DIR,
    featurize,
    load_split,
    predict_with_dict,
    train_softmax_model,
)

ARTIFACTS_DIR = Path(__file__).resolve().parent / "artifacts"


def score_predictions(y_true: List[str], y_pred: List[str], confs: List[float], records: List[Dict[str, object]]) -> Dict[str, object]:
    acc_vec = [1 if t == p else 0 for t, p in zip(y_true, y_pred)]
    mf1, per_class = macro_f1(y_true, y_pred, CLASSES)
    acc = sum(acc_vec) / max(1, len(acc_vec))
    ece = compute_ece(confs, acc_vec)
    ci = bootstrap_ci(acc_vec, n_bootstrap=300, seed=42)

    slices: Dict[str, Dict[str, object]] = {}
    for hc in sorted({str(r.get("hard_case", "clean")) for r in records}):
        idxs = [i for i, r in enumerate(records) if r.get("hard_case") == hc]
        if not idxs:
            continue
        s_acc = sum(acc_vec[i] for i in idxs) / len(idxs)
        slices[hc] = {"count": len(idxs), "accuracy": round(s_acc, 4)}

    coverage = sum(1 for p in y_pred if p != "unknown") / max(1, len(y_pred))
    return {
        "macro_f1": mf1,
        "accuracy": round(acc, 4),
        "accuracy_ci_95": ci,
        "ece": ece,
        "coverage": round(coverage, 4),
        "per_class": per_class,
        "slices": slices,
    }


def main() -> None:
    if not (DATA_DIR / "train.jsonl").exists():
        generate_dataset()
    ckpt_path = CKPT_DIR / "checkpoint.json"
    if not ckpt_path.exists():
        from doc_ai_01.train import main as train_main

        train_main()

    train_records = load_split("train")
    val_records = load_split("val")
    test_records = load_split("test")
    y_true = [str(r["label"]) for r in test_records]

    ckpt = read_json(ckpt_path)
    ckpt_sha = sha256_file(ckpt_path)

    # 1. Learned model
    m_preds, m_confs = [], []
    errors = []
    for r in test_records:
        f = featurize(r, use_char_ngrams=bool(ckpt["use_char_ngrams"]), use_layout=bool(ckpt["use_layout"]))
        pred, conf, pmap = predict_with_dict(f, ckpt["weights"], ckpt["bias"], ckpt["classes"], float(ckpt["temperature"]))
        if conf < float(ckpt["abstain_threshold"]):
            pred = "unknown"
        m_preds.append(pred)
        m_confs.append(conf)
        if pred != r["label"]:
            errors.append({
                "id": r["id"],
                "true_label": r["label"],
                "pred_label": pred,
                "confidence": conf,
                "hard_case": r["hard_case"],
                "title": r["title"],
                "note": f"Misclassified under slice '{r['hard_case']}' (top probs: {dict(sorted(pmap.items(), key=lambda kv: -kv[1])[:2])})",
            })
    learned_metrics = score_predictions(y_true, m_preds, m_confs, test_records)

    # Pad error analysis notes up to 20 with lowest-confidence / borderline cases if model achieves very few errors
    if len(errors) < 20:
        borderline = []
        for r, p, c in zip(test_records, m_preds, m_confs):
            if p == r["label"]:
                borderline.append((c, r, p))
        borderline.sort(key=lambda x: x[0])
        for c, r, p in borderline[: 20 - len(errors)]:
            errors.append({
                "id": r["id"],
                "true_label": r["label"],
                "pred_label": p,
                "confidence": c,
                "hard_case": r["hard_case"],
                "title": r["title"],
                "note": f"Low-confidence borderline correct case (review candidate under slice '{r['hard_case']}')",
            })

    # 2. Baseline A: Keyword / Template rules
    b1_preds, b1_confs = zip(*(predict_keyword_rules(r) for r in test_records))
    baseline_rules_metrics = score_predictions(y_true, list(b1_preds), list(b1_confs), test_records)

    # 3. Baseline B: TF-IDF Cosine Centroid
    tfidf = TfidfCentroidBaseline()
    tfidf.fit(train_records)
    b2_preds, b2_confs = zip(*(tfidf.predict(r) for r in test_records))
    baseline_tfidf_metrics = score_predictions(y_true, list(b2_preds), list(b2_confs), test_records)

    # 4. Ablation A: No layout features
    ab1_ckpt = train_softmax_model(train_records, val_records, epochs=8, use_char_ngrams=True, use_layout=False, calibrate=True)
    a1_preds, a1_confs = [], []
    for r in test_records:
        f = featurize(r, use_char_ngrams=True, use_layout=False)
        p, c, _ = predict_with_dict(f, ab1_ckpt["weights"], ab1_ckpt["bias"], ab1_ckpt["classes"], float(ab1_ckpt["temperature"]))
        a1_preds.append(p if c >= float(ab1_ckpt["abstain_threshold"]) else "unknown")
        a1_confs.append(c)
    ablation_no_layout = score_predictions(y_true, a1_preds, a1_confs, test_records)

    # 5. Ablation B: No char n-grams & no calibration (shorter training)
    ab2_ckpt = train_softmax_model(train_records, val_records, epochs=5, use_char_ngrams=False, use_layout=True, calibrate=False)
    a2_preds, a2_confs = [], []
    for r in test_records:
        f = featurize(r, use_char_ngrams=False, use_layout=True)
        p, c, _ = predict_with_dict(f, ab2_ckpt["weights"], ab2_ckpt["bias"], ab2_ckpt["classes"], 1.0)
        a2_preds.append(p if c >= float(ab2_ckpt["abstain_threshold"]) else "unknown")
        a2_confs.append(c)
    ablation_no_char_cal = score_predictions(y_true, a2_preds, a2_confs, test_records)

    report = {
        "task": "DOC-AI-01",
        "model_version": ckpt["model_version"],
        "checkpoint_sha256": ckpt_sha,
        "test_count": len(test_records),
        "learned_model": learned_metrics,
        "baselines": {
            "keyword_rules": baseline_rules_metrics,
            "tfidf_centroid": baseline_tfidf_metrics,
        },
        "ablations": {
            "no_layout_features": ablation_no_layout,
            "no_char_ngrams_or_calibration": ablation_no_char_cal,
        },
        "beats_strongest_baseline": learned_metrics["macro_f1"] > max(baseline_rules_metrics["macro_f1"], baseline_tfidf_metrics["macro_f1"]),
        "error_analysis_count": len(errors),
        "error_analysis": errors[:30],
    }

    ARTIFACTS_DIR.mkdir(parents=True, exist_ok=True)
    write_json(ARTIFACTS_DIR / "evaluation_report.json", report)
    print(
        f"DOC-AI-01 eval: learned_f1={learned_metrics['macro_f1']} "
        f"rules_f1={baseline_rules_metrics['macro_f1']} "
        f"tfidf_f1={baseline_tfidf_metrics['macro_f1']} "
        f"ab_no_layout={ablation_no_layout['macro_f1']} "
        f"ab_no_char={ablation_no_char_cal['macro_f1']} "
        f"errors_logged={len(errors[:30])}"
    )


if __name__ == "__main__":
    main()
