"""Vẽ sơ đồ ranh giới tin cậy (Trust Boundary)."""
import sys
sys.path.insert(0, 'reports/do_an/work')
from diag import Diagram, COL
d = Diagram(900, "Ranh giới tin cậy và điểm kiểm soát")
zones = [(20, "Z0. Internet (không tin cậy)", 360, "red"), (420, "Z1. Mạng frontend", 340, "amber"),
         (800, "Z2. Mạng backend (internal)", 340, "blue"), (1180, "Z3. Dữ liệu", 400, "green")]
for x, t, w, c in zones:
    f, l = COL[c]
    d.d.rounded_rectangle([x, 70, x + w, 560], 14, fill="white", outline=l, width=3)
    d.text(x + w / 2, 95, t, bold=True)
d.box(40, 130, 320, 120, "Trình duyệt khách, quản trị viên, kẻ tấn công", c="n", title="Client")
d.box(40, 290, 320, 130, "Chỉ được tin khi chữ ký HMAC hợp lệ và số tiền khớp đơn", c="n", title="Cổng VNPay / MoMo")
d.box(40, 450, 320, 90, "Mail và SMS gửi ra ngoài", c="grey", title="SMTP / SMS")
d.box(440, 130, 300, 150, "TLS 1.2+, giới hạn tốc độ, chặn file ẩn và mã nguồn. Cổng 80/443 là cổng duy nhất mở ra ngoài", c="amber", title="nginx")
d.box(820, 130, 300, 190, "Laravel: SecurityHeaders, SessionGuard, CSRF, RequireRole, FormRequest. Chạy non-root, read_only", c="blue", title="PHP-FPM (app)")
d.box(1200, 130, 360, 150, "Tài khoản shop_app, role_web_app, DENY sửa/xóa nhật ký. Cổng 1433 không publish", c="green", title="SQL Server")
d.box(1200, 310, 360, 110, "Chỉ service db và setup đọc .env.admin (tài khoản sa)", c="grey", title="Bí mật quản trị")
d.box(820, 350, 300, 100, "storage, bootstrap/cache, uploads (volume)", c="n", title="Volume ứng dụng")
d.arrow((360, 190), (440, 190), c="#C00000")
d.arrow((740, 200), (820, 200), c="#C00000")
d.arrow((1120, 200), (1200, 200), c="#C00000")
d.arrow((360, 350), (440, 250), c="#C00000", dash=True)
d.arrow((820, 300), (360, 490), c="#C00000", dash=True)
for x, n in [(400, "TB1"), (780, "TB2"), (1160, "TB3")]:
    d.d.ellipse([x - 28, 150, x + 28, 206], fill="#C00000"); d.text(x, 178, n, bold=True, fill="white")
d.d.ellipse([562, 400, 618, 456], fill="#C00000"); d.text(590, 428, "TB4", bold=True, fill="white")
items = [("TB1  Internet → nginx", "TLS 1.2/1.3, HSTS; 20 r/s mỗi IP (burst 40); đăng nhập 10 r/phút; body 2 MB; dotfile và thư mục mã nguồn trả 404"),
         ("TB2  nginx → PHP-FPM", "Chỉ index.php được thực thi; .php khác bị 404; header chuyển tiếp bị ghi đè; upload không thực thi"),
         ("TB3  App → CSDL", "Mạng internal; TLS bắt buộc và kiểm CA; quyền tối thiểu; app không có .env.admin"),
         ("TB4  App ↔ dịch vụ ngoài", "IPN: kiểm chữ ký và số tiền, chỉ xử lý một lần; mail/SMS lỗi thì từ chối, không báo thành công")]
y = 600
for i, (h, t) in enumerate(items):
    x = 300 if i == 0 else 300
    d.text(300, y + 14 + i * 70, h, bold=True, anchor="lm")
    d.text(300, y + 40 + i * 70, t, small=True, anchor="lm")
d.save('reports/production/img/TB.png')
