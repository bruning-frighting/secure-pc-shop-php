"""Vẽ D1, D2, D3, D4, D5, D5b từ mã thật. Chạy: python draw_diagramsarch.py"""
import os
import sys

sys.path.insert(0, 'C:/Users/tttho/Downloads/secure-pc-shop/secure-pc-shop-php/reports/do_an/work')
from diag import Diagram, FN, FB  # noqa: E402
from PIL import ImageFont  # noqa: E402

OUT = 'C:/Users/tttho/Downloads/secure-pc-shop/secure-pc-shop-php/reports/do_an/img'
os.makedirs(OUT, exist_ok=True)

F19 = ImageFont.truetype(FN, 19)
F19B = ImageFont.truetype(FB, 19)
F20 = ImageFont.truetype(FN, 20)
F20B = ImageFont.truetype(FB, 20)

INK = "#1A202C"
DARK = "#4A5568"
GREY = "#718096"
GREEN = "#2F855A"
AMBER = "#B7791F"


def lab(d, x, y, s, anchor="mm", font=F19, color=INK):
    """Chữ có nền trắng để che đường kẻ phía sau."""
    w = d.textlength(s, font=font)
    h = 24
    if anchor == "mm":
        box = [x - w / 2 - 4, y - h / 2, x + w / 2 + 4, y + h / 2]
    elif anchor == "lm":
        box = [x - 4, y - h / 2, x + w + 4, y + h / 2]
    else:  # rm
        box = [x - w - 4, y - h / 2, x + 4, y + h / 2]
    d.rectangle(box, fill="white")
    d.text((x, y), s, font=font, fill=color, anchor=anchor)


def actor(d, cx, top, label):
    d.ellipse([cx - 18, top, cx + 18, top + 36], outline=INK, width=3)
    d.line([cx, top + 36, cx, top + 95], fill=INK, width=3)
    d.line([cx - 32, top + 60, cx + 32, top + 60], fill=INK, width=3)
    d.line([cx, top + 95, cx - 26, top + 140], fill=INK, width=3)
    d.line([cx, top + 95, cx + 26, top + 140], fill=INK, width=3)
    for k, line in enumerate(label.split("\n")):
        d.text((cx, top + 160 + 22 * k), line, font=F19B, fill=INK, anchor="mt")
    return (cx + 32, top + 60)  # điểm bắt đầu nối use case


# ----------------------------------------------------------------- D1
def d1():
    D = Diagram(940, "Kiến trúc triển khai (mô hình Docker Compose)")
    d = D.d
    d.rectangle([300, 110, 1260, 850], outline=GREY, width=2)
    lab(d, 1240, 128, "Docker host (mô hình)", anchor="rm", font=F19B)

    d.rounded_rectangle([330, 150, 1240, 345], 10, outline=GREY, width=2)
    lab(d, 1220, 168, "Mạng frontend (có publish cổng)", anchor="rm")
    d.rounded_rectangle([330, 560, 1240, 820], 10, outline=GREY, width=2)
    lab(d, 1220, 578, "Mạng backend (internal: true)", anchor="rm")

    D.box(40, 205, 200, 110, "Người dùng", c="n", title="Trình duyệt", small=True)
    D.box(370, 185, 630, 150,
          "Publish 80, 443; HTTP 80 chuyển 301 sang HTTPS\n"
          "TLS 1.2/1.3; limit_req 20 r/s mỗi IP; 10 r/phút cho đăng nhập\n"
          "limit_conn 30; body 2 MB (12 MB cho form sản phẩm admin)\n"
          "Chặn file ẩn và mã nguồn (404); chỉ index.php được chạy",
          c="red", title="nginx (service nginx)", small=True)
    D.box(400, 380, 600, 120,
          "Cổng 9000, không publish. Nối cả mạng frontend và backend\n"
          "read_only; chạy user www-data; cap_drop ALL",
          c="blue", title="app (service app): PHP-FPM 8.4 + Laravel 13", small=True)
    D.box(380, 620, 320, 160,
          "SQL Server 2022; không publish cổng 1433\n"
          "TLS bắt buộc: forceencryption = 1\n"
          "Volume dbdata",
          c="blue", title="db (service db)", small=True)
    D.box(900, 620, 300, 120,
          "Chạy một lần (profile setup):\ntạo CSDL, login shop_app, dữ liệu mẫu",
          c="n", title="setup", small=True)

    D.box(1300, 180, 230, 60, "Gửi email (Mail)", c="grey", title="SMTP", small=True)
    D.box(1300, 300, 230, 60, "Gửi OTP (HTTP API)", c="grey", title="SMS", small=True)
    D.box(1300, 420, 230, 60, "Tạo thanh toán, IPN", c="grey", title="VNPay", small=True)
    D.box(1300, 540, 230, 60, "Tạo thanh toán, IPN", c="grey", title="MoMo", small=True)
    lab(d, 1415, 150, "Dịch vụ ngoài", font=F19B)

    # luồng chính (xanh)
    D.arrow((240, 260), (370, 260), c=GREEN, width=3)
    lab(d, 305, 236, "HTTPS :443")
    D.arrow((585, 335), (585, 380), c=GREEN, width=3)
    lab(d, 600, 362, "FastCGI :9000", anchor="lm")
    D.arrow((540, 500), (540, 620), c=GREEN, width=3)
    lab(d, 552, 590, "SQL Server TLS :1433", anchor="lm")
    # setup -> db
    D.arrow((900, 680), (700, 680), c=GREY, dash=True, width=2)
    # app -> dịch vụ ngoài
    for cy in (210, 330, 450, 570):
        D.arrow((1000, 440), (1300, cy), c=GREY, dash=True, width=2)

    lab(d, 800, 880, "Volume: dbdata (SQL Server), appstorage, bootstrapcache, uploads (nginx chỉ đọc)")
    lab(d, 800, 915, "Mô hình triển khai; chưa chạy Docker trong đồ án", font=F19B, color=DARK)
    D.save(os.path.join(OUT, "D1.png"))


# ----------------------------------------------------------------- D2
def d2():
    D = Diagram(1000, "Kiến trúc phân lớp của ứng dụng Laravel")
    d = D.d
    D.box(80, 70, 680, 80,
          "web.php nạp foundation, auth, shop, admin.php\nMỗi route có tên (name) dùng trong view và test",
          c="blue", title="Route (routes/*.php)", small=True)
    D.box(80, 190, 680, 100,
          "SecurityHeaders (CSP nonce, HSTS) → SessionGuard (hết hạn, session_version, tài khoản còn hoạt động; fail closed)",
          c="red", title="Middleware nhóm web (toàn cục)", small=True)
    D.box(80, 330, 680, 110,
          "throttle:N,M theo route · auth.shop = Authenticate · admin và customer = RequireRole (sai vai trò: 403, ghi access_denied)",
          c="red", title="Middleware theo route", small=True)
    D.box(900, 330, 620, 110,
          "Chỉ với quản trị viên khi config security.admin_require_2fa bật; chưa có 2FA thì chuyển về account.security",
          c="red", title="RequireAdmin2fa (gọi từ RequireRole)", small=True)
    D.box(80, 480, 680, 80,
          "Theo phân hệ: Shop, Cart, Checkout, Auth, Account, Admin, Passkey, Mockpay",
          c="n", title="Controller (app/Http/Controllers)", small=True)
    D.box(900, 480, 620, 80,
          "layouts, shop, cart, checkout, auth, account, admin, errors",
          c="n", title="View Blade (resources/views)", small=True)
    D.box(80, 600, 320, 80, "Validate đầu vào theo allowlist trước action",
          c="red", title="FormRequest", small=True)
    D.box(440, 600, 320, 80, "Nghiệp vụ: CheckoutService, OrderService, Payments, Otp, ...",
          c="n", title="Service (app/Services)", small=True)
    D.box(900, 600, 620, 80, "Cart, Address, ImageUploader, SafeRedirect, VietQr, ErrorPage",
          c="n", title="Support (app/Support)", small=True)
    D.box(80, 720, 680, 80, "Quan hệ Eloquent; cột mã hóa *_enc đọc và ghi qua FieldCrypto",
          c="n", title="Model Eloquent (app/Models)", small=True)
    D.box(80, 840, 680, 80, "SQL Server (sqlsrv) khi triển khai; SQLite khi test và demo",
          c="grey", title="Cơ sở dữ liệu", small=True)

    D.arrow((420, 150), (420, 190), c=GREEN)
    D.arrow((420, 290), (420, 330), c=GREEN)
    D.arrow((420, 440), (420, 480), c=GREEN)
    D.arrow((240, 600), (240, 560), c=DARK)
    lab(d, 252, 580, "dữ liệu đã kiểm", anchor="lm")
    D.arrow((600, 560), (600, 600), c=GREEN)
    lab(d, 612, 580, "gọi nghiệp vụ", anchor="lm")
    D.arrow((600, 680), (600, 720), c=GREEN)
    D.arrow((420, 800), (420, 840), c=GREEN)
    D.arrow((760, 385), (900, 385), c=GREY)
    D.arrow((760, 520), (900, 520), c=GREY)
    D.arrow((760, 640), (900, 640), c=GREY)
    D.arrow((760, 540), (900, 620), c=GREY, dash=True, width=2)
    D.save(os.path.join(OUT, "D2.png"))


# ----------------------------------------------------------------- D3
def d3():
    D = Diagram(780, "Thành phần service và quan hệ gọi")
    d = D.d
    C0, C1, C2, C3 = 40, 370, 700, 1030
    R1, R2, R3 = 100, 310, 520
    W, H = 300, 190

    D.box(C0, R1, W, H, "Xác minh TOTP (Google2FA)\nKhóa tạm khi sai nhiều lần\n"
          "Gọi từ: TwoFactor, Security,\nPasskey controller",
          c="red", title="Totp", small=True)
    D.box(C1, R1, W, H, "AES-256-GCM cho cột *_enc\nHMAC-SHA256 cho phone_hash\n"
          "Gọi từ: Login, Register, Checkout,\nAdmin, Account, ProfileRequest",
          c="n", title="FieldCrypto", small=True)
    D.box(C2, R1, W, H, "Tạo đơn và mã đơn\nMã hóa dữ liệu giao hàng\n"
          "Gọi từ: CheckoutController",
          c="n", title="CheckoutService", small=True)
    D.box(C3, R1, W, H, "Tạo URL VNPay; ký và xác\nminh MoMo; chế độ mock\n"
          "Gọi từ: CheckoutController,\nMockpayController",
          c="n", title="Payments", small=True)

    D.box(C0, R2, W, H, "Phát và xác minh OTP\nBăm HMAC, giới hạn lần thử\nHết hạn theo thời gian\n"
          "Gọi từ: Register, PasswordReset,\nTwoFactor, Profile, Checkout,\nSecurity",
          c="red", title="Otp", small=True)
    D.box(C1, R2, W, H, "Gửi email (Mail)\nvà SMS (HTTP API)\n"
          "Gọi từ: Otp, SecurityLog,\nCheckoutController",
          c="n", title="Notify", small=True)
    D.box(C2, R2, W, H, "Ghi security_events\nChe IP và định danh\nCảnh báo qua Notify\n"
          "Gọi từ: hầu hết controller,\nRequireRole, RequireAdmin2fa",
          c="n", title="SecurityLog", small=True)
    D.box(C3, R2, W, H, "Hủy đơn; cập nhật\ntrạng thái thanh toán\n"
          "Gọi từ: CheckoutController,\nAdmin OrderController",
          c="n", title="OrderService", small=True)

    D.box(C0, R3, W, H, "Băm Argon2id\nm=65536, t=3, p=2\nverify, needsRehash\n"
          "Gọi từ: Login, Register,\nPasswordReset, Profile, Security",
          c="n", title="Passwords", small=True)
    D.box(C2, R3, W, H, "Kiểm tra độ mạnh mật khẩu\n"
          "Gọi từ: RegisterRequest,\nChangePasswordRequest,\nResetPasswordRequest",
          c="red", title="PasswordPolicy", small=True)
    D.box(C3, R3, W, H, "Chạy script SQL theo lô\nPlaceholder và literal an toàn\n"
          "Gọi từ: DbSetup, DbBackup,\nDbRestore",
          c="n", title="SqlScriptRunner", small=True)
    D.box(C1, 570, W, 60, "Mail và HTTP API bên ngoài", c="grey", title="SMTP / SMS", small=True)
    D.box(1370, 165, 190, 60, "HTTP API bên ngoài", c="grey", title="VNPay / MoMo", small=True)

    # service -> service
    D.arrow((C0 + W, R1 + 95), (C1, R1 + 95), c=GREEN)  # Totp -> FieldCrypto
    D.arrow((C2, R1 + 95), (C1 + W, R1 + 95), c=GREEN)  # CheckoutService -> FieldCrypto
    D.arrow((C0 + W, R2 + 95), (C1, R2 + 95), c=GREEN)  # Otp -> Notify
    D.arrow((C2, R2 + 95), (C1 + W, R2 + 95), c=GREEN)  # SecurityLog -> Notify
    D.arrow((C3, R2 + 95), (C2 + W, R2 + 95), c=GREEN)  # OrderService -> SecurityLog
    D.arrow((C1 + W // 2, R2 + H), (C1 + W // 2, 570), c=GREY, dash=True, width=2)  # Notify -> SMTP/SMS
    D.arrow((C3 + W, R1 + 95), (1370, 195), c=GREY, dash=True, width=2)  # Payments -> VNPay/MoMo

    lab(d, 800, 745, "Mũi tên: service gọi service (đọc từ code). Dòng 'Gọi từ': controller, middleware, request hoặc lệnh Artisan dùng service (mức nhóm).")
    D.save(os.path.join(OUT, "D3.png"))


# ----------------------------------------------------------------- D4
def d4():
    D = Diagram(1080, "Biểu đồ use case theo tác nhân")
    d = D.d
    d.rectangle([320, 100, 1300, 1040], outline=DARK, width=2)
    lab(d, 810, 122, "Hệ thống SecurePC", font=F20B)

    LX, RX, EW, EH = 360, 880, 380, 56
    lt = [170, 236, 302, 368, 434, 500]
    ct = [615, 681, 747, 813, 879, 945]
    guest = ["Xem sản phẩm, tìm kiếm", "Giỏ hàng và đặt hàng", "Tra cứu đơn bằng OTP",
             "Đăng ký, xác minh email", "Đăng nhập, xác thực 2FA", "Quên và đặt lại mật khẩu"]
    cust = ["Hồ sơ, số điện thoại", "Đổi mật khẩu, đăng xuất", "Bật 2FA và passkey",
            "Xem và hủy đơn hàng", "Thanh toán VNPay, MoMo", "Đánh giá sản phẩm"]
    adm = ["Bảng điều khiển", "Quản lý sản phẩm, ảnh", "Quản lý danh mục",
           "Xử lý đơn hàng", "Khóa/mở khách hàng", "Xem nhật ký bảo mật"]

    lab(d, 550, 150, "Khách vãng lai", font=F19B)
    lab(d, 550, 585, "Khách hàng", font=F19B)
    lab(d, 1070, 150, "Quản trị viên", font=F19B)

    g_hand = actor(d, 150, 230, "Khách vãng lai\n(guest)")
    c_hand = actor(d, 150, 650, "Khách hàng\n(customer)")
    a_hand = actor(d, 1480, 230, "Quản trị viên\n(admin)")

    # đường nối (vẽ trước, để ellipse đè lên mép)
    for t in lt:
        d.line([g_hand, (LX, t + EH / 2)], fill=DARK, width=2)
    for t in ct:
        d.line([c_hand, (LX, t + EH / 2)], fill=DARK, width=2)
    for t in lt:
        d.line([a_hand, (RX + EW, t + EH / 2)], fill=DARK, width=2)

    def ell(x, y, s):
        d.ellipse([x, y, x + EW, y + EH], fill="#F7FAFC", outline=DARK, width=2)
        d.text((x + EW / 2, y + EH / 2), s, font=F20, fill=INK, anchor="mm")

    for t, s in zip(lt, guest):
        ell(LX, t, s)
    for t, s in zip(ct, cust):
        ell(LX, t, s)
    for t, s in zip(lt, adm):
        ell(RX, t, s)

    lab(d, 810, 1062, "18 use case lấy từ routes/shop.php, routes/auth.php, routes/admin.php", font=F19, color=DARK)
    D.save(os.path.join(OUT, "D4.png"))


# ----------------------------------------------------------------- ERD
def table(d, x, y, w, name, cols):
    n = len(cols)
    h = 34 + 24 * n + 8
    d.rectangle([x, y, x + w, y + h], fill="white", outline=DARK, width=2)
    d.rectangle([x, y, x + w, y + 34], fill="#2D3748", outline=DARK, width=2)
    d.text((x + w / 2, y + 17), name, font=F20B, fill="white", anchor="mm")
    anchors = {}
    for i, (cn, ct, tg) in enumerate(cols):
        cy = y + 34 + 24 * i + 12
        d.text((x + 10, cy), cn, font=F19, fill=INK, anchor="lm")
        d.text((x + 236, cy), ct, font=F19, fill=DARK, anchor="lm")
        if tg:
            col = AMBER if any(k in tg for k in ("AES", "HMAC", "Argon")) else DARK
            d.text((x + w - 10, cy), tg, font=F19B, fill=col, anchor="rm")
        if i < n - 1:
            d.line([x, cy + 12, x + w, cy + 12], fill="#E2E8F0", width=1)
        anchors[cn] = (x, cy, x + w, cy)
    return {"x": x, "y": y, "w": w, "h": h, "rows": anchors}


def top_c(t):
    return (t["x"] + t["w"] / 2, t["y"])


def bot_c(t):
    return (t["x"] + t["w"] / 2, t["y"] + t["h"])


def left_r(t, col):
    return (t["x"], t["rows"][col][1])


def right_r(t, col):
    return (t["x"] + t["w"], t["rows"][col][1])


USERS = [("id", "id", "PK"), ("email", "string(255)", "UK"), ("email_verified", "boolean", ""),
         ("password_hash", "string(255)", "Argon2id"), ("full_name", "string(120)", ""),
         ("phone_enc", "text", "AES-GCM"), ("phone_hash", "string(64)", "UK HMAC"),
         ("phone_verified", "boolean", ""), ("address_enc", "text", "AES-GCM"),
         ("role", "string(20)", ""), ("is_active", "boolean", ""), ("failed_logins", "integer", ""),
         ("locked_until", "dateTime", ""), ("totp_secret_enc", "text", "AES-GCM"),
         ("totp_enabled", "boolean", ""), ("totp_last_counter", "bigInteger", ""),
         ("mfa_email", "boolean", ""), ("mfa_sms", "boolean", ""), ("session_version", "integer", ""),
         ("created_at", "dateTime", ""), ("last_login_at", "dateTime", ""),
         ("password_changed_at", "dateTime", "")]
CATEGORIES = [("id", "id", "PK"), ("name", "string(100)", ""), ("slug", "string(100)", "UK"),
              ("icon", "string(50)", ""), ("sort_order", "integer", ""), ("is_active", "boolean", "")]
PRODUCTS = [("id", "id", "PK"), ("category_id", "bigint", "FK IDX"), ("sku", "string(50)", "UK"),
            ("name", "string(200)", ""), ("slug", "string(220)", "UK"), ("brand", "string(60)", ""),
            ("short_desc", "string(300)", ""), ("description", "text", ""), ("specs", "text", ""),
            ("highlights", "string(300)", ""), ("price", "bigint(u)", ""), ("old_price", "bigint(u)", ""),
            ("stock", "integer", ""), ("warranty_months", "integer", ""), ("image", "string(100)", ""),
            ("is_active", "boolean", ""), ("is_featured", "boolean", ""), ("created_at", "dateTime", "")]
PRODUCT_IMAGES = [("id", "id", "PK"), ("product_id", "bigint", "FK IDX"), ("filename", "string(100)", ""),
                  ("alt", "string(200)", ""), ("credit", "string(400)", ""), ("sort_order", "integer", ""),
                  ("is_active", "boolean", "")]
REVIEWS = [("id", "id", "PK"), ("product_id", "bigint", "FK"), ("user_id", "bigint", "FK"),
           ("rating", "smallint", ""), ("content", "text", ""), ("created_at", "dateTime", "")]
ORDERS = [("id", "id", "PK"), ("order_code", "string(20)", "UK"), ("user_id", "bigint", "FK IDX"),
          ("status", "string(20)", ""), ("payment_method", "string(20)", ""),
          ("payment_status", "string(20)", ""), ("subtotal", "bigint(u)", ""), ("shipping_fee", "bigint(u)", ""),
          ("total", "bigint(u)", ""), ("recipient_name", "string(120)", ""), ("phone_enc", "text", "AES-GCM"),
          ("email_enc", "text", "AES-GCM"), ("province_code", "string(5)", ""), ("ward_code", "string(10)", ""),
          ("address_enc", "text", "AES-GCM"), ("note", "string(500)", ""), ("created_at", "dateTime", ""),
          ("paid_at", "dateTime", "")]
ORDER_ITEMS = [("id", "id", "PK"), ("order_id", "bigint", "FK"), ("product_id", "bigint", "FK"),
               ("product_name", "string(200)", ""), ("unit_price", "bigint(u)", ""), ("quantity", "integer", "")]
PAYMENT_TX = [("id", "id", "PK"), ("order_id", "bigint", "FK"), ("provider", "string(20)", "UK ghép"),
              ("txn_ref", "string(64)", "UK ghép"), ("amount", "bigint(u)", ""), ("status", "string(20)", ""),
              ("gateway_txn_no", "string(64)", ""), ("response_code", "string(10)", ""),
              ("created_at", "dateTime", ""), ("updated_at", "dateTime", "")]

WEBAUTHN = [("id", "id", "PK"), ("user_id", "bigint", "FK"), ("credential_id", "string(255)", "UK"),
            ("public_key", "text", ""), ("sign_count", "bigint(u)", ""), ("name", "string(60)", ""),
            ("is_active", "boolean", ""), ("created_at", "dateTime", ""), ("last_used_at", "dateTime", "")]
OTP = [("id", "id", "PK"), ("user_id", "bigint", "FK null"), ("purpose", "string(30)", "IDX"),
       ("channel", "string(10)", ""), ("target_hash", "string(64)", "HMAC IDX"), ("ref", "string(64)", ""),
       ("code_hash", "string(64)", "HMAC"), ("attempts", "integer", ""), ("expires_at", "dateTime", ""),
       ("consumed_at", "dateTime", ""), ("created_at", "dateTime", "IDX")]
SEC_EVENTS = [("id", "id", "PK"), ("user_id", "bigint(u)", "không FK"), ("event", "string(50)", "IDX"),
              ("ip", "string(45)", ""), ("user_agent", "string(255)", ""), ("detail", "string(500)", ""),
              ("created_at", "dateTime", "IDX")]
DB_AUDIT = [("id", "id", "PK"), ("table_name", "string(64)", ""), ("record_id", "integer", ""),
            ("action", "string(10)", ""), ("old_data", "text", ""), ("new_data", "text", ""),
            ("db_user", "string(128)", ""), ("app_name", "string(128)", ""), ("host_name", "string(128)", ""),
            ("changed_at", "dateTime", "")]
SESSIONS = [("id", "string", "PK"), ("user_id", "bigint", "không FK IDX"), ("ip_address", "string(45)", ""),
            ("user_agent", "text", ""), ("payload", "longText", ""), ("last_activity", "integer", "IDX")]
LEGEND = ("PK khóa chính · FK khóa ngoại (mũi tên trỏ tới bảng cha) · UK duy nhất · "
          "IDX chỉ mục · AES-GCM cột *_enc · HMAC và Argon2id: giá trị băm")


def d5():
    D = Diagram(1070, "ERD bảng lõi cửa hàng (migration 0001_01_01_000000)")
    d = D.d
    lab(d, 800, 62, LEGEND, font=F19, color=DARK)
    W = 480
    X1, X2, X3 = 40, 560, 1080
    cat = table(d, X1, 95, W, "categories", CATEGORIES)
    prod = table(d, X1, 321, W, "products", PRODUCTS)
    pimg = table(d, X1, 835, W, "product_images", PRODUCT_IMAGES)
    orders = table(d, X2, 95, W, "orders", ORDERS)
    oitems = table(d, X2, 609, W, "order_items", ORDER_ITEMS)
    revs = table(d, X2, 835, W, "reviews", REVIEWS)
    users = table(d, X3, 95, W, "users", USERS)
    ptx = table(d, X3, 705, W, "payment_transactions", PAYMENT_TX)

    E = lambda p, q: D.arrow(p, q, c=DARK, width=2)  # noqa: E731
    E(top_c(prod), bot_c(cat))                              # products.category_id -> categories
    E(top_c(pimg), bot_c(prod))                             # product_images.product_id -> products
    E(left_r(revs, "product_id"), right_r(prod, "id"))      # reviews.product_id -> products
    E(right_r(revs, "user_id"), left_r(users, "id"))        # reviews.user_id -> users
    E(right_r(orders, "user_id"), left_r(users, "id"))      # orders.user_id -> users
    E(top_c(oitems), bot_c(orders))                         # order_items.order_id -> orders
    E(left_r(oitems, "product_id"), right_r(prod, "id"))    # order_items.product_id -> products
    E(left_r(ptx, "order_id"), right_r(orders, "id"))       # payment_transactions.order_id -> orders
    D.save(os.path.join(OUT, "D5.png"))


def d5b():
    D = Diagram(740, "ERD bảng bảo mật, phiên và nhật ký")
    d = D.d
    lab(d, 800, 62, LEGEND, font=F19, color=DARK)
    W = 480
    X1, X2, X3 = 40, 560, 1080
    users = table(d, X1, 95, W, "users (xem D5)", [("id", "id", "PK"), ("email", "string(255)", "UK")])
    wa = table(d, X1, 225, W, "webauthn_credentials", WEBAUTHN)
    otp = table(d, X2, 95, W, "otp_codes", OTP)
    audit = table(d, X2, 441, W, "db_audit_log", DB_AUDIT)
    sec = table(d, X3, 95, W, "security_events", SEC_EVENTS)
    sess = table(d, X3, 345, W, "sessions", SESSIONS)

    E = lambda p, q: D.arrow(p, q, c=DARK, width=2)  # noqa: E731
    E(top_c(wa), bot_c(users))                              # webauthn_credentials.user_id -> users
    E(left_r(otp, "user_id"), right_r(users, "id"))         # otp_codes.user_id -> users
    D.save(os.path.join(OUT, "D5b.png"))


if __name__ == "__main__":
    d1()
    d2()
    d3()
    d4()
    d5()
    d5b()
    print("ok")
