"""Vẽ D11 (OTP), D12 (nhật ký bảo mật), D13 (quy trình kiểm thử). Số liệu D13 đếm từ reports/junit.xml."""
import sys, os, math, re, collections, xml.etree.ElementTree as ET
sys.path.insert(0, 'C:/Users/tttho/Downloads/secure-pc-shop/secure-pc-shop-php/reports/do_an/work')
from diag import Diagram, COL

APP = 'C:/Users/tttho/Downloads/secure-pc-shop/secure-pc-shop-php'
IMG = f'{APP}/reports/do_an/img'
os.makedirs(IMG, exist_ok=True)


def polyline(d, pts, c="#4A5568", width=3):
    for a, b in zip(pts[:-1], pts[1:]):
        d.d.line([a, b], fill=c, width=width)
    (x1, y1), (x2, y2) = pts[-2], pts[-1]
    a = math.atan2(y2 - y1, x2 - x1)
    d.d.polygon([(x2, y2), (x2 - 14 * math.cos(a - .4), y2 - 14 * math.sin(a - .4)),
                 (x2 - 14 * math.cos(a + .4), y2 - 14 * math.sin(a + .4))], fill=c)


def legend(d, y, items):
    x = 40
    for c, label in items:
        fill, line = COL[c]
        d.d.rounded_rectangle([x, y, x + 40, y + 26], 6, fill=fill, outline=line, width=2)
        d.text(x + 55, y + 13, label, small=True, anchor="lm")
        x += 55 + int(d.d.textlength(label, font=d.fs)) + 50


# ---------------------------------------------------------------- D11
def d11():
    d = Diagram(980, "Luồng mã OTP: phát hành, gửi và xác thực")
    d.text(240, 62, "Điểm vào (3 luồng)", bold=True)
    d.text(800, 62, "Otp::issue(): phát hành và gửi", bold=True)
    d.text(1350, 62, "Otp::verify(): kiểm tra mã", bold=True)

    # Điểm vào
    d.box(40, 100, 400, 170, "CheckoutController::lookup\nKhớp mã đơn + SĐT; ref = mã đơn\nOtp::issue('order_lookup', 'email', ...)",
          c="blue", title="(a) Tra cứu đơn hàng", small=True)
    d.box(40, 300, 400, 170, "PasswordResetController::forgot\nEmail, hoặc SĐT đã xác minh\nOtp::issue('reset_password', kênh, ...)",
          c="blue", title="(b) Quên mật khẩu", small=True)
    d.box(40, 500, 400, 170, "RegisterController::store → LoginFlow::startEmailVerification\nOtp::issue('verify_email', 'email', ...)",
          c="blue", title="(c) Xác minh email sau đăng ký", small=True)
    for y, ty in ((185, 120), (385, 140), (585, 160)):
        d.arrow((440, y), (540, ty))

    # Phát hành
    d.box(540, 100, 520, 80, "Cùng purpose và target_hash, gửi cách lần trước ≤ 60 s → OtpError",
          c="red", title="1. Chống gửi dồn", small=True)
    d.box(540, 200, 520, 70, "random_int(100000, 999999): mã 6 chữ số", c="n", title="2. Sinh mã", small=True)
    d.box(540, 290, 520, 80, "Transaction: vô hiệu mã cũ chưa dùng; INSERT otp_codes: attempts = 0, expires_at = now + 5 phút",
          c="n", title="3. Lưu otp_codes", small=True)
    d.box(540, 390, 520, 150, "code_hash = HMAC-SHA256(OTP_HMAC_KEY, id|purpose|user_id|ref|mã)\n"
          "target_hash = HMAC-SHA256(OTP_HMAC_KEY, email/SĐT chuẩn hóa)\nChỉ lưu HMAC, không lưu mã 6 số",
          c="n", title="4. Băm bằng OTP_HMAC_KEY", small=True, wrap=44)
    d.box(540, 560, 520, 100, "Notify::sendEmail hoặc sendSms\nSMTP hoặc Twilio (dịch vụ ngoài)\nLỗi gửi → consumed_at, OtpError",
          c="grey", title="5. Gửi mã", small=True)
    for y1, y2 in ((180, 200), (270, 290), (370, 390), (540, 560)):
        d.arrow((800, y1), (800, y2))

    # Xác thực
    d.box(1140, 100, 420, 80, "Nhập 6 chữ số nhận qua email hoặc SMS", c="n", title="A. Nhập mã", small=True)
    d.box(1140, 200, 420, 80, "Chưa dùng, chưa hết hạn (5 phút); đúng purpose, user_id, ref",
          c="red", title="B1. Bản ghi hợp lệ", small=True)
    d.box(1140, 300, 420, 80, "Đúng định dạng 6 chữ số (^\\d{6}$)", c="red", title="B2. Định dạng", small=True)
    d.box(1140, 400, 420, 80, "attempts ≥ 5 → đặt consumed_at và từ chối", c="red", title="B3. Giới hạn 5 lần", small=True)
    d.box(1140, 500, 420, 100, "hash_equals(code_hash, HMAC-SHA256(id|purpose|user_id|ref|mã)): so sánh hằng thời gian",
          c="red", title="B4. Đối chiếu mã", small=True)
    for y1, y2 in ((180, 200), (280, 300), (380, 400), (480, 500)):
        d.arrow((1350, y1), (1350, y2))
    polyline(d, [(1060, 610), (1100, 610), (1100, 140), (1140, 140)])

    d.box(1140, 640, 180, 130, "consumed_at = now(); trả true", c="green",
          title="C1. Đúng", small=True, wrap=16)
    d.box(1340, 640, 220, 130, "Sai: attempts + 1; lần thứ 5 đặt consumed_at; trả false",
          c="red", title="C2. Thất bại", small=True)
    d.arrow((1290, 600), (1230, 640))
    d.arrow((1410, 600), (1450, 640))

    d.box(40, 700, 400, 110, "OTP_HMAC_KEY ≥ 32 ký tự, tách khỏi APP_KEY. Mã 6 số không ghi vào CSDL, log hay phản hồi.",
          c="n", title="Khóa và lưu trữ", small=True)
    d.box(40, 830, 1520, 110,
          "Giới hạn: 5 lần nhập sai cho mỗi mã; hiệu lực 5 phút (OTP_TTL_MINUTES); gửi lại sau 60 s; "
          "phiên chờ 600 s cho đặt lại mật khẩu, tra cứu đơn và xác minh email. "
          "Tra cứu sai hoặc email không tồn tại không phát mã, nhưng vẫn chuyển sang bước nhập mã "
          "(ghi order_lookup_failed hoặc password_reset_unknown).", c="n", small=True, wrap=150)
    d.save(f'{IMG}/D11.png')


# ---------------------------------------------------------------- D12
def d12():
    H = 880
    d = Diagram(H, "Luồng ghi nhật ký bảo mật (SecurityLog)")
    d.box(40, 70, 480, 150,
          "LoginController, TwoFactorController, PasswordResetController, CheckoutController, Admin/*Controller. "
          "Gọi SecurityLog::event(event, detail, userId); định danh che bằng SecurityLog::mask()",
          c="blue", title="Controller nghiệp vụ", small=True, wrap=52)
    d.box(580, 70, 440, 150,
          "Ghi access_denied khi sai vai trò; đặt request attribute security_logged = true để tránh ghi trùng",
          c="blue", title="Middleware RequireRole", small=True, wrap=46)
    d.box(1080, 70, 480, 150,
          "SecurityExceptionLogger::record(): TokenMismatch → csrf_failed; HTTP 403 → access_denied; "
          "chỉ ghi tên route, không ghi URL hay tham số",
          c="blue", title="Ngoại lệ (bootstrap/app.php)", small=True, wrap=50)
    d.box(40, 240, 1520, 40, "SecurityLog::event(event, detail, userId)  ·  app/Services/SecurityLog.php", c="n")
    for x in (280, 800, 1320):
        d.arrow((x, 220), (x, 240))

    d.box(40, 310, 290, 150, "Bỏ ký tự điều khiển (chống log forging); cắt event 50, detail 500, user agent 255 ký tự",
          c="n", title="1. Làm sạch đầu vào", small=True, wrap=28)
    d.box(360, 310, 290, 150, "INSERT: user_id, event, ip, user_agent, detail, created_at",
          c="n", title="2. Ghi security_events", small=True, wrap=28)
    d.box(680, 310, 370, 150, "Log::channel('security')->info(...); file storage/logs/security.log, giữ 90 ngày",
          c="n", title="3. Ghi kênh log security", small=True, wrap=38)
    d.box(1080, 310, 470, 150,
          "ALERT_EVENTS (payment_bad_signature, payment_amount_mismatch, field_tamper, account_locked) gửi ngay. "
          "login_failed ≥ 20 lần trong 5 phút → login_flood. Tối đa 1 mail/loại/900 s (Cache::add)",
          c="blue", title="4. Cảnh báo admin", small=True, wrap=48)
    d.arrow((330, 385), (360, 385))
    d.arrow((650, 385), (680, 385))
    d.arrow((1050, 385), (1080, 385))

    d.box(360, 500, 290, 90, "Nguồn trang /quan-tri/nhat-ky", c="n", title="Bảng security_events", small=True, wrap=28)
    d.box(680, 500, 370, 90, "Kênh security, xoay theo ngày", c="n", title="File security.log", small=True, wrap=38)
    d.box(1080, 500, 470, 90, "Qua Notify::sendEmail tới ADMIN_ALERT_EMAIL; không cấu hình thì chỉ ghi log dev",
          c="grey", title="Email cảnh báo (dịch vụ ngoài)", small=True, wrap=48)
    d.arrow((505, 460), (505, 500))
    d.arrow((865, 460), (865, 500))
    d.arrow((1315, 460), (1315, 500))

    d.box(40, 640, 380, 150,
          "Trigger trg_*_audit ghi bảng; role_web_app chỉ SELECT. SQLite demo: rỗng.",
          c="amber", title="db_audit_log [chỉ SQL Server]", small=True, wrap=34)
    d.box(470, 640, 380, 150, "GET /quan-tri/nhat-ky (route admin.logs). "
          "Đọc 300 dòng security_events và 200 dòng db_audit_log",
          c="blue", title="Admin\\LogController::index", small=True, wrap=34)
    d.box(900, 640, 330, 150, "Nhãn tiếng Việt; lọc theo su_kien; đánh dấu loại thuộc ALERTS",
          c="blue", title="View admin.logs", small=True, wrap=34)
    d.box(1280, 640, 280, 150, "Không ghi mật khẩu, OTP, token, URL hay tham số. Email và SĐT chỉ ghi dạng che.",
          c="n", title="Phạm vi dữ liệu", small=True, wrap=28)
    d.arrow((505, 590), (660, 640))
    d.arrow((420, 715), (470, 715), c="#718096", dash=True)
    d.arrow((850, 715), (900, 715))

    legend(d, 830, [("blue", "Thành phần Laravel (có trong SQLite demo)"),
                    ("amber", "Chỉ có trên SQL Server"),
                    ("grey", "Dịch vụ ngoài")])
    d.save(f'{IMG}/D12.png')


# ---------------------------------------------------------------- D13
OWASP_NAMES = {
    "A01": "Broken Access Control", "A02": "Security Misconfiguration",
    "A03": "Software Supply Chain Failures", "A04": "Cryptographic Failures",
    "A05": "Injection", "A06": "Insecure Design", "A07": "Authentication Failures",
    "A08": "Software or Data Integrity Failures", "A09": "Security Logging and Alerting Failures",
    "A10": "Mishandling of Exceptional Conditions",
}


def junit_stats():
    root = ET.parse(f'{APP}/reports/junit.xml').getroot()
    st = dict(total=0, passed=0, skipped=0, failed=0, assertions=0, unit=0, feature=0, owasp=0,
              owasp_codes=collections.Counter(), owasp_skip=collections.Counter(), skips=[],
              unit_classes=set(), feature_classes=set())
    for c in root.iter('testcase'):
        cls = c.get('classname', '')
        st['total'] += 1
        st['assertions'] += int(c.get('assertions') or 0)
        skipped = c.find('skipped') is not None
        failed = c.find('failure') is not None or c.find('error') is not None
        if skipped:
            st['skipped'] += 1
            st['skips'].append((cls, c.get('name')))
        elif failed:
            st['failed'] += 1
        else:
            st['passed'] += 1
        if cls.startswith('Tests.Unit.'):
            st['unit'] += 1
            st['unit_classes'].add(cls)
        elif '.Owasp2025.' in cls:
            st['owasp'] += 1
            code = 'A' + re.search(r'\.A(\d{2})', cls).group(1)
            st['owasp_codes'][code] += 1
            if skipped:
                st['owasp_skip'][code] += 1
        else:
            st['feature'] += 1
            st['feature_classes'].add(cls)
    return st


def d13(st):
    d = Diagram(1000, "Quy trình kiểm thử tự động (PHPUnit)")
    d.box(40, 70, 460, 120, f"{st['unit']} test · {len(st['unit_classes'])} lớp", c="blue",
          title="Unit: tests/Unit", small=True)
    d.box(570, 70, 460, 120, f"{st['feature']} test · {len(st['feature_classes'])} lớp (Admin, Auth, Shop)", c="blue",
          title="Feature: tests/Feature, trừ Owasp2025", small=True)
    d.box(1100, 70, 460, 120, f"{st['owasp']} test · 10 hạng mục A01–A10", c="blue",
          title="Owasp2025: tests/Feature/Owasp2025", small=True)
    for x in (270, 800, 1330):
        d.arrow((x, 190), (x, 230))

    d.box(40, 230, 1520, 90, "APP_ENV=testing · SQLite :memory: · CACHE_STORE=array · MAIL_MAILER=array · "
          "QUEUE_CONNECTION=sync · BCRYPT_ROUNDS=4",
          c="n", title="PHPUnit 12.5.50 (phpunit.xml)", small=True)
    d.arrow((390, 320), (390, 370))
    d.arrow((1170, 320), (1170, 370))

    d.box(40, 370, 700, 90, f"{st['total']} testcase · {st['passed']} đạt · {st['skipped']} bỏ qua · "
          f"{st['failed']} lỗi · {st['assertions']} assertion", c="n", title="reports/junit.xml", small=True)
    d.box(780, 370, 780, 90, "Tên test theo lớp, dùng cho Phụ lục A",
          c="n", title="reports/testdox.txt", small=True)

    # Bảng cột ngang theo OWASP
    d.d.rectangle([40, 500, 940, 990], outline="#A0AEC0", width=2)
    d.text(60, 530, "Số test theo hạng mục OWASP 2025 (junit.xml)", bold=True, anchor="lm")
    maxw = 18
    for i, code in enumerate(sorted(OWASP_NAMES)):
        y = 575 + i * 38
        n = st['owasp_codes'][code]
        s = st['owasp_skip'][code]
        d.text(60, y, code, bold=True, anchor="lm")
        d.text(110, y, OWASP_NAMES[code], small=True, anchor="lm")
        d.d.rectangle([520, y - 12, 520 + n * maxw, y + 12], fill="#90CDF4", outline="#2B6CB0", width=1)
        label = f"{n}" + (f" ({s} bỏ qua)" if s else "")
        d.text(520 + n * maxw + 10, y, label, small=True, anchor="lm")
    d.text(60, 960, "Tên hạng mục theo OWASP Top 10:2025.", small=True, anchor="lm")

    d.box(980, 500, 580, 230,
          "A02: test_nginx_rejects_dotfiles_and_oversized_bodies_end_to_end. Lý do: cần E2E_BASE_URL (nginx đang chạy, docker compose up).\n"
          "A06: test_concurrent_checkout_for_last_unit_is_serialized. Lý do: chỉ chạy khi driver là sqlsrv (lockForUpdate thật).",
          c="n", title=f"{st['skipped']} test bỏ qua có chủ đích", small=True, wrap=46)
    d.arrow((1270, 730), (1270, 750))
    d.arrow((1170, 460), (1270, 500))
    d.box(980, 750, 580, 120, f"Unit {st['unit']} · Feature {st['feature']} · Owasp2025 {st['owasp']} · "
          f"{st['assertions']} assertion", c="green", title=f"{st['passed']} / {st['total']} đạt · {st['failed']} lỗi",
          small=True)
    d.box(980, 900, 580, 80, "Đếm từ junit.xml: Unit = lớp Tests.Unit.*; Owasp2025 = lớp có .Owasp2025.; còn lại = Feature.",
          c="n", small=True, wrap=50)
    d.arrow((390, 460), (390, 500))
    d.save(f'{IMG}/D13.png')


if __name__ == '__main__':
    d11()
    d12()
    st = junit_stats()
    d13(st)
    print({k: v for k, v in st.items() if k not in ('unit_classes', 'feature_classes', 'owasp_codes', 'owasp_skip')})
    print(dict(st['owasp_codes']), dict(st['owasp_skip']))
    print(len(st['unit_classes']), len(st['feature_classes']))
