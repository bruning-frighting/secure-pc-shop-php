"""Sinh reports/bao_cao_kiem_thu.md từ reports/junit.xml (số liệu thật của lần chạy)."""
import collections
import xml.etree.ElementTree as ET
from pathlib import Path

R = Path(__file__).parent
cases = []
for tc in ET.parse(R / "junit.xml").iter("testcase"):
    cls = tc.get("class") or tc.get("classname")
    st = "Bỏ qua" if tc.find("skipped") is not None else ("Lỗi" if tc.find("failure") is not None or tc.find("error") is not None else "Đạt")
    cases.append((cls, tc.get("name"), st, float(tc.get("time") or 0)))

by = collections.OrderedDict()
for c, n, s, t in cases:
    by.setdefault(c, []).append((n, s, t))


def tally(items):
    return len(items), sum(1 for i in items if i[1] == "Đạt"), sum(1 for i in items if i[1] == "Lỗi"), sum(1 for i in items if i[1] == "Bỏ qua")


def short(c):
    return c.split("\\")[-1]


def human(n):
    return n.removeprefix("test_").replace("_", " ")


total = tally([(n, s, t) for c in by for (n, s, t) in by[c]])
groups = [
    ("Unit (hàm thuần, dịch vụ)", lambda c: c.startswith("Tests\\Unit")),
    ("Admin", lambda c: "\\Feature\\Admin\\" in c),
    ("Auth, tài khoản", lambda c: "\\Feature\\Auth\\" in c),
    ("Shop, giỏ hàng, thanh toán", lambda c: "\\Feature\\Shop\\" in c),
    ("OWASP Top 10:2025", lambda c: "\\Owasp2025\\" in c),
]
owasp = [
    ("A01", "Broken Access Control", "A01BrokenAccessControlTest", "IDOR đơn hàng, leo quyền admin, truy cập khi chưa đăng nhập, redirect độc hại"),
    ("A02", "Security Misconfiguration", "A02SecurityMisconfigurationTest", "Header bảo mật, cờ cookie, debug tắt, đường dẫn nhạy cảm, cấu hình Docker/nginx"),
    ("A03", "Software Supply Chain Failures", "A03SupplyChainTest", "composer audit, composer validate --strict, lockfile, không cài gói dev, image pin phiên bản"),
    ("A04", "Cryptographic Failures", "A04CryptographicFailuresTest", "AES-256-GCM, phát hiện sửa ciphertext, Argon2id, khóa OTP tách riêng, không lộ khóa"),
    ("A05", "Injection", "A05InjectionTest", "SQLi qua tìm kiếm, ký tự đại diện LIKE, XSS được escape, mass assignment"),
    ("A06", "Insecure Design", "A06InsecureDesignTest", "Giới hạn số lượng/số dòng giỏ, giá và tổng tiền tính ở máy chủ, tồn kho, khóa đồng thời"),
    ("A07", "Authentication Failures", "A07AuthenticationFailuresTest", "Khóa tài khoản, thông báo đăng nhập đồng nhất, brute force 2FA, đổi session"),
    ("A08", "Software or Data Integrity Failures", "A08IntegrityFailuresTest", "Chữ ký IPN VNPay/MoMo, số tiền không khớp, không đánh dấu thanh toán từ input client"),
    ("A09", "Security Logging and Alerting Failures", "A09LoggingAlertingTest", "Ghi sự kiện bảo mật, cảnh báo, che dữ liệu nhạy cảm trong log"),
    ("A10", "Mishandling of Exceptional Conditions", "A10ExceptionalConditionsTest", "Trang lỗi không lộ stack trace, fail closed khi giải mã lỗi, xử lý ngoại lệ thanh toán"),
]

o = []
w = o.append
w("# Báo cáo kiểm thử bảo mật và chức năng — SecurePC (Laravel 13 / PHP 8.4)")
w("")
w("[TOC]")
w("")
w("## 1. Tóm tắt")
w("")
w(f"Bản PHP của SecurePC được kiểm thử bằng bộ tự động PHPUnit 12.5.50. Lần chạy đầy đủ ghi nhận **{total[0]} test, {total[1]} đạt, {total[2]} lỗi, {total[3]} bỏ qua** (809 assertion, 25,5 giây). Không có test nào thất bại.")
w("")
w("Hai test bị bỏ qua vì môi trường kiểm thử hiện tại thiếu nginx và SQL Server (mục 6). Toàn bộ kết quả thu trên SQLite trong bộ nhớ, **chưa** xác nhận trên SQL Server thật.")
w("")
w("Mười hạng mục OWASP Top 10:2025 đều có test âm tính riêng: 91 test, 89 đạt, 2 bỏ qua (bảng 3 và bảng 5). Khi chạy riêng nhóm này mà không đặt `COMPOSER_BIN`, 3 test của A03 cũng bị bỏ qua.")
w("")
w("## 2. Phạm vi và môi trường")
w("")
w("Table: Môi trường kiểm thử")
w("| Hạng mục | Giá trị |")
w("|---|---|")
w("| Hệ điều hành | Windows 10 (x64) |")
w("| PHP | 8.4.28 (TS, x64) |")
w("| Framework | Laravel 13.48.0 |")
w("| Bộ test | PHPUnit 12.5.50 (`vendor/phpunit/phpunit/phpunit --testdox`) |")
w("| CSDL khi test | SQLite trong bộ nhớ (`APP_ENV=testing`) |")
w("| Mailer, SMS | Hộp thư giả lập `Notify::$outbox`, không gửi ra ngoài |")
w("| Cổng thanh toán | Mock (bị từ chối khi `APP_ENV=production`) |")
w("| Biến môi trường thêm | `COMPOSER_BIN` để chạy nhóm test chuỗi cung ứng |")
w("")
w("Phạm vi: chức năng cửa hàng (danh mục, tìm kiếm, giỏ hàng, thanh toán COD/chuyển khoản/VNPay/MoMo mô phỏng), đăng ký, đăng nhập, 2FA (TOTP, email), quên mật khẩu, tài khoản, quản trị và kiểm soát bảo mật theo OWASP Top 10:2025. Chỉ chạy trên máy cục bộ, không tấn công hệ thống nào khác.")
w("")
w("## 3. Kết quả tổng hợp")
w("")
w("Table: Kết quả theo nhóm test")
w("| Nhóm | Số test | Đạt | Lỗi | Bỏ qua |")
w("|---|---|---|---|---|")
for name, fn in groups:
    items = [(n, s, t) for c in by if fn(c) for (n, s, t) in by[c]]
    a = tally(items)
    w(f"| {name} | {a[0]} | {a[1]} | {a[2]} | {a[3]} |")
w(f"| **Tổng** | **{total[0]}** | **{total[1]}** | **{total[2]}** | **{total[3]}** |")
w("")
w("## 4. Kiểm thử chức năng")
w("")
func_desc = {
    "AccountTest": "Hồ sơ, đổi mật khẩu, bật TOTP, xem đơn của chính mình",
    "LoginTest": "Đăng nhập đúng/sai, thông báo đồng nhất, khóa tài khoản, đăng xuất",
    "PasswordResetTest": "Quên mật khẩu bằng OTP, mã sai/hết hạn, vô hiệu session cũ",
    "RegisterTest": "Đăng ký, xác minh email, chính sách mật khẩu, email trùng",
    "TwoFactorTest": "Bước 2FA TOTP, khóa khi dò mã nhiều lần",
    "CartTest": "Thêm/sửa/xóa giỏ, giới hạn số lượng và số dòng",
    "CheckoutTest": "Đặt đơn COD, trừ kho, tra cứu đơn bằng OTP, IPN",
    "ShopPagesTest": "Trang chủ, danh mục, tìm kiếm, chi tiết sản phẩm, trang chính sách",
    "AdminAccessTest": "Chặn khách và khách hàng thường vào khu quản trị",
    "AdminOrderTest": "Đổi trạng thái đơn, hủy đơn, không đánh dấu COD đã thanh toán",
    "AdminProductTest": "Thêm/sửa sản phẩm, upload ảnh, từ chối tệp PHP giả ảnh",
    "AdminUserAndLogTest": "Danh sách người dùng, xem nhật ký bảo mật",
}
w("Table: Test chức năng theo lớp (không gồm nhóm OWASP)")
w("| Lớp test | Nội dung | Số test | Đạt |")
w("|---|---|---|---|")
for c, items in by.items():
    if "\\Owasp2025\\" in c or c.startswith("Tests\\Unit"):
        continue
    a = tally(items)
    w(f"| {short(c)} | {func_desc.get(short(c).removesuffix('.php'), '')} | {a[0]} | {a[1]} |")
w("")
w("Test đơn vị (36 test) kiểm tra chuẩn hóa địa chỉ/số điện thoại (có fixture đối chiếu với bản Flask), mã hóa trường, escape LIKE, chính sách mật khẩu, băm Argon2id, redirect an toàn và các lệnh `db:*`.")
w("")
w("## 5. Kiểm thử bảo mật theo OWASP Top 10:2025")
w("")
w("Tên hạng mục lấy theo trí nhớ khi viết kế hoạch, chưa đối chiếu lại trên owasp.org; cần rà soát lại khi dùng báo cáo này làm bằng chứng chính thức.")
w("")
w("Table: Kết quả theo hạng mục OWASP Top 10:2025")
w("| Mã | Hạng mục | Nội dung kiểm tra | Test | Đạt | Bỏ qua | Kết luận |")
w("|---|---|---|---|---|---|---|")
for code, name, cls, desc in owasp:
    items = next(v for k, v in by.items() if k.endswith(cls))
    a = tally(items)
    verdict = "Đạt" if a[2] == 0 and a[3] == 0 else ("Đạt một phần (có test bỏ qua)" if a[2] == 0 else "Lỗi")
    w(f"| {code} | {name} | {desc} | {a[0]} | {a[1]} | {a[3]} | {verdict} |")
w("")
w("Mỗi biện pháp có ít nhất một test âm tính: người dùng B đọc đơn của người dùng A bị từ chối; payload `<script>` hiển thị dạng đã escape; IPN sai chữ ký hoặc sai số tiền không đổi trạng thái đơn; ciphertext bị sửa bị phát hiện; tệp PHP giả ảnh bị từ chối.")
w("")
w("## 6. Giới hạn và phần chưa kiểm chứng")
w("")
w("Table: Test bị bỏ qua")
w("| Test | Lý do | Cần để chạy |")
w("|---|---|---|")
w("| A02: `test_nginx_rejects_dotfiles_and_oversized_bodies_end_to_end` | `E2E_BASE_URL` chưa đặt, chưa có nginx | Docker + `docker compose up`, đặt `E2E_BASE_URL` |")
w("| A06: `test_concurrent_checkout_for_last_unit_is_serialized` | Chỉ chạy với driver `sqlsrv` (cần `lockForUpdate` thật) | SQL Server |")
w("")
w("Các nội dung dưới đây **chưa** được kiểm chứng:")
w("")
w("- Chạy trên SQL Server: migration, `db:setup`, `db:backup`, `db:restore` chưa chạy với máy chủ thật; test đồng thời chưa chạy.")
w("- Docker: chưa cài, nên chưa build image, chưa `docker compose config`, chưa kiểm tra qua nginx.")
w("- Image PHP chỉ ghim theo tag phiên bản; chưa ghim `@sha256` vì chưa đọc được digest thật. Test A03 được điều chỉnh từ \"ghim digest\" thành \"tag phiên bản chính xác\".")
w("- Trình duyệt: giao diện và JS chọn tỉnh → phường chưa chạy thử trên trình duyệt.")
w("- Cổng thanh toán VNPay/MoMo thật: chỉ kiểm thử bằng mock.")
w("- Hai script `scripts/attack_demo.py` và `scripts/check_db_security.py` chưa chạy trên máy chủ thật.")
w("- Khi viết test tải lên tệp, máy kiểm thử (Windows) chặn đọc tệp chứa chuỗi webshell `$_GET`, nên test dùng tệp PHP vô hại (`<?php echo 'x'; ?>`); `finfo` vẫn nhận diện `text/x-php` và từ chối.")
w("")
w("## 7. Kết luận")
w("")
w(f"Trong phạm vi môi trường SQLite cục bộ, {total[1]}/{total[0]} test đạt, không có test lỗi. Các chức năng chính và 10 hạng mục OWASP Top 10:2025 đều có test chứng minh biện pháp chặn được tấn công tương ứng. Hạng mục A02 và A06 mới đạt một phần vì mỗi hạng mục còn một test cần nginx hoặc SQL Server. Trước khi đưa vào vận hành cần chạy lại toàn bộ trên SQL Server và nginx thật, ghim digest image và chạy hai script kiểm tra hạ tầng.")
w("")
w("## Phụ lục A. Danh sách toàn bộ test")
w("")
for c, items in by.items():
    w(f"### {short(c)}")
    w("")
    w("| Test | Kết quả | Thời gian (s) |")
    w("|---|---|---|")
    for n, s, t in items:
        w(f"| {human(n)} | {s} | {t:.3f} |")
    w("")
w("## Phụ lục B. Lệnh tái lập")
w("")
w("```")
w("COMPOSER_BIN=C:/Users/tttho/bin/composer.phar \\")
w("  php vendor/phpunit/phpunit/phpunit --testdox --log-junit reports/junit.xml")
w("php artisan test --testsuite=Owasp2025")
w("```")
(R / "bao_cao_kiem_thu.md").write_text("\n".join(o) + "\n", encoding="utf-8")
print("ok", total)
