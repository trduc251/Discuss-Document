"""Evaluate DSC-AI-01 learned model vs 2 baselines and 2 ablations with 95% bootstrap CI & error logs."""

from __future__ import annotations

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
    per_class_f1,
    read_json,
    write_json,
)
from dsc_ai_01.baselines import predict_lead_last_baseline, predict_lexrank_tfidf_baseline  # noqa: E402
from dsc_ai_01.dataset import ART_DIR, CLASSES, DATA_DIR  # noqa: E402
from dsc_ai_01.train import CKPT_DIR, featurize_message, predict_message, train_and_save  # noqa: E402


def eval_predictions(threads, pred_fn) -> Dict[str, object]:
    y_true: List[str] = []
    y_pred: List[str] = []
    confs: List[float] = []
    corrects: List[int] = []
    errors: List[Dict[str, object]] = []
    borderline: List[Dict[str, object]] = []
    slice_correct: Dict[str, List[int]] = {}

    for th in threads:
        msgs = th.get("messages") or []
        preds = pred_fn(th)
        sl = str(th.get("slice", "standard"))
        slice_correct.setdefault(sl, [])
        for m, p in zip(msgs, preds):
            gt = str(m["label"])
            pr = str(p["label"])
            cf = float(p["confidence"])
            ok = 1 if gt == pr else 0
            y_true.append(gt)
            y_pred.append(pr)
            confs.append(cf)
            corrects.append(ok)
            slice_correct[sl].append(ok)
            if not ok and len(errors) < 30:
                reason = "unseen_paraphrase_or_slang" if m.get("unseen_paraphrase") else f"hard_slice:{sl}"
                errors.append({
                    "kind": "error",
                    "thread_id": th["thread_id"],
                    "slice": sl,
                    "text": str(m.get("body", ""))[:120],
                    "gold": gt,
                    "pred": pr,
                    "confidence": cf,
                    "reason": reason,
                })
            elif ok:
                borderline.append({
                    "kind": "borderline",
                    "thread_id": th["thread_id"],
                    "slice": sl,
                    "text": str(m.get("body", ""))[:120],
                    "gold": gt,
                    "pred": pr,
                    "confidence": cf,
                    "reason": "lowest_margin_correct",
                })

    if len(errors) < 20:
        borderline.sort(key=lambda x: x["confidence"])
        errors.extend(borderline[: 20 - len(errors)])

    acc = round(sum(corrects) / max(1, len(corrects)), 4)
    return {
        "macro_f1": macro_f1(y_true, y_pred, CLASSES),
        "accuracy": acc,
        "accuracy_ci95": list(bootstrap_ci(corrects)),
        "ece": compute_ece(confs, corrects),
        "per_class_f1": per_class_f1(y_true, y_pred, CLASSES),
        "slice_accuracy": {k: round(sum(v) / max(1, len(v)), 4) for k, v in sorted(slice_correct.items())},
        "total_messages": len(y_true),
        "errors_sample": errors,
    }


def main() -> None:
    test_threads = read_json(DATA_DIR / "test.json")
    ckpt = read_json(CKPT_DIR / "checkpoint.json")

    def make_model_fn(model_ckpt):
        def _fn(th):
            out = []
            for m in th.get("messages") or []:
                feats = featurize_message(
                    m,
                    use_discourse=bool(model_ckpt["use_discourse"]),
                    use_graph=bool(model_ckpt["use_graph"]),
                )
                lbl, conf, _ = predict_message(
                    feats, model_ckpt["weights"], model_ckpt["bias"], model_ckpt["classes"], float(model_ckpt["temperature"])
                )
                out.append({"label": lbl, "confidence": conf})
            return out
        return _fn

    learned = eval_predictions(test_threads, make_model_fn(ckpt))
    base_lead = eval_predictions(test_threads, predict_lead_last_baseline)
    base_lex = eval_predictions(test_threads, predict_lexrank_tfidf_baseline)

    ab_no_disc = eval_predictions(test_threads, make_model_fn(train_and_save(use_discourse=False, use_graph=True, save=False)))
    ab_no_graph = eval_predictions(test_threads, make_model_fn(train_and_save(use_discourse=True, use_graph=False, save=False)))

    strongest_base = max(base_lead["macro_f1"], base_lex["macro_f1"])
    report = {
        "task_code": "DSC-AI-01",
        "model_version": ckpt["model_version"],
        "test_threads": len(test_threads),
        "beats_strongest_baseline": learned["macro_f1"] > strongest_base,
        "results": {
            "learned_model": learned,
            "baseline_lead_last": {k: v for k, v in base_lead.items() if k != "errors_sample"},
            "baseline_lexrank_tfidf": {k: v for k, v in base_lex.items() if k != "errors_sample"},
            "ablation_no_discourse_polarity": {k: v for k, v in ab_no_disc.items() if k != "errors_sample"},
            "ablation_no_reply_graph": {k: v for k, v in ab_no_graph.items() if k != "errors_sample"},
        },
        "error_analysis_count": len(learned["errors_sample"]),
    }
    write_json(ART_DIR / "evaluation_report.json", report)
    print(
        f"DSC-AI-01 eval: learned_f1={learned['macro_f1']} lead_f1={base_lead['macro_f1']} "
        f"lex_f1={base_lex['macro_f1']} ab_no_disc={ab_no_disc['macro_f1']} ab_no_graph={ab_no_graph['macro_f1']} "
        f"beats_baseline={report['beats_strongest_baseline']}"
    )


if __name__ == "__main__":
    main()
