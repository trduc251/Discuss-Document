"""Evaluate DSC-AI-02 learned model vs 2 baselines and 2 ablations with 95% bootstrap CI & error logs."""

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
from dsc_ai_02.baselines import predict_frozen_lexical_baseline, predict_rule_mention_date_baseline  # noqa: E402
from dsc_ai_02.dataset import ART_DIR, DATA_DIR, STATUS_CLASSES  # noqa: E402
from dsc_ai_02.train import CKPT_DIR, featurize_action_msg, predict_action_status, train_and_save  # noqa: E402


def eval_fn(threads, fn) -> Dict[str, object]:
    y_true, y_pred, confs, corrects = [], [], [], []
    errors = []
    borderline = []
    slice_correct: Dict[str, List[int]] = {}
    for th in threads:
        sl = str(th.get("slice", "standard"))
        slice_correct.setdefault(sl, [])
        preds = fn(th)
        for m, p in zip(th.get("messages") or [], preds):
            gt, pr, cf = str(m["label"]), str(p["label"]), float(p["confidence"])
            ok = 1 if gt == pr else 0
            y_true.append(gt)
            y_pred.append(pr)
            confs.append(cf)
            corrects.append(ok)
            slice_correct[sl].append(ok)
            if not ok and len(errors) < 30:
                errors.append({
                    "kind": "error",
                    "thread_id": th["thread_id"],
                    "slice": sl,
                    "text": str(m.get("body", ""))[:120],
                    "gold": gt,
                    "pred": pr,
                    "confidence": cf,
                    "reason": "unseen_paraphrase_or_implicit" if m.get("unseen_paraphrase") else f"hard_slice:{sl}",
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
    return {
        "macro_f1": macro_f1(y_true, y_pred, STATUS_CLASSES),
        "accuracy": round(sum(corrects) / max(1, len(corrects)), 4),
        "accuracy_ci95": list(bootstrap_ci(corrects)),
        "ece": compute_ece(confs, corrects),
        "per_class_f1": per_class_f1(y_true, y_pred, STATUS_CLASSES),
        "slice_accuracy": {k: round(sum(v) / max(1, len(v)), 4) for k, v in sorted(slice_correct.items())},
        "total_instances": len(y_true),
        "errors_sample": errors,
    }


def main() -> None:
    test_threads = read_json(DATA_DIR / "test.json")
    ckpt = read_json(CKPT_DIR / "checkpoint.json")

    def make_model_fn(mc):
        def _fn(th):
            prior_action = False
            out = []
            for m in th.get("messages") or []:
                feats = featurize_action_msg(
                    m,
                    prior_had_action=prior_action,
                    use_polarity=bool(mc["use_polarity"]),
                    use_reply_state=bool(mc["use_reply_state"]),
                )
                lbl, conf, _ = predict_action_status(feats, mc["weights"], mc["bias"], mc["classes"], float(mc["temperature"]))
                if lbl in ("proposed", "agreed"):
                    prior_action = True
                out.append({"label": lbl, "confidence": conf})
            return out
        return _fn

    learned = eval_fn(test_threads, make_model_fn(ckpt))
    base_rule = eval_fn(test_threads, predict_rule_mention_date_baseline)
    base_frozen = eval_fn(test_threads, predict_frozen_lexical_baseline)
    ab_no_pol = eval_fn(test_threads, make_model_fn(train_and_save(use_polarity=False, use_reply_state=True, save=False)))
    ab_no_reply = eval_fn(test_threads, make_model_fn(train_and_save(use_polarity=True, use_reply_state=False, save=False)))

    strongest = max(base_rule["macro_f1"], base_frozen["macro_f1"])
    report = {
        "task_code": "DSC-AI-02",
        "model_version": ckpt["model_version"],
        "test_threads": len(test_threads),
        "beats_strongest_baseline": learned["macro_f1"] > strongest,
        "results": {
            "learned_model": learned,
            "baseline_rule_mention_date": {k: v for k, v in base_rule.items() if k != "errors_sample"},
            "baseline_frozen_lexical": {k: v for k, v in base_frozen.items() if k != "errors_sample"},
            "ablation_no_commitment_polarity": {k: v for k, v in ab_no_pol.items() if k != "errors_sample"},
            "ablation_no_reply_state": {k: v for k, v in ab_no_reply.items() if k != "errors_sample"},
        },
        "error_analysis_count": len(learned["errors_sample"]),
    }
    write_json(ART_DIR / "evaluation_report.json", report)
    print(
        f"DSC-AI-02 eval: learned_f1={learned['macro_f1']} rule_f1={base_rule['macro_f1']} "
        f"frozen_f1={base_frozen['macro_f1']} ab_no_pol={ab_no_pol['macro_f1']} ab_no_reply={ab_no_reply['macro_f1']} "
        f"beats_baseline={report['beats_strongest_baseline']}"
    )


if __name__ == "__main__":
    main()
