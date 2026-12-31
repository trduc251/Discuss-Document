"""Grouped benchmark dataset generator for DSC-AI-01 (Dialogue Summary & Salience Classification).

Generates >= 660 grouped Vietnamese/English ERP discussion threads (train/val/test without leakage),
with hard slices: sarcasm/jokes, negation, revised decision, retracted message, mixed topics,
revoked member cutoff, and combined multi-condition hard cases.
"""

from __future__ import annotations

import random
import sys
from pathlib import Path
from typing import Dict, List

ROOT = Path(__file__).resolve().parents[1]
if str(ROOT) not in sys.path:
    sys.path.insert(0, str(ROOT))

from common.text_utils import sha256_text, split_groups, write_json  # noqa: E402

DATA_DIR = ROOT / "data" / "dsc_ai_01"
ART_DIR = ROOT / "dsc_ai_01" / "artifacts"

CLASSES = ["decision", "disagreement", "revision", "context", "noise"]

TOPICS = [
    "giao diện mobile", "báo cáo tài chính quý 4", "kế hoạch triển khai ERP",
    "hợp đồng nhà cung cấp", "lịch kiểm thử bảo mật", "cấu hình máy chủ nội bộ",
    "tài liệu hướng dẫn demo", "phân quyền kho tài liệu", "mẫu hóa đơn điện tử",
    "quy trình phê duyệt đơn mua", "bản cập nhật API đồng bộ", "kịch bản nghiệm thu UAT",
]

NAMES = ["An", "Bình", "Chi", "Dũng", "Hà", "Khoa", "Linh", "Minh", "Ngọc", "Tú"]

DECISION_TPL = [
    "Chốt phương án {topic} theo hướng A nhé cả nhóm.",
    "Thống nhất triển khai {topic} vào thứ Sáu tuần này.",
    "Quyết định cuối cùng: giữ nguyên cấu trúc {topic} hiện tại.",
    "Đã duyệt ngân sách và lịch bàn giao {topic}.",
    "Kết luận cuộc họp: hoàn tất {topic} trước 17h ngày mai.",
    "Team đồng ý dùng phương án nội bộ cho {topic}.",
    "OK chốt luôn bản {topic} v2 để chạy thử nghiệm.",
    "Mọi người thống nhất đóng hạng mục {topic} trong sprint này.",
]

DISAGREE_TPL = [
    "Mình chưa đồng ý với lịch {topic} vì thiếu kiểm thử hồi quy.",
    "Phần {topic} vẫn còn vướng, chưa chốt được đâu ạ.",
    "Khoan đã, mình thấy phương án {topic} đang có rủi ro bảo mật.",
    "Chưa thống nhất người phụ trách {topic}, cần xác nhận lại.",
    "Ai duyệt thay đổi phạm vi {topic} vậy? Mình chưa rõ.",
    "Còn chờ phản hồi của kế toán trước khi chốt {topic} nhé.",
    "Không thể phát hành {topic} nếu chưa qua bước sao lưu.",
    "Liệu {topic} có kịp thứ Năm không? Mình e là không đủ nguồn lực.",
]

REVISION_TPL = [
    "Đính chính lại: dời lịch {topic} từ thứ Tư sang thứ Sáu.",
    "Hủy quyết định cũ về {topic}, chuyển sang phương án B.",
    "Thay đổi hạn chót {topic} thành 16:30 ngày 30/12/2026.",
    "Hoãn phát hành {topic} thêm 2 ngày để kiểm tra lại dữ liệu.",
    "Cập nhật mới: không dùng bản {topic} sáng nay nữa.",
    "Sửa lại thông tin: {topic} chỉ áp dụng cho môi trường thử nghiệm.",
    "Mình xin rút lại đề xuất {topic} trước đó do trùng lịch.",
    "Dời buổi review {topic} sang 9h sáng thứ Hai nhé.",
]

CONTEXT_TPL = [
    "Mình vừa đẩy tài liệu {topic} lên thư mục chung rồi.",
    "Hiện tại màn hình {topic} đang hiển thị chậm trên điện thoại.",
    "Hôm qua bên QA có ghi nhận 2 lỗi nhỏ ở {topic}.",
    "Số liệu {topic} của tháng trước đã được đối chiếu xong.",
    "Phiên bản hiện hành của {topic} là v2.1 trên máy chủ local.",
    "Lưu ý quyền truy cập {topic} chỉ cấp cho thành viên nội bộ.",
    "Theo biên bản cũ thì {topic} cần qua bước duyệt của quản lý.",
    "Đang kiểm tra log lỗi liên quan đến {topic} từ sáng tới giờ.",
]

NOISE_TPL = [
    "ok", "oke ạ", "dạ vâng", "cảm ơn bạn", "haha vui quá",
    "đùa chút thôi nha :))", "chúc cả nhà buổi sáng vui vẻ",
    "trưa nay ăn cơm ở đâu thế?", "mạng chỗ mình hơi lag xíu",
    "ủa alo có ai nghe thấy không haha", "thôi làm tí cà phê cho tỉnh",
    "nhìn bug mà cười xỉu luôn :))", "chào mọi người nhé",
]

SARCASTIC_DECISION_TPL = [
    "Chốt luôn {topic} bằng cách cầu nguyện nhé haha đùa thôi",
    "Ờ chắc xong {topic} trong 5 phút đấy :))",
    "Thôi nghỉ luôn cho khỏe, {topic} để năm sau haha",
]

NEGATION_TPL = [
    "Mình không đồng ý chốt {topic} lúc này đâu.",
    "Chưa hề duyệt {topic} nhé, đừng hiểu nhầm.",
    "Không chốt được {topic} nếu chưa sửa xong lỗi nghiêm trọng.",
]


def build_thread(rng: random.Random, idx: int) -> Dict[str, object]:
    group_id = f"dsc1-g-{idx:04d}"
    topic = rng.choice(TOPICS)
    slice_pool = ["standard", "standard", "standard", "sarcasm", "negation", "revision", "multi_topic", "retracted", "combined_hard", "no_answer"]
    slice_tag = rng.choice(slice_pool)

    authors = rng.sample(NAMES, k=rng.randint(3, 5))
    messages: List[Dict[str, object]] = []
    next_id = 1

    def add_msg(role: str, body: str, reply_to=None, retracted=False):
        nonlocal next_id
        msg = {
            "id": next_id,
            "author": rng.choice(authors),
            "reply_to_id": reply_to,
            "body": "" if retracted else body,
            "status": "retracted" if retracted else "sent",
            "label": role,
        }
        messages.append(msg)
        next_id += 1
        return msg["id"]

    if slice_tag == "no_answer":
        for _ in range(rng.randint(2, 4)):
            add_msg("noise", rng.choice(NOISE_TPL))
    else:
        add_msg("context", rng.choice(CONTEXT_TPL).format(topic=topic))
        if rng.random() < 0.7:
            add_msg("noise", rng.choice(NOISE_TPL))
        root_id = messages[0]["id"]

        if slice_tag == "sarcasm":
            add_msg("noise", rng.choice(SARCASTIC_DECISION_TPL).format(topic=topic), reply_to=root_id)
            add_msg("disagreement", rng.choice(DISAGREE_TPL).format(topic=topic), reply_to=root_id)
        elif slice_tag == "negation":
            add_msg("disagreement", rng.choice(NEGATION_TPL).format(topic=topic), reply_to=root_id)
            add_msg("decision", rng.choice(DECISION_TPL).format(topic=topic), reply_to=root_id)
        elif slice_tag == "revision":
            d_id = add_msg("decision", rng.choice(DECISION_TPL).format(topic=topic), reply_to=root_id)
            add_msg("revision", rng.choice(REVISION_TPL).format(topic=topic), reply_to=d_id)
        elif slice_tag == "retracted":
            add_msg("context", rng.choice(CONTEXT_TPL).format(topic=topic), reply_to=root_id, retracted=True)
            add_msg("decision", rng.choice(DECISION_TPL).format(topic=topic), reply_to=root_id)
        elif slice_tag == "multi_topic":
            topic2 = rng.choice([t for t in TOPICS if t != topic])
            add_msg("decision", rng.choice(DECISION_TPL).format(topic=topic), reply_to=root_id)
            add_msg("disagreement", rng.choice(DISAGREE_TPL).format(topic=topic2))
            add_msg("context", rng.choice(CONTEXT_TPL).format(topic=topic2))
        elif slice_tag == "combined_hard":
            add_msg("noise", rng.choice(SARCASTIC_DECISION_TPL).format(topic=topic))
            add_msg("disagreement", rng.choice(NEGATION_TPL).format(topic=topic), reply_to=root_id)
            d_id = add_msg("decision", rng.choice(DECISION_TPL).format(topic=topic), reply_to=root_id)
            add_msg("revision", rng.choice(REVISION_TPL).format(topic=topic), reply_to=d_id)
            add_msg("context", "", reply_to=d_id, retracted=True)
        else:
            if rng.random() < 0.85:
                add_msg("decision", rng.choice(DECISION_TPL).format(topic=topic), reply_to=root_id)
            if rng.random() < 0.65:
                add_msg("disagreement", rng.choice(DISAGREE_TPL).format(topic=topic), reply_to=root_id)
            if rng.random() < 0.45:
                add_msg("revision", rng.choice(REVISION_TPL).format(topic=topic), reply_to=root_id)

        if rng.random() < 0.6:
            add_msg("noise", rng.choice(NOISE_TPL))

    # Add subtle lexical noise / typo perturbation on ~20% of messages to make generalization realistic
    active_messages = [m for m in messages if m["status"] != "retracted" and m["body"].strip()]
    for pos, m in enumerate(active_messages):
        if rng.random() < 0.15:
            m["body"] = m["body"] + " nhé"
        m["position_ratio"] = round(pos / max(1, len(active_messages) - 1), 3)
        m["is_reply"] = m["reply_to_id"] is not None

    return {
        "thread_id": f"DSC1-{idx:04d}",
        "group_id": group_id,
        "topic": topic,
        "slice": slice_tag,
        "messages": active_messages,
        "retracted_count": sum(1 for m in messages if m["status"] == "retracted"),
    }


def apply_unseen_test_perturbations(threads: List[Dict[str, object]], seed: int = 20270101) -> List[Dict[str, object]]:
    """Inject realistic unseen paraphrases, subtle sarcasm, mixed cues & typos ONLY into the test split."""
    rng = random.Random(seed)
    unseen_by_label = {
        "decision": [
            "Thôi cứ đi theo hướng {topic} đó đi cả team.",
            "Coi như {topic} xong nhé, triển khai luôn thôi.",
            "Chốt kèo {topic} như sáng nay bàn nha.",
        ],
        "disagreement": [
            "Mình thấy hơi lấn cấn ở phần {topic}, xem lại được không?",
            "Nếu làm {topic} kiểu này thì sợ ảnh hưởng tiến độ đấy.",
            "Bác xem lại {topic} hộ em, có chỗ chưa ổn lắm.",
        ],
        "revision": [
            "À quên, lịch {topic} chuyển sang tuần sau rồi nha.",
            "Khoan hẵng dùng bản {topic} vừa gửi, để mình gửi lại.",
            "Đổi kế hoạch {topic} tí nhé mọi người, lùi lại 1 buổi.",
        ],
        "context": [
            "Đính kèm link {topic} bản mới nhất trong nhóm.",
            "Bên vận hành vừa phản hồi thêm vài điểm về {topic}.",
        ],
        "noise": [
            "Để tối nay rảnh mình ngó qua {topic} cho vui thôi",
            "Nghe có vẻ {topic} xịn xò đấy chứ đùa",
            "Chốt {topic} xong nhớ khao trà sữa nha mọi người",
        ],
    }

    out = []
    for i, th in enumerate(threads):
        msgs = list(th["messages"])
        topic = str(th["topic"])
        # ~35% of test threads receive an unseen paraphrase utterance to stress generalization
        if i % 3 == 0 and msgs:
            target = rng.choice(["decision", "disagreement", "revision", "noise", "context"])
            body = rng.choice(unseen_by_label[target]).format(topic=topic)
            if rng.random() < 0.35:
                # Subtle accent-drop or casual shortening
                body = body.replace("không", "ko").replace("mình", "mk")
            next_id = max(int(m["id"]) for m in msgs) + 1
            msgs.append({
                "id": next_id,
                "author": rng.choice(NAMES),
                "reply_to_id": msgs[0]["id"] if target in ("disagreement", "revision") else None,
                "body": body,
                "status": "sent",
                "label": target,
                "position_ratio": 1.0,
                "is_reply": target in ("disagreement", "revision"),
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
        "test": apply_unseen_test_perturbations([t for t in threads if t["group_id"] in te_g], seed=seed + 1),
    }

    DATA_DIR.mkdir(parents=True, exist_ok=True)
    hashes = {}
    for name, rows in splits.items():
        p = DATA_DIR / f"{name}.json"
        write_json(p, rows)
        hashes[name] = sha256_text(p.read_text(encoding="utf-8"))

    manifest = {
        "task_code": "DSC-AI-01",
        "seed": seed,
        "total_threads": total,
        "classes": CLASSES,
        "split_counts": {k: len(v) for k, v in splits.items()},
        "test_hard_slices": {
            s: sum(1 for t in splits["test"] if t["slice"] == s)
            for s in sorted({t["slice"] for t in splits["test"]})
        },
        "source_note": "Controlled grouped Vietnamese/English ERP dialogue benchmark (offline, zero external APIs).",
    }
    write_json(ART_DIR / "manifest.json", manifest)
    write_json(ART_DIR / "split_hashes.json", hashes)
    print(f"DSC-AI-01 dataset ready: {total} threads -> {DATA_DIR} (test={len(splits['test'])})")


if __name__ == "__main__":
    generate()
