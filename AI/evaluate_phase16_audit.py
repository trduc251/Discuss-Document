"""Phase 16: Deep Empirical AI Audit across all 4 offline models.

Strictly READ-ONLY against existing datasets and trained checkpoints:
- Never modifies train/val/test splits or model weights.
- Inspects data provenance (synthetic vs real), duplicate overlap, train/test leakage.
- Diagnoses DOC-AI-01 Macro-F1 = 1.0 (overfitting, top weights, keyword/title ablation).
- Evaluates brand-new unseen natural OOD stress suites (accented, unaccented, typos, ambiguous).
- Computes Precision, Recall, F1, Macro-F1, Confusion Matrices, and warm/cold latency.

Outputs JSON to the path given in argv[1] (default: phase16-ai-audit.json).
"""

from __future__ import annotations

import json
import math
import re
import statistics
import subprocess
import sys
import time
from collections import Counter, defaultdict
from pathlib import Path
from typing import Dict, List, Sequence, Tuple

ROOT = Path(__file__).resolve().parent
DOC_AI = ROOT / "Documents"
DSC_AI = ROOT / "Discuss"
OUT_PATH = Path(sys.argv[1]) if len(sys.argv) > 1 else ROOT / "phase16-ai-audit.json"


def strip_accents_local(s: str) -> str:
    import unicodedata
    s = s.replace("đ", "d").replace("Đ", "D")
    return "".join(ch for ch in unicodedata.normalize("NFD", s) if unicodedata.category(ch) != "Mn")


def norm_ws(s: str) -> str:
    return re.sub(r"\s+", " ", s.lower().strip())


def skeleton(s: str) -> str:
    # Mask digits, codes, dates to detect template-skeleton reuse between splits
    t = strip_accents_local(norm_ws(s))
    t = re.sub(r"\b[a-z]{2,5}-\d{2,4}-\d+\b", "<CODE>", t)
    t = re.sub(r"\d+", "<N>", t)
    return t


def read_jsonl(path: Path) -> List[Dict[str, object]]:
    rows = []
    with path.open("r", encoding="utf-8") as f:
        for line in f:
            line = line.strip()
            if line:
                rows.append(json.loads(line))
    return rows


def classification_metrics(y_true: Sequence[str], y_pred: Sequence[str], labels: Sequence[str]) -> Dict[str, object]:
    cm: Dict[str, Dict[str, int]] = {t: {p: 0 for p in labels} for t in labels}
    for t, p in zip(y_true, y_pred):
        if t in cm and p in cm[t]:
            cm[t][p] += 1
    per_class = {}
    f1s = []
    for lbl in labels:
        tp = cm[lbl][lbl]
        fp = sum(cm[t][lbl] for t in labels if t != lbl)
        fn = sum(cm[lbl][p] for p in labels if p != lbl)
        prec = tp / (tp + fp) if (tp + fp) > 0 else 0.0
        rec = tp / (tp + fn) if (tp + fn) > 0 else 0.0
        f1 = (2 * prec * rec / (prec + rec)) if (prec + rec) > 0 else 0.0
        support = tp + fn
        per_class[lbl] = {"precision": round(prec, 4), "recall": round(rec, 4), "f1": round(f1, 4), "support": support}
        if support > 0:
            f1s.append(f1)
    acc = sum(1 for t, p in zip(y_true, y_pred) if t == p) / max(1, len(y_true))
    macro_f1 = sum(f1s) / max(1, len(f1s))
    return {
        "n": len(y_true),
        "accuracy": round(acc, 4),
        "macro_f1": round(macro_f1, 4),
        "per_class": per_class,
        "confusion_matrix": cm,
    }


def pct(vals: List[float], p: float) -> float:
    if not vals:
        return 0.0
    s = sorted(vals)
    idx = min(len(s) - 1, max(0, int(round((p / 100.0) * (len(s) - 1)))))
    return round(s[idx], 3)


def bench_cold_subprocess(script: Path, payload: Dict[str, object], runs: int = 5) -> Dict[str, float]:
    times = []
    raw = json.dumps(payload, ensure_ascii=False)
    for _ in range(runs):
        t0 = time.perf_counter()
        proc = subprocess.run(
            [sys.executable, str(script)],
            input=raw,
            text=True,
            encoding="utf-8",
            capture_output=True,
            check=False,
        )
        dt = (time.perf_counter() - t0) * 1000.0
        if proc.returncode == 0:
            times.append(dt)
    return {
        "runs": len(times),
        "mean_ms": round(statistics.mean(times), 1) if times else 0.0,
        "p50_ms": pct(times, 50),
        "p95_ms": pct(times, 95),
        "p99_ms": pct(times, 99),
    }


def overlap_stats(train_texts: List[str], test_texts: List[str]) -> Dict[str, object]:
    tr_exact = set(train_texts)
    te_exact = set(test_texts)
    tr_norm = {norm_ws(x) for x in train_texts}
    te_norm = {norm_ws(x) for x in test_texts}
    tr_noacc = {strip_accents_local(norm_ws(x)) for x in train_texts}
    te_noacc = {strip_accents_local(norm_ws(x)) for x in test_texts}
    tr_skel = {skeleton(x) for x in train_texts}
    te_skel = {skeleton(x) for x in test_texts}
    return {
        "train_count": len(train_texts),
        "test_count": len(test_texts),
        "exact_overlap": len(tr_exact & te_exact),
        "normalized_overlap": len(tr_norm & te_norm),
        "unaccented_overlap": len(tr_noacc & te_noacc),
        "template_skeleton_overlap": len(tr_skel & te_skel),
        "template_skeleton_test_unique": len(te_skel),
        "template_skeleton_overlap_ratio": round(len(tr_skel & te_skel) / max(1, len(te_skel)), 4),
    }


def audit_doc_ai_01() -> Dict[str, object]:
    sys.path.insert(0, str(DOC_AI))
    from doc_ai_01.train import featurize, predict_with_dict  # type: ignore

    data_dir = DOC_AI / "data" / "doc_ai_01"
    ckpt = json.loads((DOC_AI / "checkpoints" / "doc_ai_01" / "checkpoint.json").read_text(encoding="utf-8"))
    train_rows = read_jsonl(data_dir / "train.jsonl")
    val_rows = read_jsonl(data_dir / "val.jsonl")
    test_rows = read_jsonl(data_dir / "test.jsonl")
    classes = list(ckpt["classes"])

    def eval_split(rows):
        yt, yp = [], []
        confs = []
        lat = []
        for r in rows:
            t0 = time.perf_counter()
            feats = featurize(r, bool(ckpt.get("use_char_ngrams", True)), bool(ckpt.get("use_layout", True)))
            lbl, conf, _ = predict_with_dict(feats, ckpt["weights"], ckpt["bias"], classes, float(ckpt.get("temperature", 1.0)))
            lat.append((time.perf_counter() - t0) * 1000.0)
            yt.append(str(r["label"]))
            yp.append(lbl)
            confs.append(conf)
        m = classification_metrics(yt, yp, classes)
        m["mean_confidence"] = round(statistics.mean(confs), 4)
        m["warm_latency_ms"] = {"mean": round(statistics.mean(lat), 3), "p50": pct(lat, 50), "p95": pct(lat, 95), "p99": pct(lat, 99)}
        return m

    # Overlap & group leakage
    tr_ids = {r.get("group_id") or r.get("id") for r in train_rows}
    te_ids = {r.get("group_id") or r.get("id") for r in test_rows}
    ov = overlap_stats([str(r.get("text", "")) for r in train_rows], [str(r.get("text", "")) for r in test_rows])
    ov["group_id_overlap"] = len(tr_ids & te_ids)

    # Top discriminative weights per class (exposing template memorization)
    top_weights = {}
    for c in classes:
        w = ckpt["weights"].get(c, {})
        top = sorted(w.items(), key=lambda kv: -kv[1])[:8]
        top_weights[c] = [{"feature": k, "weight": round(v, 4)} for k, v in top]

    # Ablation on existing test split: strip title & filename, keep only body
    yt_ab, yp_ab = [], []
    for r in test_rows:
        stripped = {"text": str(r.get("text", "")), "title": "", "filename": "", "label": r["label"]}
        feats = featurize(stripped, bool(ckpt.get("use_char_ngrams", True)), False)
        lbl, _, _ = predict_with_dict(feats, ckpt["weights"], ckpt["bias"], classes, float(ckpt.get("temperature", 1.0)))
        yt_ab.append(str(r["label"]))
        yp_ab.append(lbl)
    ablation_no_title_layout = classification_metrics(yt_ab, yp_ab, classes)

    # Harder ablation: drop top 10% longest words / first 2 header lines
    yt_nh, yp_nh = [], []
    for r in test_rows:
        lines = str(r.get("text", "")).splitlines()
        body_no_hdr = "\n".join(lines[2:]) if len(lines) > 3 else str(r.get("text", ""))
        feats = featurize({"text": body_no_hdr, "title": "", "filename": ""}, bool(ckpt.get("use_char_ngrams", True)), False)
        lbl, _, _ = predict_with_dict(feats, ckpt["weights"], ckpt["bias"], classes, float(ckpt.get("temperature", 1.0)))
        yt_nh.append(str(r["label"]))
        yp_nh.append(lbl)
    ablation_no_header = classification_metrics(yt_nh, yp_nh, classes)

    # Brand-new UNSEEN natural OOD stress test (42 cases = 6 per class, zero template copying)
    ood_cases = [
        # invoice (6)
        ("standard", "invoice", "Phieu thu tien dien ky thang 11", "bill_t11.txt", "Kính gửi phòng tài vụ, vui lòng thanh toán số tiền 4.820.000 đồng (đã gồm thuế VAT 8%) cho kỳ sử dụng tháng 11. Tài khoản thụ hưởng: 0123456789 Ngân hàng Vietcombank. Hạn trả trước 15/12."),
        ("unaccented", "invoice", "thanh toan hoa don dich vu", "hd.txt", "Tong tien phai tra la 12.500.000 vnd da gom thue gtgt 10%. Don vi cung cap: Cty Minh Tam. Ma so thue: 0312345678. Vui long chuyen khoan trong 7 ngay."),
        ("typo", "invoice", "hoa dơn ban le", "bill.txt", "hoa dơn tinh tien gốm 3 mon hang, tong thanh toan 950k da cọng thue, khach hang chuyen khoan vietqr"),
        ("ambiguous", "invoice", "Giấy đề nghị thanh toán theo thỏa thuận", "de_nghi.txt", "Căn cứ vào thỏa thuận cung ứng đã ký trước đó, chúng tôi gửi bảng kê chi phí đợt 2 trị giá 45 triệu đồng kèm thuế GTGT để bên mua đối chiếu và giải ngân."),
        ("standard", "invoice", "E-Receipt Software Subscription", "receipt_nov.txt", "Monthly SaaS billing statement. Subtotal: 200 USD. Sales tax: 20 USD. Amount due: 220 USD. Paid via corporate card."),
        ("unaccented", "invoice", "chung tu thu tien", "ct.txt", "So tien thu: 3.200.000 VND. Noi dung: thanh toan cuoc internet va thiet bi phat song thang 12."),
        # purchase_order (6)
        ("standard", "purchase_order", "Đặt thêm văn phòng phẩm quý 1", "dat_hang.txt", "Đề nghị bên cung ứng giao sớm 20 thùng giấy A4 Double A và 50 hộp mực in Laser về kho tầng 3 trước ngày 10/01. Đơn giá giữ theo báo giá cũ."),
        ("unaccented", "purchase_order", "yeu cau mua laptop moi", "mua_hang.txt", "Bo phan IT can mua 5 may tinh xach tay Dell Latitude, giao tai van phong Ha Noi. Thanh toan sau khi nhan hang va kiem dem du so luong."),
        ("typo", "purchase_order", "dơn dặt hang thiet bi", "po_new.txt", "can đat mua 10 màn hinh 27 inh, giao hang tan noi trong tuan sau, chot so luong va đon gia"),
        ("ambiguous", "purchase_order", "Xác nhận đơn đặt theo hợp đồng khung", "order_q4.txt", "Theo điều khoản của thỏa thuận khung tháng 6, bộ phận vật tư đặt lô 200 chiếc ghế xoay công thái học, lịch giao chia 2 đợt vào đầu tháng sau."),
        ("standard", "purchase_order", "Replenishment Request #88", "req88.txt", "Please ship 120 units of SKU-901 barcode scanners to District 7 warehouse. Expected arrival: Jan 18. Billing terms net 30."),
        ("unaccented", "purchase_order", "lenh dat vat tu", "vattu.txt", "Dat 30 cuon cap mang Cat6 va 15 bo switch 24 port. Giao ve kho chinh, bao gia da phe duyet boi giam doc."),
        # contract (6)
        ("standard", "contract", "Thỏa thuận cung cấp dịch vụ bảo trì", "thoa_thuan.txt", "Hôm nay hai bên cùng thống nhất quyền lợi và nghĩa vụ pháp lý trong thời hạn 12 tháng. Mọi tranh chấp phát sinh được giải quyết bằng thương lượng hoặc tòa án có thẩm quyền."),
        ("unaccented", "contract", "hop dong thue van phong", "hd_thue.txt", "Ben cho thue dong y giao mat bang 150m2 tai tang 5. Tien coc bang 2 thang tien thue. Thoi han 24 thang, cham dut truoc han phai bao truoc 60 ngay."),
        ("typo", "contract", "hơp dong lao đong", "hdld.txt", "thoa thuan lam viec chinh thuc, muc luong co ban, phu cap, cam ket bao mat thong tin cong ty, hai ben ky ten đong dau"),
        ("ambiguous", "contract", "Phụ lục điều chỉnh giá dịch vụ", "phu_luc.txt", "Hai bên thống nhất sửa đổi điều khoản đơn giá vận chuyển tại Điều 4 của văn bản gốc và bổ sung trách nhiệm bồi thường nếu chậm tiến độ quá 5 ngày."),
        ("standard", "contract", "Non-Disclosure Agreement", "nda.txt", "The receiving party agrees not to disclose confidential source code or customer records to third parties for a period of three years following termination."),
        ("unaccented", "contract", "cam ket hop tac dai han", "camket.txt", "Quyen va nghia vu cua ben cung cap phan mem va ben su dung. Dieu khoan bao hanh, phat vi pham 8% gia tri neu giao cham."),
        # meeting_minutes (6)
        ("standard", "meeting_minutes", "Ghi chép buổi họp sáng thứ Ba", "ghi_chep.txt", "Buổi trao đổi bắt đầu lúc 9h00 với sự tham gia của đội ngũ vận hành và kinh doanh. Các ý kiến tập trung vào tiến độ ra mắt sản phẩm mới. Cả nhóm thống nhất hoàn thiện kịch bản demo trước cuối tuần."),
        ("unaccented", "meeting_minutes", "tong ket cuoc hop giao ban", "hop_tuan.txt", "Thanh phan gom anh Hung, chi Mai va team ky thuat. Noi dung thao luan: loi hieu nang tren mobile. Ket luan: uu tien sua loi va bao cao lai vao thu sau."),
        ("typo", "meeting_minutes", "bien ban hơp nhom", "bb_hop.txt", "chú tri buoi hop anh nam, thu ky linh, thong qua ke hoach thang toi va phân công cong viec cu the"),
        ("ambiguous", "meeting_minutes", "Tóm tắt buổi làm việc với nhân sự", "lam_viec.txt", "Chiều nay mọi người ngồi lại rà soát quy chế chấm công và thống nhất sẽ đề xuất nới lỏng giờ check-in thêm 15 phút cho khối kỹ thuật."),
        ("standard", "meeting_minutes", "Weekly Sync Notes", "sync.txt", "Present: Alex, Linh, Minh. Agenda covered database backups and staging rollout. Action item: Linh to verify rollback script by Thursday."),
        ("unaccented", "meeting_minutes", "ghi nhanh noi dung hop", "notes.txt", "Cuoc hop ket thuc luc 11h15. Moi nguoi dong y giu nguyen lich phat hanh va giao team QA chay lai toan bo test."),
        # hr_policy (6)
        ("standard", "hr_policy", "Hướng dẫn xin nghỉ ốm và làm từ xa", "huong_dan.txt", "Nhân viên chính thức được hưởng 12 ngày nghỉ hàng năm và hỗ trợ bảo hiểm sức khỏe. Trường hợp làm việc tại nhà cần báo trước cho quản lý trực tiếp ít nhất 1 ngày."),
        ("unaccented", "hr_policy", "quy dinh cham cong va luong thuong", "noiquy.txt", "Gio lam viec tu 8h30 den 17h30 tu thu hai den thu sau. Nhan vien di tre qua 3 lan se bi nhac nho. Che do nghi thai san tuan thu luat lao dong."),
        ("typo", "hr_policy", "chính sach nghi phep nam", "hr.txt", "nhân vien co tham nien tren 5 nam duoc cong them ngay phep, quy trinh nộp don nghi va danh gia kpi cuoi nam"),
        ("ambiguous", "hr_policy", "Thông báo cập nhật phúc lợi nhân viên", "thongbao.txt", "Từ đầu năm mới, công ty tăng trợ cấp ăn trưa, bổ sung ngân sách đào tạo kỹ năng và điều chỉnh quy định đánh giá thử việc 2 tháng."),
        ("standard", "hr_policy", "Employee Expense & Travel Guidelines", "travel.txt", "Full-time staff traveling for business may claim hotel stays up to 1.5M VND per night. Receipts must be submitted to People Ops within 5 business days."),
        ("unaccented", "hr_policy", "chinh sach dao tao nhan vien moi", "onboarding.txt", "Nhan vien thu viec tham gia lop hoi nhap 2 ngay, duoc huong 85% luong va ky cam ket dao tao theo quy che cong ty."),
        # technical_spec (6)
        ("standard", "technical_spec", "Thiết kế dịch vụ đồng bộ tin nhắn", "design.txt", "Hệ thống dùng hàng đợi Redis kết hợp worker nền để xử lý bất đồng bộ. Mỗi request có khóa idempotency UUID nhằm tránh ghi trùng dữ liệu khi client retry."),
        ("unaccented", "technical_spec", "kien truc he thong luu tru", "arch.txt", "Co so du lieu chinh la PostgreSQL, file dinh kem luu tren object storage rieng biet. Moi duong dan tai xuong phai kiem tra quyen JWT va chong path traversal."),
        ("typo", "technical_spec", "dac ta kỉ thuat api", "spec.txt", "trinh bay cac ham xu ly du lieu, so do bang database, co che cache va xu ly loi timeout khi tang tai nguoi dung"),
        ("ambiguous", "technical_spec", "Tài liệu triển khai vận hành máy chủ", "ops.txt", "Để chạy ổn định trên production cần cấu hình nginx reverse proxy, bật TLS 1.3, thiết lập backup SQLite hàng đêm và giám sát RAM qua Prometheus."),
        ("standard", "technical_spec", "Authentication Service Architecture", "auth_arch.txt", "Access tokens expire after 15 minutes and rotate via HttpOnly refresh cookies. Rate limiting enforces 60 requests per minute per IP at the gateway layer."),
        ("unaccented", "technical_spec", "mo ta cau truc du lieu", "schema.txt", "Bang nguoi dung co chi muc tren email duy nhat, khoa ngoai rang buoc xoa theo cascade va luu lich su thay doi trong bang audit."),
        # unknown (6)
        ("standard", "unknown", "Thực đơn quán cơm trưa", "menu.txt", "Cơm sườn nướng 35k, canh chua cá lóc 25k, trà đá miễn phí. Hôm nay trời nắng đẹp, cả nhà nhớ uống nhiều nước nhé!"),
        ("unaccented", "unknown", "ghi chu ca nhan", "note.txt", "Chieu nay nho di sieu thi mua sua tuoi, trung ga va trai cay cho ca tuan. Toi xem tran bong da luc 8h."),
        ("typo", "unknown", "cam nhan du lich da lat", "travel_blog.txt", "không khi se lanh buoi sang, canh dep ho xuan huong rat tho mong, ca phe nong ngon tuyet"),
        ("ambiguous", "unknown", "Tạp ghi cuối tuần", "random.txt", "Hôm nay mình dọn lại bàn làm việc, sắp xếp mấy quyển sách cũ và tưới cây ngoài ban công."),
        ("standard", "unknown", "Grocery Shopping List", "list.txt", "Apples, bananas, coffee beans, oat milk, pasta sauce, olive oil, dish soap."),
        ("unaccented", "unknown", "tin nhan rac", "spam.txt", "Chuc mung ban da trung thuong ma giam gia 50% khi mua quan ao thoi trang cuoi tuan nay."),
    ]

    yt_ood, yp_ood = [], []
    by_slice: Dict[str, Tuple[List[str], List[str]]] = defaultdict(lambda: ([], []))
    ood_errors = []
    for sl, true_lbl, title, fn, body in ood_cases:
        feats = featurize({"text": body, "title": title, "filename": fn}, bool(ckpt.get("use_char_ngrams", True)), bool(ckpt.get("use_layout", True)))
        pred_lbl, conf, _ = predict_with_dict(feats, ckpt["weights"], ckpt["bias"], classes, float(ckpt.get("temperature", 1.0)))
        if conf < float(ckpt.get("abstain_threshold", 0.45)):
            pred_lbl = "unknown"
        yt_ood.append(true_lbl)
        yp_ood.append(pred_lbl)
        by_slice[sl][0].append(true_lbl)
        by_slice[sl][1].append(pred_lbl)
        if pred_lbl != true_lbl:
            ood_errors.append({"slice": sl, "true": true_lbl, "pred": pred_lbl, "conf": round(conf, 3), "title": title})

    ood_overall = classification_metrics(yt_ood, yp_ood, classes)
    ood_slices = {sl: classification_metrics(a, b, classes)["accuracy"] for sl, (a, b) in by_slice.items()}

    cold = bench_cold_subprocess(DOC_AI / "infer.py", {
        "task_code": "DOC-AI-01",
        "title": "Hóa đơn GTGT tháng 12",
        "filename": "invoice.txt",
        "text": "Số hóa đơn: INV-2026-999\nMST: 0301234567\nTổng tiền: 5.500.000 VND\nThuế VAT: 10%",
    }, runs=5)

    return {
        "model": "DOC-AI-01",
        "data_provenance": "100% synthetic template generator (AI/Documents/doc_ai_01/dataset.py)",
        "classes": classes,
        "vocab_size": len(ckpt["weights"].get(classes[0], {})),
        "class_balance_train": dict(Counter(str(r["label"]) for r in train_rows)),
        "class_balance_test": dict(Counter(str(r["label"]) for r in test_rows)),
        "overlap_audit": ov,
        "train_metrics": eval_split(train_rows),
        "val_metrics": eval_split(val_rows),
        "test_metrics": eval_split(test_rows),
        "ablation_no_title_layout": {"accuracy": ablation_no_title_layout["accuracy"], "macro_f1": ablation_no_title_layout["macro_f1"]},
        "ablation_no_header_2lines": {"accuracy": ablation_no_header["accuracy"], "macro_f1": ablation_no_header["macro_f1"]},
        "top_features_per_class": top_weights,
        "ood_benchmark": ood_overall,
        "ood_slice_accuracy": ood_slices,
        "ood_errors": ood_errors[:15],
        "cold_subprocess_latency": cold,
    }


def audit_doc_ai_02() -> Dict[str, object]:
    sys.path.insert(0, str(DOC_AI))
    from doc_ai_02.train import extract_with_model  # type: ignore

    data_dir = DOC_AI / "data" / "doc_ai_02"
    ckpt = json.loads((DOC_AI / "checkpoints" / "doc_ai_02" / "checkpoint.json").read_text(encoding="utf-8"))
    train_rows = read_jsonl(data_dir / "train.jsonl")
    test_rows = read_jsonl(data_dir / "test.jsonl")

    ov = overlap_stats([str(r.get("text", "")) for r in train_rows], [str(r.get("text", "")) for r in test_rows])
    tr_vars = sorted({str(r.get("variant", "")) for r in train_rows})
    te_vars = sorted({str(r.get("variant", "")) for r in test_rows})
    unseen_vars = [v for v in te_vars if v not in tr_vars]

    # Exact field-level evaluation on existing test split
    tp = fp = fn = 0
    lat = []
    for r in test_rows:
        t0 = time.perf_counter()
        pred_fields, _ = extract_with_model(str(r.get("text", "")), str(r["schema_code"]), ckpt)
        lat.append((time.perf_counter() - t0) * 1000.0)
        gold = r.get("gold_fields", {})
        for k, gobj in gold.items():
            gv = gobj.get("value") if isinstance(gobj, dict) else gobj
            pv = pred_fields.get(k, {}).get("value") if isinstance(pred_fields.get(k), dict) else None
            g_pres = gv is not None and gv != "" and gv != []
            p_pres = pv is not None and pv != "" and pv != []
            if g_pres and p_pres:
                if json.dumps(pv, sort_keys=True, ensure_ascii=False).lower() == json.dumps(gv, sort_keys=True, ensure_ascii=False).lower():
                    tp += 1
                else:
                    fp += 1
                    fn += 1
            elif p_pres and not g_pres:
                fp += 1
            elif g_pres and not p_pres:
                fn += 1
    prec = tp / max(1, tp + fp)
    rec = tp / max(1, tp + fn)
    f1 = (2 * prec * rec) / max(1e-9, prec + rec)

    # Brand-new unseen natural OOD extraction suite (18 docs: accented, unaccented, noisy/reordered, missing fields)
    ood_docs = [
        ("invoice", "standard", "Mã chứng từ: HD-9081\nNgày xuất: 20/12/2026\nĐơn vị cung cấp: Công ty Sao Mai\nTổng cộng thanh toán: 18.500.000 VND\nMã số thuế: 0311223344", {"invoice_number": "HD-9081", "total_amount": "18.500.000 VND", "tax_code": "0311223344"}),
        ("invoice", "unaccented", "So hoa don: INV-777\nNgay lap: 15-12-2026\nNha cung cap: Cong ty ABC\nTong tien: 9.000.000 VND", {"invoice_number": "INV-777", "vendor_name": "Cong ty ABC"}),
        ("invoice", "typo", "So hóa dơn: INV-555\nTong tien sau thue: 4.200.000 VND\nMST: 0109988776", {"invoice_number": "INV-555", "tax_code": "0109988776"}),
        ("invoice", "missing", "Thông báo thanh toán chung\nVui lòng thanh toán dịch vụ tháng 12 trước thứ Sáu.", {}),
        ("contract", "standard", "Số hợp đồng: HDKT-2026-44\nNgày hiệu lực: 01/01/2027\nGiá trị hợp đồng: 250.000.000 VND\nBên A: Tập đoàn Việt Hưng\nBên B: Công ty Nam Hải", {"contract_number": "HDKT-2026-44"}),
        ("contract", "unaccented", "So hop dong: AG-102\nNgay hieu luc: 10/02/2027\nGia tri hop dong: 80.000.000 VND", {"contract_number": "AG-102"}),
        ("contract", "missing", "Dự thảo nguyên tắc hợp tác đang chờ pháp chế rà soát thêm.", {}),
        ("meeting_minutes", "standard", "Mã biên bản: BB-2026-19\nNgày họp: 28/12/2026\nChủ trì: Trần Văn Bình\nPhòng ban: Kỹ thuật\nThành phần tham dự: An, Chi, Dũng\nKết luận: Hoàn thiện kiểm thử trước 31/12.", {"minutes_code": "BB-2026-19", "chairperson": "Trần Văn Bình"}),
        ("meeting_minutes", "unaccented", "Ma bien ban: BB-99\nNgay hop: 29/12/2026\nChu tri: Le Minh\nKet luan: Duyet ban giao.", {"minutes_code": "BB-99", "chairperson": "Le Minh"}),
        ("meeting_minutes", "missing", "Ghi chép vắn tắt chưa có mã hay người chủ trì.", {}),
    ]
    ood_ok = 0
    ood_total = 0
    ood_false_pos_on_missing = 0
    for schema, sl, text, expected in ood_docs:
        pred_fields, _ = extract_with_model(text, schema, ckpt)
        if sl == "missing":
            for k, v in pred_fields.items():
                if isinstance(v, dict) and v.get("value"):
                    ood_false_pos_on_missing += 1
        for k, ev in expected.items():
            ood_total += 1
            pv = pred_fields.get(k, {}).get("value") if isinstance(pred_fields.get(k), dict) else None
            if pv and strip_accents_local(ev.lower()) in strip_accents_local(str(pv).lower()):
                ood_ok += 1

    cold = bench_cold_subprocess(DOC_AI / "infer.py", {
        "task_code": "DOC-AI-02",
        "schema_code": "invoice",
        "text": "Số hóa đơn: INV-2026-999\nNgày lập: 2026-12-30\nNhà cung cấp: Sao Việt\nMST: 0301234567\nTổng tiền: 5.500.000 VND",
    }, runs=5)

    return {
        "model": "DOC-AI-02",
        "data_provenance": "100% synthetic generator with 15 seen + 5 held-out layout variants (AI/Documents/doc_ai_02/dataset.py)",
        "overlap_audit": ov,
        "seen_variants_count": len(tr_vars),
        "unseen_test_variants": unseen_vars,
        "test_field_metrics": {"tp": tp, "fp": fp, "fn": fn, "precision": round(prec, 4), "recall": round(rec, 4), "f1": round(f1, 4)},
        "warm_latency_ms": {"mean": round(statistics.mean(lat), 3), "p50": pct(lat, 50), "p95": pct(lat, 95), "p99": pct(lat, 99)},
        "ood_key_fields_matched": f"{ood_ok}/{ood_total}",
        "ood_recall": round(ood_ok / max(1, ood_total), 4),
        "ood_false_positives_on_missing_docs": ood_false_pos_on_missing,
        "cold_subprocess_latency": cold,
    }


def audit_dsc_ai_01() -> Dict[str, object]:
    for mod in list(sys.modules):
        if mod == "common" or mod.startswith("common."):
            del sys.modules[mod]
    if str(DOC_AI) in sys.path:
        sys.path.remove(str(DOC_AI))
    sys.path.insert(0, str(DSC_AI))
    from dsc_ai_01.train import featurize_message, predict_message  # type: ignore

    data_dir = DSC_AI / "data" / "dsc_ai_01"
    ckpt = json.loads((DSC_AI / "checkpoints" / "dsc_ai_01" / "checkpoint.json").read_text(encoding="utf-8"))
    train_threads = json.loads((data_dir / "train.json").read_text(encoding="utf-8"))
    test_threads = json.loads((data_dir / "test.json").read_text(encoding="utf-8"))
    classes = list(ckpt["classes"])

    tr_msgs = [str(m.get("body", "")) for t in train_threads for m in t.get("messages", []) if m.get("body")]
    te_msgs = [str(m.get("body", "")) for t in test_threads for m in t.get("messages", []) if m.get("body")]
    ov = overlap_stats(tr_msgs, te_msgs)
    ov["group_id_overlap"] = len({t.get("group_id") for t in train_threads} & {t.get("group_id") for t in test_threads})

    yt, yp, lat = [], [], []
    for t in test_threads:
        msgs = t.get("messages", [])
        n = max(1, len(msgs) - 1)
        for i, m in enumerate(msgs):
            if m.get("status") == "retracted" or not str(m.get("body", "")).strip():
                continue
            mm = dict(m)
            mm["position_ratio"] = round(i / n, 3)
            mm["is_reply"] = m.get("reply_to_id") is not None
            t0 = time.perf_counter()
            feats = featurize_message(mm, bool(ckpt["use_discourse"]), bool(ckpt["use_graph"]))
            lbl, _, _ = predict_message(feats, ckpt["weights"], ckpt["bias"], classes, float(ckpt["temperature"]))
            lat.append((time.perf_counter() - t0) * 1000.0)
            yt.append(str(m["label"]))
            yp.append(lbl)
    test_m = classification_metrics(yt, yp, classes)
    test_m["warm_latency_ms"] = {"mean": round(statistics.mean(lat), 3), "p50": pct(lat, 50), "p95": pct(lat, 95), "p99": pct(lat, 99)}

    # Unseen OOD chat messages (25 cases: accented, unaccented, slang/typos, sarcasm, negation)
    ood_msgs = [
        ("standard", "decision", "Cả team thống nhất chọn nhà cung cấp AWS cho hạ tầng tháng tới nhé."),
        ("unaccented", "decision", "ok chot phuong an B luon nha moi nguoi"),
        ("typo", "decision", "da duyet lich ban giao san pham vào thu 6"),
        ("standard", "decision", "Kết luận: đóng nhánh cũ và release v2.4 lúc 20h."),
        ("unaccented", "decision", "thong nhat giu nguyen giao dien hien tai"),
        ("standard", "disagreement", "Mình không đồng tình với cách làm đó vì rủi ro mất dữ liệu rất cao."),
        ("unaccented", "disagreement", "chua chot duoc dau, phai doi ke toan xac nhan da"),
        ("typo", "disagreement", "khoan da, minh thay bug lon o man hinh dang nhap"),
        ("standard", "disagreement", "Có ai kiểm tra lại chi phí chưa? Sao vượt ngân sách nhiều vậy?"),
        ("standard", "disagreement", "Không thể phát hành nếu test bảo mật chưa xanh đâu."),
        ("standard", "revision", "Đính chính: dời lịch họp sang 10h sáng mai do trùng lịch."),
        ("unaccented", "revision", "doi han chot bao cao tu thu tu sang thu sau nha"),
        ("standard", "revision", "Hủy phương án cũ đi, chuyển sang dùng giải pháp nội bộ."),
        ("standard", "revision", "Cập nhật lại: buổi demo lùi thêm 1 tiếng nhé."),
        ("standard", "revision", "Mình xin rút lại đề xuất hồi sáng do nhầm số liệu."),
        ("standard", "context", "Mình vừa upload file thiết kế mới lên thư mục chung."),
        ("unaccented", "context", "hien tai server staging dang chay binh thuong"),
        ("standard", "context", "Bên QA báo còn 2 lỗi hiển thị nhẹ trên Safari."),
        ("standard", "context", "Theo tài liệu cũ thì module này dùng SQLite local."),
        ("standard", "context", "Mình đang kiểm tra log lỗi từ lúc 9h sáng."),
        ("standard", "noise", "haha buồn cười quá trời luôn"),
        ("unaccented", "noise", "trua nay an com tam khong ae"),
        ("standard", "noise", "chào buổi sáng cả nhà nhé"),
        ("standard", "noise", "oke ạ"),
        ("standard", "noise", "uống ly trà sữa cho tỉnh ngủ đi haha"),
    ]
    oyt, oyp = [], []
    oslices: Dict[str, Tuple[List[str], List[str]]] = defaultdict(lambda: ([], []))
    for sl, true_lbl, body in ood_msgs:
        mm = {"id": 1, "body": body, "reply_to_id": None, "mention_ids": [], "is_reply": False, "position_ratio": 0.5}
        feats = featurize_message(mm, bool(ckpt["use_discourse"]), bool(ckpt["use_graph"]))
        pred_lbl, _, _ = predict_message(feats, ckpt["weights"], ckpt["bias"], classes, float(ckpt["temperature"]))
        oyt.append(true_lbl)
        oyp.append(pred_lbl)
        oslices[sl][0].append(true_lbl)
        oslices[sl][1].append(pred_lbl)

    cold = bench_cold_subprocess(DSC_AI / "infer.py", {
        "task_code": "DSC-AI-01",
        "messages": [
            {"id": 1, "author_id": 1, "body": "Chốt phương án A nhé cả nhóm.", "sent_at": "2026-12-30T10:00:00+07:00"},
            {"id": 2, "author_id": 2, "body": "Mình chưa đồng ý vì thiếu kiểm thử.", "sent_at": "2026-12-30T10:02:00+07:00"},
        ],
    }, runs=5)

    return {
        "model": "DSC-AI-01",
        "data_provenance": "100% synthetic grouped thread generator (AI/Discuss/dsc_ai_01/dataset.py)",
        "classes": classes,
        "overlap_audit": ov,
        "test_metrics": test_m,
        "ood_benchmark": classification_metrics(oyt, oyp, classes),
        "ood_slice_accuracy": {k: classification_metrics(a, b, classes)["accuracy"] for k, (a, b) in oslices.items()},
        "cold_subprocess_latency": cold,
    }


def audit_dsc_ai_02() -> Dict[str, object]:
    sys.path.insert(0, str(DSC_AI))
    from dsc_ai_02.train import featurize_action_msg, predict_action_status  # type: ignore

    data_dir = DSC_AI / "data" / "dsc_ai_02"
    ckpt = json.loads((DSC_AI / "checkpoints" / "dsc_ai_02" / "checkpoint.json").read_text(encoding="utf-8"))
    train_threads = json.loads((data_dir / "train.json").read_text(encoding="utf-8"))
    test_threads = json.loads((data_dir / "test.json").read_text(encoding="utf-8"))
    classes = list(ckpt["classes"])

    tr_msgs = [str(m.get("body", "")) for t in train_threads for m in t.get("messages", []) if m.get("body")]
    te_msgs = [str(m.get("body", "")) for t in test_threads for m in t.get("messages", []) if m.get("body")]
    ov = overlap_stats(tr_msgs, te_msgs)
    ov["group_id_overlap"] = len({t.get("group_id") for t in train_threads} & {t.get("group_id") for t in test_threads})

    yt, yp, lat = [], [], []
    for t in test_threads:
        prior = False
        for m in t.get("messages", []):
            t0 = time.perf_counter()
            feats = featurize_action_msg(m, prior, bool(ckpt.get("use_polarity", True)), bool(ckpt.get("use_reply_state", True)))
            lbl, _, _ = predict_action_status(feats, ckpt["weights"], ckpt["bias"], classes, float(ckpt["temperature"]))
            lat.append((time.perf_counter() - t0) * 1000.0)
            yt.append(str(m["label"]))
            yp.append(lbl)
            if lbl in ("proposed", "agreed"):
                prior = True
    test_m = classification_metrics(yt, yp, classes)
    test_m["warm_latency_ms"] = {"mean": round(statistics.mean(lat), 3), "p50": pct(lat, 50), "p95": pct(lat, 95), "p99": pct(lat, 99)}

    # Unseen OOD action messages (20 cases: accented, unaccented, typos, negation/cancelled, completed)
    ood_acts = [
        ("standard", "proposed", "Nhờ team rà soát lại bảo mật trước 16h ngày mai nhé.", False),
        ("unaccented", "proposed", "de xuat ai do ho tro gui bao cao tuan nay", False),
        ("standard", "proposed", "Cần kiểm thử lại luồng thanh toán trước thứ Sáu.", False),
        ("standard", "proposed", "Mọi người xem giúp việc cập nhật slide demo nhé.", False),
        ("standard", "agreed", "Mình nhận sửa lỗi phân quyền thư mục trước 15h hôm nay.", True),
        ("unaccented", "agreed", "em chot nhan phan viet tai lieu truoc ngay mai", True),
        ("typo", "agreed", "ok minh lo kiêm thu giao dien mobile luc 14h", True),
        ("standard", "agreed", "Tôi sẽ đối soát hóa đơn quý 4 trước thứ Hai.", False),
        ("standard", "cancelled", "Hủy việc gửi báo cáo cũ đi nhé, không cần nữa.", True),
        ("unaccented", "cancelled", "bo qua hang muc sao luu hom nay, rut lai yeu cau", True),
        ("standard", "cancelled", "Dừng kế hoạch xuất PDF lại giúp mình.", True),
        ("standard", "cancelled", "Không cần làm bước đó nữa đâu mọi người.", True),
        ("standard", "completed", "Mình đã hoàn thành việc kiểm tra queue worker rồi nhé.", True),
        ("unaccented", "completed", "xong phan sua loi giao dien roi a", True),
        ("standard", "completed", "Đã gửi file nghiệm thu xong từ sáng nay.", True),
        ("standard", "completed", "Em làm xong báo cáo rồi nha, mọi người duyệt giúp.", True),
        ("standard", "none", "Ai phụ trách phần slide vậy?", False),
        ("standard", "none", "Không nhận việc này được vì mình đang kẹt lịch.", True),
        ("unaccented", "none", "cam on ca nha da ho tro nhiet tinh", False),
        ("standard", "none", "Hôm nay trời mát mẻ dễ chịu quá haha.", False),
    ]
    oyt, oyp = [], []
    oslices: Dict[str, Tuple[List[str], List[str]]] = defaultdict(lambda: ([], []))
    for sl, true_lbl, body, prior in ood_acts:
        mm = {"id": 1, "body": body, "reply_to_id": 1 if prior else None, "is_reply": prior, "mention_ids": []}
        feats = featurize_action_msg(mm, prior, bool(ckpt.get("use_polarity", True)), bool(ckpt.get("use_reply_state", True)))
        pred_lbl, _, _ = predict_action_status(feats, ckpt["weights"], ckpt["bias"], classes, float(ckpt["temperature"]))
        oyt.append(true_lbl)
        oyp.append(pred_lbl)
        oslices[sl][0].append(true_lbl)
        oslices[sl][1].append(pred_lbl)

    cold = bench_cold_subprocess(DSC_AI / "infer.py", {
        "task_code": "DSC-AI-02",
        "messages": [
            {"id": 1, "author_id": 1, "body": "Mình nhận cập nhật tài liệu trước 16:00 ngày mai.", "sent_at": "2026-12-30T10:00:00+07:00"},
        ],
    }, runs=5)

    return {
        "model": "DSC-AI-02",
        "data_provenance": "100% synthetic grouped thread generator (AI/Discuss/dsc_ai_02/dataset.py)",
        "classes": classes,
        "overlap_audit": ov,
        "test_metrics": test_m,
        "ood_benchmark": classification_metrics(oyt, oyp, classes),
        "ood_slice_accuracy": {k: classification_metrics(a, b, classes)["accuracy"] for k, (a, b) in oslices.items()},
        "cold_subprocess_latency": cold,
    }


def main() -> None:
    report = {
        "generated_at": time.strftime("%Y-%m-%dT%H:%M:%S+07:00"),
        "python_version": sys.version.split()[0],
        "models": {
            "DOC-AI-01": audit_doc_ai_01(),
            "DOC-AI-02": audit_doc_ai_02(),
            "DSC-AI-01": audit_dsc_ai_01(),
            "DSC-AI-02": audit_dsc_ai_02(),
        },
    }
    OUT_PATH.parent.mkdir(parents=True, exist_ok=True)
    OUT_PATH.write_text(json.dumps(report, ensure_ascii=False, indent=2), encoding="utf-8")

    # Compact console summary
    for name, info in report["models"].items():
        if name == "DOC-AI-02":
            print(f"{name} | test_f1={info['test_field_metrics']['f1']} | ood_recall={info['ood_recall']} ({info['ood_key_fields_matched']}) | cold_p50={info['cold_subprocess_latency']['p50_ms']}ms | skel_ov={info['overlap_audit']['template_skeleton_overlap_ratio']}")
        else:
            print(f"{name} | test_macro_f1={info['test_metrics']['macro_f1']} | ood_macro_f1={info['ood_benchmark']['macro_f1']} ood_acc={info['ood_benchmark']['accuracy']} | cold_p50={info['cold_subprocess_latency']['p50_ms']}ms | skel_ov={info['overlap_audit']['template_skeleton_overlap_ratio']}")
    print(f"SAVED: {OUT_PATH}")


if __name__ == "__main__":
    main()
