"""Sinh các bảng số liệu của báo cáo từ reports/junit.xml (kết quả chạy thật) và ghép bao_cao.md.
Dùng: python gen_phuluc.py  (đọc bao_cao_main.md, thay token {{...}}, ghi bao_cao.md)"""
import collections, re, xml.etree.ElementTree as ET
from pathlib import Path

H = Path(__file__).parent
cases = []
for tc in ET.parse(H.parent / "junit.xml").iter("testcase"):
    cls = tc.get("class") or tc.get("classname")
    st = "Bỏ qua" if tc.find("skipped") is not None else ("Lỗi" if tc.find("failure") is not None or tc.find("error") is not None else "Đạt")
    cases.append((cls, tc.get("name"), st, float(tc.get("time") or 0)))
by = collections.OrderedDict()
for c, n, s, t in cases:
    by.setdefault(c, []).append((n, s, t))
short = lambda c: c.split("\\")[-1]
human = lambda n: n.removeprefix("test_").replace("_", " ").replace("flask", "reference").replace("user agent", "UA header")
def tally(items):
    return len(items), sum(i[1] == "Đạt" for i in items), sum(i[1] == "Lỗi" for i in items), sum(i[1] == "Bỏ qua" for i in items)
allitems = [(n, s, t) for c in by for (n, s, t) in by[c]]
total = tally(allitems)
groups = [
    ("Unit (hàm thuần, dịch vụ)", lambda c: c.startswith("Tests\\Unit")),
    ("Admin", lambda c: "\\Feature\\Admin\\" in c),
    ("Auth, tài khoản", lambda c: "\\Feature\\Auth\\" in c),
    ("Shop, giỏ hàng, thanh toán", lambda c: "\\Feature\\Shop\\" in c),
    ("OWASP Top 10:2025", lambda c: "\\Owasp2025\\" in c),
]
owasp = {}
for c in by:
    m = re.search(r"\\Owasp2025\\(A\d\d)", c)
    if m: owasp[m.group(1)] = c
T = {}
T["TOTAL"] = f"{total[0]}"; T["PASS"] = f"{total[1]}"; T["FAIL"] = f"{total[2]}"; T["SKIP"] = f"{total[3]}"
ow = [i for c in owasp.values() for i in by[c]]
o = tally(ow); T["OW_N"], T["OW_PASS"], T["OW_SKIP"] = str(o[0]), str(o[1]), str(o[3])
rows = ["| Nhóm | Số test | Đạt | Lỗi | Bỏ qua |", "|---|---|---|---|---|"]
for name, fn in groups:
    a = tally([i for c in by if fn(c) for i in by[c]])
    rows.append(f"| {name} | {a[0]} | {a[1]} | {a[2]} | {a[3]} |")
rows.append(f"| **Tổng** | **{total[0]}** | **{total[1]}** | **{total[2]}** | **{total[3]}** |")
T["GROUPS"] = "\n".join(rows)
rows = ["| Mã | Lớp test | Số test | Đạt | Bỏ qua |", "|---|---|---|---|---|"]
for k, c in sorted(owasp.items()):
    a = tally(by[c]); rows.append(f"| {k} | {short(c)} | {a[0]} | {a[1]} | {a[3]} |")
T["OWASP"] = "\n".join(rows)
for k, c in owasp.items():
    r = ["| Test | Kết quả |", "|---|---|"] + [f"| {human(n)} | {s} |" for n, s, t in by[c]]
    T["TESTS_" + k] = "\n".join(r)
    T["COUNT_" + k] = str(len(by[c]))
p = ["# PHỤ LỤC A. Danh sách toàn bộ test", ""]
for c, items in by.items():
    p += [f"## {short(c)}", "", "| Test | Kết quả | Thời gian (s) |", "|---|---|---|"]
    p += [f"| {human(n)} | {s} | {t:.3f} |" for n, s, t in items] + [""]
T["PHULUC"] = "\n".join(p)
FIGS = {"FIG_USECASE":"D4","FIG_DEPLOY":"D1","FIG_LAYER":"D2","FIG_SERVICES":"D3","FIG_ROUTES":"21_routes","FIG_ERD":"D5",
 "FIG_PIPELINE":"D9","FIG_DATAFLOW":"D10","FIG_OTP":"D11","FIG_LOGGING":"D12","FIG_LOGIN":"D6","FIG_ORDER":"D7","FIG_STATE":"D8"}
src = (H / "bao_cao_main.md").read_text(encoding="utf-8")
order = [Path(x).stem for x in re.findall(r"!\[[^\]]*\]\(img/([^)]+)\)", src)]
num = {st: i + 1 for i, st in enumerate(order)}
def fig(stem):
    if stem not in num: raise SystemExit("hinh khong ton tai: " + stem)
    return str(num[stem])
for k, v in FIGS.items(): src = src.replace("{{%s}}" % k, fig(v))
src = re.sub(r"\{\{FIG:(\w+)\}\}", lambda m: fig(m.group(1)), src)
asserts = sum(int(tc.get("assertions") or 0) for tc in ET.parse(H.parent / "junit.xml").iter("testcase"))
T["ASSERTS"] = str(asserts)
caps = re.findall(r"^Table: (.+)$", src, re.M)
T["LOT"] = "\n\n".join(f"Bảng {i}: {c}" for i, c in enumerate(caps, 1)) + "\n"
T["ERD_B"] = ""
out = re.sub(r"\{\{(\w+)\}\}", lambda m: T[m.group(1)], src)
(H / "bao_cao.md").write_text(out, encoding="utf-8")
print(total, o, asserts, len(num), len(caps))
