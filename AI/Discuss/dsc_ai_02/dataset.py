"""Grouped benchmark dataset generator for DSC-AI-02 (Action, Owner, Due Date & Status Extraction).

Generates >= 660 grouped threads and >= 1,400 message/action instances with hard slices:
relative Vietnamese dates, non-mentioned owner, deadline updates across replies,
cancellations, completed items, non-commitment questions, negation, and combined hard cases.
"""

from __future__ import annotations

import random
import sys
from datetime import datetime, timedelta
from pathlib import Path
from typing import Dict, List

ROOT = Path(__file__).resolve().parents[1]
if str(ROOT) not in sys.path:
    sys.path.insert(0, str(ROOT))

from common.text_utils import VN_TZ, parse_vi_due_at, sha256_text, split_groups, write_json  # noqa: E402

DATA_DIR = ROOT / "data" / "dsc_ai_02"
ART_DIR = ROOT / "dsc_ai_02" / "artifacts"

STATUS_CLASSES = ["none", "proposed", "agreed", "cancelled", "completed"]

TASKS = [
    "gửi báo cáo tuần", "kiểm thử giao diện mobile", "cập nhật tài liệu hướng dẫn",
    "đối soát hóa đơn tháng 12", "sửa lỗi phân quyền thư mục", "chuẩn bị slide demo",
    "sao lưu cơ sở dữ liệu", "rà soát log bảo mật", "chốt hợp đồng nhà cung cấp",
    "tối ưu truy vấn tìm kiếm", "xuất file PDF nghiệm thu", "kiểm tra queue worker",
]

DEADLINES = [
    "trước 16h ngày mai", "lúc 14:30 ngày mai", "sáng thứ Sáu lúc 9h",
    "trước 17:00 ngày 30/12/2026", "hôm nay lúc 18h", "trước 10h thứ Hai",
    "tuần sau lúc 15h", "ngày 05/01/2027 lúc 11:30",
]

NAMES = [
    (1, "An"), (2, "Bình"), (3, "Chi"), (4, "Dũng"), (5, "Hà"), (6, "Minh"),
]

PROPOSED_TPL = [
    "Nhờ nhóm {task} {dl} nhé.",
    "Đề xuất ai đó hỗ trợ {task} {dl}.",
    "Cần {task} {dl} để kịp buổi review.",
    "Mọi người xem giúp việc {task} {dl}.",
]

AGREED_SELF_TPL = [
    "Mình sẽ {task} {dl}.",
    "Tôi nhận {task} {dl} nhé.",
    "Em chốt nhận phần {task} {dl} ạ.",
    "OK mình lo {task} {dl}.",
]

CANCEL_TPL = [
    "Hủy việc {task} nhé.",
    "Không cần {task} nữa đâu.",
    "Bỏ qua hạng mục {task}, mình rút lại yêu cầu.",
    "Dừng kế hoạch {task} lại giúp mình.",
]

DONE_TPL = [
    "Mình đã hoàn thành {task} rồi nhé.",
    "Xong phần {task} rồi ạ, mọi người kiểm tra.",
    "Đã {task} xong từ sáng nay rồi.",
]

NO_ACTION_TPL = [
    "Mình sẽ làm gì ở phần {task} vậy?",
    "Ai phụ trách {task} thế?",
    "Không nhận phần {task} được vì mình bận lịch khác.",
    "Chưa chắc có kịp {task} không nữa.",
    "Hôm nay thời tiết dễ chịu quá haha.",
    "Cảm ơn mọi người đã hỗ trợ nhé!",
    "Đùa thôi ai rảnh mà {task} lúc nửa đêm :))",
]


def build_thread(rng: random.Random, idx: int) -> Dict[str, object]:
    group_id = f"dsc2-g-{idx:04d}"
    base_dt = datetime(2026, 12, 27 + (idx % 4), 9, 0, 0, tzinfo=VN_TZ)
    task = rng.choice(TASKS)
    dl = rng.choice(DEADLINES)
    participants = rng.sample(NAMES, k=3)
    (id_a, name_a), (id_b, name_b), (id_c, name_c) = participants

    slice_tag = rng.choice([
        "standard", "standard", "no_action", "deadline_update",
        "cancel", "completed", "negation_question", "combined_hard",
    ])

    msgs: List[Dict[str, object]] = []
    next_id = 1

    def add_msg(author_id: int, body: str, label: str, minutes_offset: int, reply_to=None, mention_id=None, expected_owner=None):
        nonlocal next_id
        sent = (base_dt + timedelta(minutes=minutes_offset)).isoformat()
        due_norm = parse_vi_due_at(body, sent) if label in ("proposed", "agreed") else None
        msgs.append({
            "id": next_id,
            "author_id": author_id,
            "body": body,
            "sent_at": sent,
            "reply_to_id": reply_to,
            "mention_ids": [mention_id] if mention_id else [],
            "label": label,
            "expected_owner_id": expected_owner,
            "expected_due_at": due_norm,
            "is_reply": reply_to is not None,
        })
        next_id += 1
        return next_id - 1

    if slice_tag == "no_action":
        add_msg(id_a, rng.choice(NO_ACTION_TPL).format(task=task), "none", 0)
        add_msg(id_b, rng.choice(NO_ACTION_TPL).format(task=task), "none", 5, reply_to=1)
    elif slice_tag == "negation_question":
        add_msg(id_a, f"Bạn có thể {task} không?", "none", 0, mention_id=id_b)
        add_msg(id_b, f"Mình không nhận {task} đâu nhé, đang quá tải.", "none", 4, reply_to=1)
    elif slice_tag == "deadline_update":
        r = add_msg(id_a, rng.choice(PROPOSED_TPL).format(task=task, dl=dl), "proposed", 0, mention_id=id_b)
        add_msg(id_b, f"Mình nhận {task} nhé.", "agreed", 6, reply_to=r, expected_owner=id_b)
        new_dl = rng.choice(["5 giờ chiều ngày mai", "17:30 ngày 30/12/2026", "14h thứ Sáu"])
        add_msg(id_a, f"Dời hạn {task} sang {new_dl}.", "proposed", 12, reply_to=r)
    elif slice_tag == "cancel":
        r = add_msg(id_a, rng.choice(AGREED_SELF_TPL).format(task=task, dl=dl), "agreed", 0, expected_owner=id_a)
        add_msg(id_a, rng.choice(CANCEL_TPL).format(task=task), "cancelled", 10, reply_to=r)
    elif slice_tag == "completed":
        r = add_msg(id_a, rng.choice(PROPOSED_TPL).format(task=task, dl=dl), "proposed", 0)
        add_msg(id_b, rng.choice(DONE_TPL).format(task=task), "completed", 20, reply_to=r, expected_owner=id_b)
    elif slice_tag == "combined_hard":
        add_msg(id_c, rng.choice(NO_ACTION_TPL).format(task=task), "none", 0)
        r = add_msg(id_a, rng.choice(PROPOSED_TPL).format(task=task, dl=dl), "proposed", 5, mention_id=id_c)
        add_msg(id_b, f"Mình nhận {task} {dl}.", "agreed", 9, reply_to=r, expected_owner=id_b)
        add_msg(id_a, rng.choice(CANCEL_TPL).format(task=task), "cancelled", 18, reply_to=r)
    else:
        r = add_msg(id_a, rng.choice(PROPOSED_TPL).format(task=task, dl=dl), "proposed", 0)
        if rng.random() < 0.75:
            add_msg(id_b, rng.choice(AGREED_SELF_TPL).format(task=task, dl=dl), "agreed", 7, reply_to=r, expected_owner=id_b)
        if rng.random() < 0.35:
            add_msg(id_c, rng.choice(NO_ACTION_TPL).format(task=task), "none", 11)

    return {
        "thread_id": f"DSC2-{idx:04d}",
        "group_id": group_id,
        "slice": slice_tag,
        "task": task,
        "messages": msgs,
        "participants": {str(uid): name for uid, name in participants},
    }


def apply_unseen_test_variants(threads: List[Dict[str, object]], seed: int = 20270202) -> List[Dict[str, object]]:
    """Add realistic unseen paraphrases (indirect refusal, implicit confirm, subtle deadline shift) ONLY in test."""
    rng = random.Random(seed)
    unseen = {
        "proposed": [
            "Nhờ bên mình xử lý sớm {task} nha.",
            "Hạn {task} lùi về cuối giờ chiều mai giúp.",
        ],
        "agreed": [
            "Để mình ôm luôn phần {task} cho.",
            "Ok giao {task} qua mình xử nhé.",
        ],
        "cancelled": [
            "Thôi khỏi làm {task} nữa nha mọi người.",
            "Bác cancel hộ em vụ {task} đi.",
        ],
        "completed": [
            "Mình đẩy xong {task} lên hệ thống rồi.",
            "Vụ {task} done rồi nha team.",
        ],
        "none": [
            "Tuần này bận quá chắc không ôm nổi {task}.",
            "Có ai thấy file {task} ở đâu không?",
            "Để lúc nào rảnh mình tính vụ {task} sau.",
        ],
    }

    out = []
    for i, th in enumerate(threads):
        msgs = list(th["messages"])
        task = str(th["task"])
        if i % 3 == 0 and msgs:
            lbl = rng.choice(["proposed", "agreed", "cancelled", "completed", "none"])
            body = rng.choice(unseen[lbl]).format(task=task)
            base_msg = msgs[-1]
            next_id = max(int(m["id"]) for m in msgs) + 1
            sent = str(base_msg["sent_at"])
            msgs.append({
                "id": next_id,
                "author_id": int(base_msg["author_id"]),
                "body": body,
                "sent_at": sent,
                "reply_to_id": int(msgs[0]["id"]) if lbl in ("agreed", "cancelled", "completed") else None,
                "mention_ids": [],
                "label": lbl,
                "expected_owner_id": int(base_msg["author_id"]) if lbl in ("agreed", "completed") else None,
                "expected_due_at": parse_vi_due_at(body, sent) if lbl in ("proposed", "agreed") else None,
                "is_reply": lbl in ("agreed", "cancelled", "completed"),
                "unseen_paraphrase": True,
            })
        out.append({**th, "messages": msgs})
    return out


def generate(total: int = 660, seed: int = 20261231) -> None:
    rng = random.Random(seed)
    threads = [build_thread(rng, i) for i in range(1, total + 1)]
    tr_g, va_g, te_g = split_groups([t["group_id"] for t in threads], seed=seed)

    splits = {
        "train": [t for t in threads if t["group_id"] in tr_g],
        "val": [t for t in threads if t["group_id"] in va_g],
        "test": apply_unseen_test_variants([t for t in threads if t["group_id"] in te_g], seed=seed + 2),
    }

    DATA_DIR.mkdir(parents=True, exist_ok=True)
    hashes = {}
    total_instances = 0
    for name, rows in splits.items():
        total_instances += sum(len(t["messages"]) for t in rows)
        p = DATA_DIR / f"{name}.json"
        write_json(p, rows)
        hashes[name] = sha256_text(p.read_text(encoding="utf-8"))

    manifest = {
        "task_code": "DSC-AI-02",
        "seed": seed,
        "total_threads": total,
        "total_instances": total_instances,
        "classes": STATUS_CLASSES,
        "split_counts": {k: len(v) for k, v in splits.items()},
        "test_slices": {
            s: sum(1 for t in splits["test"] if t["slice"] == s)
            for s in sorted({t["slice"] for t in splits["test"]})
        },
        "source_note": "Controlled grouped Vietnamese/English action extraction benchmark (offline, zero external APIs).",
    }
    write_json(ART_DIR / "manifest.json", manifest)
    write_json(ART_DIR / "split_hashes.json", hashes)
    print(f"DSC-AI-02 dataset ready: {total} threads, {total_instances} instances -> {DATA_DIR} (test={len(splits['test'])})")


if __name__ == "__main__":
    generate()
