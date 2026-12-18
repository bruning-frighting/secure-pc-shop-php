"""Sinh bí mật ngẫu nhiên cho SecurePC (Laravel).

Tạo hai tệp (quyền 600, KHÔNG commit):
- .env        : bí mật ứng dụng + mật khẩu shop_app (app chỉ dùng tài khoản này)
- .env.admin  : mật khẩu sa và quản trị viên ban đầu (chỉ db và service setup dùng)

Chạy: python scripts/gen_secrets.py [--force]
"""

from __future__ import annotations

import base64
import os
import secrets
import string
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
ENV_FILE = ROOT / ".env"
ADMIN_FILE = ROOT / ".env.admin"
SYMBOLS = "-_.@%"


def strong_password(length: int = 24) -> str:
    """Mật khẩu đủ 4 nhóm ký tự để đáp ứng chính sách độ phức tạp của SQL Server."""
    alphabet = string.ascii_letters + string.digits + SYMBOLS
    while True:
        pw = "".join(secrets.choice(alphabet) for _ in range(length))
        if (
            any(c.islower() for c in pw)
            and any(c.isupper() for c in pw)
            and any(c.isdigit() for c in pw)
            and any(c in SYMBOLS for c in pw)
        ):
            return pw


def write_private(path: Path, lines: list[str]) -> None:
    fd = os.open(path, os.O_WRONLY | os.O_CREAT | os.O_TRUNC, 0o600)
    with os.fdopen(fd, "w", encoding="utf-8") as fh:
        fh.write("\n".join(lines) + "\n")


def main() -> int:
    force = "--force" in sys.argv
    if (ENV_FILE.exists() or ADMIN_FILE.exists()) and not force:
        print("Đã có .env hoặc .env.admin. Dùng --force để ghi đè (sẽ mất khóa mã hóa cũ).")
        return 1

    app_key = "base64:" + base64.b64encode(secrets.token_bytes(32)).decode()
    data_key = base64.b64encode(secrets.token_bytes(32)).decode()
    otp_key = secrets.token_hex(32)
    mock_secret = secrets.token_hex(32)
    db_password = strong_password()
    admin_db_password = strong_password()
    admin_web_password = strong_password(20)

    write_private(
        ENV_FILE,
        [
            f"APP_KEY={app_key}",
            f"DATA_ENCRYPTION_KEY={data_key}",
            f"OTP_HMAC_KEY={otp_key}",
            f"MOCK_GATEWAY_SECRET={mock_secret}",
            "DB_USERNAME=shop_app",
            f"DB_PASSWORD={db_password}",
        ],
    )
    write_private(
        ADMIN_FILE,
        [
            "# Chỉ dùng cho db và service setup. Không đưa vào service app.",
            f"MSSQL_SA_PASSWORD={admin_db_password}",
            "DB_ADMIN_USER=sa",
            f"DB_ADMIN_PASSWORD={admin_db_password}",
            f"SEED_ADMIN_PASSWORD={admin_web_password}",
        ],
    )
    print("Đã tạo .env và .env.admin (quyền 600). Không commit hai tệp này.")
    print(f"Mật khẩu quản trị web ban đầu được ghi trong {ADMIN_FILE.name} (khóa SEED_ADMIN_PASSWORD).")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
