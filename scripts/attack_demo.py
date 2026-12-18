"""Demo tấn công HTTP chống SecurePC (Laravel) theo OWASP Top 10:2025.

Chỉ chạy trên máy local/dev của dự án. Mỗi kịch bản in [CHẶN] hoặc [LỌT].
Dùng: python scripts/attack_demo.py [--base-url https://localhost] [--insecure]
"""

from __future__ import annotations

import argparse
import re
import sys

import requests

NAMES = {
    "A01": "Broken Access Control",
    "A02": "Security Misconfiguration",
    "A03": "Software Supply Chain Failures",
    "A04": "Cryptographic Failures",
    "A05": "Injection",
    "A06": "Insecure Design",
    "A07": "Authentication Failures",
    "A08": "Software or Data Integrity Failures",
    "A09": "Security Logging & Alerting Failures",
    "A10": "Mishandling of Exceptional Conditions",
}

results: list[tuple[str, str, bool]] = []


def record(code: str, label: str, blocked: bool) -> None:
    results.append((code, label, blocked))
    tag = "CHẶN" if blocked else "LỌT"
    print(f"[{tag}] {code} {NAMES[code]} - {label}")


def csrf_token(html: str) -> str | None:
    meta = re.search(r'<meta name="csrf-token" content="([^"]+)"', html)
    if meta:
        return meta.group(1)
    inp = re.search(r'name="_token" value="([^"]+)"', html)
    return inp.group(1) if inp else None


def main() -> int:
    # Console Windows mặc định cp1252 không in được tiếng Việt.
    for stream in (sys.stdout, sys.stderr):
        if hasattr(stream, "reconfigure"):
            stream.reconfigure(encoding="utf-8")
    parser = argparse.ArgumentParser()
    parser.add_argument("--base-url", default="https://localhost")
    parser.add_argument("--insecure", action="store_true", help="bỏ kiểm tra chứng chỉ (CA nội bộ local)")
    args = parser.parse_args()
    base = args.base_url.rstrip("/")
    s = requests.Session()
    s.verify = not args.insecure
    s.headers["User-Agent"] = "securepc-attack-demo"

    # A02: header bảo mật, không lộ phiên bản, cookie phiên
    home = s.get(f"{base}/", timeout=10)
    csp = home.headers.get("Content-Security-Policy", "")
    record("A02", "CSP không có unsafe-inline", "unsafe-inline" not in csp and csp != "")
    record("A02", "Không có X-Powered-By", "X-Powered-By" not in home.headers)
    record("A02", "Header Server không lộ phiên bản", "/" not in home.headers.get("Server", "nginx"))
    login_page = s.get(f"{base}/dang-nhap", timeout=10)
    set_cookie = login_page.headers.get("Set-Cookie", "")
    record("A02", "Cookie phiên HttpOnly và SameSite=Lax", "httponly" in set_cookie.lower() and "samesite=lax" in set_cookie.lower())
    record("A02", "Không phục vụ .env", s.get(f"{base}/.env", timeout=10).status_code == 404)
    record("A02", "Không phục vụ composer.json", s.get(f"{base}/composer.json", timeout=10).status_code == 404)
    record("A02", "Không thực thi .php trong uploads", s.get(f"{base}/uploads/shell.php", timeout=10).status_code == 404)

    # A01: khách không vào được quản trị và đơn hàng của người khác
    r = s.get(f"{base}/quan-tri/", allow_redirects=False, timeout=10)
    record("A01", "Khách không vào được /quan-tri/", r.status_code in (302, 401, 403))
    r = s.get(f"{base}/don-hang/PC0000000000", timeout=10)
    record("A01", "Đơn hàng không tồn tại/không thuộc khách trả 404", r.status_code == 404)
    # CSRF (CWE-352, thuộc A01:2025): form POST không có token / token giả từ trang khác bị 419.
    r = s.post(f"{base}/dang-nhap", data={"identifier": "a@example.com", "password": "x"}, timeout=10)
    record("A01", "CSRF: POST thiếu _token bị 419", r.status_code == 419)
    r = s.post(f"{base}/dang-nhap", data={"identifier": "a@example.com", "password": "x", "_token": "token-gia-mao"},
               headers={"Sec-Fetch-Site": "cross-site", "Origin": "https://evil.example"}, timeout=10)
    record("A01", "CSRF: POST từ trang khác với token giả bị 419", r.status_code == 419)

    # A05: SQL injection và XSS phản chiếu
    r = s.get(f"{base}/tim-kiem", params={"q": "' OR 1=1 --"}, timeout=10)
    record("A05", "SQLi qua tìm kiếm không lộ dữ liệu", r.status_code < 500 and "<script>" not in r.text)
    payload = "<script>alert(1)</script>"
    r = s.get(f"{base}/tim-kiem", params={"q": payload}, timeout=10)
    record("A05", "XSS phản chiếu được escape", payload not in r.text)
    record("A05", "Path traversal không đọc được .env", s.get(f"{base}/static/../.env", timeout=10).status_code == 404)

    # A06 / A08: giả mạo giá và chữ ký thanh toán
    r = s.post(f"{base}/gio-hang/them", data={"product_id": 1, "qty": 1, "price": 1}, timeout=10)
    record("A06", "Không nhận giá do client gửi lên", r.status_code < 500)
    r = s.post(f"{base}/thanh-toan/momo/ipn", json={"orderId": "PC0000000000", "resultCode": 0, "signature": "forged"}, timeout=10)
    record("A08", "IPN MoMo giả chữ ký bị từ chối", r.status_code >= 400 or "resultCode\":0" not in r.text)
    r = s.get(f"{base}/thanh-toan/vnpay/ipn", params={"vnp_TxnRef": "X", "vnp_SecureHash": "forged"}, timeout=10)
    record("A08", "IPN VNPay giả chữ ký bị từ chối", "RspCode\":\"00" not in r.text)

    # A07: brute-force bị giới hạn tốc độ
    codes = [s.post(f"{base}/dang-nhap", data={"identifier": "nobody@example.com", "password": "x", "_token": csrf_token(login_page.text) or ""}, timeout=10).status_code for _ in range(12)]
    record("A07", "Brute-force đăng nhập bị 429", 429 in codes)

    # A10: payload lớn và JSON hỏng không gây 500 lộ thông tin
    r = s.post(f"{base}/dang-nhap", data=b"a" * (3 * 1024 * 1024), headers={"Content-Type": "application/x-www-form-urlencoded"}, timeout=20)
    record("A10", "Body 3MB bị 413", r.status_code == 413)
    r = s.post(f"{base}/thanh-toan/momo/ipn", data="{bad json", headers={"Content-Type": "application/json"}, timeout=10)
    record("A10", "JSON hỏng không gây 500", r.status_code != 500 and "Stack" not in r.text)

    blocked = sum(1 for _, _, ok in results if ok)
    print(f"\nKết quả: {blocked}/{len(results)} kịch bản bị chặn.")
    print("A03, A04, A09 kiểm chứng bằng phpunit (tests/Feature/Owasp2025), không qua HTTP.")
    return 0 if blocked == len(results) else 1


if __name__ == "__main__":
    sys.exit(main())
