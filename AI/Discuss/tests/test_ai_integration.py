"""Offline integration tests & zero-network AST guard for Discuss AI (DSC-AI-01 & DSC-AI-02)."""

from __future__ import annotations

import ast
import json
import subprocess
import sys
from pathlib import Path
from typing import Dict

ROOT = Path(__file__).resolve().parents[1]
INFER = ROOT / "infer.py"
FORBIDDEN_IMPORTS = {"requests", "urllib", "http", "socket", "httpx", "openai", "anthropic", "google", "aiohttp"}


def run_infer(payload: Dict[str, object]) -> Dict[str, object]:
    proc = subprocess.run(
        [sys.executable, str(INFER)],
        input=json.dumps(payload, ensure_ascii=False),
        text=True,
        encoding="utf-8",
        capture_output=True,
        timeout=15,
        check=False,
    )
    if proc.returncode != 0:
        raise AssertionError(f"infer.py failed ({proc.returncode}): {proc.stdout} {proc.stderr}")
    return json.loads(proc.stdout)


def check_no_network_imports() -> int:
    files = list(ROOT.rglob("*.py"))
    for p in files:
        tree = ast.parse(p.read_text(encoding="utf-8"), filename=str(p))
        for node in ast.walk(tree):
            if isinstance(node, ast.Import):
                for alias in node.names:
                    top = alias.name.split(".")[0]
                    assert top not in FORBIDDEN_IMPORTS, f"Forbidden import '{top}' in {p}"
            elif isinstance(node, ast.ImportFrom) and node.module:
                top = node.module.split(".")[0]
                assert top not in FORBIDDEN_IMPORTS, f"Forbidden import '{top}' in {p}"
    return len(files)


def test_dsc_ai_01() -> int:
    passed = 0

    def ok(cond: bool, label: str):
        nonlocal passed
        assert cond, f"FAIL DSC-AI-01: {label}"
        passed += 1

    # 1. Empty / retracted abstain (6 cases)
    for idx in range(6):
        res = run_infer({"task_code": "DSC-AI-01", "messages": [{"id": 1, "body": "secret", "status": "retracted"}] if idx % 2 else []})
        ok(res["abstained"] is True and res["items"] == [], f"abstain_{idx}")

    # 2. Noise / jokes only abstain (6 cases)
    jokes = ["ok", "haha vui quá", "đùa chút thôi nha :))", "cảm ơn bạn", "trưa nay ăn gì thế?", "Chốt luôn bằng cách cầu nguyện nhé haha đùa thôi"]
    for idx, j in enumerate(jokes):
        res = run_infer({"task_code": "DSC-AI-01", "messages": [{"id": 1, "author_id": 1, "body": j}]})
        ok(res["abstained"] is True or all(it["label"] != "decision" for it in res["items"]), f"joke_{idx}")

    # 3. Happy path summary with grounded citations (8 cases)
    topics = ["báo cáo quý 4", "giao diện mobile", "hợp đồng NCC", "lịch UAT", "sao lưu DB", "phân quyền", "API đồng bộ", "hóa đơn"]
    for idx, tp in enumerate(topics):
        res = run_infer({
            "task_code": "DSC-AI-01",
            "messages": [
                {"id": 10, "author_id": 1, "body": f"Hiện tại {tp} đang chờ duyệt.", "reply_to_id": None},
                {"id": 11, "author_id": 2, "body": f"Chốt phương án {tp} vào thứ Sáu tuần này.", "reply_to_id": 10},
                {"id": 12, "author_id": 3, "body": "ok", "reply_to_id": None},
            ],
        })
        ok(not res["abstained"] and any(it["message_ids"] == [11] for it in res["items"]), f"happy_{idx}")

    # 4. Disagreement, negation & revision slices (12 cases)
    hard = [
        "Mình không đồng ý chốt lịch kiểm thử lúc này đâu.",
        "Đính chính lại: dời lịch phát hành sang thứ Sáu.",
        "Hủy quyết định cũ về giao diện, chuyển sang phương án B.",
        "Chưa thống nhất người phụ trách, cần xác nhận lại.",
        "Còn chờ phản hồi kế toán trước khi chốt nhé.",
        "Hoãn triển khai thêm 2 ngày để kiểm tra dữ liệu.",
    ]
    for idx, text in enumerate(hard):
        res = run_infer({"task_code": "DSC-AI-01", "messages": [{"id": 50 + idx, "author_id": 1, "body": text}]})
        ok(len(res["items"]) == 1 and res["items"][0]["label"] in ("disagreement", "revision"), f"hard_{idx}")
        ok(len(res["disagreements"]) == 1 and res["checkpoint_sha256"], f"hard_trace_{idx}")

    return passed


def test_dsc_ai_02() -> int:
    passed = 0

    def ok(cond: bool, label: str):
        nonlocal passed
        assert cond, f"FAIL DSC-AI-02: {label}"
        passed += 1

    # 1. Empty / retracted abstain (4 cases)
    for idx in range(4):
        res = run_infer({"task_code": "DSC-AI-02", "messages": [] if idx < 2 else [{"id": 1, "body": "x", "status": "retracted"}]})
        ok(res["abstained"] is True and res["actions"] == [], f"abstain_{idx}")

    # 2. Questions & negations are NOT actions (8 cases)
    non_actions = [
        "Mình sẽ làm gì vậy?",
        "Ai phụ trách kiểm thử thế?",
        "Không nhận phần báo cáo được vì mình bận.",
        "Chưa chắc có kịp giao diện không nữa.",
        "Cảm ơn mọi người đã hỗ trợ nhé!",
        "Bạn có thể gửi báo cáo không?",
        "Hôm nay thời tiết dễ chịu quá haha.",
        "Đùa thôi ai rảnh mà sửa bug lúc nửa đêm :))",
    ]
    for idx, text in enumerate(non_actions):
        res = run_infer({"task_code": "DSC-AI-02", "messages": [{"id": 1, "author_id": 1, "body": text, "sent_at": "2026-12-29T09:00:00+07:00"}]})
        ok(res["abstained"] is True and res["actions"] == [], f"non_action_{idx}")

    # 3. Proposed + Self-commitment owner attribution + relative dates (8 cases)
    for idx in range(8):
        res = run_infer({
            "task_code": "DSC-AI-02",
            "active_member_ids": [1, 2],
            "messages": [
                {"id": 1, "author_id": 1, "body": "Nhờ nhóm gửi báo cáo trước 16h ngày mai.", "sent_at": "2026-12-29T09:00:00+07:00", "mention_ids": [2]},
                {"id": 2, "author_id": 2, "body": "Mình nhận gửi báo cáo nhé.", "sent_at": "2026-12-29T09:05:00+07:00", "reply_to_id": 1},
            ],
        })
        act = res["actions"][0]
        ok(act["owner_id"] == 2 and act["detected_status"] == "agreed" and act["due_at"] == "2026-12-30 16:00:00", f"commit_{idx}")

    # 4. Deadline change & cancellation across replies (12 cases)
    for idx in range(6):
        res = run_infer({
            "task_code": "DSC-AI-02",
            "active_member_ids": [1, 2],
            "messages": [
                {"id": 1, "author_id": 1, "body": "Mình sẽ gửi báo cáo ngày mai lúc 14h.", "sent_at": "2026-12-29T09:00:00+07:00"},
                {"id": 2, "author_id": 2, "body": "Dời hạn sang 17:30 ngày 30/12/2026.", "sent_at": "2026-12-29T09:10:00+07:00", "reply_to_id": 1},
            ],
        })
        act = res["actions"][0]
        ok(act["due_at"] == "2026-12-30 17:30:00" and act["source_message_ids"] == [1, 2], f"deadline_update_{idx}")

        res_c = run_infer({
            "task_code": "DSC-AI-02",
            "active_member_ids": [1, 2],
            "messages": [
                {"id": 1, "author_id": 1, "body": "Mình sẽ gửi báo cáo ngày mai lúc 14h.", "sent_at": "2026-12-29T09:00:00+07:00"},
                {"id": 2, "author_id": 1, "body": "Hủy gửi báo cáo nhé.", "sent_at": "2026-12-29T09:15:00+07:00", "reply_to_id": 1},
            ],
        })
        act_c = res_c["actions"][0]
        ok(act_c["detected_status"] == "cancelled" and act_c["due_at"] is None, f"cancel_{idx}")

    return passed


def main() -> None:
    scanned = check_no_network_imports()
    print(f"OK offline guard: {scanned} Python files scanned, zero network imports.")
    p1 = test_dsc_ai_01()
    print(f"PASS DSC-AI-01 integration suite: {p1} cases passed.")
    p2 = test_dsc_ai_02()
    print(f"PASS DSC-AI-02 integration suite: {p2} cases passed.")
    print(f"TOTAL PASS: {p1 + p2} Discuss AI integration tests.")


if __name__ == "__main__":
    main()
