# SecurePC

Website bán linh kiện máy tính, xây dựng theo hướng secure-by-design và kiểm thử theo OWASP Top 10:2025.

**Stack:** Laravel 13 · PHP 8.4 · SQL Server 2022 (triển khai) · SQLite (test/dev) · nginx · Docker Compose · Tailwind/Vite.

## Tính năng

- Cửa hàng: danh mục, tìm kiếm, giỏ hàng, đặt hàng (COD, chuyển khoản, VNPay, MoMo), tra cứu đơn bằng OTP, đánh giá sản phẩm.
- Tài khoản: đăng ký xác minh email, đăng nhập, quên mật khẩu, 2FA (OTP email/SMS, TOTP), passkey (WebAuthn).
- Quản trị: sản phẩm và ảnh, danh mục, đơn hàng, khóa/mở khách hàng, nhật ký bảo mật. Admin bắt buộc có 2FA mạnh (ứng dụng xác thực hoặc passkey); mã qua email/SMS không đủ để vào khu quản trị.

## Biện pháp bảo mật chính

| Lĩnh vực | Cách làm |
|---|---|
| Mật khẩu | Argon2id (m=65536, t=3, p=2), chính sách độ mạnh |
| Dữ liệu cá nhân | AES-256-GCM ở cột `*_enc` (`FieldCrypto`), HMAC cho `phone_hash` |
| Phiên | Hết hạn rảnh 30 phút, tuyệt đối 8 giờ, vô hiệu hóa qua `session_version` |
| Đăng nhập | Khóa 15 phút sau 5 lần sai, OTP tối đa 5 lần thử; thời gian phản hồi như nhau dù tài khoản có hay không |
| Chống dò tài khoản | Đăng ký trùng email/SĐT và quên mật khẩu trả lời giống hệt tài khoản không tồn tại; chủ tài khoản được báo qua email |
| Mã xác minh | OTP gắn với đích nhận (email/SĐT); mã đặt lại mật khẩu khóa theo tài khoản sau 10 lần sai |
| Thao tác nhạy cảm | Nhập lại mật khẩu khi bật ứng dụng xác thực, thêm/gỡ passkey, đổi SĐT |
| Truy cập | Deny by default, `RequireRole`, `RequireAdmin2fa`, kiểm quyền theo từng đơn hàng, CSRF cho mọi form POST |
| Đầu vào | FormRequest allowlist, ORM tham số hóa, Blade auto-escape |
| Header | CSP có nonce, HSTS, X-Frame-Options DENY |
| Thanh toán | Kiểm chữ ký IPN (VNPay, MoMo), đối chiếu số tiền, khóa dòng khi trừ kho; thanh toán thất bại hoàn kho đúng 1 lần; đơn chưa trả tiền tự hủy (`orders:expire-unpaid`) để không giữ hàng; xác nhận chuyển khoản ghi giao dịch trong cùng transaction |
| Giới hạn tốc độ | Bộ đếm riêng cho từng route; đặt hàng tối đa 5 lần/phút, 20 lần/giờ |
| Hạ tầng | nginx: TLS 1.2+, giới hạn tốc độ, chặn file ẩn/mã nguồn; container non-root, `read_only`, `cap_drop: ALL` |
| CSDL | Tài khoản ứng dụng quyền tối thiểu, TLS bắt buộc, TDE, SQL Audit, sao lưu mã hóa AES-256 bằng chứng chỉ máy chủ |
| Nhật ký | `SecurityLog` ghi `security_events` và kênh `security`, cảnh báo email |

## Yêu cầu

- PHP 8.4 với `pdo_sqlsrv` (chỉ khi dùng SQL Server), Composer 2, Node.js (để build Vite).
- Docker và Docker Compose cho triển khai đầy đủ.

## Chạy nhanh (phát triển, SQLite)

Trên Windows, một lệnh dựng và chạy bản demo (tạo `.env` SQLite, sinh khóa, tạo CSDL, nạp dữ liệu mẫu, mở máy chủ ở http://localhost:8000). Các bước demo cho buổi bảo vệ: `docs/HUONG_DAN_DEMO.md`.

```powershell
powershell -ExecutionPolicy Bypass -File scripts\demo_local.ps1
```

Hoặc làm tay:

```bash
composer setup            # cài phụ thuộc, tạo .env, key, migrate, build asset
php artisan secrets:generate   # sinh DATA_ENCRYPTION_KEY, OTP_HMAC_KEY (xem --help)
composer dev              # chạy máy chủ phát triển
```

Đặt `DB_CONNECTION=sqlite` trong `.env` khi chạy cục bộ. Không dùng cấu hình này cho production.

## Triển khai (Docker Compose + SQL Server)

```bash
python scripts/gen_secrets.py     # tạo .env và .env.admin (quyền 600, không commit)
scripts/make_cert.sh              # chứng chỉ TLS cho nginx và SQL Server
scripts/setup_db.sh               # dựng CSDL, tài khoản shop_app, dữ liệu mẫu
docker compose up -d --build
```

- App chỉ nhận `.env` (tài khoản `shop_app`). Tài khoản `sa` và quản trị ban đầu chỉ nằm ở `.env.admin`, chỉ service `db` và `setup` dùng.
- Cổng 1433 không publish ra host. Chỉ nginx mở cổng 80/443.
- Sao lưu và khôi phục: `php artisan db:backup`, `php artisan db:restore <file.bak>` (kiểm SHA-256).
- Kiểm tra cấu hình CSDL: `python scripts/check_db_security.py` (đăng nhập bằng `shop_app`; kiểm quyền bằng `HAS_PERMS_BY_NAME`, chạy thử câu lệnh tấn công trong transaction rồi ROLLBACK, không đổi dữ liệu).
- Service `scheduler` chạy `php artisan orders:expire-unpaid` mỗi 5 phút: hủy đơn VNPay/MoMo chưa thanh toán sau `UNPAID_ORDER_TTL_MINUTES` (mặc định 30) và đơn chuyển khoản sau `BANK_UNPAID_ORDER_TTL_HOURS` (mặc định 24), trả lại hàng vào kho. Đơn có lần thanh toán còn trong hạn link (`GATEWAY_LINK_MINUTES`) cộng thời gian chờ IPN (`IPN_GRACE_MINUTES`) chưa bị hủy; quá `UNPAID_ORDER_TTL_MINUTES` thì không mở thêm lần thanh toán mới. Tiền về sau khi đơn đã hủy được ghi `payment_after_cancel` và gửi email cảnh báo để admin hoàn tiền.
- Chuyển khoản chỉ hiện khi đã đặt đủ `BANK_BIN`, `BANK_NAME`, `BANK_ACCOUNT_NO`, `BANK_ACCOUNT_NAME` trong `.env`.
- `db:backup` mã hóa file `.bak` bằng chứng chỉ `SecureShopBackupCert`. SQL Server Express không hỗ trợ mã hóa/nén khi sao lưu: lệnh dừng lại, trừ khi chạy với `--allow-unencrypted`.
- **Phải xuất chứng chỉ sao lưu một lần và cất ngoài máy chủ**, nếu không file `.bak` mã hóa không khôi phục được trên máy khác hoặc khi mất volume `dbdata` (chạy bằng `sa`, đổi đường dẫn và mật khẩu):
  `USE master; BACKUP CERTIFICATE SecureShopBackupCert TO FILE = N'/var/opt/mssql/backup/SecureShopBackupCert.cer' WITH PRIVATE KEY (FILE = N'/var/opt/mssql/backup/SecureShopBackupCert.pvk', ENCRYPTION BY PASSWORD = N'<mật khẩu riêng>');`
- Admin demo (`admin@demo.local`) lần đầu đăng nhập phải qua mã email rồi bật ứng dụng xác thực (TOTP) mới vào được khu quản trị.

## Kiểm thử

```bash
composer test            # toàn bộ test
composer test:owasp      # bộ Owasp2025 (A01..A10)
composer audit           # kiểm tra lỗ hổng phụ thuộc
```

Kết quả lần chạy gần nhất (18/12/2026, PHP 8.4, SQLite): xem mục Trạng thái kiểm chứng.

## Trạng thái kiểm chứng

- Đã kiểm chứng (18/12/2026, PHP 8.4, SQLite): 231 test, 229 đạt, 0 lỗi, 2 bỏ qua, 1053 assertion, kể cả `composer validate`/`composer audit` (đặt `COMPOSER_BIN`); chạy thử bản demo cục bộ trên trình duyệt (XSS, SQLi, chặn khách vào quản trị, admin bắt buộc TOTP, xác thực lại, CSRF 419, nhật ký bảo mật). Hai test bỏ qua cần môi trường thật: E2E qua nginx (`E2E_BASE_URL`) và kiểm thử đồng thời trên `sqlsrv`.
- **Chưa kiểm chứng:** build image Docker, chạy trên SQL Server (script `database/*.sql`, `check_db_security.py`, `db:backup` có mã hóa), nginx thật, ghim digest image, cổng VNPay/MoMo thật, passkey trên trình duyệt thật.
- Rủi ro còn lại (đánh đổi có chủ đích):
  - Khóa "quên mật khẩu" theo tài khoản sau 10 lần sai mã: người ngoài cũng kích hoạt được (từ chối dịch vụ chức năng đặt lại 1 giờ). Chủ tài khoản được báo qua email; đăng nhập bằng mật khẩu hiện tại không bị ảnh hưởng.
  - Số điện thoại là duy nhất khi đăng ký nên vẫn dò được một SĐT đã có tài khoản hay chưa (giới hạn tốc độ làm chậm việc dò).
  - Đơn COD không tự hủy; đơn chuyển khoản giữ hàng tối đa `BANK_UNPAID_ORDER_TTL_HOURS`.
- Đã sửa các lỗi từng ghi ở đây: CSP `form-action` thiếu `'self'`; `@if` hiện thành chữ thô ở trang sản phẩm, giỏ hàng, bảo mật tài khoản.

## Cấu trúc thư mục

```
app/Http/              controller, middleware, FormRequest
app/Services/          nghiệp vụ: checkout, thanh toán, OTP, mã hóa, nhật ký
app/Support/           tiện ích: giỏ hàng, upload ảnh, redirect an toàn
database/              migration, seeder, script SQL Server 01..06
deploy/                nginx, php-fpm, php.ini
resources/views/       giao diện Blade
routes/                web.php nạp shop.php, auth.php, admin.php
tests/                 Unit, Feature, Feature/Owasp2025
docs/                  TAI_LIEU_BAO_MAT.md
reports/               báo cáo kiểm thử và đồ án
```

## Tài liệu

- [Tài liệu bảo mật và triển khai](docs/TAI_LIEU_BAO_MAT.md)
- [Báo cáo kiểm thử](reports/bao_cao_kiem_thu.md)

## Giấy phép

Chưa khai báo giấy phép. Thêm tệp `LICENSE` trước khi công khai repo.
