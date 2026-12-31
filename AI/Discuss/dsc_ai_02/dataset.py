"""Strictly template-disjoint grouped benchmark dataset generator for DSC-AI-02 (v2).

Partitions ALL template pools (including NO_ACTION_TPL, PROPOSED, AGREED, CANCEL, DONE)
across train/val/test so template_skeleton_overlap == 0!
NOTE: Synthetic benchmark for offline robustness testing; does NOT replace real enterprise chats under DATA-01.
"""

from __future__ import annotations

import random
import re
import sys
from datetime import datetime, timedelta
from pathlib import Path
from typing import Dict, List

ROOT = Path(__file__).resolve().parents[1]
if str(ROOT) not in sys.path:
    sys.path.insert(0, str(ROOT))

from common.text_utils import VN_TZ, parse_vi_due_at, sha256_text, strip_accents, write_json  # noqa: E402

DATA_DIR = ROOT / "data" / "dsc_ai_02"
ART_DIR = Path(__file__).resolve().parent / "artifacts"

STATUS_CLASSES = ["none", "proposed", "agreed", "cancelled", "completed"]

TASKS_POOL = {
    "train": [
        "gửi báo cáo tuần", "kiểm thử giao diện mobile", "cập nhật tài liệu hướng dẫn",
        "đối soát hóa đơn tháng 12", "sửa lỗi phân quyền thư mục", "chuẩn bị slide demo",
        "sao lưu cơ sở dữ liệu", "rà soát log bảo mật", "chốt hợp đồng nhà cung cấp",
        "tối ưu truy vấn tìm kiếm", "xuất file PDF nghiệm thu", "kiểm tra queue worker",
    ],
    "val": [
        "dọn dữ liệu thử nghiệm", "viết test cho rate limit", "cấu hình SSL staging",
        "review pull request mới",
    ],
    "test": [
        "đồng bộ kho tài liệu", "cập nhật sơ đồ ERD", "đo lại thời gian phản hồi",
        "kiểm tra sao lưu định kỳ",
    ],
}

DEADLINES = [
    "trước 16h ngày mai", "lúc 14:30 ngày mai", "sáng thứ Sáu lúc 9h",
    "trước 17:00 ngày 30/12/2026", "hôm nay lúc 18h", "trước 10h thứ Hai",
    "tuần sau lúc 15h", "ngày 05/01/2027 lúc 11:30",
]

NAMES = [(1, "An"), (2, "Bình"), (3, "Chi"), (4, "Dũng"), (5, "Hà"), (6, "Minh")]

PROPOSED_TPL = {
    "train": [
        "Nhờ nhóm {task} {dl} nhé.",
        "Đề xuất ai đó hỗ trợ {task} {dl}.",
        "Cần {task} {dl} để kịp buổi review.",
        "Mọi người xem giúp việc {task} {dl}.",
        "de xuat ai do ho tro {task} {dl}",
        "Nhờ team rà soát giúp {task} {dl} nha.",
    ],
    "val": [
        "Phiền cả nhà xử lý sớm {task} {dl}.",
        "nho moi nguoi lam giup {task} {dl} nhe",
    ],
    "test": [
        "Mong team hỗ trợ hoàn thiện {task} {dl}.",
        "can mot ban nhan phan {task} {dl}",
    ],
}

AGREED_SELF_TPL = {
    "train": [
        "Mình sẽ {task} {dl}.",
        "Tôi nhận {task} {dl} nhé.",
        "Em chốt nhận phần {task} {dl} ạ.",
        "OK mình lo {task} {dl}.",
        "em chot nhan {task} {dl}",
        "ok minh lo {task} {dl}",
        "Mình nhận {task} {dl} nha.",
    ],
    "val": [
        "Để mình ôm luôn phần {task} {dl} cho.",
        "toi se phu trach {task} {dl} nhe",
    ],
    "test": [
        "Giao {task} qua mình xử lý {dl} nhé.",
        "minh chiu trach nhiem {task} {dl} nha",
    ],
}

CANCEL_TPL = {
    "train": [
        "Hủy việc {task} nhé.",
        "Không cần {task} nữa đâu.",
        "Bỏ qua hạng mục {task}, mình rút lại yêu cầu.",
        "Dừng kế hoạch {task} lại giúp mình.",
        "bo qua {task} nhe, rut lai yeu cau",
        "huy {task} di, khong can nua",
    ],
    "val": [
        "Thôi khỏi làm {task} nữa nha mọi người.",
        "dung viec {task} lai giup em nhe",
    ],
    "test": [
        "Nhờ hủy bỏ đầu việc {task} đã giao sáng nay.",
        "khong lam {task} nua dau ca nha oi",
    ],
}

DONE_TPL = {
    "train": [
        "Mình đã hoàn thành {task} rồi nhé.",
        "Xong phần {task} rồi ạ, mọi người kiểm tra.",
        "Đã {task} xong từ sáng nay rồi.",
        "xong phan {task} roi a",
        "minh lam xong {task} roi nha",
        "Em làm xong {task} rồi, mọi người duyệt giúp.",
    ],
    "val": [
        "Mình đẩy xong {task} lên hệ thống rồi nha.",
        "hoan tat {task} xong tu chieu nay roi",
    ],
    "test": [
        "Phần {task} đã xử lý dứt điểm rồi cả team.",
        "da gui ket qua {task} xong roi a",
    ],
}

NO_ACTION_TPL = {
    "train": [
        "Mình sẽ làm gì ở phần {task} vậy?",
        "Ai phụ trách {task} thế?",
        "Không nhận phần {task} được vì mình bận lịch khác.",
        "Chưa chắc có kịp {task} không nữa.",
        "Hôm nay thời tiết dễ chịu quá haha.",
        "Cảm ơn mọi người đã hỗ trợ nhé!",
        "Đùa thôi ai rảnh mà {task} lúc nửa đêm :))",
        "cam on ca nha da ho tro nhiet tinh",
        "Bạn có thể {task} không?",
        "Mình không nhận {task} đâu nhé, đang quá tải.",
    ],
    "val": [
        "Tuần này bận quá chắc không ôm nổi {task}.",
        "Có ai thấy tài liệu {task} để ở đâu không?",
        "Trưa nay cả phòng đi ăn gì vậy?",
    ],
    "test": [
        "Chiều nay trời mát ghê mọi người ơi.",
        "Liệu phần {task} này ai đang theo dõi thế?",
        "Xin lỗi mình bận họp nên từ chối {task} nhé.",
    ],
}


def skeleton(text: str) -> str:
    t = strip_accents(re.sub(r"\s+", " ", text.lower().strip()))
    t = re.sub(r"\d+", "<N>", t)
    return t


def build_thread(rng: random.Random, idx: int, split: str) -> Dict[str, object]:
    group_id = f"dsc2v2-{split}-{idx:04d}"
    base_dt = datetime(2026, 12, 27 + (idx % 4), 9, 0, 0, tzinfo=VN_TZ)
    task = rng.choice(TASKS_POOL[split])
    dl = rng.choice(DEADLINES)
    participants = rng.sample(NAMES, k=3)
    (id_a, _), (id_b, _), (id_c, _) = participants
    slice_tag = rng.choice(["standard", "standard", "no_action", "deadline_update", "cancel", "completed", "negation_question", "combined_hard"])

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
        add_msg(id_a, rng.choice(NO_ACTION_TPL[split]).format(task=task), "none", 0)
        add_msg(id_b, rng.choice(NO_ACTION_TPL[split]).format(task=task), "none", 5, reply_to=1)
    elif slice_tag == "negation_question":
        add_msg(id_a, rng.choice(NO_ACTION_TPL[split]).format(task=task), "none", 0, mention_id=id_b)
        add_msg(id_b, rng.choice(NO_ACTION_TPL[split]).format(task=task), "none", 4, reply_to=1)
    elif slice_tag == "deadline_update":
        r = add_msg(id_a, rng.choice(PROPOSED_TPL[split]).format(task=task, dl=dl), "proposed", 0, mention_id=id_b)
        add_msg(id_b, rng.choice(AGREED_SELF_TPL[split]).format(task=task, dl=""), "agreed", 6, reply_to=r, expected_owner=id_b)
        new_dl = rng.choice(["5 giờ chiều ngày mai", "17:30 ngày 30/12/2026", "14h thứ Sáu"])
        add_msg(id_a, rng.choice(PROPOSED_TPL[split]).format(task=task, dl=new_dl), "proposed", 12, reply_to=r)
    elif slice_tag == "cancel":
        r = add_msg(id_a, rng.choice(AGREED_SELF_TPL[split]).format(task=task, dl=dl), "agreed", 0, expected_owner=id_a)
        add_msg(id_a, rng.choice(CANCEL_TPL[split]).format(task=task), "cancelled", 10, reply_to=r)
    elif slice_tag == "completed":
        r = add_msg(id_a, rng.choice(PROPOSED_TPL[split]).format(task=task, dl=dl), "proposed", 0)
        add_msg(id_b, rng.choice(DONE_TPL[split]).format(task=task), "completed", 20, reply_to=r, expected_owner=id_b)
    elif slice_tag == "combined_hard":
        add_msg(id_c, rng.choice(NO_ACTION_TPL[split]).format(task=task), "none", 0)
        r = add_msg(id_a, rng.choice(PROPOSED_TPL[split]).format(task=task, dl=dl), "proposed", 5, mention_id=id_c)
        add_msg(id_b, rng.choice(AGREED_SELF_TPL[split]).format(task=task, dl=dl), "agreed", 9, reply_to=r, expected_owner=id_b)
        add_msg(id_a, rng.choice(CANCEL_TPL[split]).format(task=task), "cancelled", 18, reply_to=r)
    else:
        r = add_msg(id_a, rng.choice(PROPOSED_TPL[split]).format(task=task, dl=dl), "proposed", 0)
        if rng.random() < 0.8:
            add_msg(id_b, rng.choice(AGREED_SELF_TPL[split]).format(task=task, dl=dl), "agreed", 7, reply_to=r, expected_owner=id_b)
        if rng.random() < 0.4:
            add_msg(id_c, rng.choice(NO_ACTION_TPL[split]).format(task=task), "none", 11)

    return {
        "thread_id": f"DSC2-{split[:2].upper()}-{idx:04d}",
        "group_id": group_id,
        "slice": slice_tag,
        "task": task,
        "messages": msgs,
        "participants": {str(uid): name for uid, name in participants},
    }


def generate(total: int = 720, seed: int = 20261231) -> None:
    rng = random.Random(seed)
    n_train = int(total * 0.70)
    n_val = int(total * 0.15)
    n_test = total - n_train - n_val
    idx = 1
    splits = {}
    for name, count in (("train", n_train), ("val", n_val), ("test", n_test)):
        rows = []
        for _ in range(count):
            rows.append(build_thread(rng, idx, name))
            idx += 1
        splits[name] = rows

    tr_sk = {skeleton(str(m["body"])) for t in splits["train"] for m in t["messages"] if m["body"]}
    te_sk = {skeleton(str(m["body"])) for t in splits["test"] for m in t["messages"] if m["body"]}
    ov = len(tr_sk & te_sk)
    ov_ratio = ov / max(1, len(te_sk))
    assert ov == 0, f"Template skeleton overlap detected between train and test: {ov}/{len(te_sk)}"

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
        "dataset_version": "v2-template-disjoint",
        "seed": seed,
        "total_threads": total,
        "total_instances": total_instances,
        "classes": STATUS_CLASSES,
        "split_counts": {k: len(v) for k, v in splits.items()},
        "template_skeleton_overlap": ov,
        "template_skeleton_overlap_ratio": round(ov_ratio, 4),
        "test_slices": {s: sum(1 for t in splits["test"] if t["slice"] == s) for s in sorted({t["slice"] for t in splits["test"]})},
        "source_note": "Strictly template-disjoint synthetic Vietnamese/English action extraction benchmark (offline, NOT real enterprise data per DATA-01).",
    }
    write_json(ART_DIR / "manifest.json", manifest)
    write_json(ART_DIR / "split_hashes.json", hashes)
    print(f"DSC-AI-02 v2 dataset ready: {total} threads, {total_instances} instances (skeleton_overlap={ov}/{len(te_sk)}) -> {DATA_DIR}")


if __name__ == "__main__":
    generate()
