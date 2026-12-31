"""Unified offline inference entrypoint for Discuss AI (DSC-AI-01 & DSC-AI-02).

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

from common.text_utils import parse_vi_due_at, read_json, sha256_file, sha256_text, strip_accents  # noqa: E402
from dsc_ai_01.train import CKPT_DIR as CKPT1_DIR, featurize_message, predict_message  # noqa: E402
from dsc_ai_02.train import CKPT_DIR as CKPT2_DIR, SELF_COMMIT_CUES, featurize_action_msg, predict_action_status  # noqa: E402


def verify_checkpoint(ckpt_path: Path, sha_path: Path) -> str:
    if not ckpt_path.exists():
        raise FileNotFoundError(f"Missing trained checkpoint: {ckpt_path}")
    actual = sha256_file(ckpt_path)
    if sha_path.exists():
        expected = sha_path.read_text(encoding="utf-8").strip().split()[0]
        if expected and actual != expected:
            raise ValueError(f"Checkpoint checksum mismatch for {ckpt_path.name}")
    return actual


def normalize_messages(raw_messages) -> List[Dict[str, object]]:
    if not isinstance(raw_messages, list):
        return []
    out = []
    for m in raw_messages:
        if not isinstance(m, dict):
            continue
        status = str(m.get("status", "sent"))
        body = str(m.get("body", "")).strip()
        if status == "retracted" or not body:
            continue
        out.append({
            "id": int(m.get("id", len(out) + 1)),
            "author_id": int(m.get("author_id", 0)),
            "body": body,
            "sent_at": str(m.get("sent_at") or ""),
            "reply_to_id": int(m["reply_to_id"]) if m.get("reply_to_id") is not None else None,
            "mention_ids": [int(x) for x in (m.get("mention_ids") or []) if str(x).isdigit()],
            "is_reply": m.get("reply_to_id") is not None,
        })
    n = len(out)
    for i, m in enumerate(out):
        m["position_ratio"] = round(i / max(1, n - 1), 3)
    return out


def kind_label_vi(cls: str) -> str:
    return {
        "decision": "Quyết định",
        "disagreement": "Còn mở",
        "revision": "Điều chỉnh",
        "context": "Trao đổi",
    }.get(cls, "Trao đổi")


def handle_dsc_ai_01(payload: Dict[str, object]) -> Dict[str, object]:
    ckpt_path = CKPT1_DIR / "checkpoint.json"
    sha_path = CKPT1_DIR / "checkpoint.sha256"
    ckpt_sha = verify_checkpoint(ckpt_path, sha_path)
    ckpt = read_json(ckpt_path)

    messages = normalize_messages(payload.get("messages"))
    snap_hash = str(payload.get("input_snapshot") or sha256_text(json.dumps(messages, ensure_ascii=False)))

    if not messages:
        return {
            "task_code": "DSC-AI-01",
            "model_version": ckpt["model_version"],
            "checkpoint_sha256": ckpt_sha,
            "schema_version": 2,
            "input_snapshot": snap_hash,
            "cutoff": payload.get("cutoff"),
            "items": [],
            "disagreements": [],
            "confidence": 0.0,
            "abstained": True,
            "reason": "Không có tin nhắn hợp lệ để tóm tắt.",
        }

    scored = []
    disagreements = []
    confs = []
    for m in messages:
        feats = featurize_message(m, bool(ckpt["use_discourse"]), bool(ckpt["use_graph"]))
        lbl, conf, _ = predict_message(feats, ckpt["weights"], ckpt["bias"], ckpt["classes"], float(ckpt["temperature"]))
        if lbl == "noise" or conf < float(ckpt["abstain_threshold"]):
            continue
        item = {
            "kind": kind_label_vi(lbl),
            "label": lbl,
            "quote": m["body"][:300],
            "author_id": m["author_id"],
            "message_ids": [m["id"]],
            "confidence": conf,
        }
        scored.append(item)
        confs.append(conf)
        if lbl in ("disagreement", "revision"):
            disagreements.append(item)

    # Keep top salient items (prioritize decision, revision, disagreement, then context)
    prio = {"decision": 0, "revision": 1, "disagreement": 2, "context": 3}
    scored.sort(key=lambda x: (prio.get(x["label"], 4), -x["confidence"], x["message_ids"][0]))
    selected = scored[:8]
    selected.sort(key=lambda x: x["message_ids"][0])

    avg_conf = round(sum(confs) / len(confs), 4) if confs else 0.0
    abstained = len(selected) == 0
    return {
        "task_code": "DSC-AI-01",
        "model_version": ckpt["model_version"],
        "checkpoint_sha256": ckpt_sha,
        "schema_version": 2,
        "input_snapshot": snap_hash,
        "cutoff": payload.get("cutoff"),
        "items": selected,
        "disagreements": disagreements[:5],
        "confidence": avg_conf,
        "abstained": abstained,
        "reason": "Không tìm thấy nội dung đủ căn cứ để tóm tắt." if abstained else None,
    }


def _thread_root(msg: Dict[str, object], by_id: Dict[int, Dict[str, object]]) -> int:
    seen = set()
    cur = msg
    while cur.get("reply_to_id") and cur["reply_to_id"] in by_id and cur["id"] not in seen:
        seen.add(cur["id"])
        cur = by_id[cur["reply_to_id"]]
    return int(cur["id"])


def handle_dsc_ai_02(payload: Dict[str, object]) -> Dict[str, object]:
    ckpt_path = CKPT2_DIR / "checkpoint.json"
    sha_path = CKPT2_DIR / "checkpoint.sha256"
    ckpt_sha = verify_checkpoint(ckpt_path, sha_path)
    ckpt = read_json(ckpt_path)

    messages = normalize_messages(payload.get("messages"))
    active_members = {int(x) for x in (payload.get("active_member_ids") or []) if str(x).isdigit()}
    snap_hash = str(payload.get("input_snapshot") or sha256_text(json.dumps(messages, ensure_ascii=False)))

    if not messages:
        return {
            "task_code": "DSC-AI-02",
            "model_version": ckpt["model_version"],
            "checkpoint_sha256": ckpt_sha,
            "schema_version": 2,
            "input_snapshot": snap_hash,
            "cutoff": payload.get("cutoff"),
            "actions": [],
            "confidence": 0.0,
            "abstained": True,
            "reason": "Không có tin nhắn hợp lệ để trích hành động.",
        }

    by_id = {m["id"]: m for m in messages}
    groups: Dict[int, Dict[str, object]] = {}
    prior_action = False
    confs = []

    for m in messages:
        feats = featurize_action_msg(m, prior_action, bool(ckpt["use_polarity"]), bool(ckpt["use_reply_state"]))
        lbl, conf, _ = predict_action_status(feats, ckpt["weights"], ckpt["bias"], ckpt["classes"], float(ckpt["temperature"]))
        if lbl == "none" or conf < float(ckpt["abstain_threshold"]):
            continue

        root_id = _thread_root(m, by_id)
        low = m["body"].lower()
        norm = strip_accents(low)
        is_self = any(c in low or c in norm for c in SELF_COMMIT_CUES)
        due_at = parse_vi_due_at(m["body"], m["sent_at"])
        confs.append(conf)

        if lbl in ("proposed", "agreed"):
            prior_action = True
            owner_id = None
            if is_self and (not active_members or m["author_id"] in active_members):
                owner_id = m["author_id"]

            if root_id not in groups:
                groups[root_id] = {
                    "title": m["body"][:200],
                    "owner_id": owner_id,
                    "due_at": due_at,
                    "detected_status": lbl,
                    "source_message_ids": [m["id"]],
                    "confidence": conf,
                }
            else:
                g = groups[root_id]
                if m["id"] not in g["source_message_ids"]:
                    g["source_message_ids"].append(m["id"])
                if lbl == "agreed" and owner_id is not None:
                    g["owner_id"] = owner_id
                    g["detected_status"] = "agreed"
                is_deadline_change = any(k in norm for k in ("doi han", "doi lich", "gia han", "thay doi han", "chuyen sang", "sang ngay", "cap nhat han"))
                if due_at is not None and g["detected_status"] != "cancelled" and (g["due_at"] is None or is_deadline_change):
                    g["due_at"] = due_at
                g["confidence"] = round(max(float(g["confidence"]), conf), 4)
        elif lbl == "cancelled":
            if root_id in groups:
                g = groups[root_id]
                g["detected_status"] = "cancelled"
                g["due_at"] = None
                if m["id"] not in g["source_message_ids"]:
                    g["source_message_ids"].append(m["id"])
            else:
                groups[root_id] = {
                    "title": m["body"][:200],
                    "owner_id": None,
                    "due_at": None,
                    "detected_status": "cancelled",
                    "source_message_ids": [m["id"]],
                    "confidence": conf,
                }
        elif lbl == "completed":
            if root_id in groups:
                g = groups[root_id]
                g["detected_status"] = "completed"
                if m["id"] not in g["source_message_ids"]:
                    g["source_message_ids"].append(m["id"])

    actions = list(groups.values())
    avg_conf = round(sum(confs) / len(confs), 4) if confs else 0.0
    abstained = len(actions) == 0
    return {
        "task_code": "DSC-AI-02",
        "model_version": ckpt["model_version"],
        "checkpoint_sha256": ckpt_sha,
        "schema_version": 2,
        "input_snapshot": snap_hash,
        "cutoff": payload.get("cutoff"),
        "actions": actions,
        "confidence": avg_conf,
        "abstained": abstained,
        "reason": "Chưa tìm thấy đề nghị hành động đủ rõ ràng trong hội thoại." if abstained else None,
    }


def main() -> None:
    try:
        raw = sys.stdin.read()
        payload = json.loads(raw) if raw.strip() else {}
        if not isinstance(payload, dict):
            raise ValueError("Payload phải là JSON object.")
        task = str(payload.get("task_code", ""))
        if task == "DSC-AI-01":
            result = handle_dsc_ai_01(payload)
        elif task == "DSC-AI-02":
            result = handle_dsc_ai_02(payload)
        else:
            result = {"error": f"task_code không hợp lệ: '{task}'"}
        sys.stdout.write(json.dumps(result, ensure_ascii=False))
    except Exception as exc:
        sys.stdout.write(json.dumps({"error": str(exc)}, ensure_ascii=False))
        sys.exit(1)


if __name__ == "__main__":
    main()
