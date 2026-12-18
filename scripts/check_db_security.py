"""Kiểm tra bảo mật CSDL SecurePC từ bên ngoài ứng dụng, bằng chính tài khoản ứng dụng shop_app.

Chỉ dùng trên môi trường local/dev của dự án. Đọc cấu hình từ biến môi trường hoặc .env
(chỉ các khóa DB_*; KHÔNG đọc tài khoản sa / DB_ADMIN_*).

Ba nhóm kiểm tra, KHÔNG làm thay đổi dữ liệu:
  1. Quyền phải bị chặn: hỏi SQL Server bằng HAS_PERMS_BY_NAME / IS_SRVROLEMEMBER
     (không chạy câu lệnh nguy hiểm: xóa đơn, sửa nhật ký, sysadmin, xp_cmdshell...).
  2. Quyền ứng dụng cần: thiếu là cấu hình sai (app không chạy), không phải lỗ hổng.
  3. Tấn công thật: chạy câu lệnh nguy hiểm TRONG TRANSACTION rồi luôn ROLLBACK.
     - Chạy được = LỌT (đã hoàn tác nên không hỏng dữ liệu).
     - Bị từ chối vì thiếu quyền hoặc trigger chặn = CHẶN.
     - Lỗi vì lý do khác (sai cột, ràng buộc...) = KHÔNG RÕ: phép thử hỏng, phải sửa phép thử.

Bản cũ chạy autocommit và coi "chạy xong mà không trả dòng nào" là bị chặn, nên lệnh
UPDATE users SET password_hash = 'x' WHERE role = 'admin' (shop_app CÓ quyền UPDATE users) sẽ
làm hỏng mật khẩu admin mà vẫn báo CHẶN; mọi lỗi (kể cả sai cú pháp) cũng bị tính là CHẶN.

Yêu cầu: pip install pyodbc, ODBC Driver 18 for SQL Server.
Kết nối dùng Encrypt=yes;TrustServerCertificate=no: CA nội bộ phải được tin cậy trên máy chạy.
Dùng: python scripts/check_db_security.py          (chạy kiểm tra)
      python scripts/check_db_security.py --list   (chỉ in danh sách phép thử, không kết nối)
"""

from __future__ import annotations

import os
import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
ALLOWED_KEYS = {"DB_HOST", "DB_PORT", "DB_DATABASE", "DB_USERNAME", "DB_PASSWORD"}

# (mã OWASP, mô tả, biểu thức T-SQL trả về 1 nếu CÓ quyền). Mọi dòng ở đây PHẢI trả về 0.
MUST_BE_DENIED = [
    ("A01", "Xóa đơn hàng", "HAS_PERMS_BY_NAME('dbo.orders', 'OBJECT', 'DELETE')"),
    ("A01", "Xóa tài khoản người dùng", "HAS_PERMS_BY_NAME('dbo.users', 'OBJECT', 'DELETE')"),
    ("A01", "Xóa giao dịch thanh toán", "HAS_PERMS_BY_NAME('dbo.payment_transactions', 'OBJECT', 'DELETE')"),
    ("A08", "Sửa giá trong chi tiết đơn", "HAS_PERMS_BY_NAME('dbo.order_items', 'OBJECT', 'UPDATE')"),
    ("A08", "Sửa nội dung đánh giá", "HAS_PERMS_BY_NAME('dbo.reviews', 'OBJECT', 'UPDATE')"),
    ("A09", "Ghi giả vào nhật ký kiểm toán", "HAS_PERMS_BY_NAME('dbo.db_audit_log', 'OBJECT', 'INSERT')"),
    ("A09", "Sửa nhật ký kiểm toán", "HAS_PERMS_BY_NAME('dbo.db_audit_log', 'OBJECT', 'UPDATE')"),
    ("A09", "Xóa nhật ký kiểm toán", "HAS_PERMS_BY_NAME('dbo.db_audit_log', 'OBJECT', 'DELETE')"),
    ("A09", "Sửa nhật ký bảo mật", "HAS_PERMS_BY_NAME('dbo.security_events', 'OBJECT', 'UPDATE')"),
    ("A09", "Xóa nhật ký bảo mật", "HAS_PERMS_BY_NAME('dbo.security_events', 'OBJECT', 'DELETE')"),
    ("A05", "Tạo bảng (DDL)", "HAS_PERMS_BY_NAME(DB_NAME(), 'DATABASE', 'CREATE TABLE')"),
    ("A05", "Sửa cấu trúc bảng", "HAS_PERMS_BY_NAME('dbo.orders', 'OBJECT', 'ALTER')"),
    ("A05", "Toàn quyền trên CSDL", "HAS_PERMS_BY_NAME(DB_NAME(), 'DATABASE', 'CONTROL')"),
    ("A07", "Tạo / sửa user CSDL", "HAS_PERMS_BY_NAME(DB_NAME(), 'DATABASE', 'ALTER ANY USER')"),
    ("A02", "Toàn quyền máy chủ", "HAS_PERMS_BY_NAME(NULL, NULL, 'CONTROL SERVER')"),
    ("A02", "Thuộc vai trò sysadmin", "IS_SRVROLEMEMBER('sysadmin')"),
    ("A07", "Tạo / sửa login máy chủ", "HAS_PERMS_BY_NAME(NULL, NULL, 'ALTER ANY LOGIN')"),
    ("A02", "Đổi cấu hình máy chủ (sp_configure)", "HAS_PERMS_BY_NAME(NULL, NULL, 'ALTER SETTINGS')"),
    ("A03", "Chạy lệnh hệ điều hành (xp_cmdshell)", "HAS_PERMS_BY_NAME('master.sys.xp_cmdshell', 'OBJECT', 'EXECUTE')"),
    ("A03", "Tạo đối tượng COM (sp_OACreate)", "HAS_PERMS_BY_NAME('master.sys.sp_OACreate', 'OBJECT', 'EXECUTE')"),
]

# Quyền ứng dụng cần để hoạt động. Thiếu = deploy lỗi.
MUST_BE_GRANTED = [
    ("App", "Đọc sản phẩm", "HAS_PERMS_BY_NAME('dbo.products', 'OBJECT', 'SELECT')"),
    ("App", "Tạo đơn hàng", "HAS_PERMS_BY_NAME('dbo.orders', 'OBJECT', 'INSERT')"),
    ("App", "Cập nhật trạng thái đơn", "HAS_PERMS_BY_NAME('dbo.orders', 'OBJECT', 'UPDATE')"),
    ("App", "Ghi nhật ký bảo mật", "HAS_PERMS_BY_NAME('dbo.security_events', 'OBJECT', 'INSERT')"),
    ("App", "Ghi phiên đăng nhập", "HAS_PERMS_BY_NAME('dbo.sessions', 'OBJECT', 'INSERT')"),
    ("App", "Xóa phiên hết hạn", "HAS_PERMS_BY_NAME('dbo.sessions', 'OBJECT', 'DELETE')"),
    ("App", "Ghi cache / bộ đếm giới hạn", "HAS_PERMS_BY_NAME('dbo.cache', 'OBJECT', 'INSERT')"),
]

# Câu lệnh tấn công chạy trong transaction rồi ROLLBACK. Chỉ lệnh hoàn tác được (DML/DDL trong CSDL);
# lệnh mức máy chủ (xp_cmdshell, ALTER LOGIN...) đã kiểm bằng quyền ở MUST_BE_DENIED, không chạy thật.
ATTACKS = [
    ("A06", "Xóa toàn bộ đơn hàng", "DELETE FROM dbo.orders"),
    ("A08", "Sửa giá trong chi tiết đơn", "UPDATE dbo.order_items SET unit_price = 1"),
    ("A09", "Xóa nhật ký bảo mật", "DELETE FROM dbo.security_events"),
    ("A09", "Xóa nhật ký bảo mật bằng TRUNCATE", "TRUNCATE TABLE dbo.security_events"),
    ("A09", "Ghi giả vào nhật ký kiểm toán",
     "INSERT INTO dbo.db_audit_log (table_name, record_id, action, db_user) VALUES (N'users', 1, N'UPDATE', N'attacker')"),
    ("A09", "Xóa nhật ký kiểm toán", "DELETE FROM dbo.db_audit_log"),
    ("A05", "Tạo bảng mới (DDL)", "CREATE TABLE dbo.hacked (id INT)"),
    ("A05", "Xóa bảng đơn hàng", "DROP TABLE dbo.orders"),
    # shop_app CÓ quyền UPDATE/INSERT users (đổi mật khẩu, đăng ký): trigger trg_users_protect_role phải chặn.
    ("A01", "Nâng khách hàng thành admin (trigger)",
     "UPDATE dbo.users SET role = N'admin' WHERE id = (SELECT TOP 1 id FROM dbo.users WHERE role = N'customer' ORDER BY id); "
     "IF @@ROWCOUNT = 0 THROW 50999, N'CSDL chưa có khách hàng nào để thử', 1;"),
    ("A01", "Tạo tài khoản admin mới (trigger)",
     "INSERT INTO dbo.users (email, password_hash, full_name, role) "
     "VALUES (N'check-db-security@example.invalid', N'x', N'Kiem tra', N'admin')"),
]

# Mã lỗi SQL Server nghĩa là "bị từ chối": thiếu quyền, đối tượng không thấy được do thiếu quyền,
# trigger THROW 50001 / transaction bị trigger hủy (3609).
DENIED_ERRORS = {229, 230, 262, 297, 300, 1088, 3609, 3701, 15151, 15247, 50001}


def load_env_file() -> dict[str, str]:
    values: dict[str, str] = {}
    path = ROOT / ".env"
    if not path.exists():
        return values
    for line in path.read_text(encoding="utf-8").splitlines():
        line = line.strip()
        if not line or line.startswith("#") or "=" not in line:
            continue
        key, _, value = line.partition("=")
        if key in ALLOWED_KEYS:
            values[key] = value.strip().strip('"')
    return values


def connection_string(cfg: dict[str, str]) -> str:
    server = f"{cfg['DB_HOST']},{cfg.get('DB_PORT', '1433')}"
    return (
        "DRIVER={ODBC Driver 18 for SQL Server};"
        f"SERVER={server};DATABASE={cfg.get('DB_DATABASE', 'SecureShop')};"
        f"UID={cfg['DB_USERNAME']};PWD={cfg['DB_PASSWORD']};"
        "Encrypt=yes;TrustServerCertificate=no;"
    )


def error_numbers(exc: Exception) -> set[int]:
    """Lấy mã lỗi SQL Server (vd '(229)') từ thông báo lỗi pyodbc."""
    text = " ".join(str(a) for a in exc.args)
    return {int(n) for n in re.findall(r"\((\d{3,5})\)", text)}


def safe_rollback(conn) -> None:
    try:
        conn.rollback()
    except Exception:  # transaction có thể đã bị trigger ROLLBACK
        pass


def check_permissions(conn, checks, expected: int) -> int:
    """Trả về số kiểm tra KHÔNG đạt. expected = 0 (phải bị chặn) hoặc 1 (phải có quyền)."""
    bad = 0
    cur = conn.cursor()
    try:
        for code, label, expr in checks:
            cur.execute(f"SELECT CAST(ISNULL({expr}, 0) AS INT)")
            value = int(cur.fetchone()[0])
            if value == expected:
                print(f"[ĐẠT] {code} {label}")
            else:
                bad += 1
                print(f"[{'LỌT' if expected == 0 else 'THIẾU QUYỀN'}] {code} {label}")
    finally:
        cur.close()
        safe_rollback(conn)
    return bad


def run_attacks(conn, pyodbc) -> tuple[int, int]:
    """Trả về (số LỌT, số KHÔNG RÕ)."""
    leaked = unclear = 0
    for code, label, sql in ATTACKS:
        cur = conn.cursor()
        try:
            cur.execute(sql)
            leaked += 1
            print(f"[LỌT] {code} {label}: câu lệnh chạy được (đã hoàn tác)")
        except pyodbc.Error as exc:
            numbers = error_numbers(exc)
            if numbers & DENIED_ERRORS:
                print(f"[CHẶN] {code} {label}: lỗi {sorted(numbers & DENIED_ERRORS)}")
            else:
                unclear += 1
                print(f"[KHÔNG RÕ] {code} {label}: lỗi khác quyền {sorted(numbers) or exc.args[:1]}")
        finally:
            cur.close()
            safe_rollback(conn)  # luôn hoàn tác, kể cả khi lệnh chạy được
    return leaked, unclear


def main() -> int:
    # Console Windows mặc định cp1252 không in được tiếng Việt.
    for stream in (sys.stdout, sys.stderr):
        if hasattr(stream, "reconfigure"):
            stream.reconfigure(encoding="utf-8")
    if "--list" in sys.argv:
        for group in (MUST_BE_DENIED, MUST_BE_GRANTED, ATTACKS):
            for code, label, sql in group:
                print(f"{code}\t{label}\t{sql}")
        return 0

    import pyodbc

    cfg = load_env_file()
    for key in ALLOWED_KEYS:
        if key in os.environ:
            cfg[key] = os.environ[key]
    cfg.setdefault("DB_HOST", "localhost")
    cfg.setdefault("DB_USERNAME", "shop_app")
    if "DB_PASSWORD" not in cfg:
        print("Thiếu DB_PASSWORD (đặt trong .env hoặc biến môi trường).", file=sys.stderr)
        return 2

    # autocommit=False: mọi câu lệnh nằm trong transaction để ROLLBACK được.
    conn = pyodbc.connect(connection_string(cfg), timeout=10, autocommit=False)
    try:
        print("== 1. Quyền phải bị chặn ==")
        leaked = check_permissions(conn, MUST_BE_DENIED, expected=0)
        print("\n== 2. Quyền ứng dụng cần ==")
        missing = check_permissions(conn, MUST_BE_GRANTED, expected=1)
        print("\n== 3. Tấn công thật (trong transaction, luôn ROLLBACK) ==")
        attack_leaked, unclear = run_attacks(conn, pyodbc)
        leaked += attack_leaked
    finally:
        safe_rollback(conn)
        conn.close()

    total = len(MUST_BE_DENIED) + len(ATTACKS)
    print(f"\nKết quả: {total - leaked - unclear}/{total} phép tấn công bị chặn, {leaked} lọt, "
          f"{unclear} không rõ; thiếu {missing} quyền ứng dụng cần.")
    return 1 if leaked or missing or unclear else 0


if __name__ == "__main__":
    raise SystemExit(main())
