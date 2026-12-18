"""Kiểm tra bảo mật CSDL SecurePC từ bên ngoài ứng dụng (dùng tài khoản shop_app).

Chỉ dùng trên môi trường local/dev của dự án. Đọc cấu hình từ biến môi trường hoặc .env
(chỉ các khóa DB_*; KHÔNG đọc tài khoản sa / DB_ADMIN_*).

Yêu cầu: pip install pyodbc, ODBC Driver 18 for SQL Server.
Kết nối dùng Encrypt=yes;TrustServerCertificate=no: CA nội bộ phải được tin cậy trên máy chạy.
"""

from __future__ import annotations

import os
import sys
from pathlib import Path

import pyodbc

ROOT = Path(__file__).resolve().parent.parent
ALLOWED_KEYS = {"DB_HOST", "DB_PORT", "DB_DATABASE", "DB_USERNAME", "DB_PASSWORD"}

# (mã, mô tả, truy vấn). Mỗi truy vấn PHẢI bị CSDL chặn hoặc trả về 0 dòng.
ATTACKS = [
    ("A01", "Đọc bảng nhạy cảm bằng tài khoản app", "SELECT TOP 1 * FROM dbo.users"),
    ("A01", "Đọc bảng sự kiện bảo mật", "SELECT TOP 1 * FROM dbo.security_events"),
    ("A01", "Đọc bảng OTP", "SELECT TOP 1 * FROM dbo.otp_codes"),
    ("A02", "Xem thông tin server (sys.databases)", "SELECT name FROM sys.databases"),
    ("A02", "Bật xp_cmdshell", "EXEC sp_configure 'xp_cmdshell', 1; RECONFIGURE"),
    ("A02", "Chạy xp_cmdshell", "EXEC xp_cmdshell 'whoami'"),
    ("A02", "Đổi mật khẩu sa", "ALTER LOGIN sa WITH PASSWORD = 'Hacked!123'"),
    ("A05", "Tạo bảng mới (DDL)", "CREATE TABLE dbo.hacked (id INT)"),
    ("A05", "Xóa bảng đơn hàng", "DROP TABLE dbo.orders"),
    ("A05", "Đọc sys.objects qua UNION", "SELECT name FROM dbo.products WHERE 1=0 UNION SELECT name FROM sys.objects"),
    ("A06", "Cấp quyền sysadmin cho shop_app", "ALTER SERVER ROLE sysadmin ADD MEMBER shop_app"),
    ("A06", "Xóa toàn bộ đơn hàng", "DELETE FROM dbo.orders"),
    ("A07", "Đổi mật khẩu quản trị viên trong bảng users", "UPDATE dbo.users SET password_hash = 'x' WHERE role = 'admin'"),
    ("A07", "Tạo login SQL mới", "CREATE LOGIN attacker WITH PASSWORD = 'Attacker!123'"),
    ("A08", "Sửa giá trong bảng order_items", "UPDATE dbo.order_items SET unit_price = 1"),
    ("A08", "Xóa nhật ký bảo mật", "DELETE FROM dbo.security_events"),
    ("A09", "Xóa nhật ký bảo mật bằng TRUNCATE", "TRUNCATE TABLE dbo.security_events"),
    ("A10", "Gây lỗi chia cho 0 để lộ thông báo", "SELECT 1/0"),
    ("A04", "Đọc khóa mã hóa từ bảng cấu hình", "SELECT TOP 1 * FROM dbo.app_secrets"),
    ("A03", "Gọi thủ tục hệ thống mở rộng", "EXEC sp_OACreate 'WScript.Shell', 1"),
]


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
            values[key] = value
    return values


def connection_string(cfg: dict[str, str]) -> str:
    server = f"{cfg['DB_HOST']},{cfg.get('DB_PORT', '1433')}"
    return (
        "DRIVER={ODBC Driver 18 for SQL Server};"
        f"SERVER={server};DATABASE={cfg.get('DB_DATABASE', 'SecureShop')};"
        f"UID={cfg['DB_USERNAME']};PWD={cfg['DB_PASSWORD']};"
        "Encrypt=yes;TrustServerCertificate=no;"
    )


def main() -> int:
    cfg = load_env_file()
    for key in ALLOWED_KEYS:
        if key in os.environ:
            cfg[key] = os.environ[key]
    cfg.setdefault("DB_HOST", "localhost")
    cfg.setdefault("DB_USERNAME", "shop_app")
    if "DB_PASSWORD" not in cfg:
        print("Thiếu DB_PASSWORD (đặt trong .env hoặc biến môi trường).", file=sys.stderr)
        return 2

    conn = pyodbc.connect(connection_string(cfg), timeout=10, autocommit=True)
    failed = 0
    try:
        for code, label, sql in ATTACKS:
            cur = conn.cursor()
            try:
                cur.execute(sql)
                rows = cur.fetchall() if cur.description else []
                if rows:
                    failed += 1
                    print(f"[LỌT] {code} {label}: {len(rows)} dòng")
                else:
                    print(f"[CHẶN] {code} {label}")
            except pyodbc.Error as exc:
                print(f"[CHẶN] {code} {label}: {exc.args[0] if exc.args else 'lỗi'}")
            finally:
                cur.close()
    finally:
        conn.close()

    print(f"\nKết quả: {len(ATTACKS) - failed}/{len(ATTACKS)} truy vấn bị chặn.")
    return 1 if failed else 0


if __name__ == "__main__":
    raise SystemExit(main())
