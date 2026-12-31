"""Unified offline inference entrypoint for Documents AI (DOC-AI-01 & DOC-AI-02).

Reads a single JSON object from stdin and writes a single JSON object to stdout.
Zero external network calls, zero third-party APIs.
"""

from __future__ import annotations

import json
import sys
from pathlib import Path
from typing import Dict, List

ROOT = Path(__file__).resolve().parent
if str(ROOT) not in sys.path:
    sys.path.insert(0, str(ROOT))

from common.text_utils import read_json, sha256_file, sha256_text, strip_accents  # noqa: E402
from doc_ai_01.dataset import FOLDER_TAXONOMY  # noqa: E402
from doc_ai_01.train import CKPT_DIR as CKPT1_DIR, featurize, predict_with_dict  # noqa: E402
from doc_ai_02.dataset import SCHEMAS  # noqa: E402
from doc_ai_02.train import CKPT_DIR as CKPT2_DIR, extract_with_model  # noqa: E402


def verify_checkpoint(ckpt_path: Path, sha_path: Path) -> str:
    if not ckpt_path.exists():
        raise FileNotFoundError(f"Missing trained checkpoint: {ckpt_path}")
    actual = sha256_file(ckpt_path)
    if sha_path.exists():
        expected = sha_path.read_text(encoding="utf-8").strip().split()[0]
        if expected and actual != expected:
            raise ValueError(f"Checkpoint checksum mismatch for {ckpt_path.name}")
    return actual


def find_source_spans(text: str, doc_type: str, max_spans: int = 3) -> List[Dict[str, object]]:
    hint_words = {
        "invoice": ["hoa don", "vat", "gtgt", "mst", "ma so thue", "tong tien", "thanh toan", "inv-", "receipt", "billing", "amount due"],
        "purchase_order": ["don dat hang", "dat mua", "purchase order", "po-", "giao hang", "so luong", "bao gia", "replenishment", "ship"],
        "contract": ["hop dong", "thoa thuan", "phap ly", "ben a", "ben b", "chu ky", "dieu 1", "bao mat", "agreement", "confidential", "liability"],
        "meeting_minutes": ["bien ban", "chu tri", "thu ky", "tham du", "ket luan", "cuoc hop", "thong nhat", "action item", "sync notes", "agenda"],
        "hr_policy": ["quy che", "nhan su", "nghi phep", "noi quy", "cham cong", "nhan vien", "bao hiem", "employee", "leave", "expense"],
        "technical_spec": ["dac ta", "api", "endpoint", "database", "docker", "redis", "postgresql", "nginx", "jwt", "rate limit", "architecture", "kien truc"],
    }
    kws = hint_words.get(doc_type, [])
    spans: List[Dict[str, object]] = []
    for idx, line in enumerate(text.replace("\r\n", "\n").split("\n"), start=1):
        norm = strip_accents(line.lower())
        if any(kw in norm for kw in kws):
            spans.append({"line": idx, "excerpt": line.strip()[:140]})
            if len(spans) >= max_spans:
                break
    return spans


def match_allowed_folders(doc_type: str, allowed_folders: List[Dict[str, object]]) -> List[Dict[str, object]]:
    if not allowed_folders or doc_type == "unknown":
        return []
    aliases = [strip_accents(a.lower()) for a in FOLDER_TAXONOMY.get(doc_type, {}).get("aliases", [])]
    extra_hints = {
        "invoice": ["hoa don", "invoice", "ke toan", "tai chinh"],
        "purchase_order": ["don mua", "mua sam", "po", "procurement"],
        "contract": ["hop dong", "phap che", "legal", "contract"],
        "meeting_minutes": ["bien ban", "hop", "minutes", "van hanh"],
        "hr_policy": ["nhan su", "hr", "noi quy", "quy che"],
        "technical_spec": ["ky thuat", "engineering", "spec", "kien truc"],
    }.get(doc_type, [])

    scored = []
    for fld in allowed_folders:
        name_norm = strip_accents(str(fld.get("name", "")).lower())
        score = 0.0
        for al in aliases:
            if al in name_norm or name_norm in al:
                score += 2.0
        for hw in extra_hints:
            if hw in name_norm:
                score += 1.0
        if score > 0:
            scored.append((score, fld))
    scored.sort(key=lambda x: (-x[0], int(x[1].get("id", 0))))
    return [
        {"folder_id": fld.get("id"), "name": fld.get("name"), "match_score": round(min(1.0, sc / 3.0), 3)}
        for sc, fld in scored[:3]
    ]


def handle_doc_ai_01(payload: Dict[str, object]) -> Dict[str, object]:
    ckpt_path = CKPT1_DIR / "checkpoint.json"
    sha_path = CKPT1_DIR / "checkpoint.sha256"
    ckpt_sha = verify_checkpoint(ckpt_path, sha_path)
    ckpt = read_json(ckpt_path)

    text = str(payload.get("text", ""))
    title = str(payload.get("title", ""))
    filename = str(payload.get("filename", ""))
    allowed_folders = payload.get("allowed_folders") or []
    if not isinstance(allowed_folders, list):
        allowed_folders = []

    snap_hash = str(payload.get("input_snapshot_hash") or sha256_text(f"{title}\n{text}"))

    # Empty or severely corrupted text => abstain safely
    if len(text.strip()) < 15:
        return {
            "task_code": "DOC-AI-01",
            "model_version": ckpt["model_version"],
            "checkpoint_sha256": ckpt_sha,
            "schema_version": "v1",
            "input_snapshot_hash": snap_hash,
            "predicted_doc_type": "unknown",
            "folder_candidates": [],
            "confidence": 0.0,
            "abstained": True,
            "unknown_reason": "Nội dung quá ngắn hoặc rỗng để phân loại tin cậy.",
            "source_spans": [],
        }

    feats = featurize(
        {"title": title, "filename": filename, "text": text},
        use_char_ngrams=bool(ckpt["use_char_ngrams"]),
        use_layout=bool(ckpt["use_layout"]),
    )
    pred_cls, conf, probs = predict_with_dict(
        feats, ckpt["weights"], ckpt["bias"], ckpt["classes"], float(ckpt["temperature"])
    )
    threshold = float(ckpt["abstain_threshold"])
    abstained = pred_cls == "unknown" or conf < threshold
    unknown_reason = None
    if abstained:
        if pred_cls == "unknown":
            unknown_reason = "Tài liệu không thuộc nhóm taxonomy đã học hoặc thiếu dấu hiệu đặc trưng."
        else:
            unknown_reason = f"Độ tin cậy ({conf:.2f}) thấp hơn ngưỡng chấp nhận ({threshold:.2f})."
        candidates: List[Dict[str, object]] = []
    else:
        candidates = match_allowed_folders(pred_cls, allowed_folders)

    return {
        "task_code": "DOC-AI-01",
        "model_version": ckpt["model_version"],
        "checkpoint_sha256": ckpt_sha,
        "schema_version": "v1",
        "input_snapshot_hash": snap_hash,
        "predicted_doc_type": "unknown" if abstained else pred_cls,
        "raw_top_class": pred_cls,
        "class_probabilities": probs,
        "folder_candidates": candidates,
        "confidence": conf,
        "abstained": abstained,
        "unknown_reason": unknown_reason,
        "source_spans": [] if abstained else find_source_spans(text, pred_cls),
    }


def handle_doc_ai_02(payload: Dict[str, object]) -> Dict[str, object]:
    ckpt_path = CKPT2_DIR / "checkpoint.json"
    sha_path = CKPT2_DIR / "checkpoint.sha256"
    ckpt_sha = verify_checkpoint(ckpt_path, sha_path)
    ckpt = read_json(ckpt_path)

    text = str(payload.get("text", ""))
    schema_code = str(payload.get("schema_code", "invoice"))
    snap_hash = str(payload.get("input_snapshot_hash") or sha256_text(f"{schema_code}\n{text}"))

    if schema_code not in SCHEMAS:
        return {
            "task_code": "DOC-AI-02",
            "model_version": ckpt["model_version"],
            "checkpoint_sha256": ckpt_sha,
            "schema_version": "v1",
            "input_snapshot_hash": snap_hash,
            "schema_code": schema_code,
            "fields": [],
            "schema_errors": [{"code": "unknown_schema", "message": f"Schema '{schema_code}' không tồn tại."}],
            "confidence": 0.0,
            "abstained": True,
            "unknown_reason": f"Schema '{schema_code}' chưa được phê duyệt.",
        }

    if len(text.strip()) < 10:
        return {
            "task_code": "DOC-AI-02",
            "model_version": ckpt["model_version"],
            "checkpoint_sha256": ckpt_sha,
            "schema_version": "v1",
            "input_snapshot_hash": snap_hash,
            "schema_code": schema_code,
            "fields": [],
            "schema_errors": [{"code": "empty_text", "message": "Nội dung rỗng."}],
            "confidence": 0.0,
            "abstained": True,
            "unknown_reason": "Văn bản đầu vào rỗng hoặc không đủ ký tự.",
        }

    extracted, schema_errors = extract_with_model(text, schema_code, ckpt)
    fields_list = []
    confs = []
    for fkey, meta in extracted.items():
        fields_list.append({
            "field_key": fkey,
            "value_type": meta["type"],
            "value": meta["value"],
            "source_page": 1 if meta["line"] is not None else None,
            "source_line_start": meta["line"],
            "source_line_end": meta["line"],
            "confidence": meta["confidence"],
        })
        if meta["type"] != "absent":
            confs.append(float(meta["confidence"]))

    avg_conf = round(sum(confs) / len(confs), 4) if confs else 0.0
    abstained = len(confs) == 0 or avg_conf < 0.35

    return {
        "task_code": "DOC-AI-02",
        "model_version": ckpt["model_version"],
        "checkpoint_sha256": ckpt_sha,
        "schema_version": "v1",
        "input_snapshot_hash": snap_hash,
        "schema_code": schema_code,
        "fields": fields_list,
        "schema_errors": schema_errors,
        "confidence": avg_conf,
        "abstained": abstained,
        "unknown_reason": "Không trích được trường nào đủ độ tin cậy theo schema." if abstained else None,
    }


def main() -> None:
    try:
        raw = sys.stdin.read()
        payload = json.loads(raw) if raw.strip() else {}
        if not isinstance(payload, dict):
            raise ValueError("Payload phải là JSON object.")
        task = str(payload.get("task_code", ""))
        if task == "DOC-AI-01":
            result = handle_doc_ai_01(payload)
        elif task == "DOC-AI-02":
            result = handle_doc_ai_02(payload)
        else:
            result = {"error": f"task_code không hợp lệ: '{task}'"}
        sys.stdout.write(json.dumps(result, ensure_ascii=False))
    except Exception as exc:
        sys.stdout.write(json.dumps({"error": str(exc)}, ensure_ascii=False))
        sys.exit(1)


if __name__ == "__main__":
    main()
