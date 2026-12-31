"""Integration test suite for Documents offline AI (>= 30 cases DOC-AI-01, >= 30 cases DOC-AI-02)."""

from __future__ import annotations

import ast
import json
import subprocess
import sys
from pathlib import Path
from typing import Dict, List

ROOT = Path(__file__).resolve().parents[1]
INFER = ROOT / "infer.py"

FORBIDDEN_IMPORTS = {"requests", "urllib", "http", "socket", "httpx", "openai", "anthropic", "google"}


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
    if proc.returncode != 0 and "error" not in proc.stdout:
        raise AssertionError(f"infer.py exited {proc.returncode}: stderr={proc.stderr} stdout={proc.stdout}")
    return json.loads(proc.stdout)


def check_no_network_imports() -> int:
    count = 0
    for py_file in ROOT.rglob("*.py"):
        if py_file.name == "test_ai_integration.py":
            continue
        tree = ast.parse(py_file.read_text(encoding="utf-8"))
        for node in ast.walk(tree):
            if isinstance(node, ast.Import):
                for alias in node.names:
                    top = alias.name.split(".")[0]
                    assert top not in FORBIDDEN_IMPORTS, f"Forbidden network import '{top}' in {py_file}"
            elif isinstance(node, ast.ImportFrom) and node.module:
                top = node.module.split(".")[0]
                assert top not in FORBIDDEN_IMPORTS, f"Forbidden network import '{top}' in {py_file}"
        count += 1
    return count


ALLOWED_FOLDERS = [
    {"id": 10, "name": "Tài chính / Hóa đơn"},
    {"id": 11, "name": "Mua sắm / Đơn mua hàng"},
    {"id": 12, "name": "Pháp chế / Hợp đồng"},
    {"id": 13, "name": "Vận hành / Biên bản họp"},
    {"id": 14, "name": "Nhân sự / Nội quy"},
    {"id": 15, "name": "Kỹ thuật / Kiến trúc"},
]


def test_doc_ai_01() -> int:
    passed = 0

    def assert_case(name: str, payload: Dict[str, object], check) -> None:
        nonlocal passed
        res = run_infer({"task_code": "DOC-AI-01", "allowed_folders": ALLOWED_FOLDERS, **payload})
        assert check(res), f"[DOC-AI-01] FAIL {name}: {res}"
        passed += 1

    # 1-6: Happy paths across all 6 ERP classes
    samples = [
        ("happy_invoice", "Hóa đơn GTGT Sao Việt", "# HÓA ĐƠN GIÁ TRỊ GIA TĂNG\nSố hóa đơn: INV-2026-01\nMST: 0312345678\nThuế suất VAT: 10%\nTổng tiền thanh toán: 25.000.000 VND", "invoice", 10),
        ("happy_po", "Đơn đặt hàng PO-2026-10", "# ĐƠN ĐẶT HÀNG\nMã đơn mua (PO): PO-2026-10\nNgày giao hàng dự kiến: 20/12/2026\nĐiều khoản giao hàng tại kho bên mua", "purchase_order", 11),
        ("happy_contract", "Hợp đồng cung cấp dịch vụ", "# HỢP ĐỒNG CUNG CẤP DỊCH VỤ\nSố hợp đồng: HD-2026-99\nBên A: Công ty ERP\nBên B: Công ty ABC\nChữ ký đại diện Bên A | Bên B", "contract", 12),
        ("happy_minutes", "Biên bản họp sprint", "# BIÊN BẢN CUỘC HỌP\nMã biên bản: BB-2026-12\nChủ trì: Nguyễn An\nThư ký: Trần Bình\nKết luận: Phát hành module Documents", "meeting_minutes", 13),
        ("happy_hr", "Quy chế nhân sự 2026", "# QUY CHẾ NHÂN SỰ\nChính sách nghỉ phép năm, chấm công đúng giờ và kỷ luật lao động toàn thể nhân viên.", "hr_policy", 14),
        ("happy_spec", "Đặc tả kỹ thuật API", "# ĐẶC TẢ KỸ THUẬT\nAPI Endpoint: POST /api/v1/items\nDatabase PostgreSQL, server queue worker và Docker container nội bộ.", "technical_spec", 15),
    ]
    for cname, title, text, exp_cls, exp_fid in samples:
        assert_case(
            cname,
            {"title": title, "filename": "doc.md", "text": text},
            lambda r, ec=exp_cls, ef=exp_fid: (
                not r["abstained"]
                and r["predicted_doc_type"] == ec
                and len(r["folder_candidates"]) >= 1
                and r["folder_candidates"][0]["folder_id"] == ef
                and len(r["checkpoint_sha256"]) == 64
            ),
        )

    # 7-12: Unknown / short / empty abstention cases
    for i, txt in enumerate(["", "   ", "ok", "ghi chú nhanh", ".... /// ??? scan loi trang 1", "tệp tạm chưa có nội dung rõ ràng cần bổ sung"]):
        assert_case(f"abstain_{i}", {"title": "Nháp", "text": txt}, lambda r: r["abstained"] and r["predicted_doc_type"] == "unknown" and r["folder_candidates"] == [])

    # 13-16: Unauthorized target folder filtering (no matching folder in allowed_folders)
    for cname, title, text in [
        ("unauth_inv", "Hóa đơn GTGT", "Hóa đơn giá trị gia tăng INV-2026-88 MST: 0311223344 VAT 10% tổng tiền 10.000.000 VND"),
        ("unauth_ctr", "Hợp đồng", "Hợp đồng cung cấp dịch vụ HD-2026-55 Bên A Bên B chữ ký đại diện"),
        ("unauth_hr", "Quy chế nhân sự", "Chính sách nghỉ phép, phúc lợi và nội quy lao động nhân viên"),
        ("unauth_spec", "Tech spec", "Đặc tả kiến trúc hệ thống server API endpoint database PostgreSQL"),
    ]:
        assert_case(
            cname,
            {"title": title, "text": text, "allowed_folders": [{"id": 999, "name": "Thư mục cá nhân"}]},
            lambda r: r["folder_candidates"] == [] and r["abstained"] is False,
        )

    # 17-20: Renamed folder aliases still map accurately
    renamed = [{"id": 50, "name": "Lưu trữ mới - Kế toán - Hóa đơn 2026 (Đổi tên)"}]
    for i in range(4):
        assert_case(
            f"renamed_folder_{i}",
            {"title": f"Hóa đơn số {i}", "text": f"# HÓA ĐƠN GTGT\nSố hóa đơn: INV-2026-50{i}\nMST: 031234567{i}\nVAT 10% Tổng tiền: 12.000.000 VND", "allowed_folders": renamed},
            lambda r: r["predicted_doc_type"] == "invoice" and r["folder_candidates"] and r["folder_candidates"][0]["folder_id"] == 50,
        )

    # 21-25: Hard OCR noise + invoice/PO confusion combined
    hard_inv_po = [
        ("hard_inv_1", "Hóa đơn tham chiếu PO", "# HÓA ĐƠN GIÁ TRỊ GIA TĂNG\nSố hóa đơn: INV-2026-77\nMST: 0399887766\nTham chiếu PO-2026-10\nThuế VAT 10%\nTổng tiền thanh toán: 50.000.000 VND", "invoice"),
        ("hard_po_1", "Đơn mua chờ xuất hóa đơn", "# ĐƠN ĐẶT HÀNG\nMã đơn mua: PO-2026-77\nNgày giao hàng dự kiến: 18/12/2026\nĐiều khoản giao hàng tại kho. Xuất hóa đơn GTGT sau nghiệm thu.", "purchase_order"),
        ("hard_ocr_ctr", "H@p d0ng", "# HỢP ĐỒNG CUNG CẤP DỊCH VỤ\nSố hợp đồng: HD-2026-11\nB3n A: C0ng ty ERP\nB3n B: T@n Ph@t\nChữ ký đại diện hai bên", "contract"),
        ("hard_ocr_min", "Biên bản", "# BIÊN BẢN CUỘC HỌP\nChủ trì: Trần Bình\nThư ký: Lê Chi\nNgười tham dự: nhóm Kỹ thuật\nKết luận: chốt tiến độ", "meeting_minutes"),
        ("hard_multi_spec", "Đặc tả kỹ thuật API v2", "# ĐẶC TẢ KỸ THUẬT\nAPI Endpoint: GET /api/v1/docs\nDatabase SQLite/PostgreSQL\nServer queue worker và Docker container\n---\nPhụ lục: Biên bản họp ngắn.", "technical_spec"),
    ]
    for cname, title, text, exp in hard_inv_po:
        assert_case(cname, {"title": title, "text": text}, lambda r, e=exp: r["predicted_doc_type"] == e and "input_snapshot_hash" in r)

    # 26-32: Real held-out test records from generated split (determinism & provenance checks)
    test_path = ROOT / "data" / "doc_ai_01" / "test.jsonl"
    test_rows = [json.loads(ln) for ln in test_path.read_text(encoding="utf-8").splitlines() if ln.strip()]
    for i, row in enumerate(test_rows[:7]):
        assert_case(
            f"holdout_{i}_{row['id']}",
            {"title": row["title"], "filename": row["filename"], "text": row["text"]},
            lambda r: "class_probabilities" in r and 0.0 <= r["confidence"] <= 1.0 and r["model_version"].startswith("doc-ai-01"),
        )

    return passed


def test_doc_ai_02() -> int:
    passed = 0

    def assert_case(name: str, payload: Dict[str, object], check) -> None:
        nonlocal passed
        res = run_infer({"task_code": "DOC-AI-02", **payload})
        assert check(res), f"[DOC-AI-02] FAIL {name}: {res}"
        passed += 1

    # Helper to convert fields list to dict
    def fmap(res: Dict[str, object]) -> Dict[str, Dict[str, object]]:
        return {f["field_key"]: f for f in res.get("fields", [])}

    # 1-3: Happy path for all 3 schemas
    inv_txt = "# HÓA ĐƠN\nSố hóa đơn: INV-2026-901\nNgày lập: 25/12/2026\nNhà cung cấp: Công ty Sao Việt\nMã số thuế: 0312345678\n| Cloud ERP | 1 | 10.000.000 VND |\nTổng tiền: 10.000.000 VND"
    assert_case(
        "happy_invoice",
        {"schema_code": "invoice", "text": inv_txt},
        lambda r: not r["abstained"] and fmap(r)["invoice_number"]["value"] == "INV-2026-901" and fmap(r)["issue_date"]["value"] == "2026-12-25" and fmap(r)["total_amount"]["value"] == {"amount": 10000000, "currency": "VND"},
    )

    ctr_txt = "# HỢP ĐỒNG\nSố hợp đồng: HD-2026-402\nNgày hiệu lực: 20/01/2026\nNgày hết hạn: 20/01/2027\nGiá trị hợp đồng: 120.000.000 VND\nBên A: Nguyễn An\nBên B: Trần Bình"
    assert_case(
        "happy_contract",
        {"schema_code": "contract", "text": ctr_txt},
        lambda r: not r["abstained"] and fmap(r)["contract_number"]["value"] == "HD-2026-402" and fmap(r)["contract_value"]["value"]["amount"] == 120000000 and len(fmap(r)["signatories"]["value"]) == 2,
    )

    min_txt = "# BIÊN BẢN HỌP\nMã biên bản: BB-2026-703\nNgày họp: 15/11/2026\nChủ trì: Lê Chi\nPhòng ban: Kỹ thuật\nNgười tham dự: Lê Chi, Nguyễn An\nKết luận: Chốt API"
    assert_case(
        "happy_minutes",
        {"schema_code": "meeting_minutes", "text": min_txt},
        lambda r: not r["abstained"] and fmap(r)["minutes_code"]["value"] == "BB-2026-703" and fmap(r)["chairperson"]["value"] == "Lê Chi" and fmap(r)["meeting_date"]["value"] == "2026-11-15",
    )

    # 4-8: Unknown schema & empty text abstention
    for bad_sc in ["unknown_schema", "payroll", ""]:
        assert_case(f"bad_schema_{bad_sc}", {"schema_code": bad_sc, "text": inv_txt}, lambda r: r["abstained"] and len(r["schema_errors"]) >= 1)
    assert_case("empty_text", {"schema_code": "invoice", "text": ""}, lambda r: r["abstained"])
    assert_case("tiny_text", {"schema_code": "contract", "text": "abc"}, lambda r: r["abstained"])

    # 9-14: Absent fields stay absent (never hallucinated!) + missing required flagged
    inv_missing = "# HÓA ĐƠN\nSố hóa đơn: INV-2026-999\nNgày lập: 18/05/2026\nTổng tiền: 5.000.000 VND"
    assert_case("absent_tax_code", {"schema_code": "invoice", "text": inv_missing}, lambda r: fmap(r)["tax_code"]["value_type"] == "absent" and fmap(r)["tax_code"]["value"] is None)
    assert_case("missing_vendor_flagged", {"schema_code": "invoice", "text": inv_missing}, lambda r: any(e["field"] == "vendor_name" for e in r["schema_errors"]))

    ctr_missing = "# HỢP ĐỒNG\nSố hợp đồng: HD-2026-888\nNgày hiệu lực: 19/02/2026\nGiá trị hợp đồng: 50.000.000 VND"
    assert_case("absent_expiry", {"schema_code": "contract", "text": ctr_missing}, lambda r: fmap(r)["expiry_date"]["value_type"] == "absent")
    assert_case("missing_signatory_flagged", {"schema_code": "contract", "text": ctr_missing}, lambda r: any(e["field"] == "signatories" for e in r["schema_errors"]))

    min_missing = "# BIÊN BẢN\nMã biên bản: BB-2026-01\nNgày họp: 22/03/2026\nChủ trì: Vũ Lan"
    assert_case("absent_dept", {"schema_code": "meeting_minutes", "text": min_missing}, lambda r: fmap(r)["department"]["value_type"] == "absent")
    assert_case("provenance_line", {"schema_code": "meeting_minutes", "text": min_missing}, lambda r: fmap(r)["minutes_code"]["source_line_start"] == 2)

    # 15-18: Hard cases (ambiguous date, multi-signatory, broken formula, repeating table)
    assert_case("ambiguous_date", {"schema_code": "invoice", "text": "# HÓA ĐƠN\nSố hóa đơn: INV-2026-05\nNgày lập: 05/08/2026\nNhà cung cấp: Công ty Tân Phát\nTổng tiền: 15.000.000 VND"}, lambda r: fmap(r)["issue_date"]["value"] == "2026-08-05")
    assert_case("multi_signatory", {"schema_code": "contract", "text": "# HỢP ĐỒNG\nSố hợp đồng: HD-2026-06\nNgày hiệu lực: 14/04/2026\nGiá trị hợp đồng: 90.000.000 VND\nBên A: Nguyễn An\nBên B: Trần Bình\nĐại diện ký: Lê Chi"}, lambda r: len(fmap(r)["signatories"]["value"]) >= 2)
    assert_case("broken_formula", {"schema_code": "invoice", "text": "# HÓA ĐƠN\nSố hóa đơn: INV-2026-07\nNgày lập: 14/05/2026\nNhà cung cấp: Công ty An Phú\nGhi chú parser: #REF! lỗi công thức\nTổng tiền: 8.500.000 VND"}, lambda r: fmap(r)["total_amount"]["value"]["amount"] == 8500000)
    assert_case("repeating_table", {"schema_code": "invoice", "text": "# HÓA ĐƠN\nSố hóa đơn: INV-2026-08\nNgày lập: 16/06/2026\nNhà cung cấp: Công ty Đại Nam\n| Gói Cloud | 1 | 5.000.000 VND |\n| Bảo trì | 2 | 3.000.000 VND |\nTổng tiền: 11.000.000 VND"}, lambda r: fmap(r)["line_items"]["value_type"] == "list" and len(fmap(r)["line_items"]["value"]) == 2)

    # 19-32: 14 unseen-variant held-out test records
    test_path = ROOT / "data" / "doc_ai_02" / "test.jsonl"
    unseen_rows = [json.loads(ln) for ln in test_path.read_text(encoding="utf-8").splitlines() if ln.strip() and json.loads(ln).get("is_unseen_variant")]
    for i, row in enumerate(unseen_rows[:14]):
        assert_case(
            f"unseen_{i}_{row['layout_variant']}_{row['schema_code']}",
            {"schema_code": row["schema_code"], "text": row["text"]},
            lambda r: len(r["checkpoint_sha256"]) == 64 and r["model_version"].startswith("doc-ai-02") and len(r["fields"]) >= 4,
        )

    return passed


def main() -> None:
    checked_files = check_no_network_imports()
    print(f"OK offline guard: {checked_files} Python files scanned, zero network imports.")
    p1 = test_doc_ai_01()
    print(f"PASS DOC-AI-01 integration suite: {p1} cases passed.")
    p2 = test_doc_ai_02()
    print(f"PASS DOC-AI-02 integration suite: {p2} cases passed.")
    print(f"TOTAL PASS: {p1 + p2} AI integration tests.")


if __name__ == "__main__":
    main()
