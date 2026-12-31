"""Strictly template-disjoint grouped benchmark dataset generator for DSC-AI-01 (v2).

Partitions ALL template pools (including NOISE_TPL, sarcasm, negation, decision, disagreement,
revision, context) across train/val/test so template_skeleton_overlap == 0!
NOTE: Synthetic benchmark for offline robustness testing; does NOT replace real enterprise chats under DATA-01.
"""

from __future__ import annotations

import random
import re
import sys
from pathlib import Path
from typing import Dict, List

ROOT = Path(__file__).resolve().parents[1]
if str(ROOT) not in sys.path:
    sys.path.insert(0, str(ROOT))

from common.text_utils import sha256_text, strip_accents, write_json  # noqa: E402

DATA_DIR = ROOT / "data" / "dsc_ai_01"
ART_DIR = Path(__file__).resolve().parent / "artifacts"

CLASSES = ["decision", "disagreement", "revision", "context", "noise"]

TOPICS_POOL = {
    "train": [
        "giao diện mobile", "báo cáo tài chính quý 4", "kế hoạch triển khai ERP",
        "hợp đồng nhà cung cấp", "lịch kiểm thử bảo mật", "cấu hình máy chủ nội bộ",
        "tài liệu hướng dẫn demo", "phân quyền kho tài liệu", "mẫu hóa đơn điện tử",
        "quy trình phê duyệt đơn mua", "bản cập nhật API đồng bộ", "kịch bản nghiệm thu UAT",
    ],
    "val": [
        "module chấm công", "bảng lương tháng 12", "sao lưu PostgreSQL",
        "giao diện Dark Mode", "luồng đăng nhập SSO",
    ],
    "test": [
        "phân hệ đặt hàng", "kết nối kho vận", "cảnh báo hết dung lượng",
        "quy chế chia sẻ ngoài", "hệ thống gửi thông báo",
    ],
}

NAMES_POOL = {
    "train": ["An", "Bình", "Chi", "Dũng", "Hà", "Khoa", "Linh", "Minh", "Ngọc", "Tú"],
    "val": ["Huy", "Lan", "Nam", "Phương"],
    "test": ["Quân", "Trang", "Việt", "Yến"],
}

DECISION_TPL = {
    "train": [
        "Chốt phương án {topic} theo hướng A nhé cả nhóm.",
        "Thống nhất triển khai {topic} vào thứ Sáu tuần này.",
        "Quyết định cuối cùng: giữ nguyên cấu trúc {topic} hiện tại.",
        "Đã duyệt ngân sách và lịch bàn giao {topic}.",
        "Kết luận cuộc họp: hoàn tất {topic} trước 17h ngày mai.",
        "Team đồng ý dùng phương án nội bộ cho {topic}.",
        "OK chốt luôn bản {topic} v2 để chạy thử nghiệm.",
        "Mọi người thống nhất đóng hạng mục {topic} trong sprint này.",
        "da chot phuong an {topic} roi nha moi nguoi",
        "ok chot {topic} luon theo de xuat sang nay",
        "Cả team đồng ý phát hành {topic} sau khi sao lưu xong.",
        "Xác nhận duyệt lịch bàn giao {topic} đúng hẹn nhé.",
    ],
    "val": [
        "Chốt kèo {topic} như biên bản vừa gửi nha.",
        "Thống nhất áp dụng cấu hình mới cho {topic} từ sáng mai.",
        "duyet luon ban {topic} de kip demo nhe team",
        "Quyết định giữ lịch phát hành {topic} vào cuối tuần.",
    ],
    "test": [
        "Cả phòng nhất trí chọn giải pháp nội bộ cho {topic}.",
        "Xong, coi như {topic} đã chốt theo phương án hai nha.",
        "da thong nhat dong muc {topic} truoc buoi bao cao",
        "Ban quản lý phê duyệt kế hoạch {topic} đợt này rồi.",
    ],
}

DISAGREE_TPL = {
    "train": [
        "Mình chưa đồng ý với lịch {topic} vì thiếu kiểm thử hồi quy.",
        "Phần {topic} vẫn còn vướng, chưa chốt được đâu ạ.",
        "Khoan đã, mình thấy phương án {topic} đang có rủi ro bảo mật.",
        "Chưa thống nhất người phụ trách {topic}, cần xác nhận lại.",
        "Ai duyệt thay đổi phạm vi {topic} vậy? Mình chưa rõ.",
        "Còn chờ phản hồi của kế toán trước khi chốt {topic} nhé.",
        "Không thể phát hành {topic} nếu chưa qua bước sao lưu.",
        "Mình không đồng ý chốt {topic} lúc này đâu.",
        "chua chot duoc {topic} dau, con phai doi xac nhan da",
        "khoan da, {topic} dang loi hien thi tren mobile",
        "Liệu {topic} có kịp thứ Năm không? Mình e là thiếu nhân lực.",
        "Chưa hề duyệt {topic} nhé, đừng hiểu nhầm.",
    ],
    "val": [
        "Mình thấy hơi lấn cấn ở phần {topic}, xem lại được không?",
        "Sao chi phí {topic} vượt dự toán nhiều vậy? Ai rà soát chưa?",
        "ko dong tinh cach lam {topic} nay vi de mat du lieu",
        "Khoan phát hành {topic}, còn hai lỗi nghiêm trọng chưa sửa.",
    ],
    "test": [
        "Em phản đối phương án {topic} do ảnh hưởng hiệu năng.",
        "Chưa thể thông qua {topic} khi tài liệu test chưa đầy đủ.",
        "van chua on dau nha, {topic} bi loi phan quyen roi",
        "Có chắc {topic} đáp ứng được tải giờ cao điểm không?",
    ],
}

REVISION_TPL = {
    "train": [
        "Đính chính lại: dời lịch {topic} từ thứ Tư sang thứ Sáu.",
        "Hủy quyết định cũ về {topic}, chuyển sang phương án B.",
        "Thay đổi hạn chót {topic} thành 16:30 ngày 30/12/2026.",
        "Hoãn phát hành {topic} thêm 2 ngày để kiểm tra lại dữ liệu.",
        "Cập nhật mới: không dùng bản {topic} sáng nay nữa.",
        "Sửa lại thông tin: {topic} chỉ áp dụng cho môi trường thử nghiệm.",
        "Mình xin rút lại đề xuất {topic} trước đó do trùng lịch.",
        "Dời buổi review {topic} sang 9h sáng thứ Hai nhé.",
        "doi han chot {topic} tu thu tu sang tuan sau nha",
        "cap nhat lai: lui lich {topic} them 1 tieng nhe",
    ],
    "val": [
        "À quên, lịch {topic} chuyển sang chiều thứ Năm rồi nha.",
        "Khoan hẵng dùng bản {topic} vừa gửi, mình sửa lại số liệu.",
        "rut lai thong bao cu ve {topic}, cho ban moi nhe",
    ],
    "test": [
        "Điều chỉnh kế hoạch {topic}: tạm dừng bước cũ và đổi hướng.",
        "Thông báo đổi giờ demo {topic} sang 14h30 ngày mai.",
        "huy lich {topic} sang nay, chuyen qua thu bay nha",
    ],
}

CONTEXT_TPL = {
    "train": [
        "Mình vừa đẩy tài liệu {topic} lên thư mục chung rồi.",
        "Hiện tại màn hình {topic} đang hiển thị chậm trên điện thoại.",
        "Hôm qua bên QA có ghi nhận 2 lỗi nhỏ ở {topic}.",
        "Số liệu {topic} của tháng trước đã được đối chiếu xong.",
        "Phiên bản hiện hành của {topic} là v2.1 trên máy chủ local.",
        "Lưu ý quyền truy cập {topic} chỉ cấp cho thành viên nội bộ.",
        "Theo biên bản cũ thì {topic} cần qua bước duyệt của quản lý.",
        "Đang kiểm tra log lỗi liên quan đến {topic} từ sáng tới giờ.",
        "hien tai server staging cho {topic} dang chay binh thuong",
        "Bên vận hành vừa gửi thêm ghi chú kỹ thuật cho {topic}.",
    ],
    "val": [
        "Đính kèm link {topic} bản mới nhất trong thư mục dự án.",
        "Theo báo cáo hôm qua thì {topic} vẫn còn 3 mục chờ review.",
        "dang ra soat cau hinh {topic} tren may chu thu nghiem",
    ],
    "test": [
        "Tài liệu mô tả {topic} đã cập nhật thêm sơ đồ dữ liệu.",
        "Nhóm kỹ thuật đang theo dõi mức RAM khi chạy {topic}.",
        "ben qa bao con mot loi nho o giao dien {topic}",
    ],
}

NOISE_TPL = {
    "train": [
        "ok", "oke ạ", "dạ vâng", "cảm ơn bạn", "haha vui quá",
        "đùa chút thôi nha :))", "chúc cả nhà buổi sáng vui vẻ",
        "trưa nay ăn cơm ở đâu thế?", "mạng chỗ mình hơi lag xíu",
        "ủa alo có ai nghe thấy không haha", "thôi làm tí cà phê cho tỉnh",
        "nhìn bug mà cười xỉu luôn :))", "chào mọi người nhé",
        "uống ly trà sữa cho tỉnh ngủ đi haha",
        "Chốt luôn {topic} bằng cách cầu nguyện nhé haha đùa thôi",
        "Ờ chắc xong {topic} trong 5 phút đấy :))",
        "Thôi nghỉ luôn cho khỏe, {topic} để năm sau haha",
    ],
    "val": [
        "hôm nay trời đẹp ghê á", "đi mua đồ uống không cả nhà",
        "cười bể bụng luôn :))", "alô nghe rõ không nè",
        "Chốt {topic} xong nhớ khao trà sữa nha mọi người",
    ],
    "test": [
        "cuối tuần đi xem phim nhé cả team", "sáng nay ngủ quên tí haha",
        "chúc anh em làm việc năng suất nha", "bánh mì sáng nay ngon xỉu",
        "Để lúc nào rảnh ngó {topic} cho vui thôi :))",
    ],
}


def skeleton(text: str) -> str:
    t = strip_accents(re.sub(r"\s+", " ", text.lower().strip()))
    t = re.sub(r"\d+", "<N>", t)
    return t


def build_thread(rng: random.Random, idx: int, split: str) -> Dict[str, object]:
    group_id = f"dsc1v2-{split}-{idx:04d}"
    topic = rng.choice(TOPICS_POOL[split])
    slice_tag = rng.choice(["standard", "standard", "sarcasm", "negation", "revision", "multi_topic", "retracted", "combined_hard", "no_answer"])
    authors = rng.sample(NAMES_POOL[split], k=rng.randint(2, min(4, len(NAMES_POOL[split]))))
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
        for _ in range(rng.randint(2, 3)):
            add_msg("noise", rng.choice(NOISE_TPL[split]).format(topic=topic))
    else:
        add_msg("context", rng.choice(CONTEXT_TPL[split]).format(topic=topic))
        root_id = messages[0]["id"]
        if rng.random() < 0.55:
            add_msg("noise", rng.choice(NOISE_TPL[split]).format(topic=topic))
        if slice_tag == "sarcasm":
            add_msg("noise", rng.choice(NOISE_TPL[split]).format(topic=topic), reply_to=root_id)
            add_msg("disagreement", rng.choice(DISAGREE_TPL[split]).format(topic=topic), reply_to=root_id)
        elif slice_tag == "negation":
            add_msg("disagreement", rng.choice(DISAGREE_TPL[split]).format(topic=topic), reply_to=root_id)
            add_msg("decision", rng.choice(DECISION_TPL[split]).format(topic=topic), reply_to=root_id)
        elif slice_tag == "revision":
            d_id = add_msg("decision", rng.choice(DECISION_TPL[split]).format(topic=topic), reply_to=root_id)
            add_msg("revision", rng.choice(REVISION_TPL[split]).format(topic=topic), reply_to=d_id)
        elif slice_tag == "retracted":
            add_msg("context", rng.choice(CONTEXT_TPL[split]).format(topic=topic), reply_to=root_id, retracted=True)
            add_msg("decision", rng.choice(DECISION_TPL[split]).format(topic=topic), reply_to=root_id)
        elif slice_tag == "multi_topic":
            topic2 = rng.choice([t for t in TOPICS_POOL[split] if t != topic])
            add_msg("decision", rng.choice(DECISION_TPL[split]).format(topic=topic), reply_to=root_id)
            add_msg("disagreement", rng.choice(DISAGREE_TPL[split]).format(topic=topic2))
        elif slice_tag == "combined_hard":
            add_msg("disagreement", rng.choice(DISAGREE_TPL[split]).format(topic=topic), reply_to=root_id)
            d_id = add_msg("decision", rng.choice(DECISION_TPL[split]).format(topic=topic), reply_to=root_id)
            add_msg("revision", rng.choice(REVISION_TPL[split]).format(topic=topic), reply_to=d_id)
            add_msg("context", "", reply_to=d_id, retracted=True)
        else:
            if rng.random() < 0.85:
                add_msg("decision", rng.choice(DECISION_TPL[split]).format(topic=topic), reply_to=root_id)
            if rng.random() < 0.65:
                add_msg("disagreement", rng.choice(DISAGREE_TPL[split]).format(topic=topic), reply_to=root_id)
            if rng.random() < 0.5:
                add_msg("revision", rng.choice(REVISION_TPL[split]).format(topic=topic), reply_to=root_id)

    active_messages = [m for m in messages if m["status"] != "retracted" and m["body"].strip()]
    for pos, m in enumerate(active_messages):
        if rng.random() < 0.25 and m["label"] != "noise":
            m["body"] = m["body"].replace("không", "ko").replace("mình", "mk")
        m["position_ratio"] = round(pos / max(1, len(active_messages) - 1), 3)
        m["is_reply"] = m["reply_to_id"] is not None

    return {
        "thread_id": f"DSC1-{split[:2].upper()}-{idx:04d}",
        "group_id": group_id,
        "topic": topic,
        "slice": slice_tag,
        "messages": active_messages,
        "retracted_count": sum(1 for m in messages if m["status"] == "retracted"),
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

    # Strict template-skeleton disjointness assertion!
    tr_sk = {skeleton(str(m["body"])) for t in splits["train"] for m in t["messages"] if m["body"]}
    te_sk = {skeleton(str(m["body"])) for t in splits["test"] for m in t["messages"] if m["body"]}
    ov = len(tr_sk & te_sk)
    ov_ratio = ov / max(1, len(te_sk))
    assert ov == 0, f"Template skeleton overlap detected between train and test: {ov}/{len(te_sk)}"

    DATA_DIR.mkdir(parents=True, exist_ok=True)
    hashes = {}
    for name, rows in splits.items():
        p = DATA_DIR / f"{name}.json"
        write_json(p, rows)
        hashes[name] = sha256_text(p.read_text(encoding="utf-8"))

    manifest = {
        "task_code": "DSC-AI-01",
        "dataset_version": "v2-template-disjoint",
        "seed": seed,
        "total_threads": total,
        "classes": CLASSES,
        "split_counts": {k: len(v) for k, v in splits.items()},
        "template_skeleton_overlap": ov,
        "template_skeleton_overlap_ratio": round(ov_ratio, 4),
        "test_hard_slices": {s: sum(1 for t in splits["test"] if t["slice"] == s) for s in sorted({t["slice"] for t in splits["test"]})},
        "source_note": "Strictly template-disjoint synthetic Vietnamese/English ERP dialogue benchmark (offline, NOT real enterprise data per DATA-01).",
    }
    write_json(ART_DIR / "manifest.json", manifest)
    write_json(ART_DIR / "split_hashes.json", hashes)
    print(f"DSC-AI-01 v2 dataset ready: {total} threads (skeleton_overlap={ov}/{len(te_sk)}) -> {DATA_DIR}")


if __name__ == "__main__":
    generate()
