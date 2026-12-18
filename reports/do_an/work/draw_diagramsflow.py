"""Vẽ D6..D10 cho báo cáo SecurePC. Dựng từ mã Laravel thật (xem ghi chú trong báo cáo)."""
import sys, math, textwrap
sys.path.insert(0, 'C:/Users/tttho/Downloads/secure-pc-shop/secure-pc-shop-php/reports/do_an/work')
from PIL import Image, ImageDraw, ImageFont
from diag import Diagram, FN, FB

IMG = 'C:/Users/tttho/Downloads/secure-pc-shop/secure-pc-shop-php/reports/do_an/img/'
W = 1600
F = ImageFont.truetype(FN, 19)
FBS = ImageFont.truetype(FB, 19)
FT = ImageFont.truetype(FB, 28)
C = {"n": "#4A5568", "green": "#2F855A", "red": "#C00000", "grey": "#718096"}


def seg_dash(d, p1, p2, c, width=3):
    (x1, y1), (x2, y2) = p1, p2
    n = max(1, int(math.hypot(x2 - x1, y2 - y1) // 14))
    for i in range(0, n, 2):
        a, b = i / n, min((i + 1) / n, 1)
        d.line([x1 + (x2 - x1) * a, y1 + (y2 - y1) * a, x1 + (x2 - x1) * b, y1 + (y2 - y1) * b], fill=c, width=width)


def poly(d, pts, c, dash=False, width=3):
    for p, q in zip(pts, pts[1:]):
        if dash:
            seg_dash(d, p, q, c, width)
        else:
            d.line([p, q], fill=c, width=width)
    (px, py), (x2, y2) = pts[-2], pts[-1]
    a = math.atan2(y2 - py, x2 - px)
    d.polygon([(x2, y2), (x2 - 14 * math.cos(a - .4), y2 - 14 * math.sin(a - .4)),
               (x2 - 14 * math.cos(a + .4), y2 - 14 * math.sin(a + .4))], fill=c)


def label(d, x, y, t, font=None):
    font = font or F
    tw = d.textlength(t, font=font)
    d.rectangle([x - tw / 2 - 4, y - 13, x + tw / 2 + 4, y + 13], fill="white")
    d.text((x, y), t, font=font, fill="#1A202C", anchor="mm")


def seq(name, title, parts, steps, rows, footer):
    """steps: (từ, đến, nhãn, màu, nét_đứt). Lifeline đứt nét, mũi tên đánh số, nhãn phía trên mũi tên."""
    top = 130
    H = top + rows * len(steps) + 70
    im = Image.new("RGB", (W, H), "white")
    d = ImageDraw.Draw(im)
    d.text((W / 2, 24), title, font=FT, fill="#1A202C", anchor="mm")
    n = len(parts)
    xs = [100 + i * 1400 / (n - 1) for i in range(n)]
    for x, p in zip(xs, parts):
        lines = []
        for part in p.split("\n"):
            lines += textwrap.wrap(part, 17) or [""]
        d.rounded_rectangle([x - 88, 50, x + 88, 120], 10, fill="#F4F6F8", outline="#4A5568", width=2)
        lh = 22
        y0 = 85 - lh * len(lines) / 2 + lh / 2
        for k, l in enumerate(lines):
            d.text((x, y0 + k * lh), l, font=FBS, fill="#1A202C", anchor="mm")
        seg_dash(d, (x, 120), (x, H - 60), "#A0AEC0", 2)
    for i, (a, b, t, c, dash) in enumerate(steps):
        y = top + i * rows + rows / 2
        poly(d, [(xs[a], y), (xs[b], y)], C[c], dash)
    for i, (a, b, t, c, dash) in enumerate(steps):
        y = top + i * rows + rows / 2
        s = f"{i + 1}. {t}"
        tw = d.textlength(s, font=F)
        mx = min(max((xs[a] + xs[b]) / 2, tw / 2 + 10), W - tw / 2 - 10)
        label(d, mx, y - 14, s)
    d.text((W / 2, H - 28), footer, font=F, fill="#4A5568", anchor="mm")
    im.save(IMG + name)


# ---------- D6: đăng nhập + 2FA ----------
def d6():
    parts = ["Trình duyệt", "LoginController", "Passwords", "User\n(DB)", "SecurityLog",
             "TwoFactor\nController", "Totp / Otp", "SessionGuard"]
    S = [
        (0, 1, "POST /dang-nhap (email hoặc SĐT, mật khẩu)", "n", False),
        (1, 3, "findUser: email, hoặc phone_hash (HMAC)", "n", False),
        (1, 2, "Passwords::verify (Argon2id)", "n", False),
        (1, 3, "Sai: failed_logins+1; từ 5 lần khóa 15 phút", "red", False),
        (1, 4, "SecurityLog: login_failed, account_locked", "red", False),
        (1, 0, "Báo chung: email/SĐT hoặc mật khẩu không đúng", "red", True),
        (1, 3, "Đúng: reset failed_logins, rehash nếu cần", "green", False),
        (1, 0, "302 /dang-nhap/xac-thuc (mfa_uid, 600 giây)", "green", True),
        (0, 5, "GET /dang-nhap/xac-thuc", "n", False),
        (5, 6, "Totp::isLocked, chọn totp / email / sms", "n", False),
        (0, 5, "POST /dang-nhap/xac-thuc/gui-ma", "n", False),
        (5, 6, "Otp::issue: HMAC mã 6 số, hạn 5 phút", "n", False),
        (0, 5, "POST /dang-nhap/xac-thuc (mã 6 số)", "n", False),
        (5, 6, "Totp::verify (RFC 6238, chống replay), Otp::verify", "n", False),
        (5, 4, "Sai: 2fa_failed; quá 5 lần/15 phút thì khóa", "red", False),
        (5, 0, "Sai: mã không đúng; khóa thì về đăng nhập", "red", True),
        (5, 4, "Đúng: 2fa_success, xóa bộ đếm lỗi", "green", False),
        (5, 7, "finishLogin → SessionGuard::start", "green", False),
        (7, 0, "302 vào trang đích (landingUrl)", "green", True),
    ]
    seq("D6.png", "Đăng nhập và xác thực 2FA", parts, S, 44,
        "Đỏ: sai mật khẩu, khóa hoặc chặn · Xanh: đường thành công · Nét đứt: phản hồi")


# ---------- D7: đặt hàng + thanh toán ----------
def d7():
    parts = ["Khách hàng\n(trình duyệt)", "Checkout\nController", "CheckoutService\n(DB transaction)",
             "Payments", "Cổng\nVNPay / MoMo", "OrderService", "Database"]
    S = [
        (0, 1, "POST /thanh-toan (CheckoutRequest)", "n", False),
        (1, 2, "placeOrder: lockForUpdate sản phẩm", "n", False),
        (2, 6, "Kiểm is_active, số lượng 1–10, tồn kho", "red", False),
        (6, 2, "Ghi orders, total tính từ DB, trừ tồn kho", "green", False),
        (2, 1, "Thiếu hàng: DomainException, quay lại giỏ", "red", True),
        (1, 0, "302 /don-hang/{code}/thanh-toan (VNPay/MoMo)", "green", True),
        (0, 1, "GET /don-hang/{code}/thanh-toan", "n", False),
        (1, 6, "Tạo payment_transactions, status created", "n", False),
        (1, 3, "vnpayPaymentUrl (HMAC-SHA512), momoCreatePayment", "n", False),
        (3, 0, "Chuyển hướng sang cổng (away)", "n", True),
        (0, 4, "Khách thanh toán trên cổng", "grey", False),
        (4, 1, "IPN: VNPay GET /vnpay/ipn, MoMo POST /momo/ipn", "grey", False),
        (1, 3, "vnpayVerify / momoVerify: so chữ ký (hash_equals)", "n", False),
        (3, 1, "Chữ ký sai: rsp 97, payment_bad_signature", "red", True),
        (1, 5, "applyPaymentResult(provider, txn_ref, amount, ok)", "n", False),
        (5, 6, "Khóa txn và order; amount = txn = order.total", "n", False),
        (5, 6, "Lệch tiền: rsp 04, payment_amount_mismatch", "red", False),
        (5, 6, "Thành công: txn success, order paid", "green", False),
        (5, 6, "Thất bại: txn failed, payment_status failed", "red", False),
        (5, 1, "Trả rsp: VNPay JSON RspCode; MoMo 204 / 400", "green", True),
    ]
    seq("D7.png", "Đặt hàng và thanh toán VNPay / MoMo", parts, S, 42,
        "Đỏ: lỗi, chặn, lệch tiền · Xanh: thành công · Xám: cổng bên ngoài · Return URL cũng gọi applyPaymentResult (idempotent)")


# ---------- D8: vòng đời đơn ----------
def d8():
    dg = Diagram(1110, "Vòng đời trạng thái đơn hàng")
    d = dg.d

    def node(x, y, w, h, code, lab, c):
        dg.box(x, y, w, h, lab, c, title=code)

    def arr(pts, lab, lx, ly, c="n"):
        poly(d, pts, C[c])
        label(d, lx, ly, lab)

    node(300, 110, 260, 86, "pending", "Chờ xử lý", "n")
    node(300, 330, 260, 86, "awaiting_payment", "Chờ thanh toán", "n")
    node(40, 330, 170, 86, "cancelled", "Đã hủy", "red")
    node(760, 330, 260, 86, "paid", "Đã thanh toán", "green")
    node(1180, 110, 260, 86, "processing", "Đang chuẩn bị", "n")
    node(1180, 330, 260, 86, "shipping", "Đang giao", "n")
    node(760, 540, 260, 86, "completed", "Hoàn tất", "green")

    # điểm vào
    d.ellipse([420, 40, 440, 60], fill="#1A202C")
    arr([(430, 60), (430, 110)], "E1: COD", 500, 85)
    d.ellipse([420, 550, 440, 570], fill="#1A202C")
    arr([(430, 550), (430, 416)], "E2: bank / VNPay / MoMo", 600, 500)

    arr([(340, 196), (340, 330)], "T1", 340, 263)
    arr([(390, 330), (390, 196)], "T2", 390, 263)
    arr([(300, 153), (125, 153), (125, 330)], "T3", 210, 153, "red")
    arr([(300, 373), (210, 373)], "T4", 255, 373, "red")
    arr([(560, 150), (890, 150), (890, 330)], "T5", 720, 150)
    arr([(560, 373), (760, 373)], "T6", 660, 373, "green")
    arr([(560, 118), (1180, 118)], "T7", 870, 118)
    arr([(1000, 330), (1000, 215), (1245, 215), (1245, 196)], "T8", 1120, 215)
    arr([(1020, 373), (1180, 373)], "T9", 1100, 373)
    arr([(890, 416), (890, 540)], "T10", 890, 478)
    arr([(1310, 196), (1310, 330)], "T11", 1310, 263)
    arr([(1440, 153), (1475, 153), (1475, 583), (1020, 583)], "T12", 1475, 380)
    arr([(1400, 416), (1400, 560), (1020, 560)], "T13", 1400, 490)

    # payment_status
    d.text((800, 660), "payment_status (cột riêng, tách khỏi status)", font=FBS, fill="#1A202C", anchor="mm")
    dg.box(80, 720, 200, 80, "Chưa thanh toán", "n", title="unpaid")
    dg.box(440, 720, 200, 80, "Thất bại", "red", title="failed")
    dg.box(800, 720, 200, 80, "Đã thanh toán", "green", title="paid")
    dg.box(1160, 720, 200, 80, "Đã hoàn tiền", "n", title="refunded")
    arr([(280, 745), (440, 745)], "P1", 360, 745)
    arr([(440, 780), (280, 780)], "P2", 360, 780)
    arr([(640, 745), (800, 745)], "P3", 720, 745)
    arr([(180, 720), (180, 690), (900, 690), (900, 720)], "P4", 540, 690, "green")
    arr([(1000, 760), (1160, 760)], "P5", 1080, 760)

    # chú giải
    left = [
        "E1  COD → pending (CheckoutService::placeOrder)",
        "E2  bank, VNPay, MoMo → awaiting_payment",
        "T1  pending → awaiting_payment: admin",
        "T2  awaiting_payment → pending: admin",
        "T3  pending → cancelled: admin hoặc khách (OrderService::cancel)",
        "T4  awaiting_payment → cancelled: admin hoặc khách",
        "T5  pending → paid: admin, cần PaymentTransaction khớp",
        "T6  awaiting_payment → paid: callback thành công hoặc admin",
        "T7  pending → processing: admin",
        "T8–T10  paid → processing, shipping, completed: admin",
        "T11–T13  processing → shipping, completed; shipping → completed",
        "completed, cancelled: không có cạnh ra (trạng thái cuối)",
    ]
    right = [
        "Callback lỗi: payment_status = failed, status giữ nguyên",
        "Đơn cancelled nhận callback: txn failed, đơn vẫn cancelled",
        "P1  unpaid → failed (callback lỗi)",
        "P2  failed → unpaid: admin",
        "P3  failed → paid: admin, cần giao dịch khớp",
        "P4  unpaid → paid: callback thành công hoặc admin",
        "P5  paid → refunded: admin",
        "Ghi chú (suy ra từ mã, chưa chạy): không có code tạo",
        "PaymentTransaction cho bank, nên xác nhận chuyển khoản",
        "(confirmBank) có thể bị chặn. Cần kiểm chứng.",
    ]
    for i, t in enumerate(left):
        d.text((60, 850 + i * 22), t, font=F, fill="#1A202C", anchor="lm")
    for i, t in enumerate(right):
        d.text((860, 850 + i * 22), t, font=F, fill="#1A202C", anchor="lm")
    dg.save(IMG + "D8.png")


# ---------- D9: pipeline bảo mật ----------
def d9():
    dg = Diagram(1110, "Một request web qua các lớp bảo mật")
    stages = [
        ("1. nginx (deploy/nginx/nginx.conf)", "limit_req 20 r/s; login 10 r/phút; body 2 MB; chặn dotfile",
         ("Chặn ở biên nginx", "503: vượt limit_req (mặc định nginx) · 413: body quá 2 MB\n404: file ẩn, app/, routes/, vendor/ · A02, A06")),
        ("2. SecurityHeaders (web group)", "CSP nonce, HSTS (khi bật HTTPS), X-Frame-Options DENY", None),
        ("3. SessionGuard (web group)", "Hết hạn: 8 giờ tuyệt đối, 30 phút rảnh; session_version",
         ("Chặn: phiên hết hạn hoặc bị vô hiệu", "302 về /dang-nhap, flash 'Phiên đăng nhập đã hết hạn' · A07")),
        ("4. throttle (middleware của route)", "throttle: /dang-nhap 10/phút, /thanh-toan 10/phút",
         ("Chặn: quá số lần yêu cầu", "429: trang 'Quá nhiều yêu cầu' (ErrorPage) · A07, A06")),
        ("5. CSRF (VerifyCsrfToken)", "Mặc định Laravel; miễn trừ POST /thanh-toan/momo/ipn",
         ("Chặn: token CSRF sai hoặc thiếu", "419: trang 'Phiên làm việc hết hạn' (ErrorPage) · A01")),
        ("6. auth.shop (Authenticate)", "Khách chưa đăng nhập: redirectGuestsTo(auth.login)",
         ("Chặn: khách chưa đăng nhập", "302 về trang đăng nhập · A01")),
        ("7. admin: RequireRole, RequireAdmin2fa", "RequireRole:admin / customer; RequireAdmin2fa (has_mfa)",
         ("Chặn: sai quyền hoặc admin chưa bật 2FA", "403: không phải admin, ghi access_denied · A01\n302 về account.security khi admin chưa có 2FA · A07")),
        ("8. FormRequest (validate allowlist)", "CheckoutRequest: in:cod,bank,vnpay,momo",
         ("Chặn: dữ liệu không hợp lệ", "302 quay lại form kèm lỗi (web); 422 khi yêu cầu JSON · A05")),
        ("9. Controller → Service", "CheckoutService, OrderService: DB::transaction, lockForUpdate",
         ("Chặn: lỗi nghiệp vụ hoặc lỗi nội bộ", "302 kèm thông báo khi lỗi nghiệp vụ (ví dụ hết hàng)\n404 không phải chủ đơn (myOrder) · 500 chung, không stack · A01, A06, A10")),
    ]
    step, bh = 112, 94
    for i, (title, text, block) in enumerate(stages):
        y = 70 + i * step
        dg.box(40, y, 600, bh, text, "green", title=title, small=True)
        if i < len(stages) - 1:
            poly(dg.d, [(340, y + bh), (340, y + step)], C["green"])
        if block:
            btitle, btext = block
            dg.box(820, y, 740, bh, btext, "red", title=btitle, small=True)
            poly(dg.d, [(640, y + bh / 2), (820, y + bh / 2)], C["red"])
    dg.text(800, 1088, "Đỏ: điểm chặn với mã phản hồi thật · Xanh: đường đi tiếp · Thứ tự theo bootstrap/app.php và nginx.conf",
            small=True, anchor="mm")
    dg.save(IMG + "D9.png")


# ---------- D10: dữ liệu nhạy cảm ----------
def d10():
    dg = Diagram(1010, "Luồng dữ liệu nhạy cảm")
    d = dg.d
    B = lambda x, y, w, h, t, x_, c: dg.box(x, y, w, h, x_, c, title=t, small=True)

    B(40, 70, 280, 130, "Nhập liệu", "RegisterController, ProfileController, CheckoutRequest", "n")
    B(370, 70, 280, 130, "Validate, chuẩn hóa", "FormRequest; Address::normalizePhone", "red")
    B(700, 70, 280, 130, "FieldCrypto::encrypt", "AES-256-GCM, nonce 12 byte", "n")
    B(1030, 70, 330, 130, "Cột *_enc (lưu)", "orders: phone_enc, email_enc, address_enc\nusers: phone_enc, address_enc, totp_secret_enc", "n")
    poly(d, [(320, 135), (370, 135)], C["n"])
    poly(d, [(650, 135), (700, 135)], C["n"])
    poly(d, [(980, 135), (1030, 135)], C["n"])

    B(700, 250, 280, 110, "FieldCrypto::phoneHash", "HMAC-SHA256 hex", "n")
    B(1030, 250, 330, 110, "users.phone_hash", "Tra cứu: LoginController::findUser, PasswordResetController", "n")
    poly(d, [(840, 200), (840, 250)], C["n"])
    label(d, 905, 225, "SĐT")
    poly(d, [(980, 305), (1030, 305)], C["n"])

    B(370, 410, 280, 100, "Passwords::hash", "Argon2id, 64 MiB, time 3, threads 2", "n")
    B(700, 410, 280, 100, "users.password_hash", "Chỉ lưu băm, không giải mã được", "n")
    poly(d, [(180, 200), (180, 460), (370, 460)], C["n"])
    label(d, 275, 460, "mật khẩu")
    poly(d, [(650, 460), (700, 460)], C["n"])

    B(40, 600, 280, 110, "Đọc cột *_enc", "Trang đơn hàng, hồ sơ, admin đơn hàng", "n")
    B(370, 600, 280, 110, "FieldCrypto::decrypt", "Kiểm 'v1:', base64, độ dài, tag GCM", "red")
    B(700, 600, 280, 110, "Dữ liệu rõ", "CheckoutController, Account, Admin", "green")
    poly(d, [(320, 655), (370, 655)], C["n"])
    poly(d, [(650, 655), (700, 655)], C["green"])

    B(370, 790, 280, 110, "DecryptionFailed", "Fail closed: không trả dữ liệu", "red")
    poly(d, [(510, 710), (510, 790)], C["red"])
    label(d, 555, 750, "lỗi")
    B(700, 790, 280, 110, "SecurityLog", "ghi sự kiện field_tamper", "red")
    poly(d, [(650, 845), (700, 845)], C["red"])
    B(1030, 790, 330, 110, "Hành vi theo màn hình", "safeDecrypt trả null; Admin OrderController::show → abort(500)", "n")
    poly(d, [(980, 845), (1030, 845)], C["n"])

    dg.text(800, 945, "Khóa: DATA_ENCRYPTION_KEY (32 byte, base64); OTP_HMAC_KEY tách riêng; AAD 'secure-pc-shop'; nonce ngẫu nhiên mỗi lần.", small=True, anchor="mm")
    dg.text(800, 975, "Đỏ: kiểm tra hoặc điểm lỗi · Xanh: dữ liệu hợp lệ. Mật khẩu không đi qua FieldCrypto.", small=True, anchor="mm")
    dg.save(IMG + "D10.png")


if __name__ == "__main__":
    d6()
    d7()
    d8()
    d9()
    d10()
    print("ok")
